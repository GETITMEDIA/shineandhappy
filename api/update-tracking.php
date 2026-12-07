<?php
require_once __DIR__ . '/../backend/lib/security.php';
require_once __DIR__ . '/../backend/lib/whatsapp.php';
require_once __DIR__ . '/../backend/lib/mailer.php';
require_once __DIR__ . '/../backend/lib/courier_api.php';

$actor = requireCourierOrMainApi();
$in = readJsonInput();
if (!verifyCsrfToken($in['csrf_token'] ?? null)) {
    jsonResponse(['error' => 'Invalid CSRF token.'], 403);
}

$orderId = trim($in['orderId'] ?? '');
guardCourierOrderAccess($actor, $orderId);
$status = trim($in['status'] ?? '');
$location = trim($in['location'] ?? '');
$description = trim($in['description'] ?? '');
$proofImage = trim($in['proofImage'] ?? '');

if ($orderId === '' || $status === '') {
    jsonResponse(['error' => 'orderId and status are required.'], 400);
}

$orders = getStorage('orders', []);
$updated = null;
foreach ($orders as &$o) {
    if (($o['orderId'] ?? '') === $orderId) {
        $o['orderStatus'] = $status;
        if ($location !== '') $o['currentLocation'] = $location;
        if ($status === 'Delivered') $o['deliveredAt'] = date('c');
        $o['updatedAt'] = date('c');
        $updated = $o;
        break;
    }
}
unset($o);

if (!$updated) {
    jsonResponse(['error' => 'Order not found.'], 404);
}

saveStorage('orders', $orders);
require_once __DIR__ . '/../backend/lib/rewards.php';
register_shutdown_function(function () { try { rewardsSync(); } catch (\Throwable $e) {} });
$step = appendOrderTrackingStep($orderId, $status, $location ?: ($updated['currentLocation'] ?? 'In Transit'), $description ?: "Shipment status updated to {$status}.", $proofImage, $actor['name'] ?? 'Courier Agent');

// WhatsApp: multi-recipient tracking update (Customer + Owner + Admin)
if ($status === 'Shipped' || $status === 'Picked Up') {
    $wa = dispatchWhatsAppOrderShipped($updated);
} else {
    $wa = dispatchWhatsAppTrackingUpdated($updated, $status, $step['location'] ?? '', $description ?: "Shipment status updated to {$status}.");
}
$em = sendEmailViaPhpMailerOrSmtp(
    $updated['customer']['email'] ?? '',
    "Shipment Update: {$status} — {$orderId} | Shine & Happy",
    "<p>Hello " . e($updated['customer']['name'] ?? 'Customer') . ",</p>"
    . "<p>Order <strong>{$orderId}</strong> status is now: <strong>" . e($status) . "</strong></p>"
    . "<p><strong>Location:</strong> " . e($step['location']) . "<br><strong>Update:</strong> " . e($step['description']) . "</p>",
    'customer',
    $orderId,
    'tracking_update'
);

jsonResponse(['success' => true, 'order' => $updated, 'step' => $step, 'notifications' => ['whatsapp' => $wa, 'email' => $em]]);
