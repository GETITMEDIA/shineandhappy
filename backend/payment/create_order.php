<?php
require_once __DIR__ . '/../config.php';
initGloworaSession();
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/storage.php';
require_once __DIR__ . '/../lib/discount.php';
require_once __DIR__ . '/../courier/index.php';

$raw = file_get_contents('php://input');
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    $payload = $_POST;
}

// 1. Mandatory Login Check Before Checkout
$authUser = getAuthenticatedCustomer($payload);
if (!$authUser) {
    http_response_code(401);
    echo json_encode([
        'authenticated' => false,
        'error' => 'Please log in to continue with your checkout.'
    ]);
    exit;
}

// 2. Validate Customer, Shipping Address & Delivery Information
$customerName = trim($payload['fullName'] ?? $authUser['name'] ?? '');
$customerEmail = strtolower(trim($payload['email'] ?? $authUser['email'] ?? ''));
$customerMobile = preg_replace('/\D+/', '', $payload['mobile'] ?? $authUser['mobile'] ?? '');

$house = trim($payload['house'] ?? '');
$street = trim($payload['street'] ?? '');
$city = trim($payload['city'] ?? '');
$district = trim($payload['district'] ?? $city);
$postOffice = trim($payload['postOffice'] ?? '');
$state = trim($payload['state'] ?? '');
$pincode = preg_replace('/\D+/', '', $payload['pincode'] ?? '');
$country = trim($payload['country'] ?? 'India');
$orderNotes = trim($payload['orderNotes'] ?? '');
$selectedCourierId = trim($payload['selectedCourier'] ?? '');

if ($customerName === '' || !filter_var($customerEmail, FILTER_VALIDATE_EMAIL) || !preg_match('/^[6-9]\d{9}$/', $customerMobile)) {
    http_response_code(400);
    echo json_encode(['error' => 'Please provide valid customer Full Name, Email Address, and 10-digit Mobile Number.']);
    exit;
}

if ($house === '' || $street === '' || $city === '' || ($state === '' && strlen($pincode) !== 6)) {
    http_response_code(400);
    echo json_encode(['error' => 'Please complete all Shipping Address fields including House/Building, Street/Area, City, State, and valid 6-digit PIN Code.']);
    exit;
}

if ($selectedCourierId === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Please select one of the permitted courier services for your delivery state.']);
    exit;
}

// 3. Server-Side Cart & Price Verification (Never trust browser prices/totals)
//    All offers (automatic + coupon code) are calculated by the offers engine.
require_once __DIR__ . '/../lib/offers.php';
require_once __DIR__ . '/../lib/first_order.php';
$catalog = getStorage('products', []);
$catalogMap = [];
foreach ($catalog as $prod) {
    $catalogMap[$prod['id']] = $prod;
}

$requestedItems = $payload['items'] ?? ($_SESSION['glowora_cart'] ?? []);
if (!is_array($requestedItems) || count($requestedItems) === 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Your shopping cart is empty. Please add products before proceeding to payment.']);
    exit;
}

$couponCode = normalizeCouponCode((string)($payload['couponCode'] ?? ''));
$quote = priceCart($requestedItems, $couponCode, $catalog);

if (!empty($quote['invalidItems'])) {
    $names = [];
    foreach ($quote['invalidItems'] as $badId) {
        $names[] = $catalogMap[$badId]['name'] ?? $badId;
    }
    http_response_code(400);
    echo json_encode(['error' => 'These items are no longer available. Please remove them from your cart: ' . implode(', ', $names), 'invalidItems' => $quote['invalidItems']]);
    exit;
}
// Separate first-order welcome offer (Main Admin → First Order Offer)
require_once __DIR__ . '/../lib/membership_pricing.php';
$quote = applyCustomerDiscounts($quote, $authUser); // + Silver/Gold membership discount (final report §23)

