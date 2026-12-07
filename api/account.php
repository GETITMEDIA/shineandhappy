<?php
/**
 * ============================================================================
 * CUSTOMER ACCOUNT, PROFILE, ADDRESSES, ORDERS & PAYMENTS API (/api/account.php)
 * Strictly scoped to the authenticated customer session.
 * ============================================================================
 */
require_once __DIR__ . '/../backend/lib/security.php';
require_once __DIR__ . '/../backend/lib/courier_api.php';
require_once __DIR__ . '/../backend/lib/mailer.php';
require_once __DIR__ . '/../backend/lib/whatsapp.php';
startSecureSession();

$customer = currentCustomer();
if (!$customer) {
    jsonResponse(['error' => 'Please log in to access your account.'], 401);
}

$cid = $customer['id'];
$customers = getStorage('customers', []);
$custIdx = -1;
foreach ($customers as $i => $c) {
    if (($c['id'] ?? '') === $cid) {
        $custIdx = $i;
        break;
    }
}

if ($custIdx < 0) {
    jsonResponse(['error' => 'Customer account not found.'], 404);
}

$custRecord = &$customers[$custIdx];
$orders = getStorage('orders', []);
$payments = getStorage('payments', []);
$trackingAll = getStorage('tracking', []);

$cemail = strtolower($custRecord['email'] ?? '');
$cmobile = preg_replace('/\D+/', '', $custRecord['mobile'] ?? '');

$belongsToCustomer = function (array $o) use ($cid, $cemail, $cmobile): bool {
    if (($o['customerId'] ?? '') === $cid) return true;
    if ($cemail !== '' && strtolower($o['customer']['email'] ?? '') === $cemail) return true;
    if ($cmobile !== '' && preg_replace('/\D+/', '', $o['customer']['mobile'] ?? '') === $cmobile) return true;
    return false;
};

require_once __DIR__ . '/../backend/lib/shipment.php';
require_once __DIR__ . '/../backend/lib/rewards.php';

