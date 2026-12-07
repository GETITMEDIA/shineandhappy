<?php
/**
 * ============================================================================
 * RAZORPAY SERVER-TO-SERVER WEBHOOK HANDLER
 * Verifies X-Razorpay-Signature, updates order & payment records, and dispatches
 * WhatsApp (Customer, Owner 1, Owner 2) + Email (Customer, Owner) idempotently.
 * ============================================================================
 */

require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/storage.php';
require_once __DIR__ . '/../lib/whatsapp.php';
require_once __DIR__ . '/../lib/mailer.php';
require_once __DIR__ . '/../lib/courier_api.php';

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}

$rawBody = file_get_contents('php://input');
$sigHeader = $_SERVER['HTTP_X_RAZORPAY_SIGNATURE'] ?? '';

$settings = getStorage('settings', []);
$webhookSecret = trim((string)($settings['razorpay']['webhookSecret'] ?? ''));
if ($webhookSecret === '') {
    $webhookSecret = trim((string)($settings['razorpay']['keySecret'] ?? ''));
}
if ($webhookSecret === '' && defined('RAZORPAY_WEBHOOK_SECRET')) {
    $webhookSecret = trim((string)RAZORPAY_WEBHOOK_SECRET);
}
if ($webhookSecret === '' && defined('RAZORPAY_KEY_SECRET')) {
    $webhookSecret = trim((string)RAZORPAY_KEY_SECRET);
}

if ($webhookSecret === '' || $sigHeader === '') {
    http_response_code(400);
    echo json_encode(['error' => 'Missing webhook signature or secret.']);
    exit;
}

$expectedSig = hash_hmac('sha256', $rawBody, $webhookSecret);
if (!hash_equals($expectedSig, $sigHeader)) {
    http_response_code(401);
    echo json_encode(['error' => 'Invalid Razorpay webhook signature.']);
    exit;
}

$eventData = json_decode($rawBody, true);
if (!is_array($eventData)) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid JSON webhook payload.']);
    exit;
}

$event = $eventData['event'] ?? '';
$paymentEntity = $eventData['payload']['payment']['entity'] ?? [];
$orderEntity = $eventData['payload']['order']['entity'] ?? [];

$razorpayPaymentId = trim((string)($paymentEntity['id'] ?? ''));
$razorpayOrderId = trim((string)($paymentEntity['order_id'] ?? ($orderEntity['id'] ?? '')));
$receiptOrderId = trim((string)($orderEntity['receipt'] ?? ($paymentEntity['notes']['orderId'] ?? '')));

$orders = getStorage('orders', []);
$orderIndex = -1;
foreach ($orders as $idx => $ord) {
    if (($receiptOrderId !== '' && ($ord['orderId'] ?? '') === $receiptOrderId) ||
        ($razorpayOrderId !== '' && ($ord['razorpayOrderId'] ?? '') === $razorpayOrderId)) {
        $orderIndex = $idx;
        break;
    }
}

if ($orderIndex < 0) {
    http_response_code(200);
    echo json_encode(['success' => true, 'ignored' => true, 'reason' => 'Order not found for webhook event.']);
    exit;
}

$targetOrder = &$orders[$orderIndex];

if ($event === 'payment.failed') {
    if (($targetOrder['paymentStatus'] ?? '') !== 'Paid') {
        $targetOrder['paymentStatus'] = 'Failed';
        $targetOrder['orderStatus'] = 'Payment Failed';
        $targetOrder['updatedAt'] = date('c');
        saveStorage('orders', $orders);
    }
    echo json_encode(['success' => true, 'event' => $event, 'paymentStatus' => $targetOrder['paymentStatus']]);
    exit;
}

if ($event !== 'payment.captured' && $event !== 'order.paid') {
    echo json_encode(['success' => true, 'ignored' => true, 'event' => $event]);
    exit;
}

// Idempotency check: prevent duplicate notifications on duplicate webhook deliveries
if (($targetOrder['paymentStatus'] ?? '') === 'Paid' && !empty($targetOrder['notificationsDispatched'])) {
    echo json_encode([
        'success' => true,
        'duplicateWebhook' => true,
        'orderId' => $targetOrder['orderId'],
        'message' => 'Duplicate webhook ignored; notifications already dispatched.'
    ]);
    exit;
}

// The paid amount must match the order total (amounts are in paise)
$paidPaise = intval($paymentEntity['amount'] ?? ($orderEntity['amount_paid'] ?? ($orderEntity['amount'] ?? 0)));
$expectPaise = intval(round(floatval($targetOrder['finalAmount'] ?? 0) * 100));
if ($paidPaise > 0 && $expectPaise > 0 && $paidPaise !== $expectPaise) {
    $targetOrder['paymentStatus'] = 'Amount Mismatch';
    $targetOrder['orderStatus'] = 'Payment Review Needed';
    $targetOrder['updatedAt'] = date('c');
    saveStorage('orders', $orders);
    echo json_encode(['success' => true, 'flagged' => 'amount_mismatch']);
    exit;
}

if (($targetOrder['paymentStatus'] ?? '') !== 'Paid') {
    $targetOrder['razorpayPaymentId'] = $razorpayPaymentId ?: ($targetOrder['razorpayPaymentId'] ?? '');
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

    $payments = getStorage('payments', []);
    $payments[] = [
        'paymentId' => $targetOrder['razorpayPaymentId'],
        'orderId' => $targetOrder['orderId'],
        'razorpayOrderId' => $targetOrder['razorpayOrderId'] ?? $razorpayOrderId,
        'customerId' => $targetOrder['customerId'] ?? '',
        'customerName' => $targetOrder['customer']['name'] ?? '',
        'amount' => $targetOrder['finalAmount'] ?? 0,
        'currency' => 'INR',
        'method' => 'Razorpay Webhook',
        'status' => 'Paid',
        'verifiedAt' => date('c'),
    ];
    saveStorage('payments', $payments);

    appendOrderTrackingStep($targetOrder['orderId'], 'Payment Successful', 'Razorpay Webhook', "Payment verified via webhook (Ref: {$targetOrder['razorpayPaymentId']}).", '', 'Razorpay Webhook');
}

if (empty($targetOrder['notificationsDispatched'])) {
    try {
        $targetOrder['whatsappNotificationStatus'] = dispatchTripleWhatsAppOrderCreated($targetOrder);
    } catch (\Throwable $ex) {
        $targetOrder['whatsappNotificationStatus'] = ['error' => $ex->getMessage()];
    }
    try {
        $targetOrder['emailNotificationStatus'] = dispatchOrderEmails($targetOrder);
    } catch (\Throwable $ex) {
        $targetOrder['emailNotificationStatus'] = ['error' => $ex->getMessage()];
    }
    if (is_array($targetOrder['whatsappNotificationStatus']) && !empty($targetOrder['whatsappNotificationStatus']['directUrls'])) {
        $targetOrder['whatsappDirectUrls'] = $targetOrder['whatsappNotificationStatus']['directUrls'];
    } elseif (function_exists('buildOrderWhatsAppInfo')) {
        $targetOrder['whatsappDirectUrls'] = buildOrderWhatsAppInfo($targetOrder);
    }
    $targetOrder['notificationsDispatched'] = true;
    $targetOrder['notificationsDispatchedAt'] = date('c');
}

saveStorage('orders', $orders);

echo json_encode([
    'success' => true,
    'event' => $event,
    'orderId' => $targetOrder['orderId'],
    'notificationsDispatched' => true,
]);
