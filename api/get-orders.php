<?php
require_once __DIR__ . '/../backend/lib/security.php';
require_once __DIR__ . '/../backend/lib/courier_api.php';
startSecureSession();

$scope = trim($_GET['scope'] ?? 'customer');
$orderId = trim($_GET['orderId'] ?? '');
$orders = getStorage('orders', []);
$trackingAll = getStorage('tracking', []);

$enrichOrder = function (array $o) use ($trackingAll): array {
    $oid = $o['orderId'] ?? '';
    $actualId = $o['actualCourierId'] ?? ($o['selectedCourierId'] ?? ($o['selectedCourier']['id'] ?? ''));
    $actualName = $o['actualCourierName'] ?? ($o['selectedCourierName'] ?? ($o['selectedCourier']['name'] ?? ''));
    $trkId = $o['trackingId'] ?? '';
    $o['actualCourierId'] = $actualId;
    $o['actualCourierName'] = $actualName;
    $o['actualTrackingUrl'] = ($actualId && $trkId) ? buildCourierTrackingUrl($actualId, $trkId) : ($o['selectedCourier']['trackingUrl'] ?? '');
    $o['timeline'] = $trackingAll[$oid] ?? [];
    return $o;
};

if ($scope === 'admin' || $scope === 'courier') {
    $apiActor = requireCourierOrMainApi();
    if (($apiActor['role'] ?? '') === 'admin_courier') {
        $orders = array_values(array_filter($orders, 'orderSentToCourier'));
    }
    if ($orderId !== '') {
        foreach ($orders as $o) {
            if (($o['orderId'] ?? '') === $orderId) {
                jsonResponse(['success' => true, 'order' => $enrichOrder($o)]);
            }
        }
        jsonResponse(['error' => 'Order not found.'], 404);
    }
    $out = array_map($enrichOrder, array_reverse($orders));
    jsonResponse(['success' => true, 'orders' => $out]);
}

// Strict customer-only scope: customers can NEVER view other customers' orders
$customer = currentCustomer();
if (!$customer) {
    jsonResponse(['error' => 'Please log in to view your orders.'], 401);
}

$cid = $customer['id'];
$cemail = strtolower($customer['email'] ?? '');
$cmobile = preg_replace('/\D+/', '', $customer['mobile'] ?? '');

$belongsToCustomer = function (array $o) use ($cid, $cemail, $cmobile): bool {
    if (($o['customerId'] ?? '') === $cid) return true;
    if ($cemail !== '' && strtolower($o['customer']['email'] ?? '') === $cemail) return true;
    if ($cmobile !== '' && preg_replace('/\D+/', '', $o['customer']['mobile'] ?? '') === $cmobile) return true;
    return false;
};

if ($orderId !== '') {
    foreach ($orders as $o) {
        if (($o['orderId'] ?? '') === $orderId) {
            if (!$belongsToCustomer($o)) {
                jsonResponse(['error' => 'Forbidden: You do not have access to this order.'], 403);
            }
            jsonResponse(['success' => true, 'order' => $enrichOrder($o)]);
        }
    }
    jsonResponse(['error' => 'Order not found.'], 404);
}

$mine = array_values(array_filter($orders, $belongsToCustomer));
$mine = array_map($enrichOrder, array_reverse($mine));
jsonResponse(['success' => true, 'customer' => $customer, 'orders' => $mine]);
