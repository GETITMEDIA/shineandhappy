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
require_once __DIR__ . '/../lib/whatsapp.php';
require_once __DIR__ . '/../lib/mailer.php';
require_once __DIR__ . '/../lib/courier_api.php';
require_once __DIR__ . '/../notifications/dispatcher.php';

$raw = file_get_contents('php://input');
$payload = json_decode($raw, true);
if (!is_array($payload)) {
    $payload = $_POST;
}

$orderId = trim($payload['orderId'] ?? '');
$razorpayOrderId = trim($payload['razorpay_order_id'] ?? '');
$razorpayPaymentId = trim($payload['razorpay_payment_id'] ?? '');
$razorpaySignature = trim($payload['razorpay_signature'] ?? '');
$paymentEventStatus = trim($payload['status'] ?? 'success'); // 'success', 'failed', 'cancelled'

$orders = getStorage('orders', []);

$orderIndex = -1;
foreach ($orders as $idx => $ord) {
    if (($orderId !== '' && $ord['orderId'] === $orderId) ||
        ($razorpayOrderId !== '' && $ord['razorpayOrderId'] === $razorpayOrderId)) {
        $orderIndex = $idx;
        break;
    }
}

if ($orderIndex < 0) {
    http_response_code(404);
    echo json_encode(['error' => 'Order not found for payment verification.']);
    exit;
}

$targetOrder = &$orders[$orderIndex];

