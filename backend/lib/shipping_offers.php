<?php
/**
 * FREE SHIPPING — Offers → Free Shipping Campaigns + Rewards → Membership Shipping Benefits
 * (Final developer report §20 and §24)
 *
 *  - The normal courier charge is calculated first, exactly as before (ml → g conversion, 700 g slab, courier rates unchanged).
 *  - Then ONE eligible seller-funded subsidy is taken off it (never applied twice). When several rules match,
 *    the winner is deterministic: highest priority, then the bigger subsidy, then the older rule.
 *  - Campaigns stay Draft until the owner publishes them. Silver and Gold shipping benefits are OFF at launch, each with its own switch.
 *  - Times are entered in IST and stored in UTC. Usage is counted once per paid order.
 *  - Profit guard (when ON in Shine Rewards → Membership): a rule is skipped when the order would leave less than the
 *    minimum contribution after costs, fees and the shipping subsidy. A rule cannot be published while products it covers have no cost data.
 */
require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/first_order.php';

const SHIP_TZ = 'Asia/Kolkata';

function shippingOffersDefault(): array {
    $tier = ['enabled' => false, 'mode' => 'unlimited', 'minSpend' => 0, 'minQty' => 0, 'productIds' => [], 'categoryIds' => [],
             'couriers' => [], 'pinPrefixes' => [], 'subsidyCap' => 0, 'usageLimit' => 0, 'usageCount' => 0, 'priority' => 10,
             'startAt' => '', 'endAt' => '', 'noExpiry' => true, 'terms' => ''];
    return ['campaigns' => [], 'membership' => ['silver' => $tier, 'gold' => $tier]];
}

function loadShippingOffers(): array {
    $d = getStorage('shipping_offers', []);
    $def = shippingOffersDefault();
    $d = is_array($d) ? $d : [];
    $d['campaigns'] = array_values(array_filter((array)($d['campaigns'] ?? []), 'is_array'));
    foreach (['silver', 'gold'] as $t) $d['membership'][$t] = array_merge($def['membership'][$t], (array)($d['membership'][$t] ?? []));
    return $d;
}

function saveShippingOffers(array $d): bool { return saveStorage('shipping_offers', $d); }

/** IST "Y-m-d\TH:i" from the admin form → UTC ISO; '' stays ''. */
function shipIstToUtc(string $v): string {
    $v = trim($v);
    if ($v === '') return '';
    try { $dt = new DateTime($v, new DateTimeZone(SHIP_TZ)); } catch (Exception $e) { return ''; }
    $dt->setTimezone(new DateTimeZone('UTC'));
    return $dt->format('Y-m-d\TH:i:s\Z');
}
/** UTC ISO → IST for display / form fields. */
function shipUtcToIst(string $v, string $fmt = 'Y-m-d\TH:i'): string {
    if ($v === '') return '';
    try { $dt = new DateTime($v); } catch (Exception $e) { return ''; }
    $dt->setTimezone(new DateTimeZone(SHIP_TZ));
    return $dt->format($fmt);
}

/** Is the rule live right now (published, inside its dates, usage left)? */
function shipRuleLive(array $r, int $now, bool $isTier = false): bool {
    if ($isTier ? empty($r['enabled']) : (($r['status'] ?? 'draft') !== 'published')) return false;
    if (!empty($r['startAt']) && strtotime($r['startAt']) > $now) return false;
    if (empty($r['noExpiry']) && !empty($r['endAt']) && strtotime($r['endAt']) <= $now) return false;
    if ((int)($r['usageLimit'] ?? 0) > 0 && (int)($r['usageCount'] ?? 0) >= (int)$r['usageLimit']) return false;
    return true;
}

/** Order lines the rule covers (all lines when no products / categories are picked). */
function shipEligibleLines(array $r, array $lines, array $catOf): array {
    $pids = (array)($r['productIds'] ?? []); $cats = (array)($r['categoryIds'] ?? []);
    if (!$pids && !$cats) return $lines;
    return array_values(array_filter($lines, fn($l) => in_array($l['id'], $pids, true) || in_array($catOf[$l['id']] ?? '', $cats, true)));
}

