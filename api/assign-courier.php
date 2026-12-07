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
$courierId = trim($in['actualCourierId'] ?? '');
$trackingId = trim($in['trackingId'] ?? '');
$shippingDate = trim($in['shippingDate'] ?? '');
$expectedDeliveryDate = trim($in['expectedDeliveryDate'] ?? '');
$currentLocation = trim($in['currentLocation'] ?? '');
$orderStatus = trim($in['orderStatus'] ?? '');
$deliveryNotes = trim($in['deliveryNotes'] ?? '');

if ($orderId === '' || $courierId === '') {
    jsonResponse(['error' => 'orderId and actualCourierId are required.'], 400);
}

$courier = getCourierById($courierId);
if (!$courier) {
    jsonResponse(['error' => 'Invalid courier service selected.'], 400);
}

$orders = getStorage('orders', []);
$updated = null;
foreach ($orders as &$o) {
    if (($o['orderId'] ?? '') === $orderId) {
        $o['actualCourierId'] = $courier['id'];
        $o['actualCourierName'] = $courier['name'];
        if ($trackingId !== '') $o['trackingId'] = $trackingId;
        if ($shippingDate !== '') $o['shippingDate'] = $shippingDate;
        if ($expectedDeliveryDate !== '') $o['expectedDeliveryDate'] = $expectedDeliveryDate;
        if ($currentLocation !== '') $o['currentLocation'] = $currentLocation;
        if ($orderStatus !== '') $o['orderStatus'] = $orderStatus;
        if ($deliveryNotes !== '') $o['deliveryNotes'] = $deliveryNotes;
        $o['actualTrackingUrl'] = buildCourierTrackingUrl($courier['id'], $o['trackingId'] ?? '');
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
appendOrderTrackingStep(
    $orderId,
    $updated['orderStatus'] ?: 'Processing',
    $updated['currentLocation'] ?: 'Dispatch Hub',
    'Courier assigned: ' . $courier['name'] . ($trackingId ? " (Tracking ID: {$trackingId})" : '') . ($deliveryNotes ? " — {$deliveryNotes}" : ''),
    '',
    $actor['name'] ?? 'Courier Agent'
);

// WhatsApp: multi-recipient based on status
$resolvedStatus = $updated['orderStatus'] ?? 'Processing';
if (in_array($resolvedStatus, ['Shipped', 'Picked Up', 'In Transit'], true)) {
    $wa = dispatchWhatsAppOrderShipped($updated);
} else {
    $wa = dispatchWhatsAppTrackingUpdated(
        $updated,
        $resolvedStatus,
        $updated['currentLocation'] ?? 'Dispatch Hub',
        'Courier assigned: ' . $courier['name'] . ($trackingId ? " (Tracking ID: {$trackingId})" : '')
    );
}
$em = sendEmailViaPhpMailerOrSmtp(
    $updated['customer']['email'] ?? '',
    "Courier & Tracking Details — {$orderId} | Shine & Happy",
    "<p>Hello " . e($updated['customer']['name'] ?? 'Customer') . ",</p>"
    . "<p>Your order <strong>{$orderId}</strong> has been updated with dispatch details:</p>"
    . "<p><strong>Actual Courier:</strong> " . e($courier['name']) . "<br>"
    . "<strong>Tracking ID:</strong> " . e($updated['trackingId'] ?? 'Pending') . "<br>"
    . "<strong>Current Location:</strong> " . e($updated['currentLocation'] ?? '') . "<br>"
    . "<strong>Expected Delivery:</strong> " . e($updated['expectedDeliveryDate'] ?? 'TBD') . "</p>",
    'customer',
    $orderId,
    'courier_assigned'
);

jsonResponse(['success' => true, 'order' => $updated, 'notifications' => ['whatsapp' => $wa, 'email' => $em]]);
