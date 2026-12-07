<?php
/**
 * ============================================================================
 * FIRST-ORDER WELCOME OFFER  (separate from the Offers & Coupons engine)
 * A logged-in customer who has never had a PAID order gets a discount on their
 * first order. Settings live in backend/storage/first_order_offer.json and are
 * edited in Main Admin → First Order Offer.
 *
 *   mode = "per_product" : X% off the price of EACH product in the cart
 *                          (each line's unit price is reduced by X%)
 *   mode = "order_total" : X% off the products total of the whole order
 *
 * It is applied AFTER the normal offers / coupon result from priceCart(), as a
 * separate step, so the existing offer logic is never changed.
 * ============================================================================
 */
require_once __DIR__ . '/storage.php';

function firstOrderDefaults(): array {
    return [
        'enabled' => false,
        'name' => 'Welcome Offer — First Order',
        'percent' => 10,
        'mode' => 'per_product',          // per_product | order_total
        'stackWithOffers' => true,        // false = skip lines that already have another offer
        'minOrder' => 0,                  // minimum products total (₹) to qualify, 0 = none
        'maxDiscount' => 0,               // cap in ₹ for the whole order, 0 = no cap
        'message' => 'Welcome! Enjoy 10% off on every product in your first order.',
        // Part 2 §02 / appendix 2
        'code' => 'WELCOME10',            // shown to the customer; applied automatically (never typed)
        'startAt' => '',                  // IST "Y-m-d\TH:i"; '' = immediately
        'endAt' => '',                    // '' = no expiry (permanent first-order campaign)
        'categoryIds' => [],              // eligible categories; empty = all products
        'excludeProductIds' => [],        // products that never get the welcome discount
        'showBadge' => true,              // rounded "Welcome offer · 10%" badge near prices for eligible customers
    ];
}

function loadFirstOrderOffer(): array {
    $saved = getStorage('first_order_offer', []);
    $cfg = array_merge(firstOrderDefaults(), is_array($saved) ? $saved : []);
    $cfg['enabled'] = !empty($cfg['enabled']);
    $cfg['percent'] = max(0, min(90, (float)$cfg['percent']));
    $cfg['mode'] = in_array($cfg['mode'], ['per_product', 'order_total'], true) ? $cfg['mode'] : 'per_product';
    $cfg['stackWithOffers'] = !empty($cfg['stackWithOffers']);
    $cfg['minOrder'] = max(0, (float)$cfg['minOrder']);
    $cfg['maxDiscount'] = max(0, (float)$cfg['maxDiscount']);
    $cfg['code'] = strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string)$cfg['code']));
    $cfg['categoryIds'] = array_values(array_filter(array_map('strval', (array)$cfg['categoryIds'])));
    $cfg['excludeProductIds'] = array_values(array_filter(array_map('strval', (array)$cfg['excludeProductIds'])));
    $cfg['showBadge'] = !empty($cfg['showBadge']);
    return $cfg;
}

function saveFirstOrderOffer(array $cfg): bool {
    return saveStorage('first_order_offer', array_merge(firstOrderDefaults(), $cfg));
}

/** True when this customer has no PAID order yet (matched by customer id or email). */
/** Is the welcome campaign switched on and inside its schedule (IST)? */
function firstOrderLive(array $cfg, ?int $now = null): bool {
    if (!$cfg['enabled'] || $cfg['percent'] <= 0) return false;
    $now = $now ?? time();
    $tz = new DateTimeZone('Asia/Kolkata');
    try {
        if ($cfg['startAt'] !== '' && (new DateTime($cfg['startAt'], $tz))->getTimestamp() > $now) return false;
        if ($cfg['endAt'] !== '' && (new DateTime($cfg['endAt'], $tz))->getTimestamp() <= $now) return false;
    } catch (Exception $e) { return false; }
    return true;
}

/** Does the welcome discount cover this order line (eligible categories / exclusions)? */
function firstOrderCoversLine(array $cfg, array $line): bool {
    if (in_array((string)$line['id'], $cfg['excludeProductIds'], true)) return false;
    if (!$cfg['categoryIds']) return true;
    static $catOf = null;
    if ($catOf === null) $catOf = array_column((array)getStorage('products', []), 'categoryId', 'id');
    return in_array((string)($catOf[$line['id']] ?? ''), $cfg['categoryIds'], true);
}

/**
 * Reservation (Part 2 appendix 2): while one checkout with the welcome discount is waiting for payment,
 * a second, different checkout cannot use it too. Failed / cancelled payments release it at once;
 * an unpaid checkout releases it after 20 minutes. Returns the order id holding the reservation, or null.
 */
function firstOrderReservedBy(?array $customer, string $exceptFingerprint = ''): ?string {
    if (!$customer || empty($customer['id'])) return null;
    foreach ((array)getStorage('orders', []) as $o) {
        if (!is_array($o) || ($o['paymentStatus'] ?? '') !== 'Pending') continue;
        if ((string)($o['customerId'] ?? '') !== (string)$customer['id']) continue;
        if ((float)($o['priceBreakdown']['firstOrderDiscount'] ?? 0) <= 0) continue;
        if (time() - strtotime((string)($o['createdAt'] ?? 'now')) >= 1200) continue;
        if ($exceptFingerprint !== '' && ($o['cartFingerprint'] ?? '') === $exceptFingerprint) continue;
        return (string)($o['orderId'] ?? '');
    }
    return null;
}

