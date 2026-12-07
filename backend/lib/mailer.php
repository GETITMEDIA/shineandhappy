<?php
/**
 * ============================================================================
 * EMAIL DISPATCHER (PHPMailer / Native PHP TLS-SSL SMTP + Notifications Log)
 * Sends Customer Email + Owner Email on verified payment & order events.
 * ============================================================================
 */

require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/whatsapp.php';

function getEmailConfig(): array {
    $settings = getStorage('settings', []);
    $em = $settings['email'] ?? [];

    $smtpHost = trim((string)($em['smtpHost'] ?? ''));
    if ($smtpHost === '' && defined('SMTP_HOST')) {
        $smtpHost = trim((string)SMTP_HOST);
    }
    if ($smtpHost === '') {
        $smtpHost = trim((string)(getenv('SMTP_HOST') ?: ''));
    }

    $smtpPort = intval($em['smtpPort'] ?? 0);
    if ($smtpPort <= 0 && defined('SMTP_PORT')) {
        $smtpPort = intval(SMTP_PORT);
    }
    if ($smtpPort <= 0 && getenv('SMTP_PORT')) {
        $smtpPort = intval(getenv('SMTP_PORT'));
    }
    if ($smtpPort <= 0) {
        $smtpPort = 587;
    }

    $smtpUser = trim((string)($em['smtpUsername'] ?? ''));
    if ($smtpUser === '' && defined('SMTP_USERNAME')) {
        $smtpUser = trim((string)SMTP_USERNAME);
    }
    if ($smtpUser === '') {
        $smtpUser = trim((string)(getenv('SMTP_USERNAME') ?: ''));
    }
    if ($smtpHost === '' || $smtpHost === 'YOUR_SMTP_HOST_HERE') {
        if ($smtpUser !== '' && (strpos($smtpUser, '@gmail.com') !== false || strpos($smtpUser, 'gmail') !== false)) {
            $smtpHost = 'smtp.gmail.com';
        }
    }

    $smtpPass = trim((string)($em['smtpPassword'] ?? ''));
    if ($smtpPass === '' && defined('SMTP_PASSWORD')) {
        $smtpPass = trim((string)SMTP_PASSWORD);
    }
    if ($smtpPass === '') {
        $smtpPass = trim((string)(getenv('SMTP_PASSWORD') ?: ''));
    }

    $ownerEmail = trim((string)($em['ownerEmail'] ?? ''));
    if ($ownerEmail === '' && defined('OWNER_EMAIL')) {
        $ownerEmail = trim((string)OWNER_EMAIL);
    }
    if ($ownerEmail === '') {
        $ownerEmail = trim((string)(getenv('OWNER_EMAIL') ?: ''));
    }
    if ($ownerEmail === '') {
        $ownerEmail = 'shineandhappy05@gmail.com';
    }

    $fromEmail = trim((string)($em['fromEmail'] ?? ''));
    if ($fromEmail === '' && defined('SMTP_FROM_EMAIL')) {
        $fromEmail = trim((string)SMTP_FROM_EMAIL);
    }
    if ($fromEmail === '') {
        $fromEmail = trim((string)(getenv('SMTP_FROM_EMAIL') ?: ''));
    }
    if ($fromEmail === '') {
        $fromEmail = ($smtpUser !== '' && strpos($smtpUser, '@') !== false) ? $smtpUser : 'no-reply@shineandhappy.com';
    }

    $fromName = trim((string)($em['fromName'] ?? 'Shine & Happy (Greenlake Naturals)'));
    $encryption = strtolower(trim((string)($em['smtpEncryption'] ?? ($smtpPort === 465 ? 'ssl' : 'tls'))));

    return [
        'enabled' => ($em['enabled'] ?? true) !== false,
        'smtpHost' => $smtpHost,
        'smtpPort' => $smtpPort,
        'smtpUsername' => $smtpUser,
        'smtpPassword' => $smtpPass,
        'smtpEncryption' => $encryption,
        'ownerEmail' => $ownerEmail,
        'fromEmail' => $fromEmail,
        'fromName' => $fromName,
    ];
}