/** Customer-safe order shape (no signatures, notification logs, staff data or internal fields). */
$orderView = function (array $o) use ($trackingAll) {
    $st = $o['orderStatus'] ?? '';
    $pay = $o['paymentStatus'] ?? 'Pending';
    $cancelled = (bool)preg_match('/^(cancelled|order cancelled|rto|returned|return completed|refunded|returned to origin|payment cancelled|payment failed|payment verification failed)$/i', $st) || in_array($pay, ['Failed', 'Cancelled', 'Refunded'], true);
    $group = $cancelled ? 'cancelled' : ($st === 'Delivered' ? 'delivered' : ($pay === 'Paid' ? 'active' : 'pending'));
    $items = [];
    foreach (($o['items'] ?? []) as $it) $items[] = ['id' => $it['id'] ?? '', 'name' => $it['name'] ?? '', 'image' => $it['image'] ?? '', 'qty' => (int)($it['qty'] ?? 1), 'price' => (float)($it['price'] ?? 0), 'lineTotal' => (float)($it['lineTotal'] ?? 0)];
    $rw = $o['rewards'] ?? [];
    $earnLabels = ['pending' => 'Pending — credited after delivery & return period', 'on hold' => 'On hold — claim open', 'available' => 'Credited', 'cancelled' => 'Not credited (order cancelled / refunded)'];
    $claims = array_map('claimCustomerView', claimsForOrder($o['orderId']));
    $deliveredAt = $o['deliveredAt'] ?? null;
    $claimDeadline = $deliveredAt ? date('c', strtotime($deliveredAt) + 24 * 3600) : null;
    $hasOpenClaim = false; foreach ($claims as $c) if (in_array($c['status'], CLAIM_OPEN, true)) $hasOpenClaim = true;
    return [
        'orderId' => $o['orderId'], 'createdAt' => $o['createdAt'] ?? '', 'paidAt' => $o['paidAt'] ?? null,
        'status' => $st, 'paymentStatus' => $pay, 'group' => $group,
        'items' => $items,
        'itemsSubtotal' => (float)($o['priceBreakdown']['itemsSubtotal'] ?? $o['productSubtotal'] ?? 0),
        'discount' => (float)($o['priceBreakdown']['totalDiscount'] ?? $o['totalSavings'] ?? 0),
        'productSubtotal' => (float)($o['productSubtotal'] ?? 0),
        'courierCharge' => (float)($o['courierCharge'] ?? 0),
        'finalAmount' => (float)($o['finalAmount'] ?? 0),
        'couponCode' => $o['couponCode'] ?? '',
        'paymentId' => $o['razorpayPaymentId'] ?? '',
        'refundStatus' => $o['refundStatus'] ?? ($pay === 'Refunded' ? 'Refunded' : ''),
        'refundReference' => $o['refundReference'] ?? '',
        'refundAmount' => isset($o['refundedAmount']) ? (float)$o['refundedAmount'] : null,
        'cancelReason' => $o['cancelReason'] ?? (in_array($pay, ['Failed', 'Cancelled'], true) ? 'Payment was not completed' : ''),
        'cancelledAt' => $o['cancelledAt'] ?? ($cancelled ? ($o['updatedAt'] ?? null) : null),
        'rewards' => [
            'redeemPoints' => (int)($rw['redeemPoints'] ?? 0), 'redeemValue' => (float)($rw['redeemValue'] ?? 0), 'redeemStatus' => $rw['redeemStatus'] ?? null,
            'earnPoints' => (int)($rw['earnPoints'] ?? 0), 'earnStatus' => $rw['earnStatus'] ?? null,
            'earnLabel' => isset($rw['earnStatus']) ? ($earnLabels[$rw['earnStatus']] ?? $rw['earnStatus']) : ($group === 'pending' ? 'Earned after payment' : ($cancelled ? 'No points' : 'Not eligible (placed before Shine Rewards started)')),
        ],
        'shippingAddress' => $o['shippingAddress'] ?? [],
        'shipment' => shipCustomerView($o, $trackingAll),
        'deliveredAt' => $deliveredAt,
        'claims' => $claims,
        'claimable' => $group === 'delivered' && !$hasOpenClaim && $claimDeadline && time() <= strtotime($claimDeadline),
        'claimDeadline' => $claimDeadline,
        'invoiceUrl' => in_array($pay, ['Paid', 'Refunded', 'Partially Refunded'], true) ? 'api/invoice.php?order=' . rawurlencode($o['orderId']) : '',
    ];
};

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try { rewardsSync(); $orders = getStorage('orders', []); } catch (\Throwable $e) {}
    $myOrders = [];
    $sum = ['totalOrders' => 0, 'activeOrders' => 0, 'deliveredOrders' => 0, 'cancelledOrders' => 0, 'netSpend' => 0.0];
    foreach (array_reverse($orders) as $o) {
        if (!$belongsToCustomer($o)) continue;
        $v = $orderView($o);
        $myOrders[] = $v;
        if ($v['group'] === 'pending') continue; // unpaid attempts are not counted as orders
        $sum['totalOrders']++;
        if ($v['group'] === 'active') $sum['activeOrders']++;
        if ($v['group'] === 'delivered') $sum['deliveredOrders']++;
        if ($v['group'] === 'cancelled') $sum['cancelledOrders']++;
        if (in_array($v['paymentStatus'], ['Paid', 'Partially Refunded'], true) && $v['group'] !== 'cancelled') $sum['netSpend'] += $v['finalAmount'] - (float)($v['refundAmount'] ?? 0);
    }
    $sum['netSpend'] = round($sum['netSpend'], 2);

    $myPayments = [];
    foreach ($myOrders as $v) {
        if ($v['paymentStatus'] === 'Pending' && !$v['paymentId']) continue;
        $myPayments[] = ['orderId' => $v['orderId'], 'paymentId' => $v['paymentId'] ?: '—', 'paymentDate' => $v['paidAt'] ?: $v['createdAt'], 'method' => 'Razorpay', 'amount' => $v['finalAmount'], 'status' => $v['paymentStatus'], 'refundStatus' => $v['refundStatus'] ?: '—', 'refundReference' => $v['refundReference'] ?: '—', 'invoiceUrl' => $v['invoiceUrl']];
    }
    $claimsAll = [];
    foreach (getStorage('claims', []) as $c) if (($c['customerId'] ?? '') === $cid) $claimsAll[] = claimCustomerView($c);
    usort($claimsAll, function ($a, $b) { return strtotime($b['createdAt']) <=> strtotime($a['createdAt']); });
    $settings = getStorage('settings', []);
    $mob = preg_replace('/\D+/', '', $custRecord['mobile'] ?? '');

    jsonResponse([
        'success' => true,
        'csrfToken' => getCsrfToken(),
        'profile' => [
            'id' => $custRecord['id'],
            'name' => $custRecord['name'] ?? '',
            'email' => $custRecord['email'] ?? '',
            'mobileMasked' => $mob !== '' ? '+91 XXXXXX' . substr($mob, -4) : '',
            'mobileLast4' => $mob !== '' ? substr($mob, -4) : '',
            'hasMobile' => $mob !== '',
            'hasPassword' => !empty($custRecord['passwordHash']),
            'googleAvailable' => trim((string)($settings['auth']['googleClientId'] ?? '')) !== '',
            'googleClientId' => trim((string)($settings['auth']['googleClientId'] ?? '')),
            'googleConnected' => !empty($custRecord['googleSub']),
            'googleEmail' => $custRecord['googleEmail'] ?? '',
            'createdAt' => $custRecord['createdAt'] ?? '',
            'notificationPrefs' => array_merge(['orderUpdates' => true, 'rewards' => true, 'offers' => false, 'whatsapp' => true, 'email' => true], $custRecord['notificationPrefs'] ?? []),
        ],
        'addresses' => $custRecord['addresses'] ?? [],
        'wishlistCount' => count($custRecord['wishlist'] ?? []),
        'summary' => $sum,
        'orders' => $myOrders,
        'payments' => $myPayments,
        'claims' => $claimsAll,
        'support' => ['hours' => $settings['website']['supportHours'] ?? 'Monday–Saturday, 10 AM–6 PM IST; Sunday closed', 'phone' => $settings['website']['supportPhone'] ?? '', 'email' => $settings['website']['supportEmail'] ?? '', 'whatsapp' => '919487281913'],
    ]);
}

