<?php
/**
 * Membership discount at checkout (Final developer report §19 + §23)
 *  - Silver Shine / Gold Shine get their % off the CURRENT selling price (never MRP) while the membership is active.
 *  - Default: no stacking — the customer gets the best single eligible discount (welcome offer OR membership),
 *    and the membership discount is not combined with a coupon code. Admin → Shine Rewards → Membership can allow stacking.
 *  - Profit guard: a product gets the membership discount only when its landed cost + packing cost + payment fee
 *    still leave the admin minimum contribution, and the % is within the product's maximum discount.
 *    Products with missing cost data are not eligible; the checkout shows this clearly instead of silently reducing it.
 * The server recalculates everything; the browser never sends a discount amount.
 */
require_once __DIR__ . '/first_order.php';
require_once __DIR__ . '/rewards.php';

/** Profit-guard check for one product at a given discount %. Returns '' when OK, otherwise the reason. */
function memberProfitGuard(array $product, float $unitPrice, float $pct, array $s): string {
    if (empty($s['profitGuardEnabled'])) return '';
    $landed = (float)($product['landedCost'] ?? 0);
    if ($landed <= 0) return 'cost data missing';
    $maxDisc = (float)($product['maxDiscountPercent'] ?? 0);
    if ($maxDisc > 0 && $pct > $maxDisc + 1e-9) return 'above the maximum discount for this product';
    $after = $unitPrice * (1 - $pct / 100);
    $fee = $after * max(0, (float)($s['paymentFeePercent'] ?? 0)) / 100;
    $contribution = $after - $fee - $landed - max(0, (float)($product['packingCost'] ?? 0));
    $min = $after * max(0, (float)($s['minContributionPercent'] ?? 0)) / 100;
    return $contribution + 1e-6 >= $min ? '' : 'margin too low';
}

/** Applies the membership discount on top of $quote (order level, separate row). */
function applyMemberDiscountTo(array $quote, array $member, array $s, ?array $products = null): array {
    $pct = (float)$member['discountPercent'];
    // cost data lives in the private product_costs store (Products & Prices → landed / packing cost, max discount)
    $map = $products !== null ? array_column($products, null, 'id') : getStorage('product_costs', []);
    $discount = 0.0; $base = 0.0; $ineligible = [];
    foreach ($quote['lines'] as $l) {
        $why = memberProfitGuard($map[$l['id']] ?? [], (float)$l['unitPrice'], $pct, $s);
        if ($why !== '') { $ineligible[] = ['id' => $l['id'], 'name' => $l['name'], 'reason' => $why]; continue; }
        $base += (float)$l['lineTotal'];
    }
    $base = min($base, (float)$quote['total']);
    $discount = round($base * $pct / 100, 2);
    $label = $member['tierLabel'];
    $quote['member']['ineligible'] = $ineligible;
    if ($discount <= 0) {
        $quote['member']['message'] = $ineligible ? $label . ' discount is not available on these products.' : '';
        return $quote;
    }
    $quote['total'] = round(max(0, $quote['total'] - $discount), 2);
    $quote['totalDiscount'] = round(($quote['totalDiscount'] ?? 0) + $discount, 2);
    $quote['member'] = array_merge($quote['member'], [
        'applied' => true,
        'discount' => $discount,
        'message' => $label . ' member: ' . rtrim(rtrim(number_format($pct, 2), '0'), '.') . '% off'
            . ($ineligible ? ' (not available on ' . count($ineligible) . ' product' . (count($ineligible) > 1 ? 's' : '') . ')' : ''),
    ]);
    $quote['appliedOffers'][] = ['id' => 'membership', 'name' => $label . ' Member Discount', 'kind' => 'membership', 'activation' => 'auto', 'amount' => $discount];
    return $quote;
}

/** Welcome (first order) offer + membership discount, with the approved no-stacking default. */
function applyCustomerDiscounts(array $quote, ?array $customer): array {
    $withWelcome = applyFirstOrderOffer($quote, $customer);
    $withWelcome['member'] = ['applied' => false, 'eligible' => false, 'tier' => 'Shine Member', 'tierLabel' => 'Shine', 'percent' => 0, 'discount' => 0.0, 'message' => '', 'ineligible' => []];
    if (!$customer || empty($customer['id']) || empty($quote['lines'])) return $withWelcome;
    $s = rewardsSettings();
    if (empty($s['programEnabled'])) return $withWelcome;
    $m = rewardsMember((string)$customer['id'], $s);
    if ((float)$m['discountPercent'] <= 0) return $withWelcome;

    $info = ['applied' => false, 'eligible' => true, 'tier' => $m['tier'], 'tierLabel' => $m['tierLabel'], 'percent' => (float)$m['discountPercent'], 'discount' => 0.0, 'message' => '', 'ineligible' => []];
    $stack = !empty($s['memberDiscountStacking']);
    if (!$stack && !empty($quote['coupon']['applied'])) {
        $withWelcome['member'] = array_merge($info, ['message' => $m['tierLabel'] . ' discount is not combined with coupon codes.']);
        return $withWelcome;
    }
    if ($stack) {
        $withWelcome['member'] = $info;
        return applyMemberDiscountTo($withWelcome, $m, $s);
    }
    $plain = $quote;
    $plain['firstOrder'] = array_merge((array)($withWelcome['firstOrder'] ?? []), ['applied' => false, 'discount' => 0.0]);
    $plain['member'] = $info;
    $withMember = applyMemberDiscountTo($plain, $m, $s);
    // best single eligible discount for the customer
    if (!empty($withMember['member']['applied']) && $withMember['total'] < $withWelcome['total']) return $withMember;
    $withWelcome['member'] = array_merge($info, ['ineligible' => $withMember['member']['ineligible'] ?? [], 'message' => !empty($withWelcome['firstOrder']['applied']) ? 'Your welcome offer gives the better price on this order.' : ($withMember['member']['message'] ?? '')]);
    return $withWelcome;
}
