<?php
/**
 * ============================================================================
 * WHATSAPP BUSINESS CLOUD API & SMS DISPATCHER
 * Reads live configuration from /backend/storage/settings.json with config.php fallback
 * ============================================================================
 */

require_once __DIR__ . '/storage.php';

function normalizeIndianWhatsAppNumber(string $raw): string {
    $digits = preg_replace('/\D+/', '', $raw);
    if ($digits === '') {
        return '';
    }
    if (strlen($digits) === 11 && strpos($digits, '0') === 0) {
        $digits = substr($digits, 1);
    }
    if (strlen($digits) === 10) {
        return '91' . $digits;
    }
    return $digits;
}

function logNotificationRecord(array $entry): void {
    try {
        $logs = getStorage('notifications', []);
        $entry['id'] = 'NTF-' . date('YmdHis') . '-' . substr(bin2hex(random_bytes(3)), 0, 6);
        $entry['createdAt'] = date('c');
        $logs[] = $entry;
        if (count($logs) > 500) {
            $logs = array_slice($logs, -500);
        }
        saveStorage('notifications', $logs);
    } catch (\Throwable $e) {
        // Never allow logging failure to interrupt order processing
    }
}

function getWhatsAppConfig(): array {
    $settings = getStorage('settings', []);
    $wa = $settings['whatsapp'] ?? [];

    $phoneNumberId = trim((string)($wa['phoneNumberId'] ?? ''));
    if ($phoneNumberId === '' && defined('WHATSAPP_PHONE_NUMBER_ID')) {
        $phoneNumberId = trim((string)WHATSAPP_PHONE_NUMBER_ID);
    }
    if ($phoneNumberId === '') {
        $phoneNumberId = trim((string)(getenv('WHATSAPP_PHONE_NUMBER_ID') ?: ''));
    }

    $accessToken = trim((string)($wa['accessToken'] ?? ''));
    if ($accessToken === '' && defined('WHATSAPP_ACCESS_TOKEN')) {
        $accessToken = trim((string)WHATSAPP_ACCESS_TOKEN);
    }
    if ($accessToken === '') {
        $accessToken = trim((string)(getenv('WHATSAPP_ACCESS_TOKEN') ?: ''));
    }

    $owner1 = trim((string)($wa['ownerNumber'] ?? ''));
    if ($owner1 === '' && defined('OWNER_WHATSAPP_NUMBER')) {
        $owner1 = trim((string)OWNER_WHATSAPP_NUMBER);
    }
    if ($owner1 === '') {
        $owner1 = trim((string)(getenv('OWNER_WHATSAPP_NUMBER') ?: ''));
    }

    $owner2 = trim((string)($wa['ownerNumber2'] ?? ''));
    if ($owner2 === '' && defined('OWNER_WHATSAPP_NUMBER_2')) {
        $owner2 = trim((string)OWNER_WHATSAPP_NUMBER_2);
    }
    if ($owner2 === '') {
        $owner2 = trim((string)(getenv('OWNER_WHATSAPP_NUMBER_2') ?: ''));
    }

    $agent = trim((string)($wa['agentNumber'] ?? ''));
    // Option 3 (Dispatch) WhatsApp number — separate from the courier agent number
    $dispatch = trim((string)($wa['dispatchNumber'] ?? ''));
    if ($dispatch === '') $dispatch = '918838339381';

    return [
        'enabled' => ($wa['enabled'] ?? true) !== false,
        'apiVersion' => trim((string)($wa['apiVersion'] ?? (defined('WHATSAPP_API_VERSION') ? WHATSAPP_API_VERSION : 'v19.0'))) ?: 'v19.0',
        'phoneNumberId' => $phoneNumberId,
        'accessToken' => $accessToken,
        'ownerNumber1' => $owner1,
        'ownerNumber2' => $owner2,
        'agentNumber' => $agent,
        'dispatchNumber' => $dispatch,
        'useTemplates' => !empty($wa['useTemplates']),
        'templateLanguage' => trim((string)($wa['templateLanguage'] ?? 'en_US')) ?: 'en_US',
        'customerTemplate' => trim((string)($wa['customerTemplate'] ?? (defined('WHATSAPP_CUSTOMER_TEMPLATE') ? WHATSAPP_CUSTOMER_TEMPLATE : 'order_confirmation_template'))),
        'ownerTemplate' => trim((string)($wa['ownerTemplate'] ?? (defined('WHATSAPP_OWNER_TEMPLATE') ? WHATSAPP_OWNER_TEMPLATE : 'new_order_owner_alert'))),
        'agentTemplate' => trim((string)($wa['agentTemplate'] ?? 'new_order_agent_alert')),
    ];
}