function smtpReadResponse($socket): array {
    $data = '';
    while ($line = fgets($socket, 515)) {
        $data .= $line;
        if (isset($line[3]) && $line[3] === ' ') {
            break;
        }
    }
    $code = intval(substr(trim($data), 0, 3));
    return [$code, trim($data)];
}

function smtpWriteCommand($socket, string $cmd, array $expectedCodes): array {
    fwrite($socket, $cmd . "\r\n");
    [$code, $resp] = smtpReadResponse($socket);
    if (!in_array($code, $expectedCodes, true)) {
        return ['ok' => false, 'code' => $code, 'error' => "SMTP error ({$code}): {$resp}"];
    }
    return ['ok' => true, 'code' => $code, 'resp' => $resp];
}

function sendViaRawSmtp(array $cfg, string $toEmail, string $subject, string $htmlBody): array {
    $host = $cfg['smtpHost'];
    $port = $cfg['smtpPort'];
    $enc = $cfg['smtpEncryption'];
    $transport = ($enc === 'ssl' || $port === 465) ? 'ssl://' . $host : 'tcp://' . $host;

    $ctx = stream_context_create([
        'ssl' => [
            'verify_peer' => false,
            'verify_peer_name' => false,
            'allow_self_signed' => true,
        ],
    ]);

    $socket = @stream_socket_client($transport . ':' . $port, $errno, $errstr, 12, STREAM_CLIENT_CONNECT, $ctx);
    if (!$socket) {
        return ['ok' => false, 'error' => "SMTP connection failed ({$errno}): {$errstr}"];
    }
    stream_set_timeout($socket, 12);

    try {
        [$code, $resp] = smtpReadResponse($socket);
        if ($code !== 220) {
            return ['ok' => false, 'error' => "SMTP greeting failed ({$code}): {$resp}"];
        }

        $ehlo = smtpWriteCommand($socket, 'EHLO ' . gethostname(), [250]);
        if (!$ehlo['ok']) {
            $ehlo = smtpWriteCommand($socket, 'HELO localhost', [250]);
            if (!$ehlo['ok']) return $ehlo;
        }

        if ($enc === 'tls' && $port !== 465) {
            $starttls = smtpWriteCommand($socket, 'STARTTLS', [220]);
            if (!$starttls['ok']) {
                return $starttls;
            }
            if (!@stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                return ['ok' => false, 'error' => 'STARTTLS negotiation failed.'];
            }
            $ehlo2 = smtpWriteCommand($socket, 'EHLO ' . gethostname(), [250]);
            if (!$ehlo2['ok']) {
                return $ehlo2;
            }
        }

        $auth = smtpWriteCommand($socket, 'AUTH LOGIN', [334]);
        if (!$auth['ok']) {
            return $auth;
        }
        $u = smtpWriteCommand($socket, base64_encode($cfg['smtpUsername']), [334]);
        if (!$u['ok']) {
            return $u;
        }
        $p = smtpWriteCommand($socket, base64_encode($cfg['smtpPassword']), [235]);
        if (!$p['ok']) {
            return $p;
        }

        $fromAddr = $cfg['fromEmail'];
        $mf = smtpWriteCommand($socket, "MAIL FROM:<{$fromAddr}>", [250]);
        if (!$mf['ok']) {
            return $mf;
        }
        $rt = smtpWriteCommand($socket, "RCPT TO:<{$toEmail}>", [250, 251]);
        if (!$rt['ok']) {
            return $rt;
        }
        $dt = smtpWriteCommand($socket, 'DATA', [354]);
        if (!$dt['ok']) {
            return $dt;
        }

        $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
        $headers = [
            'Date: ' . date('r'),
            'From: ' . $cfg['fromName'] . ' <' . $fromAddr . '>',
            'Reply-To: ' . $cfg['ownerEmail'],
            'To: <' . $toEmail . '>',
            'Subject: ' . $encodedSubject,
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'Content-Transfer-Encoding: base64',
        ];
        $payload = implode("\r\n", $headers) . "\r\n\r\n" . chunk_split(base64_encode($htmlBody)) . "\r\n.";
        $send = smtpWriteCommand($socket, $payload, [250]);
        @fwrite($socket, "QUIT\r\n");
        return $send;
    } finally {
        @fclose($socket);
    }
}