if ($couponCode !== '' && empty($quote['coupon']['applied'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Coupon ' . $couponCode . ': ' . ($quote['coupon']['message'] ?: 'This code cannot be used.'), 'couponError' => true]);
    exit;
}

$activeDiscount = getActiveGlobalDiscount();
$verifiedItems = [];
$totalWeightGrams = 0;
foreach ($quote['lines'] as $ql) {
    $dbProd = $catalogMap[$ql['id']];
    $unitWeight = parseProductWeightGrams($dbProd, 100.0);
    $lineWeight = round($unitWeight * $ql['qty'], 4);
    $totalWeightGrams = round($totalWeightGrams + $lineWeight, 4);
    $verifiedItems[] = [
        'id' => $ql['id'],
        'name' => $ql['name'],
        'image' => $ql['image'],
        'mrp' => $ql['mrp'],
        'originalPrice' => $ql['basePrice'],
        'price' => $ql['unitPrice'],
        'discountPercent' => $ql['basePrice'] > 0 ? round($ql['unitDiscount'] / $ql['basePrice'] * 100, 1) : 0,
        'discountAmount' => $ql['unitDiscount'],
        'offerName' => trim(($ql['offer']['name'] ?? '') . (!empty($ql['firstOrderUnitDiscount']) ? ' + First Order Offer' : ''), ' +') ?: null,
        'qty' => $ql['qty'],
        'lineTotal' => $ql['lineTotal'],
        'weightGrams' => $unitWeight,
        'lineWeightGrams' => $lineWeight
    ];
}
// Product subtotal = amount payable for products after ALL offers (product, combo, order-total, coupon)
$productSubtotal = round($quote['total'], 2);
$totalSavings = round($quote['totalDiscount'], 2);
$appliedOffers = $quote['appliedOffers'];
$priceBreakdown = [
    'itemsSubtotal' => $quote['baseSubtotal'],
    'productDiscount' => $quote['productDiscount'],
    'combos' => $quote['combos'],
    'comboDiscount' => $quote['comboDiscount'],
    'cartOffer' => $quote['cartOffer'],
    'cartDiscount' => $quote['cartDiscount'],
    'couponCode' => $quote['coupon']['applied'] ? $quote['coupon']['code'] : '',
    'couponDiscount' => $quote['coupon']['applied'] ? $quote['coupon']['discount'] : 0,
    'firstOrderDiscount' => !empty($quote['firstOrder']['applied']) ? $quote['firstOrder']['discount'] : 0,
    'firstOrderMode' => !empty($quote['firstOrder']['applied']) ? $quote['firstOrder']['mode'] : '',
    'memberTier' => !empty($quote['member']['applied']) ? $quote['member']['tierLabel'] : '',
    'memberDiscountPercent' => !empty($quote['member']['applied']) ? $quote['member']['percent'] : 0,
    'memberDiscount' => !empty($quote['member']['applied']) ? $quote['member']['discount'] : 0,
    'totalDiscount' => $quote['totalDiscount'],
    'productsPayable' => $quote['total'],
];

// 4. Server-Side Courier Charge Calculation from 700g Threshold & State-Wise Rules
$courierCalc = calculateCourierOptions($pincode, $totalWeightGrams, $selectedCourierId, $state);
if (empty($courierCalc['validPincode']) || isset($courierCalc['error'])) {
    http_response_code(400);
    echo json_encode(['error' => $courierCalc['error'] ?? 'Invalid PIN code or weight for courier calculation.']);
    exit;
}

$normSelectedCourier = normalizeCourierId($selectedCourierId);
$matchedCourier = null;
foreach ($courierCalc['couriers'] as $cOpt) {
    if ($cOpt['id'] === $normSelectedCourier || strcasecmp($cOpt['name'], $selectedCourierId) === 0 || strcasecmp($cOpt['shortName'], $selectedCourierId) === 0) {
        $matchedCourier = $cOpt;
        break;
    }
}

if (!$matchedCourier || !$matchedCourier['permitted']) {
    http_response_code(400);
    echo json_encode([
        'error' => "Selected courier is not permitted for {$courierCalc['detectedState']} (PIN {$pincode}). Please select an available courier."
    ]);
    exit;
}

$baseCourierCharge = intval($matchedCourier['baseCharge']);
$additionalWeightSlabs = intval($matchedCourier['additionalWeightSlabs'] ?? $courierCalc['additionalWeightSlabs'] ?? 0);
$additionalWeightCharge = intval($matchedCourier['additionalWeightCharge'] ?? 0);
$courierCharge = intval($matchedCourier['deliveryCharge']);
// Free shipping campaign / Silver-Gold shipping benefit (final report §20/§24):
// the normal courier charge above stays exactly as calculated; one eligible seller-funded subsidy is taken off it.
require_once __DIR__ . '/../lib/shipping_offers.php';
$normalCourierCharge = $courierCharge;
$shipOffer = shippingSubsidyFor($quote, $authUser, (string)$matchedCourier['id'], (string)$pincode, (float)$courierCharge);
$courierCharge = $shipOffer['payable'];
$priceBreakdown['normalCourierCharge'] = $normalCourierCharge;
$priceBreakdown['shippingSubsidy'] = $shipOffer['amount'];
$priceBreakdown['shippingOfferName'] = $shipOffer['amount'] > 0 ? $shipOffer['name'] : '';

// 4b. Shine Rewards — points redemption (validated & reserved server-side; never on shipping)
require_once __DIR__ . '/../lib/rewards.php';
$rwSettings = rewardsSettings();
$redeemRequested = max(0, intval($payload['redeemPoints'] ?? 0));
rewardsSync();
$rwPreview = rewardsCalc($productSubtotal, rewardsBalance($authUser['id'])['available'], $redeemRequested, $rwSettings);
if ($redeemRequested > 0 && (!$rwPreview['eligible'] || $redeemRequested > $rwPreview['maxUsable'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Shine Points: ' . ($rwPreview['reason'] ?: ('You can use up to ' . $rwPreview['maxUsable'] . ' points on this order.')), 'rewardsError' => true, 'rewards' => $rwPreview]);
    exit;
}
$rewardsPoints = $redeemRequested > 0 ? $rwPreview['applied'] : 0;
$rewardsDiscount = $redeemRequested > 0 ? $rwPreview['discount'] : 0.0;
$rwMember = rewardsMember($authUser['id'], $rwSettings);
$priceBreakdown['rewardsPoints'] = $rewardsPoints;
$priceBreakdown['rewardsDiscount'] = $rewardsDiscount;
$priceBreakdown['productsPayableAfterRewards'] = round($productSubtotal - $rewardsDiscount, 2);

$finalAmount = round($productSubtotal - $rewardsDiscount + $courierCharge, 2);
$amountInPaise = intval(round($finalAmount * 100));
$resolvedDistrict = $district !== '' ? $district : ($courierCalc['detectedDistrict'] ?? $city);
$resolvedPostOffice = $postOffice !== '' ? $postOffice : ($courierCalc['detectedPostOffice'] ?? '');
$resolvedState = $courierCalc['detectedState'] ?: $state;

// 5. Check for existing Pending order with identical cart & amount to prevent duplicate orders
$orders = getStorage('orders', []);
$settings = getStorage('settings', []);

// Resolve Razorpay credentials dynamically from settings.json with config.php fallback
$rzpKeyId = trim((string)($settings['razorpay']['keyId'] ?? ''));
if ($rzpKeyId === '' && defined('RAZORPAY_KEY_ID')) {
    $rzpKeyId = trim((string)RAZORPAY_KEY_ID);
}
$rzpSecret = trim((string)($settings['razorpay']['keySecret'] ?? ''));
if ($rzpSecret === '' && defined('RAZORPAY_KEY_SECRET')) {
    $rzpSecret = trim((string)RAZORPAY_KEY_SECRET);
}
$rzpMode = strtoupper(trim((string)($settings['razorpay']['mode'] ?? '')));
if ($rzpMode === '' && defined('RAZORPAY_MODE')) {
    $rzpMode = strtoupper(trim((string)RAZORPAY_MODE));
}
if ($rzpMode === '') {
    $rzpMode = (strpos($rzpKeyId, 'rzp_live_') === 0) ? 'LIVE' : 'TEST';
}

$cartFingerprint = md5(json_encode([
    'cid' => $authUser['id'],
    'items' => $verifiedItems,
    'courier' => $matchedCourier['id'],
    'pincode' => $pincode,
    'finalAmount' => $finalAmount,
    'redeemPoints' => $rewardsPoints
]));
// Part 2 appendix 2: the welcome discount cannot be used by two different checkouts at the same time
if (!empty($quote['firstOrder']['applied'])) {
    require_once __DIR__ . '/../lib/first_order.php';
    $heldBy = firstOrderReservedBy($authUser, $cartFingerprint);
    if ($heldBy) {
        http_response_code(409);
        echo json_encode(['error' => 'Your first-order welcome offer is reserved for a payment that is still in progress (order ' . $heldBy . '). Please complete or cancel that payment, or try again in a few minutes.']);
        exit;
    }
}


foreach ($orders as $existingOrd) {
    if (($existingOrd['paymentStatus'] ?? '') === 'Pending' &&
        ($existingOrd['cartFingerprint'] ?? '') === $cartFingerprint &&
        !empty($existingOrd['razorpayOrderId']) &&
        (time() - strtotime($existingOrd['createdAt'] ?? 'now')) < 600) {
        echo json_encode([
            'success' => true,
            'reusedPendingOrder' => true,
            'orderId' => $existingOrd['orderId'],
            'razorpayOrderId' => $existingOrd['razorpayOrderId'],
            'razorpayKeyId' => $rzpKeyId,
            'razorpayMode' => $rzpMode,
            'isRazorpayLiveConfigured' => true,
            'amount' => $finalAmount,
            'amountInPaise' => $amountInPaise,
            'currency' => RAZORPAY_CURRENCY,
            'productSubtotal' => $productSubtotal,
            'rewardsPoints' => $rewardsPoints,
            'rewardsDiscount' => $rewardsDiscount,
            'baseCourierCharge' => $baseCourierCharge,
            'additionalWeightSlabs' => $additionalWeightSlabs,
            'additionalWeightCharge' => $additionalWeightCharge,
            'courierCharge' => $courierCharge,
            'totalWeightGrams' => $totalWeightGrams,
            'totalWeightKg' => gramsToKg($totalWeightGrams),
            'deliveryState' => $resolvedState,
            'selectedCourier' => $matchedCourier['name'],
            'customer' => $existingOrd['customer']
        ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }
}

// 6. Create Razorpay Order via Official Razorpay Orders API
$orderId = 'GLW-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
$razorpayOrderId = '';

if ($rewardsPoints > 0) {
    $rwRes = rewardsReserveForOrder($authUser['id'], $orderId, $productSubtotal, $rewardsPoints);
    if (empty($rwRes['ok'])) {
        http_response_code(409);
        echo json_encode(['error' => 'Shine Points: ' . ($rwRes['error'] ?? 'Could not reserve points.'), 'rewardsError' => true]);
        exit;
    }
}

if ($rzpKeyId === '' || $rzpSecret === '') {
    if ($rewardsPoints > 0) rewardsReleaseOrder($orderId, 'Payment gateway not configured — points released');
    http_response_code(500);
    echo json_encode(['error' => 'Razorpay API credentials are not configured in settings.json or backend/config.php.']);
    exit;
}

$rzpOrderPayload = json_encode([
    'amount' => $amountInPaise,
    'currency' => RAZORPAY_CURRENCY,
    'receipt' => $orderId,
    'notes' => [
        'glowora_order_id' => $orderId,
        'customer_name' => $customerName,
        'customer_email' => $customerEmail,
        'customer_mobile' => $customerMobile,
        'courier' => $matchedCourier['name'],
        'weight_grams' => $totalWeightGrams
    ]
]);

$ch = curl_init('https://api.razorpay.com/v1/orders');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_USERPWD, $rzpKeyId . ':' . $rzpSecret);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
curl_setopt($ch, CURLOPT_POSTFIELDS, $rzpOrderPayload);
curl_setopt($ch, CURLOPT_TIMEOUT, 12);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);

$rzpResponse = @curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode >= 200 && $httpCode < 300 && $rzpResponse) {
    $rzpData = json_decode($rzpResponse, true);
    $razorpayOrderId = $rzpData['id'] ?? '';
} elseif (!empty($payload['_offline_test_mode']) && PHP_SAPI === 'cli') {
    $razorpayOrderId = 'order_test_' . substr(md5($orderId . $rzpKeyId), 0, 14);
}
if ($razorpayOrderId === '') {
    if ($rewardsPoints > 0) rewardsReleaseOrder($orderId, 'Payment gateway unreachable — points released');
    // Never take a payment without a Razorpay order: the order id is what the payment signature is checked against
    http_response_code(502);
    echo json_encode(['error' => 'Payment gateway is not reachable right now. Please try again in a minute.']);
    exit;
}

$fullAddressParts = array_filter([
    $house,
    $street,
    $resolvedPostOffice !== '' ? "PO: {$resolvedPostOffice}" : '',
    $city,
    ($resolvedDistrict !== '' && strcasecmp($resolvedDistrict, $city) !== 0) ? "Dist: {$resolvedDistrict}" : '',
    "{$resolvedState} - {$pincode}",
    $country
]);
$formattedFullAddress = implode(', ', $fullAddressParts);

// 7. Save Pending Order in data/orders.json
$newOrder = [
    'orderId' => $orderId,
    'cartFingerprint' => $cartFingerprint,
    'customerId' => $authUser['id'],
    'customer' => [
        'name' => $customerName,
        'email' => $customerEmail,
        'mobile' => $customerMobile
    ],
    'shippingAddress' => [
        'house' => $house,
        'street' => $street,
        'city' => $city,
        'district' => $resolvedDistrict,
        'postOffice' => $resolvedPostOffice,
        'state' => $resolvedState,
        'enteredState' => $state,
        'pincode' => $pincode,
        'country' => $country
    ],
    'deliveryInfo' => [
        'shippingFrom' => $courierCalc['origin'],
        'shippingTo' => "{$city}, {$resolvedState} ({$pincode})",
        'deliveryAddress' => $formattedFullAddress,
        'orderNotes' => $orderNotes
    ],
    'productIds' => array_column($verifiedItems, 'id'),
    'productNames' => array_column($verifiedItems, 'name'),
    'productImages' => array_column($verifiedItems, 'image'),
    'productPrices' => array_column($verifiedItems, 'price'),
    'quantities' => array_column($verifiedItems, 'qty'),
    'items' => $verifiedItems,
    'totalWeightGrams' => $totalWeightGrams,
    'totalWeightKg' => gramsToKg($totalWeightGrams),
    'selectedCourier' => [
        'id' => $matchedCourier['id'],
        'name' => $matchedCourier['name'],
        'shortName' => $matchedCourier['shortName'] ?? $matchedCourier['name'],
        'trackingUrl' => $matchedCourier['trackingUrl'],
        'baseCharge' => $baseCourierCharge,
        'additionalWeightSlabs' => $additionalWeightSlabs,
        'additionalWeightCharge' => $additionalWeightCharge,
        'totalCourierCharge' => $courierCharge
    ],
    'selectedCourierId' => $matchedCourier['id'],
    'selectedCourierName' => $matchedCourier['name'],
    'actualCourierId' => $matchedCourier['id'],
    'actualCourierName' => $matchedCourier['name'],
    'agentAcceptanceStatus' => 'Pending',
    'baseCourierCharge' => $baseCourierCharge,
    'additionalWeightSlabs' => $additionalWeightSlabs,
    'additionalWeightCharge' => $additionalWeightCharge,
    'courierCharge' => $courierCharge,
    'totalCourierCharge' => $courierCharge,
    'normalCourierCharge' => $normalCourierCharge,
    'shippingOffer' => $shipOffer['amount'] > 0 ? ['id' => $shipOffer['id'], 'name' => $shipOffer['name'], 'source' => $shipOffer['source'], 'subsidy' => $shipOffer['amount']] : null,
    'productSubtotal' => $productSubtotal,
    'totalSavings' => $totalSavings,
    'discountApplied' => $appliedOffers ? [
        'campaignId' => $appliedOffers[0]['id'],
        'campaignName' => implode(' + ', array_column($appliedOffers, 'name')),
        'discountPercent' => !empty($activeDiscount['active']) ? $activeDiscount['discountPercent'] : 0,
        'savings' => $totalSavings
    ] : null,
    'appliedOffers' => $appliedOffers,
    'couponCode' => $priceBreakdown['couponCode'],
    'priceBreakdown' => $priceBreakdown,
    'rewards' => [
        'redeemPoints' => $rewardsPoints,
        'redeemValue' => $rewardsDiscount,
        'earnRate' => $rwMember['earnPer100'],
        'tier' => $rwMember['tier'],
        'estimatedEarn' => rewardsPointsFor($productSubtotal - $rewardsDiscount, (int)$rwMember['earnPer100']),
    ],
    'finalAmount' => $finalAmount,
    'razorpayOrderId' => $razorpayOrderId,
    'razorpayPaymentId' => null,
    'razorpaySignature' => null,
    'razorpayMode' => $rzpMode,
    'paymentStatus' => 'Pending',
    'orderStatus' => 'Awaiting Payment',
    'trackingId' => null,
    'shippingDate' => null,
    'expectedDeliveryDate' => null,
    'currentLocation' => $courierCalc['origin'],
    'deliveryNotes' => '',
    'courierProofImage' => null,
    'packageImage' => null,
    'createdAt' => date('c'),
    'updatedAt' => date('c'),
    'emailNotificationStatus' => null,
    'whatsappNotificationStatus' => null
];

$orders[] = $newOrder;
saveStorage('orders', $orders);

// Return ONLY public Key ID and Order details (Key Secret is NEVER sent to browser)
echo json_encode([
    'success' => true,
    'orderId' => $orderId,
    'razorpayOrderId' => $razorpayOrderId,
    'razorpayKeyId' => $rzpKeyId,
    'razorpayMode' => $rzpMode,
    'isRazorpayLiveConfigured' => true,
    'amount' => $finalAmount,
    'amountInPaise' => $amountInPaise,
    'currency' => RAZORPAY_CURRENCY,
    'productSubtotal' => $productSubtotal,
    'rewardsPoints' => $rewardsPoints,
    'rewardsDiscount' => $rewardsDiscount,
    'baseCourierCharge' => $baseCourierCharge,
    'additionalWeightSlabs' => $additionalWeightSlabs,
    'additionalWeightCharge' => $additionalWeightCharge,
    'courierCharge' => $courierCharge,
    'totalWeightGrams' => $totalWeightGrams,
    'totalWeightKg' => gramsToKg($totalWeightGrams),
    'deliveryState' => $resolvedState,
    'selectedCourier' => $matchedCourier['name'],
    'customer' => $newOrder['customer']
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