/** Public, customer-safe eligibility for the price badge (Part 2 §02). */
function firstOrderPublicState(?array $customer): array {
    $cfg = loadFirstOrderOffer();
    $eligible = firstOrderLive($cfg) && customerIsFirstTimeBuyer($customer);
    return [
        'eligible' => $eligible,
        'showBadge' => $eligible && $cfg['showBadge'],
        'code' => $eligible ? $cfg['code'] : '',
        'percent' => $eligible ? $cfg['percent'] : 0,
        'mode' => $cfg['mode'],
        'name' => $cfg['name'],
        'categoryIds' => $eligible ? $cfg['categoryIds'] : [],
        'excludeProductIds' => $eligible ? $cfg['excludeProductIds'] : [],
        'minOrder' => $cfg['minOrder'],
        'message' => $eligible ? $cfg['message'] : '',
    ];
}

function customerIsFirstTimeBuyer(?array $customer): bool {
    if (!$customer) return false;
    $cid = trim((string)($customer['id'] ?? ''));
    $email = strtolower(trim((string)($customer['email'] ?? '')));
    if ($cid === '' && $email === '') return false;
    foreach ((array)getStorage('orders', []) as $o) {
        if (!is_array($o) || ($o['paymentStatus'] ?? '') !== 'Paid') continue;
        if ($cid !== '' && (string)($o['customerId'] ?? '') === $cid) return false;
        if ($email !== '' && strtolower((string)($o['customer']['email'] ?? '')) === $email) return false;
    }
    return true;
}

/**
 * Apply the welcome offer to a priceCart() result. Returns the quote with
 * updated lines / totals and a "firstOrder" block describing what was applied.
 */
function applyFirstOrderOffer(array $quote, ?array $customer): array {
    $cfg = loadFirstOrderOffer();
    $quote['firstOrder'] = ['applied' => false, 'eligible' => false, 'name' => $cfg['name'], 'code' => $cfg['code'], 'percent' => $cfg['percent'], 'mode' => $cfg['mode'], 'discount' => 0.0, 'message' => ''];
    if (!firstOrderLive($cfg) || empty($quote['lines'])) return $quote;
    if (!customerIsFirstTimeBuyer($customer)) return $quote;
    $quote['firstOrder']['eligible'] = true;

    if ($cfg['minOrder'] > 0 && $quote['total'] < $cfg['minOrder']) {
        $quote['firstOrder']['message'] = 'Add ₹' . number_format($cfg['minOrder'] - $quote['total'], 2) . ' more to unlock your first-order offer.';
        return $quote;
    }

    $pct = $cfg['percent'] / 100;
    $discount = 0.0;

    if ($cfg['mode'] === 'per_product') {
        foreach ($quote['lines'] as &$l) {
            if (!$cfg['stackWithOffers'] && !empty($l['offer'])) continue;
            if (!firstOrderCoversLine($cfg, $l)) continue;
            $unitOff = round($l['unitPrice'] * $pct, 2);
            if ($unitOff <= 0) continue;
            $l['unitPrice'] = round($l['unitPrice'] - $unitOff, 2);
            $l['unitDiscount'] = round(($l['unitDiscount'] ?? 0) + $unitOff, 2);
            $l['lineTotal'] = round($l['unitPrice'] * $l['qty'], 2);
            $l['firstOrderUnitDiscount'] = $unitOff;
            $discount += $unitOff * $l['qty'];
        }
        unset($l);
    } else {
        $base = $quote['total'];
        if ($cfg['categoryIds'] || $cfg['excludeProductIds']) {
            $eligibleSum = 0.0;
            foreach ($quote['lines'] as $l) if (firstOrderCoversLine($cfg, $l)) $eligibleSum += $l['lineTotal'];
            $base = min($base, $eligibleSum);
        }
        if (!$cfg['stackWithOffers'] && !empty($quote['appliedOffers'])) $base = 0;
        $discount = round($base * $pct, 2);
    }

    if ($cfg['maxDiscount'] > 0 && $discount > $cfg['maxDiscount']) {
        // Cap reached: fall back to an order-level discount of exactly the cap
        if ($cfg['mode'] === 'per_product') {
            foreach ($quote['lines'] as &$l) {
                if (!empty($l['firstOrderUnitDiscount'])) {
                    $l['unitPrice'] = round($l['unitPrice'] + $l['firstOrderUnitDiscount'], 2);
                    $l['unitDiscount'] = round($l['unitDiscount'] - $l['firstOrderUnitDiscount'], 2);
                    $l['lineTotal'] = round($l['unitPrice'] * $l['qty'], 2);
                    unset($l['firstOrderUnitDiscount']);
                }
            }
            unset($l);
        }
        $discount = $cfg['maxDiscount'];
    }

    $discount = round($discount, 2);
    if ($discount <= 0) return $quote;

    $quote['total'] = round(max(0, $quote['total'] - $discount), 2);
    $quote['totalDiscount'] = round(($quote['totalDiscount'] ?? 0) + $discount, 2);
    $quote['firstOrder'] = array_merge($quote['firstOrder'], [
        'applied' => true,
        'discount' => $discount,
        'message' => $cfg['message'],
    ]);
    $quote['appliedOffers'][] = ['id' => 'first-order', 'name' => $cfg['name'], 'kind' => 'first_order', 'activation' => 'auto', 'amount' => $discount];
    return $quote;
}