function sendEmailViaPhpMailerOrSmtp(string $toEmail, string $subject, string $htmlBody, string $recipientRole = 'customer', string $orderId = '', string $event = 'order_update'): array {
    $toEmail = trim($toEmail);
    if (!filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        return ['sent' => false, 'status' => 'invalid_email', 'error' => 'Invalid recipient email address.'];
    }

    $cfg = getEmailConfig();
    $isConfigured = $cfg['enabled'] &&
        $cfg['smtpHost'] !== '' &&
        strpos($cfg['smtpHost'], 'YOUR_') === false &&
        $cfg['smtpUsername'] !== '' &&
        strpos($cfg['smtpUsername'], 'YOUR_') === false &&
        $cfg['smtpPassword'] !== '' &&
        strpos($cfg['smtpPassword'], 'YOUR_') === false;

    // Redact OTP from log entries for security compliance
    $logSubject = preg_replace('/\b\d{6}\b/', '[VERIFICATION_CODE_HIDDEN]', $subject);

    if (!$isConfigured) {
        // Fallback: Check if native PHP mail() is configured and available
        if (function_exists('mail') && (ini_get('sendmail_path') || ini_get('SMTP'))) {
            $fromAddr = $cfg['fromEmail'];
            $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
            $headers = implode("\r\n", [
                'MIME-Version: 1.0',
                'Content-Type: text/html; charset=UTF-8',
                'From: ' . $cfg['fromName'] . ' <' . $fromAddr . '>',
                'Reply-To: ' . $cfg['ownerEmail'],
            ]);
            $sent = @mail($toEmail, $encodedSubject, $htmlBody, $headers);
            if ($sent) {
                logNotificationRecord([
                    'channel' => 'email',
                    'recipientRole' => $recipientRole,
                    'to' => $toEmail,
                    'orderId' => $orderId,
                    'event' => $event,
                    'subject' => $logSubject,
                    'status' => 'sent_mail_fallback',
                ]);
                return ['sent' => true, 'to' => $toEmail, 'driver' => 'php_mail'];
            }
        }

        logNotificationRecord([
            'channel' => 'email',
            'recipientRole' => $recipientRole,
            'to' => $toEmail,
            'orderId' => $orderId,
            'event' => $event,
            'subject' => $logSubject,
            'status' => 'logged_unconfigured',
            'error' => 'SMTP is not configured in backend/storage/settings.json.',
        ]);
        return [
            'sent' => false,
            'to' => $toEmail,
            'status' => 'unconfigured',
            'error' => 'SMTP email delivery is not configured yet. Please configure your SMTP host, port, username, and password in backend/storage/settings.json.'
        ];
    }

    // Use PHPMailer if installed
    $phpMailerPaths = [
        APP_ROOT . '/vendor/autoload.php',
        __DIR__ . '/phpmailer/src/PHPMailer.php',
    ];
    $hasPhpMailer = false;
    foreach ($phpMailerPaths as $p) {
        if (file_exists($p)) {
            require_once $p;
            $hasPhpMailer = class_exists('PHPMailer\\PHPMailer\\PHPMailer');
            break;
        }
    }

    if ($hasPhpMailer) {
        try {
            $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = $cfg['smtpHost'];
            $mail->SMTPAuth = true;
            $mail->Username = $cfg['smtpUsername'];
            $mail->Password = $cfg['smtpPassword'];
            $mail->SMTPSecure = ($cfg['smtpPort'] === 465 || $cfg['smtpEncryption'] === 'ssl') ? 'ssl' : 'tls';
            $mail->Port = $cfg['smtpPort'];
            $mail->CharSet = 'UTF-8';
            $mail->setFrom($cfg['fromEmail'], $cfg['fromName']);
            $mail->addReplyTo($cfg['ownerEmail']);
            $mail->addAddress($toEmail);
            $mail->isHTML(true);
            $mail->Subject = $subject;
            $mail->Body = $htmlBody;
            $mail->AltBody = strip_tags(str_replace(['<br>', '<br/>', '</p>', '</tr>'], "\n", $htmlBody));
            $mail->send();

            logNotificationRecord([
                'channel' => 'email',
                'recipientRole' => $recipientRole,
                'to' => $toEmail,
                'orderId' => $orderId,
                'event' => $event,
                'subject' => $logSubject,
                'status' => 'sent_phpmailer',
            ]);
            return ['sent' => true, 'to' => $toEmail, 'driver' => 'phpmailer'];
        } catch (\Throwable $ex) {
            logNotificationRecord([
                'channel' => 'email',
                'recipientRole' => $recipientRole,
                'to' => $toEmail,
                'orderId' => $orderId,
                'event' => $event,
                'subject' => $logSubject,
                'status' => 'failed',
                'error' => $ex->getMessage(),
            ]);
            return ['sent' => false, 'to' => $toEmail, 'error' => $ex->getMessage()];
        }
    }

    // Built-in authenticated TLS/SSL SMTP client (works reliably without third-party vendor)
    $smtpRes = sendViaRawSmtp($cfg, $toEmail, $subject, $htmlBody);
    $ok = !empty($smtpRes['ok']);
    logNotificationRecord([
        'channel' => 'email',
        'recipientRole' => $recipientRole,
        'to' => $toEmail,
        'orderId' => $orderId,
        'event' => $event,
        'subject' => $logSubject,
        'status' => $ok ? 'sent_smtp' : 'failed',
        'error' => $smtpRes['error'] ?? '',
    ]);
    return [
        'sent' => $ok,
        'to' => $toEmail,
        'driver' => 'native_smtp',
        'error' => $ok ? '' : ($smtpRes['error'] ?? 'SMTP dispatch failed.'),
    ];
}