function sendWhatsAppCloudMessage(
    string $toNumber,
    string $messageText,
    string $recipientRole = 'customer',
    string $orderId = '',
    string $event = 'order_update',
    string $templateName = '',
    array $templateParams = []
): array {
    $cfg = getWhatsAppConfig();
    $normalizedTo = normalizeIndianWhatsAppNumber($toNumber);
    if ($normalizedTo === '') {
        return ['sent' => false, 'status' => 'skipped_no_number', 'error' => 'Invalid or missing phone number.'];
    }

    $isConfigured = $cfg['enabled'] &&
        $cfg['phoneNumberId'] !== '' &&
        strpos($cfg['phoneNumberId'], 'YOUR_') === false &&
        $cfg['accessToken'] !== '' &&
        strpos($cfg['accessToken'], 'YOUR_') === false &&
        function_exists('curl_init');

    // Redact OTP codes from log storage for security compliance
    $logMsg = preg_replace('/\b\d{6}\b/', '[OTP_HIDDEN]', $messageText);

    if (!$isConfigured) {
        logNotificationRecord([
            'channel' => 'whatsapp',
            'recipientRole' => $recipientRole,
            'to' => $normalizedTo,
            'orderId' => $orderId,
            'event' => $event,
            'message' => $logMsg,
            'status' => 'logged_unconfigured',
            'error' => 'WhatsApp Cloud API is not configured in backend/storage/settings.json.',
        ]);
        return [
            'sent' => false,
            'to' => $normalizedTo,
            'status' => 'unconfigured',
            'error' => 'WhatsApp Business API is not configured yet. Please configure phoneNumberId and accessToken in backend/storage/settings.json.'
        ];
    }

    $endpoint = "https://graph.facebook.com/{$cfg['apiVersion']}/{$cfg['phoneNumberId']}/messages";
    if ($cfg['useTemplates'] && $templateName !== '') {
        $components = [];
        if (!empty($templateParams)) {
            $params = [];
            foreach ($templateParams as $val) {
                $params[] = ['type' => 'text', 'text' => (string)$val];
            }
            $components[] = ['type' => 'body', 'parameters' => $params];
        }
        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $normalizedTo,
            'type' => 'template',
            'template' => [
                'name' => $templateName,
                'language' => ['code' => $cfg['templateLanguage']],
                'components' => $components,
            ],
        ];
    } else {
        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $normalizedTo,
            'type' => 'text',
            'text' => [
                'preview_url' => false,
                'body' => $messageText,
            ],
        ];
    }

    try {
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $cfg['accessToken'],
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT => 15,
        ]);
        $resp = curl_exec($ch);
        $httpCode = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        $err = curl_error($ch);
        curl_close($ch);

        $decoded = is_string($resp) ? json_decode($resp, true) : null;
        $ok = ($httpCode >= 200 && $httpCode < 300) && !empty($decoded['messages'][0]['id']);
        $apiErr = $decoded['error']['message'] ?? '';
        $errCode = $decoded['error']['code'] ?? '';

        logNotificationRecord([
            'channel' => 'whatsapp',
            'recipientRole' => $recipientRole,
            'to' => $normalizedTo,
            'orderId' => $orderId,
            'event' => $event,
            'mode' => ($cfg['useTemplates'] && $templateName !== '') ? 'template:' . $templateName : 'text',
            'message' => $logMsg,
            'httpCode' => $httpCode,
            'messageId' => $decoded['messages'][0]['id'] ?? null,
            'status' => $ok ? 'sent' : 'failed',
            'error' => $err ?: ($apiErr ? "Meta Error ({$errCode}): {$apiErr}" : ($ok ? '' : "HTTP {$httpCode}: " . substr((string)$resp, 0, 240))),
        ]);

        return [
            'sent' => $ok,
            'httpCode' => $httpCode,
            'to' => $normalizedTo,
            'messageId' => $decoded['messages'][0]['id'] ?? null,
            'error' => $ok ? '' : ($err ?: ($apiErr ? "Meta Error ({$errCode}): {$apiErr}" : "HTTP {$httpCode} dispatch failed.")),
        ];
    } catch (\Throwable $ex) {
        logNotificationRecord([
            'channel' => 'whatsapp',
            'recipientRole' => $recipientRole,
            'to' => $normalizedTo,
            'orderId' => $orderId,
            'event' => $event,
            'status' => 'failed',
            'error' => $ex->getMessage(),
        ]);
        return ['sent' => false, 'to' => $normalizedTo, 'error' => $ex->getMessage()];
    }
}

/**
 * Real SMS Provider Dispatcher (Fast2SMS / Twilio)
 */
function sendSmsViaProvider(string $e164Phone, string $localDigits, string $message, string $otp = ''): array {
    $settings = getStorage('settings', []);
    $auth = $settings['auth'] ?? [];
    $provider = strtolower(trim((string)($auth['smsProvider'] ?? '')));
    $apiKey = trim((string)($auth['smsApiKey'] ?? ''));
    $senderId = trim((string)($auth['smsSenderId'] ?? 'SHINEH'));

    if ($provider === '' || $apiKey === '') {
        return [
            'sent' => false,
            'status' => 'unconfigured',
            'error' => 'SMS provider is not configured in backend/storage/settings.json.'
        ];
    }

    $logMsg = preg_replace('/\b\d{6}\b/', '[OTP_HIDDEN]', $message);

    // Fast2SMS integration (India OTP & Transactional SMS)
    if ($provider === 'fast2sms') {
        $url = 'https://www.fast2sms.com/dev/bulkV2';
        $postData = [
            'route' => 'otp',
            'variables_values' => $otp ?: substr(preg_replace('/\D+/', '', $message), 0, 6),
            'numbers' => $localDigits,
        ];
        $headers = [
            'authorization: ' . $apiKey,
            'Content-Type: application/json'
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => json_encode($postData),
            CURLOPT_TIMEOUT => 12,
        ]);
        $resp = curl_exec($ch);
        $httpCode = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        $err = curl_error($ch);
        curl_close($ch);

        $decoded = is_string($resp) ? json_decode($resp, true) : null;
        $ok = ($httpCode === 200 && !empty($decoded['return']));

        logNotificationRecord([
            'channel' => 'sms_fast2sms',
            'recipientRole' => 'customer',
            'to' => $e164Phone,
            'event' => 'login_otp',
            'message' => $logMsg,
            'httpCode' => $httpCode,
            'status' => $ok ? 'sent' : 'failed',
            'error' => $ok ? '' : ($err ?: ($decoded['message'][0] ?? 'Fast2SMS dispatch failed.')),
        ]);

        return [
            'sent' => $ok,
            'channel' => 'fast2sms',
            'to' => $e164Phone,
            'error' => $ok ? '' : ($err ?: ($decoded['message'][0] ?? 'Fast2SMS dispatch failed.')),
        ];
    }

    // Twilio integration
    if ($provider === 'twilio') {
        $accountSid = $auth['twilioSid'] ?? '';
        $authToken = $apiKey;
        $fromNumber = $auth['twilioFrom'] ?? '';
        if (!$accountSid || !$fromNumber) {
            return ['sent' => false, 'error' => 'Twilio Account SID or From Number is missing.'];
        }

        $url = "https://api.twilio.com/2010-04-01/Accounts/{$accountSid}/Messages.json";
        $data = [
            'From' => $fromNumber,
            'To' => $e164Phone,
            'Body' => $message,
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_USERPWD => "{$accountSid}:{$authToken}",
            CURLOPT_POSTFIELDS => http_build_query($data),
            CURLOPT_TIMEOUT => 12,
        ]);
        $resp = curl_exec($ch);
        $httpCode = intval(curl_getinfo($ch, CURLINFO_HTTP_CODE));
        $err = curl_error($ch);
        curl_close($ch);

        $decoded = is_string($resp) ? json_decode($resp, true) : null;
        $ok = ($httpCode >= 200 && $httpCode < 300) && !empty($decoded['sid']);

        logNotificationRecord([
            'channel' => 'sms_twilio',
            'recipientRole' => 'customer',
            'to' => $e164Phone,
            'event' => 'login_otp',
            'message' => $logMsg,
            'httpCode' => $httpCode,
            'status' => $ok ? 'sent' : 'failed',
            'error' => $ok ? '' : ($err ?: ($decoded['message'] ?? 'Twilio dispatch failed.')),
        ]);

        return [
            'sent' => $ok,
            'channel' => 'twilio',
            'to' => $e164Phone,
            'messageId' => $decoded['sid'] ?? null,
            'error' => $ok ? '' : ($err ?: ($decoded['message'] ?? 'Twilio dispatch failed.')),
        ];
    }

    return ['sent' => false, 'error' => "Unsupported SMS provider: {$provider}"];
}