/** Margin check for the whole order after the shipping subsidy (profit guard). */
function shipGuardOk(array $quote, float $subsidy, array $rs): bool {
    if (empty($rs['profitGuardEnabled'])) return true;
    $costs = getStorage('product_costs', []);
    $total = (float)$quote['total'];
    $cost = 0.0;
    foreach ($quote['lines'] as $l) {
        $c = $costs[$l['id']] ?? null;
        if (!$c || (float)($c['landedCost'] ?? 0) <= 0) return false; // missing cost data → no subsidy
        $cost += ((float)$c['landedCost'] + (float)($c['packingCost'] ?? 0)) * (int)$l['qty'];
    }
    $fee = $total * max(0, (float)($rs['paymentFeePercent'] ?? 0)) / 100;
    $contribution = $total - $fee - $cost - $subsidy;
    return $contribution + 1e-6 >= $total * max(0, (float)($rs['minContributionPercent'] ?? 0)) / 100;
}

/** Products covered by a rule that still have no cost data (used to block publishing while the guard is ON). */
function shipMissingCostProducts(array $r): array {
    $products = getStorage('products', []); $costs = getStorage('product_costs', []);
    $catOf = array_column($products, 'categoryId', 'id');
    $lines = array_map(fn($p) => ['id' => $p['id'], 'name' => $p['name'] ?? $p['id']], array_filter($products, fn($p) => !isset($p['active']) || $p['active'] !== false));
    $miss = [];
    foreach (shipEligibleLines($r, array_values($lines), $catOf) as $l) if ((float)($costs[$l['id']]['landedCost'] ?? 0) <= 0) $miss[] = $l['name'];
    return $miss;
}

/** Does the rule's condition match this order? */
function shipRuleMatches(array $r, array $quote, array $catOf, string $courierId, string $pincode): bool {
    $couriers = (array)($r['couriers'] ?? []);
    if ($couriers && !in_array($courierId, $couriers, true)) return false;
    $pins = array_filter(array_map('trim', (array)($r['pinPrefixes'] ?? [])));
    if ($pins) { $ok = false; foreach ($pins as $p) if ($p !== '' && strpos($pincode, $p) === 0) { $ok = true; break; } if (!$ok) return false; }
    $lines = shipEligibleLines($r, $quote['lines'], $catOf);
    if (!$lines) return false;
    $qty = array_sum(array_column($lines, 'qty'));
    $spend = min((float)$quote['total'], array_sum(array_column($lines, 'lineTotal')));
    // exact combo: every listed product with at least its quantity
    foreach ((array)($r['combo'] ?? []) as $c) {
        $have = 0; foreach ($quote['lines'] as $l) if ($l['id'] === ($c['id'] ?? '')) $have += (int)$l['qty'];
        if ($have < max(1, (int)($c['qty'] ?? 1))) return false;
    }
    $mode = $r['mode'] ?? 'conditions';
    if ($mode === 'unlimited') return true;
    if ((int)($r['minQty'] ?? 0) > 0 && $qty < (int)$r['minQty']) return false;
    if ((float)($r['minSpend'] ?? 0) > 0 && $spend < (float)$r['minSpend']) return false;
    return true;
}

/**
 * The single best shipping subsidy for an order.
 * $normalCharge is the courier charge already calculated by calculateCourierOptions().
 * Returns ['amount' => float, 'id' => ?, 'name' => ?, 'source' => 'campaign'|'silver'|'gold'|null, 'payable' => float].
 */
