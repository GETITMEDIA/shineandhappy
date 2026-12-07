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
if ($orderId === '') {
    jsonResponse(['error' => 'orderId is required.'], 400);
}

$orders = getStorage('orders', []);
$updated = null;
foreach ($orders as &$o) {
    if (($o['orderId'] ?? '') === $orderId) {
        $o['agentAcceptanceStatus'] = 'Accepted';
        $o['orderStatus'] = 'Order Confirmed';
        $o['acceptedAt'] = date('c');
        $o['acceptedBy'] = $actor['name'] ?? 'Courier Agent';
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
appendOrderTrackingStep($orderId, 'Order Confirmed', $updated['currentLocation'] ?? 'Tamil Nadu Hub', 'Order accepted and confirmed by courier dispatch agent.', '', $actor['name'] ?? 'Courier Agent');

// WhatsApp: multi-recipient (Customer + Owner + Admin)
$actorRole = in_array($actor['role'] ?? '', ['admin_courier', 'courier'], true) ? 'Courier Agent' : 'Main Admin';
$agentName = $actor['name'] ?? $actorRole;
if ($actorRole === 'Courier Agent') {
    $wa = dispatchWhatsAppCourierAccepted($updated, $agentName, $updated['actualCourierName'] ?? '');
} else {
    $wa = dispatchWhatsAppOrderAccepted($updated, $agentName);
}

$em = sendEmailViaPhpMailerOrSmtp(
    $updated['customer']['email'] ?? '',
    "Order Accepted & Confirmed — {$orderId} | Shine & Happy",
    "<p>Hello " . e($updated['customer']['name'] ?? 'Customer') . ",</p><p>Great news! Your order <strong>{$orderId}</strong> has been accepted and confirmed for dispatch.</p>",
    'customer',
    $orderId,
    'order_accepted'
);

jsonResponse(['success' => true, 'order' => $updated, 'notifications' => ['whatsapp' => $wa, 'email' => $em]]);