/**
 * ============================================================================
 * MESSAGE TEMPLATE BUILDERS FOR OPTION 1 & OPTION 2
 * Dynamic text matching exact user specifications for Customer & Owner alerts
 * ============================================================================
 */
function buildCustomerOrderConfirmationText(array $order): string {
    $orderId = $order['orderId'] ?? '';
    $custName = $order['customer']['name'] ?? 'Customer';
    $subtotal = intval($order['productSubtotal'] ?? 0);
    $courierCharge = intval($order['courierCharge'] ?? 0);
    $finalAmount = intval($order['finalAmount'] ?? ($subtotal + $courierCharge));
    $courierName = $order['actualCourierName'] ?? ($order['selectedCourierName'] ?? ($order['courier']['name'] ?? 'Standard Courier'));
    $paymentStatus = (!empty($order['paymentStatus']) && strtolower($order['paymentStatus']) === 'paid') ? 'Successful' : ($order['paymentStatus'] ?? 'Successful');
    $orderDate = !empty($order['paidAt']) ? date('d M Y, h:i A', strtotime($order['paidAt'])) : (!empty($order['createdAt']) ? date('d M Y, h:i A', strtotime($order['createdAt'])) : date('d M Y, h:i A'));

    $items = $order['items'] ?? [];
    $totalQty = 0;
    $itemNames = [];
    $itemsDetailed = [];
    foreach ($items as $it) {
        $qty = intval($it['qty'] ?? 1);
        $totalQty += $qty;
        $name = trim($it['name'] ?? 'Product');
        $price = intval($it['price'] ?? 0);
        $itemNames[] = $name . ($qty > 1 ? " (x{$qty})" : "");
        $itemsDetailed[] = "• {$name} — Qty: {$qty} (₹{$price} each)";
    }
    $productsSummary = implode(', ', $itemNames) ?: 'Shine & Happy Herbal Care';
    if ($totalQty === 0) $totalQty = 1;

    $addr = $order['shippingAddress'] ?? [];
    $addrText = trim($order['deliveryInfo']['deliveryAddress'] ?? '');
    if ($addrText === '' && is_array($addr)) {
        $addrText = trim(implode(', ', array_filter([
            $addr['house'] ?? '',
            $addr['street'] ?? '',
            $addr['city'] ?? '',
            $addr['state'] ?? '',
            $addr['pincode'] ?? '',
        ])));
    }

    $msg = "Hello {$custName},\n\n"
         . "Thank you for shopping with Shine & Happy!\n\n"
         . "Your order has been successfully placed.\n\n"
         . "Order ID: #{$orderId}\n"
         . "Product: {$productsSummary}\n"
         . "Quantity: {$totalQty}\n"
         . "Total Amount: ₹{$finalAmount}\n"
         . "Payment Status: {$paymentStatus}\n\n"
         . "--- Order Details ---\n"
         . "Product Subtotal: ₹{$subtotal}\n"
         . "Courier Charges ({$courierName}): ₹{$courierCharge}\n"
         . "Final Paid Amount: ₹{$finalAmount}\n"
         . "Order Date & Time: {$orderDate}\n";

    if (!empty($itemsDetailed)) {
        $msg .= "\nItem Breakdown:\n" . implode("\n", $itemsDetailed) . "\n";
    }

    if ($addrText !== '') {
        $msg .= "\nDelivery Address:\n{$addrText}\n";
    }

    $msg .= "\nThank you for choosing Shine & Happy. We will keep you updated on your order.\n\n"
         . "Thank you!";
    return $msg;
}

function buildOwnerOrderAlertText(array $order): string {
    $orderId = $order['orderId'] ?? '';
    $custName = $order['customer']['name'] ?? 'Customer';
    $custPhone = $order['customer']['mobile'] ?? '';
    $subtotal = intval($order['productSubtotal'] ?? 0);
    $courierCharge = intval($order['courierCharge'] ?? 0);
    $finalAmount = intval($order['finalAmount'] ?? ($subtotal + $courierCharge));
    $courierName = $order['actualCourierName'] ?? ($order['selectedCourierName'] ?? ($order['courier']['name'] ?? 'Standard Courier'));
    $paymentStatus = (!empty($order['paymentStatus']) && strtolower($order['paymentStatus']) === 'paid') ? 'Successful' : ($order['paymentStatus'] ?? 'Successful');
    $orderDate = !empty($order['paidAt']) ? date('d M Y, h:i A', strtotime($order['paidAt'])) : (!empty($order['createdAt']) ? date('d M Y, h:i A', strtotime($order['createdAt'])) : date('d M Y, h:i A'));

    $items = $order['items'] ?? [];
    $totalQty = 0;
    $itemNames = [];
    $itemsDetailed = [];
    foreach ($items as $it) {
        $qty = intval($it['qty'] ?? 1);
        $totalQty += $qty;
        $name = trim($it['name'] ?? 'Product');
        $price = intval($it['price'] ?? 0);
        $itemNames[] = $name . ($qty > 1 ? " (x{$qty})" : "");
        $itemsDetailed[] = "• {$name} — Qty: {$qty} (₹{$price})";
    }
    $productsSummary = implode(', ', $itemNames) ?: 'Shine & Happy Herbal Care';
    if ($totalQty === 0) $totalQty = 1;

    $addr = $order['shippingAddress'] ?? [];
    $addrText = trim($order['deliveryInfo']['deliveryAddress'] ?? '');
    if ($addrText === '' && is_array($addr)) {
        $addrText = trim(implode(', ', array_filter([
            $addr['house'] ?? '',
            $addr['street'] ?? '',
            $addr['city'] ?? '',
            $addr['state'] ?? '',
            $addr['pincode'] ?? '',
        ])));
    }

    $msg = "New Order Received!\n\n"
         . "Order ID: #{$orderId}\n"
         . "Customer Name: {$custName}\n"
         . "WhatsApp Number: +91 {$custPhone}\n"
         . "Product: {$productsSummary}\n"
         . "Quantity: {$totalQty}\n"
         . "Total Amount: ₹{$finalAmount}\n"
         . "Payment Status: {$paymentStatus}\n\n"
         . "--- Order Details ---\n"
         . "Product Subtotal: ₹{$subtotal}\n"
         . "Courier Charges ({$courierName}): ₹{$courierCharge}\n"
         . "Final Paid Amount: ₹{$finalAmount}\n"
         . "Order Date & Time: {$orderDate}\n";

    if (!empty($itemsDetailed)) {
        $msg .= "\nOrdered Items:\n" . implode("\n", $itemsDetailed) . "\n";
    }

    if ($addrText !== '') {
        $msg .= "\nDelivery Address:\n{$addrText}\n";
    }

    $msg .= "\nPlease check the admin panel and process this order.";
    return $msg;
}

