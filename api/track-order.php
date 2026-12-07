<?php
/**
 * ============================================================================
 * CUSTOMER TRACK MY ORDER API (/api/track-order.php)
 * Allows authenticated customers to search by Order ID or Tracking ID
 * (strictly scoped to their own orders) and returns actual tracking data
 * + live courier API response or official courier tracking link fallback.
 * ============================================================================
 */
require_once __DIR__ . '/../backend/lib/security.php';
require_once __DIR__ . '/../backend/lib/courier_api.php';
startSecureSession();

$customer = currentCustomer();
if (!$customer) {
    jsonResponse(['error' => 'Please log in to track your order.'], 401);
}

$rawQuery = trim($_GET['q'] ?? ($_GET['orderId'] ?? ($_GET['trackingId'] ?? '')));
if ($rawQuery === '') {
    jsonResponse(['error' => 'Please enter an Order ID, Tracking ID, or paste your Tracking Link.'], 400);
}

$cleanQuery = extractTrackingOrOrderId($rawQuery);

$orders = getStorage('orders', []);
$trackingAll = getStorage('tracking', []);

$cid = $customer['id'];
$cemail = strtolower($customer['email'] ?? '');
$cmobile = preg_replace('/\D+/', '', $customer['mobile'] ?? '');

$matchedOrder = null;
$belongsToOther = false;

foreach ($orders as $o) {
    $oid = (string)($o['orderId'] ?? '');
    $trk = (string)($o['trackingId'] ?? '');
    $isMatch = (strcasecmp($oid, $cleanQuery) === 0 || strcasecmp($oid, $rawQuery) === 0)
        || ($trk !== '' && (strcasecmp($trk, $cleanQuery) === 0 || strcasecmp($trk, $rawQuery) === 0));

    if ($isMatch) {
        $isOwner = (($o['customerId'] ?? '') === $cid)
            || ($cemail !== '' && strtolower($o['customer']['email'] ?? '') === $cemail)
            || ($cmobile !== '' && preg_replace('/\D+/', '', $o['customer']['mobile'] ?? '') === $cmobile);

        if (!$isOwner) {
            $belongsToOther = true;
            continue;
        }
        $matchedOrder = $o;
        break;
    }
}

if (!$matchedOrder && $belongsToOther) {
    jsonResponse(['error' => 'Forbidden: You can only track your own orders.'], 403);
}

if (!$matchedOrder) {
    jsonResponse(['error' => 'No order found matching that Order ID, Tracking ID, or Tracking Link.'], 404);
}

$oid = $matchedOrder['orderId'];
$courierId = $matchedOrder['actualCourierId'] ?? ($matchedOrder['selectedCourierId'] ?? ($matchedOrder['selectedCourier']['id'] ?? ''));
$courierName = $matchedOrder['actualCourierName'] ?? ($matchedOrder['selectedCourierName'] ?? ($matchedOrder['selectedCourier']['name'] ?? ''));
$trackingId = trim((string)($matchedOrder['trackingId'] ?? ''));

$courierTrack = [
    'liveApi' => false,
    'mode' => 'official_portal_fallback',
    'officialTrackingUrl' => '',
    'events' => [],
];

if ($trackingId !== '' && validateTrackingId($trackingId)) {
    $courierTrack = trackShipmentByCourier($courierId, $trackingId);
}

$savedHistory = $trackingAll[$oid] ?? [];
$history = !empty($courierTrack['events']) ? $courierTrack['events'] : $savedHistory;

// Determine detailed delivery location
$deliveryLocation = '';
if (!empty($matchedOrder['deliveryInfo']['deliveryAddress'])) {
    $deliveryLocation = $matchedOrder['deliveryInfo']['deliveryAddress'];
} elseif (!empty($matchedOrder['deliveryInfo']['shippingTo'])) {
    $deliveryLocation = $matchedOrder['deliveryInfo']['shippingTo'];
} elseif (!empty($matchedOrder['shippingAddress'])) {
    $addr = $matchedOrder['shippingAddress'];
    $parts = array_filter([
        $addr['house'] ?? '',
        $addr['street'] ?? '',
        $addr['city'] ?? '',
        ($addr['state'] ?? '') . (!empty($addr['pincode']) ? ' - ' . $addr['pincode'] : ''),
        $addr['country'] ?? 'India'
    ]);
    $deliveryLocation = implode(', ', $parts);
}

$currentLoc = $matchedOrder['currentLocation'] ?? '';
if ($currentLoc === '') {
    $currentLoc = 'Shine and Happy Dispatch Center, Tamil Nadu, India';
}

if (empty($history)) {
    $history = [
        [
            'status' => $matchedOrder['orderStatus'] ?? 'Order Placed',
            'location' => $currentLoc,
            'date' => substr($matchedOrder['createdAt'] ?? date('Y-m-d'), 0, 10),
            'time' => substr($matchedOrder['createdAt'] ?? date('c'), 11, 8),
            'description' => 'Current Status: ' . ($matchedOrder['orderStatus'] ?? 'Order Placed')
        ]
    ];
}

jsonResponse([
    'success' => true,
    'tracking' => [
        'orderId' => $oid,
        'courierId' => $courierId,
        'courierName' => $courierName ?: 'Assigned Courier',
        'trackingId' => $trackingId,
        'currentStatus' => $matchedOrder['orderStatus'] ?? 'Order Placed',
        'currentLocation' => $currentLoc,
        'deliveryLocation' => $deliveryLocation,
        'destinationCity' => $matchedOrder['shippingAddress']['city'] ?? '',
        'shippingFrom' => $matchedOrder['deliveryInfo']['shippingFrom'] ?? 'Shine and Happy (Greenlake Naturals), Tamil Nadu, India',
        'customerName' => $matchedOrder['customer']['name'] ?? 'Customer',
        'bookingDate' => $matchedOrder['shippingDate'] ?: substr($matchedOrder['createdAt'] ?? '', 0, 10),
        'shippingDate' => $matchedOrder['shippingDate'] ?: substr($matchedOrder['createdAt'] ?? '', 0, 10),
        'lastUpdatedDate' => $matchedOrder['updatedAt'] ?? ($matchedOrder['createdAt'] ?? ''),
        'expectedDeliveryDate' => $matchedOrder['expectedDeliveryDate'] ?: null,
        'officialTrackingUrl' => $courierTrack['officialTrackingUrl'] ?: buildCourierTrackingUrl($courierId, $trackingId),
        'trackingMode' => $courierTrack['mode'],
        'history' => $history,
        'items' => array_map(function ($it) {
            return [
                'name' => $it['name'] ?? 'Product',
                'qty' => $it['qty'] ?? 1,
                'price' => $it['price'] ?? 0,
                'image' => $it['image'] ?? ''
            ];
        }, $matchedOrder['items'] ?? [])
    ],
]);