/* -------- claims (multipart: photos) -------- */
if (($_POST['action'] ?? '') === 'submit_claim') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) jsonResponse(['error' => 'Invalid security token. Please refresh the page.'], 403);
    $oid = trim((string)($_POST['orderId'] ?? ''));
    $order = null;
    foreach ($orders as $o) if (($o['orderId'] ?? '') === $oid && $belongsToCustomer($o)) $order = $o;
    if (!$order) jsonResponse(['error' => 'Order not found.'], 404);
    $v = $orderView($order);
    if (!$v['claimable']) jsonResponse(['error' => $v['group'] !== 'delivered' ? 'Claims can be raised after the order is delivered.' : 'Claims must be reported within 24 hours of delivery (see Return & Refund Policy), or a claim is already open for this order. Please contact support.'], 400);
    $type = in_array($_POST['type'] ?? '', ['Damaged product', 'Wrong product', 'Missing product', 'Leakage / broken seal', 'Other'], true) ? $_POST['type'] : 'Other';
    $resolution = in_array($_POST['resolution'] ?? '', ['Refund', 'Replacement'], true) ? $_POST['resolution'] : 'Refund';
    $desc = trim((string)($_POST['description'] ?? ''));
    if (mb_strlen($desc) < 10) jsonResponse(['error' => 'Please describe the problem (at least 10 characters).'], 400);
    $validIds = array_column($v['items'], 'id');
    $items = [];
    foreach ((array)($_POST['items'] ?? []) as $iid) if (in_array($iid, $validIds, true)) $items[] = $iid;
    if (!$items) jsonResponse(['error' => 'Please select the product(s) affected.'], 400);
    $video = trim((string)($_POST['videoLink'] ?? ''));
    if ($video !== '' && !filter_var($video, FILTER_VALIDATE_URL)) $video = '';
    $photos = [];
    $files = $_FILES['photos'] ?? null;
    if ($files && is_array($files['name'])) {
        for ($i = 0; $i < min(4, count($files['name'])); $i++) {
            if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
            $one = ['name' => $files['name'][$i], 'type' => $files['type'][$i], 'tmp_name' => $files['tmp_name'][$i], 'error' => $files['error'][$i], 'size' => $files['size'][$i]];
            $r = shipSavePrivateFile($one, 'claims', 'claim_' . $oid, false, 6);
            if (!$r['ok']) jsonResponse(['error' => $r['error']], 400);
            $photos[] = ['path' => $r['path'], 'mime' => $r['mime']];
        }
    }
    if (!$photos) jsonResponse(['error' => 'Please upload at least one photo of the damage / problem.'], 400);
    $claims = getStorage('claims', []);
    $id = 'RF-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(2)));
    $claims[] = ['id' => $id, 'orderId' => $oid, 'customerId' => $cid, 'type' => $type, 'items' => $items, 'description' => $desc, 'resolution' => $resolution, 'videoLink' => $video, 'photos' => $photos, 'status' => 'Submitted', 'createdAt' => date('c'), 'updatedAt' => date('c'), 'history' => [['at' => date('c'), 'status' => 'Submitted', 'by' => 'Customer', 'note' => 'Claim submitted']]];
    saveStorage('claims', $claims);
    try { rewardsSync(); } catch (\Throwable $e) {}
    jsonResponse(['success' => true, 'claimId' => $id, 'message' => "Claim {$id} submitted. Our team will review it during support hours. Points for this order stay on hold until the claim is closed."]);
}