function buildWhatsAppDirectUrl(string $phone, string $message): string {
    $clean = normalizeIndianWhatsAppNumber($phone);
    if ($clean === '') {
        return '';
    }
    return 'https://wa.me/' . $clean . '?text=' . rawurlencode($message);
}

function buildShippingCourierDispatchText(array $order): string {
    // Dispatch message: only what was ordered and the amount
    $orderId = $order['orderId'] ?? '';
    $lines = [];
    foreach (($order['items'] ?? []) as $it) {
        $qty = intval($it['qty'] ?? 1);
        if ($qty < 1) $qty = 1;
        $name = trim($it['name'] ?? 'Product');
        $lineTotal = floatval($it['price'] ?? 0) * $qty;
        $lines[] = "• {$name} × {$qty} — ₹" . number_format($lineTotal, 2);
    }
    $amount = floatval($order['finalAmount'] ?? 0);

    return "Order #{$orderId}\n\n"
         . (implode("\n", $lines) ?: '• —') . "\n\n"
         . "Amount: ₹" . number_format($amount, 2);
}

function ensureOrderWhatsAppOptions(array &$order): array {
    $cfg = getWhatsAppConfig();
    $custPhone = $order['customer']['mobile'] ?? '';
    $ownerPhone = $cfg['ownerNumber1'] ?? '919487281913';
    $shippingPhone = $cfg['dispatchNumber'] ?? '918838339381';

    if (!isset($order['whatsappOptions']) || !is_array($order['whatsappOptions'])) {
        $order['whatsappOptions'] = [];
    }

    // Option 1: Customer WhatsApp Message (Automatic)
    if (!isset($order['whatsappOptions']['customer']) || !is_array($order['whatsappOptions']['customer'])) {
        $msg = buildCustomerOrderConfirmationText($order);
        $dispatched = !empty($order['notificationsDispatched']);
        $order['whatsappOptions']['customer'] = [
            'recipient' => $custPhone,
            'message' => $msg,
            'status' => $dispatched ? 'sent' : 'pending',
            'autoSent' => $dispatched,
            'lastSentAt' => $dispatched ? ($order['notificationsDispatchedAt'] ?? date('c')) : null,
            'lastError' => '',
            'history' => $dispatched ? [
                [
                    'sentAt' => $order['notificationsDispatchedAt'] ?? date('c'),
                    'recipient' => $custPhone,
                    'messageExcerpt' => mb_substr($msg, 0, 100),
                    'status' => 'sent',
                    'method' => 'cloud_api',
                    'error' => '',
                ]
            ] : [],
        ];
    }

    // Option 2: Owner WhatsApp Notification (Automatic)
    if (!isset($order['whatsappOptions']['owner']) || !is_array($order['whatsappOptions']['owner'])) {
        $msg = buildOwnerOrderAlertText($order);
        $dispatched = !empty($order['notificationsDispatched']);
        $order['whatsappOptions']['owner'] = [
            'recipient' => $ownerPhone,
            'message' => $msg,
            'status' => $dispatched ? 'sent' : 'pending',
            'autoSent' => $dispatched,
            'lastSentAt' => $dispatched ? ($order['notificationsDispatchedAt'] ?? date('c')) : null,
            'lastError' => '',
            'history' => $dispatched ? [
                [
                    'sentAt' => $order['notificationsDispatchedAt'] ?? date('c'),
                    'recipient' => $ownerPhone,
                    'messageExcerpt' => mb_substr($msg, 0, 100),
                    'status' => 'sent',
                    'method' => 'cloud_api',
                    'error' => '',
                ]
            ] : [],
        ];
    }

    // Option 3: Dispatch WhatsApp Message (MANUAL ONLY - NEVER SENT AUTOMATICALLY)
    if (!isset($order['whatsappOptions']['shipping']) || !is_array($order['whatsappOptions']['shipping'])) {
        $msg = buildShippingCourierDispatchText($order);
        $order['whatsappOptions']['shipping'] = [
            'recipient' => $shippingPhone,
            'message' => $msg,
            'status' => 'not_sent', // Strictly manual only
            'autoSent' => false,    // MUST NEVER be true on creation
            'lastSentAt' => null,
            'lastError' => '',
            'history' => [],
        ];
    } elseif (($order['whatsappOptions']['shipping']['status'] ?? '') !== 'sent') {
        // Not sent yet and still on the old default (courier agent) number -> use the Dispatch number.
        // A number typed by hand in the admin is kept.
        $curNum = normalizeIndianWhatsAppNumber((string)($order['whatsappOptions']['shipping']['recipient'] ?? ''));
        $oldDefaults = array_filter([normalizeIndianWhatsAppNumber($cfg['agentNumber'] ?? ''), '919487281913']);
        if ($curNum === '' || in_array($curNum, $oldDefaults, true)) {
            $order['whatsappOptions']['shipping']['recipient'] = $shippingPhone;
        }
        // Old long default dispatch text (never edited, never sent) -> the short one (items + amount)
        if (strpos((string)($order['whatsappOptions']['shipping']['message'] ?? ''), 'Dispatch / Delivery Notification') !== false) {
            $order['whatsappOptions']['shipping']['message'] = buildShippingCourierDispatchText($order);
        }
    }

    return $order['whatsappOptions'];
}

