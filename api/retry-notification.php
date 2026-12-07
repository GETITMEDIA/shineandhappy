<?php
require_once __DIR__ . '/../backend/lib/security.php';
require_once __DIR__ . '/../backend/lib/whatsapp.php';
require_once __DIR__ . '/../backend/lib/mailer.php';

$actor = requireCourierOrMainApi();
$in = readJsonInput();
if (!verifyCsrfToken($in['csrf_token'] ?? null)) {
    jsonResponse(['error' => 'Invalid CSRF token.'], 403);
}

$orderId = trim($in['orderId'] ?? '');
guardCourierOrderAccess($actor, $orderId);
$channel = trim($in['channel'] ?? 'whatsapp'); // 'whatsapp' or 'email'
$trigger = trim($in['trigger'] ?? 'order_paid'); // which event to retry

if ($orderId === '') {
    jsonResponse(['error' => 'orderId is required.'], 400);
}

$orders = getStorage('orders', []);
$targetOrder = null;
foreach ($orders as $o) {
    if (($o['orderId'] ?? '') === $orderId) {
        $targetOrder = $o;
        break;
    }
}

if (!$targetOrder) {
    jsonResponse(['error' => 'Order not found.'], 404);
}

$result = [];

if ($channel === 'whatsapp') {
    switch ($trigger) {
        case 'order_paid':
            $result = dispatchTripleWhatsAppOrderCreated($targetOrder);
            break;
        case 'order_accepted':
            $result = dispatchWhatsAppOrderAccepted($targetOrder, $actor['name'] ?? 'Admin (Retry)');
            break;
        case 'courier_accepted':
            $result = dispatchWhatsAppCourierAccepted($targetOrder, $actor['name'] ?? 'Agent (Retry)', $targetOrder['actualCourierName'] ?? '');
            break;
        case 'order_shipped':
            $result = dispatchWhatsAppOrderShipped($targetOrder);
            break;
        case 'tracking_update':
            $result = dispatchWhatsAppTrackingUpdated(
                $targetOrder,
                $targetOrder['orderStatus'] ?? 'In Transit',
                $targetOrder['currentLocation'] ?? '',
                'Retry notification from admin panel.'
            );
            break;
        default:
            jsonResponse(['error' => "Unknown trigger: {$trigger}. Valid: order_paid, order_accepted, courier_accepted, order_shipped, tracking_update"], 400);
    }
} elseif ($channel === 'email') {
    // Retry email notification
    require_once __DIR__ . '/../backend/notifications/dispatcher.php';
    switch ($trigger) {
        case 'order_paid':
            $result = dispatchOrderEmails($targetOrder);
            break;
        default:
            $result = sendEmailViaPhpMailerOrSmtp(
                $targetOrder['customer']['email'] ?? '',
                "Order Update — {$orderId} | Shine & Happy",
                "<p>Hello " . e($targetOrder['customer']['name'] ?? 'Customer') . ",</p><p>This is a notification retry for your order <strong>{$orderId}</strong>.</p>",
                'customer',
                $orderId,
                $trigger
            );
    }
} else {
    jsonResponse(['error' => "Invalid channel: {$channel}. Use 'whatsapp' or 'email'."], 400);
}

// Log the retry attempt
logNotificationRecord([
    'channel' => $channel,
    'recipientRole' => 'retry',
    'to' => $targetOrder['customer']['mobile'] ?? $targetOrder['customer']['email'] ?? '',
    'orderId' => $orderId,
    'event' => "retry_{$trigger}",
    'status' => 'retry_dispatched',
    'actor' => $actor['name'] ?? 'Admin',
]);

jsonResponse([
    'success' => true,
    'retried' => true,
    'channel' => $channel,
    'trigger' => $trigger,
    'orderId' => $orderId,
    'result' => $result
]);