// POST mutations
if (!empty($_FILES['avatar'])) {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
        jsonResponse(['error' => 'Invalid CSRF token.'], 403);
    }
    $up = handleSecureImageUpload($_FILES['avatar'], 'avatars', 'cust_' . $cid);
    if (!$up['ok']) {
        jsonResponse(['error' => $up['error']], 400);
    }
    $custRecord['profilePicture'] = $up['relativePath'];
    saveStorage('customers', $customers);
    jsonResponse(['success' => true, 'profilePicture' => $up['relativePath']]);
}

$in = readJsonInput();
if (!verifyCsrfToken($in['csrf_token'] ?? null)) {
    jsonResponse(['error' => 'Invalid CSRF token.'], 403);
}

$action = trim($in['action'] ?? '');

if ($action === 'update_profile') {
    // Only the display name is edited here. Mobile / email change only through OTP verification (Login & Security).
    $name = trim(preg_replace('/\s+/', ' ', (string)($in['name'] ?? '')));
    if ($name === '' || mb_strlen($name) > 60 || !preg_match('/^[\p{L} .\'-]+$/u', $name)) {
        jsonResponse(['error' => 'Please enter your name (letters only, up to 60 characters).'], 400);
    }
    $custRecord['name'] = $name;
    $custRecord['updatedAt'] = date('c');
    saveStorage('customers', $customers);
    $_SESSION['glowora_user']['name'] = $name;
    jsonResponse(['success' => true, 'name' => $name, 'message' => 'Name updated.']);
}

if ($action === 'save_notification_prefs') {
    $p = [];
    foreach (['orderUpdates', 'rewards', 'offers', 'whatsapp', 'email'] as $k) $p[$k] = !empty($in[$k]);
    $p['orderUpdates'] = true; // order & delivery updates are service messages and stay on
    $custRecord['notificationPrefs'] = $p;
    $custRecord['updatedAt'] = date('c');
    saveStorage('customers', $customers);
    jsonResponse(['success' => true, 'prefs' => $p, 'message' => 'Notification preferences saved.']);
}