function saveOrderWhatsAppOption(string $orderId, string $optionKey, string $recipient, string $message): array {
    if (!in_array($optionKey, ['customer', 'owner', 'shipping'], true)) {
        return ['success' => false, 'error' => 'Invalid WhatsApp option key. Must be customer, owner, or shipping.'];
    }

    $orders = getStorage('orders', []);
    $found = false;
    $updatedOrder = null;

    foreach ($orders as &$ord) {
        if (($ord['orderId'] ?? '') === $orderId) {
            ensureOrderWhatsAppOptions($ord);
            $ord['whatsappOptions'][$optionKey]['recipient'] = trim($recipient);
            $ord['whatsappOptions'][$optionKey]['message'] = trim($message);
            $ord['updatedAt'] = date('c');
            $updatedOrder = $ord;
            $found = true;
            break;
        }
    }
    unset($ord);

    if (!$found) {
        return ['success' => false, 'error' => "Order {$orderId} not found."];
    }

    saveStorage('orders', $orders);
    return [
        'success' => true,
        'message' => ucfirst($optionKey) . ' WhatsApp message saved successfully.',
        'optionKey' => $optionKey,
        'option' => $updatedOrder['whatsappOptions'][$optionKey],
    ];
}

function sendSingleWhatsAppOption(string $orderId, string $optionKey, ?string $customRecipient = null, ?string $customMessage = null): array {
    if (!in_array($optionKey, ['customer', 'owner', 'shipping'], true)) {
        return ['success' => false, 'error' => 'Invalid WhatsApp option key. Must be customer, owner, or shipping.'];
    }

    $orders = getStorage('orders', []);
    $foundIndex = -1;

    for ($i = 0; $i < count($orders); $i++) {
        if (($orders[$i]['orderId'] ?? '') === $orderId) {
            $foundIndex = $i;
            break;
        }
    }

    if ($foundIndex < 0) {
        return ['success' => false, 'error' => "Order {$orderId} not found."];
    }

    $ord = &$orders[$foundIndex];
    ensureOrderWhatsAppOptions($ord);

    if ($customRecipient !== null && trim($customRecipient) !== '') {
        $ord['whatsappOptions'][$optionKey]['recipient'] = trim($customRecipient);
    }
    if ($customMessage !== null && trim($customMessage) !== '') {
        $ord['whatsappOptions'][$optionKey]['message'] = trim($customMessage);
    }

    $targetNumber = $ord['whatsappOptions'][$optionKey]['recipient'];
    $targetMsg = $ord['whatsappOptions'][$optionKey]['message'];

    $roleTag = $optionKey === 'shipping' ? 'agent' : $optionKey;
    $eventTag = 'manual_' . $optionKey . '_dispatch';

    $result = sendWhatsAppCloudMessage($targetNumber, $targetMsg, $roleTag, $orderId, $eventTag);

    $isSent = !empty($result['sent']);
    $ord['whatsappOptions'][$optionKey]['status'] = $isSent ? 'sent' : ($result['status'] ?? 'failed');
    $ord['whatsappOptions'][$optionKey]['lastSentAt'] = date('c');
    $ord['whatsappOptions'][$optionKey]['lastError'] = $result['error'] ?? '';

    if (!isset($ord['whatsappOptions'][$optionKey]['history']) || !is_array($ord['whatsappOptions'][$optionKey]['history'])) {
        $ord['whatsappOptions'][$optionKey]['history'] = [];
    }

    $ord['whatsappOptions'][$optionKey]['history'][] = [
        'sentAt' => date('c'),
        'recipient' => $targetNumber,
        'messageExcerpt' => mb_substr($targetMsg, 0, 120),
        'status' => $isSent ? 'sent' : ($result['status'] ?? 'failed'),
        'method' => 'cloud_api',
        'error' => $result['error'] ?? '',
    ];

    $ord['updatedAt'] = date('c');
    saveStorage('orders', $orders);

    $directUrl = buildWhatsAppDirectUrl($targetNumber, $targetMsg);

    return [
        'success' => true,
        'sent' => $isSent,
        'status' => $ord['whatsappOptions'][$optionKey]['status'],
        'error' => $result['error'] ?? '',
        'directUrl' => $directUrl,
        'message' => ucfirst($optionKey) . ' WhatsApp dispatch triggered: ' . ($isSent ? 'Sent successfully via Meta Cloud API.' : 'Recorded in system (API status: ' . ($result['status'] ?? 'unconfigured') . '). Direct WhatsApp web link generated.'),
        'option' => $ord['whatsappOptions'][$optionKey],
    ];
}

/**
 * Message sent to the owner when an order is accepted — exactly the format the
 * owner forwards to the manufacturer: customer name, address, phone, quantity
 * per product and the amount paid. Nothing else.
 */
function buildManufacturerOrderMessage(array $order): string {
    $sa = is_array($order['shippingAddress'] ?? null) ? $order['shippingAddress'] : [];
    $clean = fn($v) => trim(preg_replace('/\s+/', ' ', (string)$v), " ,");
    $name = $clean($order['customer']['name'] ?? ($sa['fullName'] ?? ''));
    $house = $clean($sa['house'] ?? '');
    $street = $clean($sa['street'] ?? '');
    $locality = $clean($sa['postOffice'] ?? ($sa['area'] ?? ''));
    $district = $clean($sa['district'] ?? '');
    $city = $clean($sa['city'] ?? '');
    $pin = $clean($sa['pincode'] ?? '');
    $state = $clean($sa['state'] ?? ($sa['enteredState'] ?? ''));
    $phone = preg_replace('/\D+/', '', (string)($order['customer']['mobile'] ?? ''));
    if (strlen($phone) === 12 && substr($phone, 0, 2) === '91') $phone = substr($phone, 2);

    $lines = [];
    if ($name !== '') $lines[] = $name;
    $line1 = implode(', ', array_filter([$house, $street]));
    if ($line1 !== '') $lines[] = $line1;
    if ($locality !== '' && strcasecmp($locality, $city) !== 0) $lines[] = $locality;
    if ($district !== '' && strcasecmp($district, $city) !== 0) {
        $lines[] = stripos($district, 'district') === false ? $district . ' District' : $district;
    }
    $cityLine = ($city !== '' && $pin !== '') ? "{$city} - {$pin}" : ($city !== '' ? $city : $pin);
    if ($cityLine !== '') $lines[] = $cityLine;
    if ($state !== '') $lines[] = $state;
    if ($phone !== '') $lines[] = 'Phone: ' . $phone;

    $lines[] = '';
    foreach (($order['items'] ?? []) as $it) {
        $lines[] = 'Quantity: ' . intval($it['qty'] ?? 1) . ' - ' . $clean($it['name'] ?? 'Product');
    }
    $amount = floatval($order['finalAmount'] ?? 0);
    $lines[] = 'Amount: ₹' . (fmod($amount, 1.0) == 0.0 ? number_format($amount, 0, '.', '') : number_format($amount, 2, '.', ''));
    return implode("\n", $lines);
}