function shippingSubsidyFor(array $quote, ?array $customer, string $courierId, string $pincode, float $normalCharge, ?int $now = null): array {
    $none = ['amount' => 0.0, 'id' => null, 'name' => null, 'source' => null, 'terms' => '', 'normal' => $normalCharge, 'payable' => $normalCharge];
    if ($normalCharge <= 0 || empty($quote['lines'])) return $none;
    $now = $now ?? time();
    $d = loadShippingOffers();
    $catOf = array_column(getStorage('products', []), 'categoryId', 'id');
    require_once __DIR__ . '/rewards.php';
    $rs = rewardsSettings();
    $tier = 'Shine Member';
    if ($customer && !empty($customer['id'])) $tier = rewardsMember((string)$customer['id'], $rs)['tier'];
    $firstTime = false;
    if ($customer && function_exists('customerIsFirstTimeBuyer')) $firstTime = customerIsFirstTimeBuyer($customer);

    $cands = [];
    foreach ($d['campaigns'] as $c) {
        if (!shipRuleLive($c, $now)) continue;
        $aud = $c['audience'] ?? 'all';
        if ($aud === 'members' && !$customer) continue;
        if ($aud === 'first_order' && !$firstTime) continue;
        if ($aud === 'silver_gold' && !in_array($tier, ['Shine Silver', 'Shine Gold'], true)) continue;
        if ($aud === 'gold' && $tier !== 'Shine Gold') continue;
        $cands[] = $c + ['_source' => 'campaign'];
    }
    foreach (['silver' => 'Shine Silver', 'gold' => 'Shine Gold'] as $k => $t) {
        if ($tier !== $t) continue;
        $r = $d['membership'][$k];
        if (shipRuleLive($r, $now, true)) $cands[] = $r + ['id' => 'member-' . $k, 'name' => ($k === 'gold' ? 'Gold Shine' : 'Silver Shine') . ' free shipping', '_source' => $k];
    }
    $best = null;
    foreach ($cands as $r) {
        if (!shipRuleMatches($r, $quote, $catOf, $courierId, $pincode)) continue;
        $cap = (float)($r['subsidyCap'] ?? 0);
        $amt = round($cap > 0 ? min($cap, $normalCharge) : $normalCharge, 2);
        if ($amt <= 0 || !shipGuardOk($quote, $amt, $rs)) continue;
        $key = [(int)($r['priority'] ?? 10), $amt, -strtotime($r['createdAt'] ?? '2000-01-01')];
        if ($best === null || $key > $best[0]) $best = [$key, $r, $amt];
    }
    if (!$best) return $none;
    [, $r, $amt] = $best;
    return ['amount' => $amt, 'id' => $r['id'], 'name' => $r['name'] ?? 'Free shipping', 'source' => $r['_source'], 'terms' => (string)($r['terms'] ?? ''),
            'normal' => $normalCharge, 'payable' => round(max(0, $normalCharge - $amt), 2)];
}

/** Count one use of the shipping rule on a paid order (idempotent per order). */
function recordShippingOfferUsageForOrder(array &$order): void {
    if (!empty($order['shippingOfferUsageCounted'])) return;
    $order['shippingOfferUsageCounted'] = true;
    $id = $order['shippingOffer']['id'] ?? null;
    if (!$id) return;
    $d = loadShippingOffers();
    if (strpos($id, 'member-') === 0) {
        $k = substr($id, 7);
        if (isset($d['membership'][$k])) $d['membership'][$k]['usageCount'] = (int)$d['membership'][$k]['usageCount'] + 1;
    } else {
        foreach ($d['campaigns'] as &$c) if (($c['id'] ?? '') === $id) $c['usageCount'] = (int)($c['usageCount'] ?? 0) + 1;
        unset($c);
    }
    saveShippingOffers($d);
}

/** Published campaigns that are live now — for the Offers page. */
function activeShippingCampaigns(?int $now = null): array {
    $now = $now ?? time();
    $out = [];
    foreach (loadShippingOffers()['campaigns'] as $c) {
        if (!shipRuleLive($c, $now)) continue;
        $out[] = ['id' => $c['id'], 'name' => $c['name'] ?? '', 'type' => $c['type'] ?? 'campaign', 'terms' => $c['terms'] ?? '', 'banner' => $c['banner'] ?? '',
                  'minQty' => (int)($c['minQty'] ?? 0), 'minSpend' => (float)($c['minSpend'] ?? 0), 'audience' => $c['audience'] ?? 'all',
                  'endsAt' => empty($c['noExpiry']) ? ($c['endAt'] ?? '') : '', 'priority' => (int)($c['priority'] ?? 10),
                  'imageDesktop' => (string)($c['imageDesktop'] ?? ''), 'imageMobile' => (string)($c['imageMobile'] ?? ''), 'imageAlt' => (string)($c['imageAlt'] ?? '')];
    }
    usort($out, fn($a, $b) => $b['priority'] <=> $a['priority']);
    return $out;
}