if ($action === 'save_address') {
    $addresses = $custRecord['addresses'] ?? [];
    $addrId = preg_replace('/[^A-Za-z0-9-]/', '', (string)($in['addressId'] ?? ''));
    $clean = function ($k, $max = 120) use ($in) { return mb_substr(trim((string)($in[$k] ?? '')), 0, $max); };
    $fullName = $clean('fullName', 60);
    $mobile = preg_replace('/\D+/', '', $in['mobile'] ?? '');
    $alt = preg_replace('/\D+/', '', $in['altMobile'] ?? '');
    $house = $clean('house'); $street = $clean('street'); $area = $clean('area'); $landmark = $clean('landmark');
    $city = $clean('city', 60); $district = $clean('district', 60); $state = $clean('state', 60);
    $pincode = preg_replace('/\D+/', '', $in['pincode'] ?? '');
    $label = in_array($in['label'] ?? '', ['Home', 'Work', 'Other'], true) ? $in['label'] : 'Home';
    $isDefault = !empty($in['isDefault']);
    if ($fullName === '' || !preg_match('/^[6-9]\d{9}$/', $mobile) || $house === '' || $street === '' || $city === '' || $state === '' || !preg_match('/^[1-9]\d{5}$/', $pincode)) {
        jsonResponse(['error' => 'Please fill name, 10-digit mobile, house/building, street/area, city, state and a valid 6-digit PIN code.'], 400);
    }
    if ($alt !== '' && !preg_match('/^[6-9]\d{9}$/', $alt)) jsonResponse(['error' => 'Alternate phone must be a valid 10-digit mobile number.'], 400);
    if (count($addresses) >= 10 && $addrId === '') jsonResponse(['error' => 'You can save up to 10 addresses.'], 400);
    if ($isDefault || empty($addresses)) { foreach ($addresses as &$a) $a['isDefault'] = false; unset($a); $isDefault = true; }
    $entry = ['id' => $addrId !== '' ? $addrId : ('ADDR-' . bin2hex(random_bytes(4))), 'label' => $label, 'fullName' => $fullName, 'mobile' => $mobile, 'altMobile' => $alt, 'house' => $house, 'street' => $street, 'area' => $area, 'landmark' => $landmark, 'city' => $city, 'district' => $district, 'state' => $state, 'pincode' => $pincode, 'country' => 'India', 'isDefault' => $isDefault, 'updatedAt' => date('c')];
    $found = false;
    foreach ($addresses as &$a) { if (($a['id'] ?? '') === $entry['id']) { $entry['isDefault'] = $isDefault || !empty($a['isDefault']); $a = $entry; $found = true; break; } }
    unset($a);
    if (!$found) $addresses[] = $entry;
    $custRecord['addresses'] = array_values($addresses);
    saveStorage('customers', $customers);
    jsonResponse(['success' => true, 'addresses' => $custRecord['addresses'], 'message' => 'Address saved. Past orders keep the address they were placed with.']);
}

if ($action === 'delete_address') {
    $addrId = trim($in['addressId'] ?? '');
    $addresses = array_values(array_filter($custRecord['addresses'] ?? [], fn($a) => ($a['id'] ?? '') !== $addrId));
    if (!empty($addresses) && !array_filter($addresses, fn($a) => !empty($a['isDefault']))) {
        $addresses[0]['isDefault'] = true;
    }
    $custRecord['addresses'] = $addresses;
    saveStorage('customers', $customers);
    jsonResponse(['success' => true, 'addresses' => $addresses]);
}

if ($action === 'set_default_address') {
    $addrId = trim($in['addressId'] ?? '');
    $addresses = $custRecord['addresses'] ?? [];
    foreach ($addresses as &$a) {
        $a['isDefault'] = (($a['id'] ?? '') === $addrId);
    }
    unset($a);
    $custRecord['addresses'] = $addresses;
    saveStorage('customers', $customers);
    jsonResponse(['success' => true, 'addresses' => $addresses]);
}

/** OTP rate limits: max 3 codes per 15 minutes per purpose; max 5 wrong attempts per code. */
$otpRateLimited = function (string $purpose) {
    $n = 0;
    foreach (getStorage('otps', []) as $o) if (($o['purpose'] ?? '') === $purpose && ($o['createdAt'] ?? 0) > time() - 900) $n++;
    return $n >= 3;
};

if ($action === 'send_security_otp') {
    // Re-authentication code sent to the customer's already verified mobile (WhatsApp) or email
    $purpose = 'security_' . $cid;
    if ($otpRateLimited($purpose)) jsonResponse(['error' => 'Too many codes requested. Please wait 15 minutes and try again.'], 429);
    $channel = ($in['channel'] ?? '') === 'email' ? 'email' : 'phone';
    $mob = preg_replace('/\D+/', '', $custRecord['mobile'] ?? '');
    $em = $custRecord['email'] ?? '';
    if ($channel === 'phone' && $mob === '') $channel = 'email';
    if ($channel === 'email' && !filter_var($em, FILTER_VALIDATE_EMAIL)) jsonResponse(['error' => 'No verified mobile or email on this account.'], 400);
    $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $otps = getStorage('otps', []);
    $otps[] = ['id' => bin2hex(random_bytes(8)), 'channel' => $channel, 'target' => $channel === 'email' ? $em : $mob, 'purpose' => $purpose, 'otpHash' => password_hash($otp, PASSWORD_DEFAULT), 'attempts' => 0, 'used' => false, 'createdAt' => time(), 'expiresAt' => time() + 300];
    saveStorage('otps', $otps);
    if ($channel === 'email') sendEmailViaPhpMailerOrSmtp($em, 'Shine & Happy security code: ' . $otp, "<p>Your security code is <strong>{$otp}</strong> (valid 5 minutes). If you did not request this, please ignore this email.</p>", 'customer', '', 'security_otp');
    else sendWhatsAppCloudMessage('91' . substr($mob, -10), "Your Shine & Happy security code is {$otp}. Valid for 5 minutes. Do not share it with anyone.", 'customer', '', 'security_otp');
    jsonResponse(['success' => true, 'message' => 'Security code sent to your ' . ($channel === 'email' ? 'email' : 'mobile (WhatsApp) ending ' . substr($mob, -4)) . '.']);
}