function buildOrderWhatsAppInfo(array $order): array {
    $cfg = getWhatsAppConfig();
    $custPhone = $order['customer']['mobile'] ?? '';
    $cleanCustPhone = normalizeIndianWhatsAppNumber($custPhone);
    $custMsg = buildCustomerOrderConfirmationText($order);
    $custUrl = buildWhatsAppDirectUrl($cleanCustPhone, $custMsg);

    $ownerPhone = normalizeIndianWhatsAppNumber($cfg['ownerNumber1']);
    $ownerMsg = buildOwnerOrderAlertText($order);
    $ownerUrl = buildWhatsAppDirectUrl($ownerPhone, $ownerMsg);
    $manufacturerMsg = buildManufacturerOrderMessage($order);
    $manufacturerUrl = buildWhatsAppDirectUrl($ownerPhone, $manufacturerMsg);

    return [
        'orderId' => $order['orderId'] ?? '',
        'customerName' => $order['customer']['name'] ?? 'Customer',
        'customerPhone' => $cleanCustPhone,
        'customerFormattedPhone' => '+91 ' . preg_replace('/^91/', '', $cleanCustPhone),
        'customerMessage' => $custMsg,
        'customerMessageText' => $custMsg,
        'customerWaUrl' => $custUrl,
        'ownerPhone' => $ownerPhone,
        'ownerFormattedPhone' => '+91 ' . preg_replace('/^91/', '', $ownerPhone),
        'ownerMessage' => $ownerMsg,
        'ownerMessageText' => $ownerMsg,
        'ownerWaUrl' => $ownerUrl,
        'manufacturerMessage' => $manufacturerMsg,
        'manufacturerWaUrl' => $manufacturerUrl,
    ];
}

function dispatchTripleWhatsAppOrderCreated(array &$order): array {
    $cfg = getWhatsAppConfig();
    $opts = ensureOrderWhatsAppOptions($order);

    $orderId = $order['orderId'] ?? '';
    $custName = $order['customer']['name'] ?? 'Customer';
    $total = $order['finalAmount'] ?? 0;
    $paymentStatus = $order['paymentStatus'] ?? 'Paid';

    $itemsCompact = implode(', ', array_map(function ($it) {
        return ($it['name'] ?? 'Product') . ' x' . intval($it['qty'] ?? 1);
    }, $order['items'] ?? []));

    // 1. Option 1: Customer WhatsApp Message (Automatic Cloud API dispatch)
    $rCust = ['sent' => false, 'status' => 'already_sent'];
    if (empty($order['whatsappOptions']['customer']['autoSent'])) {
        $custPhone = $order['whatsappOptions']['customer']['recipient'];
        $custMsg = $order['whatsappOptions']['customer']['message'];
        $rCust = sendWhatsAppCloudMessage(
            $custPhone,
            $custMsg,
            'customer',
            $orderId,
            'order_paid',
            $cfg['customerTemplate'],
            [$custName, $orderId, $itemsCompact, "₹{$total}", $paymentStatus]
        );
        $order['whatsappOptions']['customer']['status'] = !empty($rCust['sent']) ? 'sent' : ($rCust['status'] ?? 'failed');
        $order['whatsappOptions']['customer']['autoSent'] = true;
        $order['whatsappOptions']['customer']['lastSentAt'] = date('c');
        $order['whatsappOptions']['customer']['lastError'] = $rCust['error'] ?? '';
        $order['whatsappOptions']['customer']['history'][] = [
            'sentAt' => date('c'),
            'recipient' => $custPhone,
            'messageExcerpt' => mb_substr($custMsg, 0, 100),
            'status' => !empty($rCust['sent']) ? 'sent' : ($rCust['status'] ?? 'failed'),
            'method' => 'cloud_api',
            'error' => $rCust['error'] ?? '',
        ];
    }

    // 2. Option 2: Owner WhatsApp Notification (Automatic Cloud API dispatch)
    $rOwner1 = ['sent' => false, 'status' => 'already_sent'];
    $rOwner2 = ['sent' => false, 'status' => 'skipped_not_configured'];
    if (empty($order['whatsappOptions']['owner']['autoSent'])) {
        $ownerPhone = $order['whatsappOptions']['owner']['recipient'];
        $ownerMsg = $order['whatsappOptions']['owner']['message'];
        $rOwner1 = sendWhatsAppCloudMessage(
            $ownerPhone,
            $ownerMsg,
            'owner_1',
            $orderId,
            'order_paid_owner_alert',
            $cfg['ownerTemplate'],
            [$orderId, $custName, $order['customer']['mobile'] ?? '', $itemsCompact, "₹{$total}"]
        );
        $order['whatsappOptions']['owner']['status'] = !empty($rOwner1['sent']) ? 'sent' : ($rOwner1['status'] ?? 'failed');
        $order['whatsappOptions']['owner']['autoSent'] = true;
        $order['whatsappOptions']['owner']['lastSentAt'] = date('c');
        $order['whatsappOptions']['owner']['lastError'] = $rOwner1['error'] ?? '';
        $order['whatsappOptions']['owner']['history'][] = [
            'sentAt' => date('c'),
            'recipient' => $ownerPhone,
            'messageExcerpt' => mb_substr($ownerMsg, 0, 100),
            'status' => !empty($rOwner1['sent']) ? 'sent' : ($rOwner1['status'] ?? 'failed'),
            'method' => 'cloud_api',
            'error' => $rOwner1['error'] ?? '',
        ];

        // Owner WhatsApp Number 2 (if configured and distinct)
        $ownerNum2 = normalizeIndianWhatsAppNumber($cfg['ownerNumber2']);
        if ($ownerNum2 !== '' && $ownerNum2 !== normalizeIndianWhatsAppNumber($ownerPhone)) {
            $rOwner2 = sendWhatsAppCloudMessage(
                $ownerNum2,
                $ownerMsg,
                'owner_2',
                $orderId,
                'order_paid_owner_alert_2',
                $cfg['ownerTemplate'],
                [$orderId, $custName, $order['customer']['mobile'] ?? '', $itemsCompact, "₹{$total}"]
            );
        }
    }

    // 2b. Agent new-order alert (skipped when the agent number equals an owner number)
    $rAgent = ['sent' => false, 'status' => 'skipped'];
    $agentNum = normalizeIndianWhatsAppNumber($cfg['agentNumber'] ?? '');
    $ownerNumA = normalizeIndianWhatsAppNumber($order['whatsappOptions']['owner']['recipient'] ?? '');
    $ownerNumB = normalizeIndianWhatsAppNumber($cfg['ownerNumber2']);
    if ($agentNum === '' ) {
        $rAgent['status'] = 'skipped_not_configured';
    } elseif ($agentNum === $ownerNumA || $agentNum === $ownerNumB) {
        $rAgent['status'] = 'skipped_same_as_owner';
    } elseif (!wasEventAlreadyDispatched($orderId, 'order_paid_agent_alert')) {
        $rAgent = sendWhatsAppCloudMessage(
            $agentNum,
            "NEW PAID ORDER - please pack & ship

" . buildManufacturerOrderMessage($order) . "

Order ID: {$orderId}",
            'agent', $orderId, 'order_paid_agent_alert'
        );
    }

    // 3. Option 3: Shipping / Courier WhatsApp Message
    // IMPORTANT: MUST NOT BE SENT AUTOMATICALLY.
    // Strictly manual only: keeps status 'not_sent', autoSent false.
    $order['whatsappOptions']['shipping']['status'] = $order['whatsappOptions']['shipping']['status'] ?? 'not_sent';
    $order['whatsappOptions']['shipping']['autoSent'] = false;

    return [
        'customer' => $rCust,
        'owner1' => $rOwner1,
        'owner2' => $rOwner2,
        'agent' => $rAgent,
        'shipping' => ['sent' => false, 'status' => 'manual_only_not_dispatched_automatically'],
        'directUrls' => [
            'customer' => buildWhatsAppDirectUrl($order['whatsappOptions']['customer']['recipient'], $order['whatsappOptions']['customer']['message']),
            'owner' => buildWhatsAppDirectUrl($order['whatsappOptions']['owner']['recipient'], $order['whatsappOptions']['owner']['message']),
            'shipping' => buildWhatsAppDirectUrl($order['whatsappOptions']['shipping']['recipient'], $order['whatsappOptions']['shipping']['message']),
        ]
    ];
}

