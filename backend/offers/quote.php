<?php
/**
 * ============================================================================
 * CART QUOTE + COUPON CHECK  (POST JSON)
 *   { "items": [{"id": "...", "qty": 1}, ...], "couponCode": "OPTIONAL" }
 * Returns the server-calculated prices, applied offers and coupon result.
 * Prices sent by the browser are ignored — only product ids and quantities are used.
 * ============================================================================
 */
require_once __DIR__ . '/../lib/security.php';
require_once __DIR__ . '/../lib/offers.php';
require_once __DIR__ . '/../lib/first_order.php';
startSecureSession();

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    jsonResponse(['ok' => false, 'error' => 'POST required.'], 405);
}

$in = readJsonInput();
$items = is_array($in['items'] ?? null) ? array_slice($in['items'], 0, 100) : [];
$code = normalizeCouponCode((string)($in['couponCode'] ?? ''));

// Throttle failed coupon attempts: 15 failures per 10 minutes per visitor session.
$now = time();
$fails = array_values(array_filter((array)($_SESSION['coupon_fails'] ?? []), fn($t) => $t > $now - 600));
if ($code !== '' && count($fails) >= 15) {
    jsonResponse(['ok' => false, 'error' => 'Too many incorrect codes. Please wait a few minutes and try again.'], 429);
}

$quote = priceCart($items, $code);
// Separate first-order welcome offer (Main Admin → First Order Offer)
require_once __DIR__ . '/../lib/membership_pricing.php';
$quote = applyCustomerDiscounts($quote, currentCustomer()); // + Silver/Gold membership discount (final report §23)

if ($code !== '' && !$quote['coupon']['applied'] && $quote['coupon']['message'] === 'This code is invalid or has expired.') {
    $fails[] = $now;
}
$_SESSION['coupon_fails'] = $fails;

// Free shipping preview (final report §20/§24): normal courier charge first (unchanged rules), then one eligible subsidy.
$pin = preg_replace('/\D+/', '', (string)($in['pincode'] ?? ''));
$courierId = trim((string)($in['courierId'] ?? ''));
if (strlen($pin) === 6 && $courierId !== '' && !empty($quote['lines'])) {
    require_once __DIR__ . '/../courier/index.php';
    require_once __DIR__ . '/../lib/shipping_offers.php';
    $pmap = array_column(getStorage('products', []), null, 'id');
    $grams = 0.0;
    foreach ($quote['lines'] as $ql) $grams += parseProductWeightGrams($pmap[$ql['id']] ?? [], 100.0) * $ql['qty'];
    $calc = calculateCourierOptions($pin, round($grams, 4), $courierId, (string)($in['state'] ?? ''));
    $norm = normalizeCourierId($courierId);
    $cust = currentCustomer();
    // Part 2 §06: the result for EVERY serviceable courier, so checkout can show courier names only when shipping is free
    $quote['shippingOptions'] = [];
    foreach ((array)($calc['couriers'] ?? []) as $c) {
        if (empty($c['permitted'])) continue;
        $s = shippingSubsidyFor($quote, $cust, $c['id'], $pin, (float)$c['deliveryCharge']);
        $quote['shippingOptions'][] = ['courierId' => $c['id'], 'normal' => (float)$c['deliveryCharge'], 'payable' => (float)$s['payable'], 'free' => $s['amount'] > 0 && (float)$s['payable'] <= 0, 'offerName' => $s['name']];
        if ($c['id'] === $norm) {
            $quote['shipping'] = $s + ['courierId' => $c['id'], 'pincode' => $pin];
            unset($quote['shipping']['terms']);
        }
    }
}

jsonResponse($quote);