$verifyOtp = function (string $purpose, string $code) {
    $otps = getStorage('otps', []);
    for ($i = count($otps) - 1; $i >= 0; $i--) {
        if (($otps[$i]['purpose'] ?? '') !== $purpose || !empty($otps[$i]['used'])) continue;
        if (($otps[$i]['expiresAt'] ?? 0) < time()) return 'Code expired. Please request a new code.';
        if ((int)($otps[$i]['attempts'] ?? 0) >= 5) return 'Too many wrong attempts. Please request a new code.';
        if (!password_verify($code, $otps[$i]['otpHash'] ?? '')) { $otps[$i]['attempts'] = (int)($otps[$i]['attempts'] ?? 0) + 1; saveStorage('otps', $otps); return 'Incorrect code.'; }
        $otps[$i]['used'] = true; saveStorage('otps', $otps); return true;
    }
    return 'Please request a security code first.';
};

if ($action === 'change_password') {
    $currentPw = (string)($in['currentPassword'] ?? '');
    $otp = preg_replace('/\D+/', '', (string)($in['otp'] ?? ''));
    $newPw = (string)($in['newPassword'] ?? '');
    $confirmPw = (string)($in['confirmPassword'] ?? '');
    if (strlen($newPw) < 8 || !preg_match('/[A-Za-z]/', $newPw) || !preg_match('/\d/', $newPw) || $newPw !== $confirmPw) {
        jsonResponse(['error' => 'New password must be at least 8 characters with letters and numbers, and match the confirmation.'], 400);
    }
    // Re-authentication: current password, OR a security code (OTP-only accounts / forgotten password)
    if ($otp !== '') {
        $ok = $verifyOtp('security_' . $cid, $otp);
        if ($ok !== true) jsonResponse(['error' => $ok], 400);
    } elseif (empty($custRecord['passwordHash']) || !password_verify($currentPw, $custRecord['passwordHash'])) {
        $_SESSION['pw_fail'] = (int)($_SESSION['pw_fail'] ?? 0) + 1;
        if ($_SESSION['pw_fail'] > 5) jsonResponse(['error' => 'Too many attempts. Please use “Reset with security code”.'], 429);
        jsonResponse(['error' => empty($custRecord['passwordHash']) ? 'Please verify with a security code to create a password.' : 'Current password is incorrect.'], 400);
    }
    $_SESSION['pw_fail'] = 0;
    $had = !empty($custRecord['passwordHash']);
    $custRecord['passwordHash'] = password_hash($newPw, PASSWORD_DEFAULT);
    $custRecord['passwordChangedAt'] = date('c');
    $custRecord['updatedAt'] = date('c');
    saveStorage('customers', $customers);
    session_regenerate_id(true);
    jsonResponse(['success' => true, 'message' => $had ? 'Password changed successfully.' : 'Password created successfully.']);
}

if ($action === 'send_change_email_otp') {
    $newEmail = strtolower(trim($in['newEmail'] ?? ''));
    if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
        jsonResponse(['error' => 'Please enter a valid new email address.'], 400);
    }
    foreach ($customers as $c) {
        if (($c['id'] ?? '') !== $cid && strtolower($c['email'] ?? '') === $newEmail) {
            jsonResponse(['error' => 'This email address is already linked to another account.'], 409);
        }
    }
    if ($otpRateLimited('change_email_' . $cid)) jsonResponse(['error' => 'Too many codes requested. Please wait 15 minutes.'], 429);
    $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $otps = getStorage('otps', []);
    $otps[] = [
        'id' => bin2hex(random_bytes(8)),
        'channel' => 'email',
        'target' => $newEmail,
        'purpose' => 'change_email_' . $cid,
        'otpHash' => password_hash($otp, PASSWORD_DEFAULT),
        'attempts' => 0,
        'used' => false,
        'createdAt' => time(),
        'expiresAt' => time() + 300,
    ];
    saveStorage('otps', $otps);
    sendEmailViaPhpMailerOrSmtp($newEmail, 'Verify Your New Email — Code: ' . $otp, "<p>Your verification code to update your Shine &amp; Happy email is <strong>{$otp}</strong> (valid 5 minutes).</p>", 'customer', '', 'change_email_otp');
    jsonResponse(['success' => true, 'message' => "Verification code sent to {$newEmail}."]);
}