function notifyCustomerWhatsAppEvent(array $order, string $eventType, string $extraText = ''): array {
    $orderId = $order['orderId'] ?? '';
    $custName = $order['customer']['name'] ?? 'Customer';
    $custPhone = $order['customer']['mobile'] ?? '';
    $actualCourier = $order['actualCourierName'] ?? ($order['selectedCourierName'] ?? '');
    $trackingId = $order['trackingId'] ?? '';

    $msg = "Hello {$custName}, update for Order {$orderId} (Shine & Happy):\n" . $extraText;
    if ($actualCourier !== '') {
        $msg .= "\nCourier: {$actualCourier}";
    }
    if ($trackingId !== '') {
        $msg .= "\nTracking ID: {$trackingId}";
    }
    return sendWhatsAppCloudMessage($custPhone, trim($msg), 'customer', $orderId, $eventType);
}

/**
 * Helper: resolve adminNumber with fallback to ownerNumber1
 */
function getAdminNumber(): string {
    $cfg = getWhatsAppConfig();
    $settings = getStorage('settings', []);
    $adminNum = trim((string)($settings['whatsapp']['adminNumber'] ?? ''));
    if ($adminNum === '') {
        $adminNum = $cfg['ownerNumber1'];
    }
    return normalizeIndianWhatsAppNumber($adminNum);
}

/**
 * Helper: send to Owner + Admin (skips if same number or empty)
 */
function sendToOwnerAndAdmin(string $msg, string $orderId, string $event): array {
    $cfg = getWhatsAppConfig();
    $ownerNum = normalizeIndianWhatsAppNumber($cfg['ownerNumber1']);
    $adminNum = getAdminNumber();

    $rOwner = sendWhatsAppCloudMessage($ownerNum, $msg, 'owner_1', $orderId, $event . '_owner');

    $rOwner2 = ['sent' => false, 'status' => 'skipped'];
    $ownerNum2 = normalizeIndianWhatsAppNumber($cfg['ownerNumber2']);
    if ($ownerNum2 !== '' && $ownerNum2 !== $ownerNum) {
        $rOwner2 = sendWhatsAppCloudMessage($ownerNum2, $msg, 'owner_2', $orderId, $event . '_owner2');
    }

    $rAdmin = ['sent' => false, 'status' => 'skipped_same_as_owner'];
    if ($adminNum !== '' && $adminNum !== $ownerNum && $adminNum !== $ownerNum2) {
        $rAdmin = sendWhatsAppCloudMessage($adminNum, $msg, 'admin', $orderId, $event . '_admin');
    }

    $rAgent = ['sent' => false, 'status' => 'skipped_same_as_owner'];
    $agentNum = normalizeIndianWhatsAppNumber($cfg['agentNumber'] ?? '');
    if ($agentNum === '') {
        $rAgent['status'] = 'skipped_not_configured';
    } elseif ($agentNum !== $ownerNum && $agentNum !== $ownerNum2 && $agentNum !== $adminNum) {
        $rAgent = sendWhatsAppCloudMessage($agentNum, $msg, 'agent', $orderId, $event . '_agent');
    }

    return ['owner1' => $rOwner, 'owner2' => $rOwner2, 'admin' => $rAdmin, 'agent' => $rAgent];
}

/**
 * Deduplication: check if event was already dispatched for this order
 */
function wasEventAlreadyDispatched(string $orderId, string $eventKey): bool {
    $logs = getStorage('notifications', []);
    foreach ($logs as $log) {
        if (($log['orderId'] ?? '') === $orderId && ($log['event'] ?? '') === $eventKey && ($log['status'] ?? '') === 'sent') {
            return true;
        }
    }
    return false;
}

// ============================================================================
// TRIGGER 2: ORDER ACCEPTED (Main Admin or Courier Agent)
// ============================================================================
function dispatchWhatsAppOrderAccepted(array $order, string $actorName = 'Main Admin'): array {
    $orderId = $order['orderId'] ?? '';
    $custName = $order['customer']['name'] ?? 'Customer';
    $custPhone = $order['customer']['mobile'] ?? '';
    $acceptedAt = $order['acceptedAt'] ?? date('c');

    // Build product summary
    $itemsCompact = implode(', ', array_map(function ($it) {
        return ($it['name'] ?? 'Product') . ' x' . intval($it['qty'] ?? 1);
    }, $order['items'] ?? []));

    $custMsg = "Hello {$custName}!\n\n"
        . "Great news! Your order has been ACCEPTED and confirmed by Shine & Happy.\n\n"
        . "Order ID: {$orderId}\n"
        . "Products: {$itemsCompact}\n"
        . "Total Paid: ₹" . ($order['finalAmount'] ?? 0) . "\n"
        . "Accepted By: {$actorName}\n"
        . "Accepted At: {$acceptedAt}\n\n"
        . "We will update you once your order is packed and shipped.\n"
        . "Thank you for shopping with us!";

    $rCust = sendWhatsAppCloudMessage($custPhone, $custMsg, 'customer', $orderId, 'order_accepted');

    // Owner copy: manufacturer format only (owner forwards it to the manufacturer)
    $ownerMsg = buildManufacturerOrderMessage($order);

    $rOthers = sendToOwnerAndAdmin($ownerMsg, $orderId, 'order_accepted');

    return array_merge(['customer' => $rCust], $rOthers);
}