function dispatchOrderEmails(array $order): array {
    $cfg = getEmailConfig();
    $ownerEmail = $cfg['ownerEmail'];

    $orderId = $order['orderId'] ?? '';
    $custName = $order['customer']['name'] ?? 'Customer';
    $custEmail = $order['customer']['email'] ?? '';
    $custPhone = $order['customer']['mobile'] ?? '';
    $subtotal = $order['productSubtotal'] ?? 0;
    // Order-level offers (combo / order-total / coupon) are not part of the item line totals
    $pb = is_array($order['priceBreakdown'] ?? null) ? $order['priceBreakdown'] : [];
    $orderLevelDiscount = round(floatval($pb['comboDiscount'] ?? 0) + floatval($pb['cartDiscount'] ?? 0), 2);
    $couponUsed = (string)($pb['couponCode'] ?? ($order['couponCode'] ?? ''));
    $discountRowHtml = $orderLevelDiscount > 0
        ? '<p style="margin:4px 0;color:#166534;"><strong>Offer / Coupon Discount' . ($couponUsed !== '' ? ' (' . htmlspecialchars($couponUsed) . ')' : '') . ':</strong> -₹' . number_format($orderLevelDiscount, 2) . '</p>'
        : '';
    $courierCharge = $order['courierCharge'] ?? 0;
    $total = $order['finalAmount'] ?? 0;
    $paymentStatus = $order['paymentStatus'] ?? 'Paid';
    $paymentRef = $order['razorpayPaymentId'] ?? '';
    $orderDate = $order['paidAt'] ?? ($order['createdAt'] ?? date('c'));
    $courier = $order['actualCourierName'] ?? ($order['selectedCourierName'] ?? ($order['courier']['name'] ?? 'Courier'));
    $addr = $order['shippingAddress'] ?? [];
    $fullAddr = trim(implode(', ', array_filter([
        $addr['house'] ?? '',
        $addr['street'] ?? '',
        $addr['city'] ?? '',
        $addr['state'] ?? '',
        $addr['pincode'] ?? '',
        $addr['country'] ?? 'India',
    ])));

    $itemsRows = '';
    foreach (($order['items'] ?? []) as $it) {
        $qty = intval($it['qty'] ?? 1);
        $unit = $it['price'] ?? 0;
        $lineTotal = $it['lineTotal'] ?? ($unit * $qty);
        $itemsRows .= '<tr>'
            . '<td style="padding:8px;border:1px solid #e5e7eb;">' . htmlspecialchars($it['name'] ?? 'Product') . '</td>'
            . '<td style="padding:8px;border:1px solid #e5e7eb;text-align:center;">' . $qty . '</td>'
            . '<td style="padding:8px;border:1px solid #e5e7eb;text-align:right;">₹' . $unit . '</td>'
            . '<td style="padding:8px;border:1px solid #e5e7eb;text-align:right;">₹' . $lineTotal . '</td>'
            . '</tr>';
    }

    $itemsTable = '<table style="width:100%;border-collapse:collapse;margin:12px 0;font-size:14px;">'
        . '<thead><tr style="background:#f3f4f6;">'
        . '<th style="padding:8px;border:1px solid #e5e7eb;text-align:left;">Product</th>'
        . '<th style="padding:8px;border:1px solid #e5e7eb;text-align:center;">Qty</th>'
        . '<th style="padding:8px;border:1px solid #e5e7eb;text-align:right;">Unit Price</th>'
        . '<th style="padding:8px;border:1px solid #e5e7eb;text-align:right;">Total</th>'
        . '</tr></thead><tbody>' . $itemsRows . '</tbody></table>';

    $custHtml = '<div style="font-family:Arial,sans-serif;max-width:620px;color:#1f2937;line-height:1.5;">'
        . '<h2 style="color:#174432;border-bottom:2px solid #174432;padding-bottom:8px;">Order Confirmed — ' . htmlspecialchars($orderId) . '</h2>'
        . '<p>Dear <strong>' . htmlspecialchars($custName) . '</strong>,</p>'
        . '<p>Thank you for shopping with <strong>Shine &amp; Happy (Greenlake Naturals)</strong>! Your payment has been verified and your order has been successfully placed.</p>'
        . '<div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:14px;margin:14px 0;">'
        . '<p style="margin:4px 0;"><strong>Order ID:</strong> ' . htmlspecialchars($orderId) . '</p>'
        . '<p style="margin:4px 0;"><strong>Order Date:</strong> ' . htmlspecialchars($orderDate) . '</p>'
        . '<p style="margin:4px 0;"><strong>Payment Status:</strong> <span style="color:#059669;font-weight:700;">' . htmlspecialchars($paymentStatus) . '</span></p>'
        . '<p style="margin:4px 0;"><strong>Razorpay Payment ID:</strong> ' . htmlspecialchars($paymentRef ?: 'N/A') . '</p>'
        . '</div>'
        . '<h3 style="color:#174432;margin-top:20px;">Ordered Items</h3>'
        . $itemsTable
        . '<div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:14px;margin:14px 0;">'
        . $discountRowHtml
        . '<p style="margin:4px 0;"><strong>Product Subtotal:</strong> ₹' . $subtotal . '</p>'
        . '<p style="margin:4px 0;"><strong>Selected Courier Service:</strong> ' . htmlspecialchars($courier) . '</p>'
        . '<p style="margin:4px 0;"><strong>Courier Charges:</strong> ₹' . $courierCharge . '</p>'
        . '<p style="margin:4px 0;font-size:16px;color:#174432;"><strong>Final Amount Paid:</strong> <strong>₹' . $total . '</strong></p>'
        . '</div>'
        . '<h3 style="color:#174432;margin-top:20px;">Customer &amp; Delivery Details</h3>'
        . '<div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:14px;margin:14px 0;">'
        . '<p style="margin:4px 0;"><strong>Customer Name:</strong> ' . htmlspecialchars($custName) . '</p>'
        . '<p style="margin:4px 0;"><strong>Customer Email:</strong> ' . htmlspecialchars($custEmail) . '</p>'
        . '<p style="margin:4px 0;"><strong>Customer Phone:</strong> ' . htmlspecialchars($custPhone) . '</p>'
        . '<p style="margin:4px 0;"><strong>Complete Delivery Address:</strong> ' . htmlspecialchars($fullAddr) . '</p>'
        . '</div>'
        . '<p style="margin-top:20px;">If you have any questions or need to track your parcel, please contact our official WhatsApp support at <strong>+91 94872 81913</strong>.</p>'
        . '<hr style="border:none;border-top:1px solid #e5e7eb;margin:20px 0;">'
        . '<p style="font-size:12px;color:#6b7280;margin:0;">Shine &amp; Happy (Greenlake Naturals) • Pure Traditional Botanical Care</p>'
        . '</div>';

    $ownerHtml = '<div style="font-family:Arial,sans-serif;max-width:620px;color:#1f2937;line-height:1.5;">'
        . '<h2 style="color:#e86a33;border-bottom:2px solid #e86a33;padding-bottom:8px;">New Paid Order Received: ' . htmlspecialchars($orderId) . '</h2>'
        . '<div style="background:#fff7ed;border:1px solid #ffedd5;border-radius:8px;padding:14px;margin:14px 0;">'
        . '<p style="margin:4px 0;"><strong>Order ID:</strong> ' . htmlspecialchars($orderId) . '</p>'
        . '<p style="margin:4px 0;"><strong>Order Date:</strong> ' . htmlspecialchars($orderDate) . '</p>'
        . '<p style="margin:4px 0;"><strong>Payment Status:</strong> <span style="color:#059669;font-weight:700;">' . htmlspecialchars($paymentStatus) . '</span></p>'
        . '<p style="margin:4px 0;"><strong>Razorpay Payment ID:</strong> ' . htmlspecialchars($paymentRef ?: 'N/A') . '</p>'
        . '</div>'
        . '<h3 style="color:#174432;margin-top:20px;">Customer Information</h3>'
        . '<div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:14px;margin:14px 0;">'
        . '<p style="margin:4px 0;"><strong>Customer Name:</strong> ' . htmlspecialchars($custName) . '</p>'
        . '<p style="margin:4px 0;"><strong>Customer Email:</strong> ' . htmlspecialchars($custEmail) . '</p>'
        . '<p style="margin:4px 0;"><strong>Customer Phone / WhatsApp:</strong> ' . htmlspecialchars($custPhone) . '</p>'
        . '<p style="margin:4px 0;"><strong>Complete Delivery Address:</strong> ' . htmlspecialchars($fullAddr) . '</p>'
        . '</div>'
        . '<h3 style="color:#174432;margin-top:20px;">Order Summary &amp; Products</h3>'
        . $itemsTable
        . '<div style="background:#f9fafb;border:1px solid #e5e7eb;border-radius:8px;padding:14px;margin:14px 0;">'
        . $discountRowHtml
        . '<p style="margin:4px 0;"><strong>Product Subtotal:</strong> ₹' . $subtotal . '</p>'
        . '<p style="margin:4px 0;"><strong>Courier Service:</strong> ' . htmlspecialchars($courier) . '</p>'
        . '<p style="margin:4px 0;"><strong>Courier Charges:</strong> ₹' . $courierCharge . '</p>'
        . '<p style="margin:4px 0;font-size:16px;color:#e86a33;"><strong>Total Paid Amount:</strong> <strong>₹' . $total . '</strong></p>'
        . '</div>'
        . '</div>';

    $r1 = sendEmailViaPhpMailerOrSmtp($custEmail, "Order Confirmed — {$orderId} | Shine & Happy", $custHtml, 'customer', $orderId, 'order_paid');
    $r2 = sendEmailViaPhpMailerOrSmtp($ownerEmail, "New Paid Order — {$orderId} (₹{$total})", $ownerHtml, 'owner', $orderId, 'order_paid_owner_alert');

    return ['customer' => $r1, 'owner' => $r2];
}