if ($action === 'verify_change_email_otp') {
    $newEmail = strtolower(trim($in['newEmail'] ?? ''));
    $otpInput = trim($in['otp'] ?? '');
    if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL) || !preg_match('/^\d{6}$/', $otpInput)) {
        jsonResponse(['error' => 'Please enter a valid email and 6-digit OTP.'], 400);
    }
    $otps = getStorage('otps', []);
    $now = time();
    $matchedIdx = -1;
    for ($i = count($otps) - 1; $i >= 0; $i--) {
        if (($otps[$i]['channel'] ?? '') === 'email' && ($otps[$i]['target'] ?? '') === $newEmail && ($otps[$i]['purpose'] ?? '') === 'change_email_' . $cid && empty($otps[$i]['used'])) {
            $matchedIdx = $i;
            break;
        }
    }
    if ($matchedIdx < 0 || ($otps[$matchedIdx]['expiresAt'] ?? 0) < $now) {
        jsonResponse(['error' => 'Verification code expired or not found. Please request a new code.'], 400);
    }
    if ((int)($otps[$matchedIdx]['attempts'] ?? 0) >= 5) {
        jsonResponse(['error' => 'Too many wrong attempts. Please request a new code.'], 429);
    }
    if (!password_verify($otpInput, $otps[$matchedIdx]['otpHash'] ?? '')) {
        $otps[$matchedIdx]['attempts'] = intval($otps[$matchedIdx]['attempts'] ?? 0) + 1;
        saveStorage('otps', $otps);
        jsonResponse(['error' => 'Incorrect verification code.'], 400);
    }
    $otps[$matchedIdx]['used'] = true;
    saveStorage('otps', $otps);

    $custRecord['email'] = $newEmail;
    $custRecord['updatedAt'] = date('c');
    saveStorage('customers', $customers);
    $_SESSION['glowora_user']['email'] = $newEmail;
    jsonResponse(['success' => true, 'email' => $newEmail, 'message' => 'Email address verified and updated successfully!']);
}

if ($action === 'send_change_phone_otp') {
    $cc = preg_replace('/\D+/', '', $in['countryCode'] ?? '+91') ?: '91';
    $digits = preg_replace('/\D+/', '', $in['newPhone'] ?? '');
    if (strlen($digits) > 10 && strpos($digits, $cc) === 0) $digits = substr($digits, strlen($cc));
    if (!preg_match('/^\d{7,14}$/', $digits) || ($cc === '91' && !preg_match('/^[6-9]\d{9}$/', $digits))) {
        jsonResponse(['error' => 'Please enter a valid mobile number.'], 400);
    }
    foreach ($customers as $c) {
        if (($c['id'] ?? '') !== $cid && preg_replace('/\D+/', '', $c['mobile'] ?? '') === $digits) {
            jsonResponse(['error' => 'This phone number is already linked to another account.'], 409);
        }
    }
    $target = '+' . $cc . $digits;
    if ($otpRateLimited('change_phone_' . $cid)) jsonResponse(['error' => 'Too many codes requested. Please wait 15 minutes.'], 429);
    $otp = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $otps = getStorage('otps', []);
    $otps[] = [
        'id' => bin2hex(random_bytes(8)),
        'channel' => 'phone',
        'target' => $target,
        'purpose' => 'change_phone_' . $cid,
        'otpHash' => password_hash($otp, PASSWORD_DEFAULT),
        'attempts' => 0,
        'used' => false,
        'createdAt' => time(),
        'expiresAt' => time() + 300,
    ];
    saveStorage('otps', $otps);
    sendWhatsAppCloudMessage($cc . $digits, "Your Shine & Happy phone update verification code is {$otp}. Valid for 5 minutes.", 'customer', '', 'change_phone_otp');
    jsonResponse(['success' => true, 'message' => "OTP sent to {$target}."]);
}