// ============================================================================
// TRIGGER 3: COURIER AGENT ACCEPTS ORDER
// ============================================================================
function dispatchWhatsAppCourierAccepted(array $order, string $agentName = 'Courier Agent', string $courierService = ''): array {
    $orderId = $order['orderId'] ?? '';
    $custName = $order['customer']['name'] ?? 'Customer';
    $custPhone = $order['customer']['mobile'] ?? '';
    $acceptedAt = $order['acceptedAt'] ?? date('c');
    if ($courierService === '') {
        $courierService = $order['actualCourierName'] ?? ($order['selectedCourierName'] ?? 'Courier Service');
    }

    $custMsg = "Hello {$custName}!\n\n"
        . "Your order {$orderId} has been accepted by our courier partner.\n\n"
        . "Courier Agent: {$agentName}\n"
        . "Courier Service: {$courierService}\n"
        . "Acceptance Status: Confirmed\n"
        . "Date & Time: {$acceptedAt}\n\n"
        . "Your order will be packed and dispatched shortly.\n"
        . "Thank you for choosing Shine & Happy!";

    $rCust = sendWhatsAppCloudMessage($custPhone, $custMsg, 'customer', $orderId, 'courier_accepted');

    // Owner copy: manufacturer format only (owner forwards it to the manufacturer)
    $adminMsg = buildManufacturerOrderMessage($order);

    $rOthers = sendToOwnerAndAdmin($adminMsg, $orderId, 'courier_accepted');

    return array_merge(['customer' => $rCust], $rOthers);
}

// ============================================================================
// TRIGGER 4: ORDER SHIPPED
// ============================================================================
function dispatchWhatsAppOrderShipped(array $order): array {
    $orderId = $order['orderId'] ?? '';
    $custName = $order['customer']['name'] ?? 'Customer';
    $custPhone = $order['customer']['mobile'] ?? '';
    $courierName = $order['actualCourierName'] ?? ($order['selectedCourierName'] ?? 'Courier');
    $trackingId = $order['trackingId'] ?? 'Pending';
    $trackingUrl = $order['actualTrackingUrl'] ?? '';
    $shippingDate = $order['shippingDate'] ?? date('Y-m-d');
    $expectedDate = $order['expectedDeliveryDate'] ?? 'TBD';

    $custMsg = "Hello {$custName}!\n\n"
        . "Your Shine & Happy order has been SHIPPED!\n\n"
        . "Order ID: {$orderId}\n"
        . "Courier: {$courierName}\n"
        . "Shipping Date: {$shippingDate}\n"
        . "AWB / Tracking Number: {$trackingId}\n"
        . "Expected Delivery: {$expectedDate}\n";
    if ($trackingUrl !== '') {
        $custMsg .= "Track your shipment: {$trackingUrl}\n";
    }
    $custMsg .= "\nThank you for shopping with Shine & Happy!";

    $rCust = sendWhatsAppCloudMessage($custPhone, $custMsg, 'customer', $orderId, 'order_shipped');

    $ownerMsg = "[ORDER SHIPPED] {$orderId}\n"
        . "Customer: {$custName} | Phone: {$custPhone}\n"
        . "Courier: {$courierName}\n"
        . "AWB: {$trackingId}\n"
        . "Shipped: {$shippingDate} | Expected: {$expectedDate}"
        . ($trackingUrl !== '' ? "\nTrack: {$trackingUrl}" : '');

    $rOthers = sendToOwnerAndAdmin($ownerMsg, $orderId, 'order_shipped');

    return array_merge(['customer' => $rCust], $rOthers);
}

// ============================================================================
// TRIGGER 5 & 6: TRACKING NUMBER ADDED / STATUS UPDATED
// ============================================================================
function dispatchWhatsAppTrackingUpdated(array $order, string $status, string $location = '', string $description = ''): array {
    $orderId = $order['orderId'] ?? '';
    $custName = $order['customer']['name'] ?? 'Customer';
    $custPhone = $order['customer']['mobile'] ?? '';
    $courierName = $order['actualCourierName'] ?? ($order['selectedCourierName'] ?? 'Courier');
    $trackingId = $order['trackingId'] ?? '';
    $trackingUrl = $order['actualTrackingUrl'] ?? '';

    $custMsg = "Hello {$custName}!\n\n"
        . "Shipment update for your Shine & Happy order:\n\n"
        . "Order ID: {$orderId}\n"
        . "Courier: {$courierName}\n"
        . "Current Status: {$status}\n";
    if ($trackingId !== '') {
        $custMsg .= "AWB / Tracking Number: {$trackingId}\n";
    }
    if ($location !== '') {
        $custMsg .= "Current Location: {$location}\n";
    }
    if ($description !== '') {
        $custMsg .= "Details: {$description}\n";
    }
    if ($trackingUrl !== '') {
        $custMsg .= "Track: {$trackingUrl}\n";
    }

    // Dedup: use orderId + status as event key
    $eventKey = 'tracking_' . preg_replace('/[^a-z0-9]+/i', '_', strtolower($status));

    $rCust = sendWhatsAppCloudMessage($custPhone, trim($custMsg), 'customer', $orderId, $eventKey);

    $ownerMsg = "[TRACKING UPDATE] {$orderId}\n"
        . "Customer: {$custName} | Phone: {$custPhone}\n"
        . "Courier: {$courierName}\n"
        . "Status: {$status}\n"
        . ($trackingId !== '' ? "AWB: {$trackingId}\n" : '')
        . ($location !== '' ? "Location: {$location}\n" : '')
        . ($description !== '' ? "Note: {$description}\n" : '')
        . ($trackingUrl !== '' ? "Track: {$trackingUrl}" : '');

    $rOthers = sendToOwnerAndAdmin(trim($ownerMsg), $orderId, $eventKey);

    return array_merge(['customer' => $rCust], $rOthers);
}
