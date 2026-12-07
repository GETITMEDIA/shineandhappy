<?php
require_once __DIR__ . '/../config.php';

/**
 * ============================================================================
 * THREE ORDER NOTIFICATION OPTIONS DISPATCHER
 * 1. Customer Email ("Your Glowora Beauty Care Order Has Been Confirmed!")
 * 2. Owner Email ("New Paid Order Received - Glowora Beauty Care")
 * 3. Official WhatsApp Business Cloud API (Customer + Owner)
 * ============================================================================
 */

function dispatchOrderNotifications(array &$order): array {
    $customerResult = sendCustomerOrderEmail($order);
    $ownerResult = sendOwnerOrderEmail($order);
    $whatsappResult = sendWhatsAppCloudNotifications($order);

    $order['emailNotificationStatus'] = [
        'customerEmail' => $customerResult,
        'ownerEmail' => $ownerResult,
        'timestamp' => date('c')
    ];
    $order['whatsappNotificationStatus'] = $whatsappResult;

    // Persist audit log in data/notification_logs.json
    $logFile = __DIR__ . '/../../data/notification_logs.json';
    $logs = file_exists($logFile) ? json_decode(file_get_contents($logFile), true) : [];
    if (!is_array($logs)) $logs = [];
    $logs[] = [
        'orderId' => $order['orderId'],
        'timestamp' => date('c'),
        'emailStatus' => $order['emailNotificationStatus'],
        'whatsappStatus' => $order['whatsappNotificationStatus']
    ];
    @file_put_contents($logFile, json_encode($logs, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

    return [
        'email' => $order['emailNotificationStatus'],
        'whatsapp' => $order['whatsappNotificationStatus']
    ];
}

function formatOrderItemsText(array $items): string {
    $lines = [];
    foreach ($items as $item) {
        $lineTotal = floatval($item['price']) * intval($item['qty']);
        $lines[] = "- {$item['name']} (Qty: {$item['qty']}, Unit: ₹{$item['price']}, Total: ₹{$lineTotal})";
    }
    return implode("\n", $lines);
}

function sendCustomerOrderEmail(array $order): array {
    $to = $order['customer']['email'] ?? '';
    $subject = 'Your Glowora Beauty Care Order Has Been Confirmed!';
    $itemsText = formatOrderItemsText($order['items']);
    $addr = $order['shippingAddress'];
    $fullAddr = "{$addr['house']}, {$addr['street']}, {$addr['city']}, {$addr['state']} - {$addr['pincode']}, {$addr['country']}";

    $body = "Dear {$order['customer']['name']},\n\n"
          . "Thank you for shopping with Glowora Beauty Care (Shine & Happy - Greenlake Naturals)!\n"
          . "Your order has been confirmed and payment has been verified.\n\n"
          . "=== ORDER SUMMARY ===\n"
          . "Order ID: {$order['orderId']}\n"
          . "Payment Status: {$order['paymentStatus']}\n"
          . "Razorpay Payment Reference: {$order['razorpayPaymentId']}\n\n"
          . "=== ORDERED PRODUCTS ===\n"
          . "{$itemsText}\n\n"
          . "Product Subtotal: ₹{$order['productSubtotal']}\n"
          . "Selected Courier: {$order['selectedCourier']['name']}\n"
          . "Shipping Charge (" . rtrim(rtrim(number_format(floatval($order['totalWeightGrams'] ?? 0) / 1000, 3, '.', ''), '0'), '.') . " kg): ₹{$order['courierCharge']}\n"
          . "Final Paid Amount: ₹{$order['finalAmount']}\n\n"
          . "=== DELIVERY ADDRESS ===\n"
          . "{$fullAddr}\n\n"
          . "If you experience any difficulty tracking your parcel, please contact our official WhatsApp support at +91 94872 81913.\n\n"
          . "Warm regards,\n"
          . "Glowora Beauty Care (Shine & Happy)\n";

    $headers = "From: " . SMTP_FROM_NAME . " <" . SMTP_FROM_EMAIL . ">\r\n"
             . "Reply-To: " . OWNER_EMAIL . "\r\n"
             . "Content-Type: text/plain; charset=UTF-8\r\n";

    if (!isSmtpConfigured()) {
        return [
            'status' => 'configured_placeholder_logged',
            'recipient' => $to,
            'subject' => $subject,
            'note' => 'SMTP credentials are set to placeholders in backend/config.php. Email payload prepared and logged.',
            'previewBody' => $body
        ];
    }

    $sent = @mail($to, $subject, $body, $headers);
    return [
        'status' => $sent ? 'sent' : 'failed',
        'recipient' => $to,
        'subject' => $subject
    ];
}

function sendOwnerOrderEmail(array $order): array {
    $to = OWNER_EMAIL;
    $subject = 'New Paid Order Received - Glowora Beauty Care';
    $itemsText = formatOrderItemsText($order['items']);
    $addr = $order['shippingAddress'];
    $fullAddr = "{$addr['house']}, {$addr['street']}, {$addr['city']}, {$addr['state']} - {$addr['pincode']}, {$addr['country']}";

    $body = "=== NEW PAID ORDER ALERT ===\n\n"
          . "Order ID: {$order['orderId']}\n"
          . "Order Date: {$order['createdAt']}\n"
          . "Payment Status: {$order['paymentStatus']}\n"
          . "Razorpay Payment ID: {$order['razorpayPaymentId']}\n"
          . "Razorpay Order ID: {$order['razorpayOrderId']}\n\n"
          . "=== CUSTOMER DETAILS ===\n"
          . "Customer Name: {$order['customer']['name']}\n"
          . "Customer Email: {$order['customer']['email']}\n"
          . "Customer Mobile: {$order['customer']['mobile']}\n"
          . "Complete Delivery Address: {$fullAddr}\n"
          . "Order Notes: " . ($order['deliveryInfo']['orderNotes'] ?: 'None') . "\n\n"
          . "=== ORDERED PRODUCTS ===\n"
          . "{$itemsText}\n\n"
          . "Total Product Weight: " . rtrim(rtrim(number_format(floatval($order['totalWeightGrams'] ?? 0) / 1000, 3, '.', ''), '0'), '.') . " kg\n"
          . "Selected Courier: {$order['selectedCourier']['name']}\n"
          . "Courier Charge: ₹{$order['courierCharge']}\n"
          . "Product Subtotal: ₹{$order['productSubtotal']}\n"
          . "Total Order Amount: ₹{$order['finalAmount']}\n";

    $headers = "From: " . SMTP_FROM_NAME . " <" . SMTP_FROM_EMAIL . ">\r\n"
             . "Content-Type: text/plain; charset=UTF-8\r\n";

    if (!isSmtpConfigured()) {
        return [
            'status' => 'configured_placeholder_logged',
            'recipient' => $to,
            'subject' => $subject,
            'note' => 'SMTP credentials are set to placeholders in backend/config.php. Owner alert payload prepared and logged.',
            'previewBody' => $body
        ];
    }

    $sent = @mail($to, $subject, $body, $headers);
    return [
        'status' => $sent ? 'sent' : 'failed',
        'recipient' => $to,
        'subject' => $subject
    ];
}

function sendWhatsAppCloudNotifications(array $order): array {
    $itemsSummary = implode(', ', array_map(function ($i) {
        return "{$i['name']} x{$i['qty']}";
    }, $order['items']));

    $addr = $order['shippingAddress'];
    $fullAddr = "{$addr['house']}, {$addr['street']}, {$addr['city']}, {$addr['state']} - {$addr['pincode']}";

    $customerMsgText = "Glowora Beauty Care (Shine & Happy) Order Confirmed!\n"
                     . "Order ID: {$order['orderId']}\n"
                     . "Products: {$itemsSummary}\n"
                     . "Courier: {$order['selectedCourier']['name']}\n"
                     . "Total Paid: ₹{$order['finalAmount']}\n"
                     . "Payment Reference: {$order['razorpayPaymentId']}";

    $ownerMsgText = "New Paid Order Alert — {$order['orderId']}\n"
                  . "Customer: {$order['customer']['name']} (+91 {$order['customer']['mobile']})\n"
                  . "Products: {$itemsSummary}\n"
                  . "Courier: {$order['selectedCourier']['name']} (₹{$order['courierCharge']})\n"
                  . "Address: {$fullAddr}\n"
                  . "Total Paid: ₹{$order['finalAmount']} ({$order['paymentStatus']})";

    if (!isWhatsAppApiConfigured()) {
        return [
            'configured' => false,
            'customerStatus' => 'awaiting_whatsapp_cloud_api_credentials',
            'ownerStatus' => 'awaiting_whatsapp_cloud_api_credentials',
            'note' => 'Official WhatsApp Cloud API credentials in backend/config.php are placeholders. No message was falsely claimed as sent.',
            'preparedCustomerMessage' => $customerMsgText,
            'preparedOwnerMessage' => $ownerMsgText
        ];
    }

    $endpoint = 'https://graph.facebook.com/' . WHATSAPP_API_VERSION . '/' . WHATSAPP_PHONE_NUMBER_ID . '/messages';
    $customerPhone = '91' . preg_replace('/\D+/', '', $order['customer']['mobile']);
    $ownerPhone = preg_replace('/\D+/', '', OWNER_WHATSAPP_NUMBER);

    $custRes = sendSingleWhatsAppCloudMessage($endpoint, $customerPhone, $customerMsgText);
    $ownerRes = sendSingleWhatsAppCloudMessage($endpoint, $ownerPhone, $ownerMsgText);

    return [
        'configured' => true,
        'customerStatus' => $custRes['status'],
        'ownerStatus' => $ownerRes['status'],
        'customerResponse' => $custRes,
        'ownerResponse' => $ownerRes
    ];
}

function sendSingleWhatsAppCloudMessage(string $endpoint, string $recipientPhone, string $bodyText): array {
    $payload = [
        'messaging_product' => 'whatsapp',
        'to' => $recipientPhone,
        'type' => 'text',
        'text' => ['body' => $bodyText]
    ];

    $ch = curl_init($endpoint);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Authorization: Bearer ' . WHATSAPP_ACCESS_TOKEN,
        'Content-Type: application/json'
    ]);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($payload));
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($err || $httpCode < 200 || $httpCode >= 300) {
        return ['status' => 'failed', 'httpCode' => $httpCode, 'error' => $err ?: $response];
    }
    return ['status' => 'sent', 'httpCode' => $httpCode, 'response' => json_decode($response, true)];
}