if ($action === 'verify_change_phone_otp') {
    $cc = preg_replace('/\D+/', '', $in['countryCode'] ?? '+91') ?: '91';
    $digits = preg_replace('/\D+/', '', $in['newPhone'] ?? '');
    if (strlen($digits) > 10 && strpos($digits, $cc) === 0) $digits = substr($digits, strlen($cc));
    $otpInput = trim($in['otp'] ?? '');
    $target = '+' . $cc . $digits;
    if (!preg_match('/^\d{6}$/', $otpInput)) {
        jsonResponse(['error' => 'Please enter a valid 6-digit OTP.'], 400);
    }
    $otps = getStorage('otps', []);
    $now = time();
    $matchedIdx = -1;
    for ($i = count($otps) - 1; $i >= 0; $i--) {
        if (($otps[$i]['channel'] ?? '') === 'phone' && ($otps[$i]['target'] ?? '') === $target && ($otps[$i]['purpose'] ?? '') === 'change_phone_' . $cid && empty($otps[$i]['used'])) {
            $matchedIdx = $i;
            break;
        }
    }
    if ($matchedIdx < 0 || ($otps[$matchedIdx]['expiresAt'] ?? 0) < $now) {
        jsonResponse(['error' => 'OTP expired or not found. Please request a new OTP.'], 400);
    }
    if ((int)($otps[$matchedIdx]['attempts'] ?? 0) >= 5) {
        jsonResponse(['error' => 'Too many wrong attempts. Please request a new code.'], 429);
    }
    if (!password_verify($otpInput, $otps[$matchedIdx]['otpHash'] ?? '')) {
        $otps[$matchedIdx]['attempts'] = intval($otps[$matchedIdx]['attempts'] ?? 0) + 1;
        saveStorage('otps', $otps);
        jsonResponse(['error' => 'Incorrect OTP.'], 400);
    }
    $otps[$matchedIdx]['used'] = true;
    saveStorage('otps', $otps);

    $custRecord['mobile'] = $digits;
    $custRecord['countryCode'] = '+' . $cc;
    $custRecord['updatedAt'] = date('c');
    saveStorage('customers', $customers);
    $_SESSION['glowora_user']['mobile'] = $digits;
    jsonResponse(['success' => true, 'mobile' => $digits, 'message' => 'Phone number verified and updated successfully!']);
}

if ($action === 'disconnect_google') {
    if (empty($custRecord['email']) && empty($custRecord['mobile'])) {
        jsonResponse(['error' => 'Add an email or phone number before disconnecting Google.'], 400);
    }
    unset($custRecord['googleSub'], $custRecord['googleEmail']);
    $custRecord['updatedAt'] = date('c');
    saveStorage('customers', $customers);
    $_SESSION['glowora_user']['googleConnected'] = false;
    jsonResponse(['success' => true, 'message' => 'Google account disconnected.']);
}

if ($action === 'connect_google') {
    $idToken = trim($in['credential'] ?? '');
    $settings = getStorage('settings', []);
    $clientId = trim((string)($settings['auth']['googleClientId'] ?? (getenv('GOOGLE_CLIENT_ID') ?: '')));
    if ($clientId === '') {
        jsonResponse(['error' => 'Google Sign-In is not configured yet. Please configure googleClientId in backend/storage/settings.json.'], 503);
    }
    if ($idToken === '') {
        jsonResponse(['error' => 'Google OAuth credential token is missing.'], 400);
    }
    $ch = curl_init('https://oauth2.googleapis.com/tokeninfo?id_token=' . urlencode($idToken));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
    $resp = curl_exec($ch);
    $code = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
    curl_close($ch);
    $info = is_string($resp) ? json_decode($resp, true) : null;
    if ($code !== 200 || !is_array($info) || ($info['aud'] ?? '') !== $clientId || empty($info['email_verified'])) {
        jsonResponse(['error' => 'Google token verification failed.'], 401);
    }
    $custRecord['googleSub'] = $info['sub'] ?? '';
    $custRecord['googleEmail'] = strtolower($info['email'] ?? '');
    $custRecord['updatedAt'] = date('c');
    saveStorage('customers', $customers);
    $_SESSION['glowora_user']['googleConnected'] = true;
    jsonResponse(['success' => true, 'googleEmail' => $custRecord['googleEmail'], 'message' => 'Google account connected successfully!']);
}

jsonResponse(['error' => 'Unsupported account action.'], 400);