// Prevent duplicate payment processing / replay callbacks
if (($targetOrder['paymentStatus'] ?? '') === 'Paid') {
    if (empty($targetOrder['notificationsDispatched'])) {
        try {
            $targetOrder['whatsappNotificationStatus'] = dispatchTripleWhatsAppOrderCreated($targetOrder);
            $targetOrder['emailNotificationStatus'] = dispatchOrderEmails($targetOrder);
            $targetOrder['notificationsDispatched'] = true;
            $targetOrder['notificationsDispatchedAt'] = date('c');
            saveStorage('orders', $orders);
        } catch (\Throwable $ex) {
            // Keep order saved even if notification provider fails
        }
    }
    echo json_encode([
        'success' => true,
        'duplicateCallback' => true,
        'message' => 'Payment was already verified for this order. Duplicate processing prevented.',
        'order' => $targetOrder
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

// Handle Cancelled or Failed Payment Events (NO paid-order notifications)
if ($paymentEventStatus === 'cancelled' || $paymentEventStatus === 'failed') {
    $targetOrder['paymentStatus'] = ($paymentEventStatus === 'cancelled') ? 'Cancelled' : 'Failed';
    $targetOrder['orderStatus'] = 'Payment ' . $targetOrder['paymentStatus'];
    $targetOrder['updatedAt'] = date('c');
    saveStorage('orders', $orders);
    // Shine Rewards: release any points reserved for this unpaid order
    require_once __DIR__ . '/../lib/rewards.php';
    try { rewardsReleaseOrder($targetOrder['orderId'], 'Payment ' . strtolower($targetOrder['paymentStatus']) . ' — points released'); } catch (\Throwable $ex) {}

    http_response_code(400);
    echo json_encode([
        'success' => false,
        'paymentStatus' => $targetOrder['paymentStatus'],
        'error' => "Payment {$targetOrder['paymentStatus']}. Your cart items have been preserved so you can retry payment.",
        'order' => $targetOrder
    ]);
    exit;
}

// Resolve Razorpay Key Secret from settings.json with config.php fallback
$settings = getStorage('settings', []);
$rzpSecret = trim((string)($settings['razorpay']['keySecret'] ?? ''));
if ($rzpSecret === '' && defined('RAZORPAY_KEY_SECRET')) {
    $rzpSecret = trim((string)RAZORPAY_KEY_SECRET);
}

// Verify Razorpay HMAC-SHA256 Signature on the Server (when razorpayOrderId is present)
if ($razorpayPaymentId === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Missing Razorpay payment ID.']);
    exit;
}

if (!empty($targetOrder['razorpayOrderId'])) {
    if ($razorpayOrderId === '' || $razorpaySignature === '') {
        http_response_code(400);
        echo json_encode(['error' => 'Missing Razorpay payment signature parameters.']);
        exit;
    }
    $expectedSignature = hash_hmac('sha256', $targetOrder['razorpayOrderId'] . '|' . $razorpayPaymentId, $rzpSecret);
    if (!hash_equals($expectedSignature, $razorpaySignature)) {
        $targetOrder['paymentStatus'] = 'Signature Verification Failed';
        $targetOrder['orderStatus'] = 'Payment Verification Failed';
        $targetOrder['updatedAt'] = date('c');
        saveStorage('orders', $orders);

        http_response_code(400);
        echo json_encode([
            'success' => false,
            'error' => 'Razorpay payment signature verification failed.'
        ]);
        exit;
    }
} else {
    // Orders without a Razorpay order id cannot be verified by signature: never mark them paid from the browser
    http_response_code(400);
    echo json_encode(['error' => 'This order cannot be verified. Please place the order again.']);
    exit;
}

// Mark Order as Paid after successful signature verification
$targetOrder['razorpayPaymentId'] = $razorpayPaymentId;
$targetOrder['razorpaySignature'] = $razorpaySignature;
$targetOrder['paymentStatus'] = 'Paid';
$targetOrder['orderStatus'] = 'New';
$targetOrder['agentAcceptanceStatus'] = 'Pending';
$targetOrder['paidAt'] = date('c');
$targetOrder['updatedAt'] = date('c');
// Count this paid order against its offers / coupon usage limits (once per order)
require_once __DIR__ . '/../lib/offers.php';
recordOfferUsageForOrder($targetOrder);
require_once __DIR__ . '/../lib/shipping_offers.php';
recordShippingOfferUsageForOrder($targetOrder); // free shipping campaign usage (final report §24)
// Reduce product stock (once per order) + low-stock alerts for the Main Admin
require_once __DIR__ . '/../lib/stock_alerts.php';
stockDeductForOrder($targetOrder);

// Record verified payment in /backend/storage/payments.json
$payments = getStorage('payments', []);
$payments[] = [
    'paymentId' => $razorpayPaymentId,
    'orderId' => $targetOrder['orderId'],
    'razorpayOrderId' => $targetOrder['razorpayOrderId'] ?? '',
    'customerId' => $targetOrder['customerId'] ?? '',
    'customerName' => $targetOrder['customer']['name'] ?? '',
    'amount' => $targetOrder['finalAmount'] ?? 0,
    'currency' => 'INR',
    'method' => 'Razorpay',
    'status' => 'Paid',
    'verifiedAt' => date('c'),
];
saveStorage('payments', $payments);

// Append initial 2 timeline milestones to /backend/storage/tracking.json
appendOrderTrackingStep($targetOrder['orderId'], 'Order Placed', $targetOrder['shippingAddress']['city'] ?? 'Online Store', 'Order placed by customer via checkout.', '', 'System');
appendOrderTrackingStep($targetOrder['orderId'], 'Payment Successful', 'Razorpay Gateway', "Payment verified (Ref: {$razorpayPaymentId}).", '', 'Razorpay Server Verification');

// Trigger WhatsApp (Customer, Owner 1, Owner 2, Agent) + Emails (Customer, Owner)
// Wrapped safely so notification failures never lose a verified paid order
$waSummary = [];
$emailSummary = [];
if (empty($targetOrder['notificationsDispatched'])) {
    try {
        $waSummary = dispatchTripleWhatsAppOrderCreated($targetOrder);
    } catch (\Throwable $ex) {
        $waSummary = ['error' => $ex->getMessage()];
    }
    try {
        $emailSummary = dispatchOrderEmails($targetOrder);
    } catch (\Throwable $ex) {
        $emailSummary = ['error' => $ex->getMessage()];
    }
    $targetOrder['whatsappNotificationStatus'] = $waSummary;
    $targetOrder['whatsappDirectUrls'] = $waSummary['directUrls'] ?? (function_exists('buildOrderWhatsAppInfo') ? buildOrderWhatsAppInfo($targetOrder) : []);
    $targetOrder['emailNotificationStatus'] = $emailSummary;
    $targetOrder['notificationsDispatched'] = true;
    $targetOrder['notificationsDispatchedAt'] = date('c');
}

// Save updated order with file locking across /backend/storage/orders.json & /data/orders.json
saveStorage('orders', $orders);

// Shine Rewards: commit redeemed points & create pending earned points for this paid order
require_once __DIR__ . '/../lib/rewards.php';
try { rewardsCommitOrder($targetOrder); } catch (\Throwable $ex) { error_log('rewards commit: ' . $ex->getMessage()); }

// Clear server-side cart ONLY after successful payment verification
$_SESSION['glowora_cart'] = [];
$cartFile = __DIR__ . '/../../data/cart.json';
@file_put_contents($cartFile, json_encode([], JSON_PRETTY_PRINT));

echo json_encode([
    'success' => true,
    'message' => 'Payment verified and order confirmed!',
    'order' => $targetOrder,
    'notifications' => [
        'whatsapp' => $waSummary,
        'email' => $emailSummary,
    ]
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
