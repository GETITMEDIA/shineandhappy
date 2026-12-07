<?php
require_once __DIR__ . '/../backend/lib/security.php';
require_once __DIR__ . '/../backend/lib/whatsapp.php';
require_once __DIR__ . '/../backend/lib/mailer.php';
require_once __DIR__ . '/../backend/lib/courier_api.php';
require_once __DIR__ . '/../backend/lib/stock_alerts.php';

$actor = requireCourierOrMainApi();
$in = readJsonInput();
if (!verifyCsrfToken($in['csrf_token'] ?? null)) {
    jsonResponse(['error' => 'Invalid CSRF token.'], 403);
}

$orderId = trim($in['orderId'] ?? '');
guardCourierOrderAccess($actor, $orderId);
$reason = trim($in['reason'] ?? '');
if ($orderId === '' || $reason === '') {
    jsonResponse(['error' => 'orderId and rejection reason are required.'], 400);
}

$orders = getStorage('orders', []);
$updated = null;
foreach ($orders as &$o) {
    if (($o['orderId'] ?? '') === $orderId) {
        $o['agentAcceptanceStatus'] = 'Rejected';
        $o['orderStatus'] = 'Cancelled';
        $o['rejectionReason'] = $reason;
        $o['rejectedAt'] = date('c');
        $o['rejectedBy'] = $actor['name'] ?? 'Courier Agent';
        $o['updatedAt'] = date('c');
        stockRestoreForOrder($o); // cancelled: put the quantity back into stock
        $updated = $o;
        break;
    }
}
unset($o);

if (!$updated) {
    jsonResponse(['error' => 'Order not found.'], 404);
}

saveStorage('orders', $orders);
appendOrderTrackingStep($orderId, 'Cancelled', $updated['currentLocation'] ?? 'Dispatch Hub', 'Order rejected/cancelled. Reason: ' . $reason, '', $actor['name'] ?? 'Courier Agent');

$wa = notifyCustomerWhatsAppEvent($updated, 'order_rejected', "Your order has been cancelled.\nReason: {$reason}");
$em = sendEmailViaPhpMailerOrSmtp(
    $updated['customer']['email'] ?? '',
    "Order Update — {$orderId} Cancelled | Shine & Happy",
    "<p>Hello " . e($updated['customer']['name'] ?? 'Customer') . ",</p><p>Your order <strong>{$orderId}</strong> could not be processed and was cancelled.</p><p><strong>Reason:</strong> " . e($reason) . "</p>",
    'customer',
    $orderId,
    'order_rejected'
);

jsonResponse(['success' => true, 'order' => $updated, 'notifications' => ['whatsapp' => $wa, 'email' => $em]]);
