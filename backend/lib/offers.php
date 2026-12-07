<?php
/**
 * ============================================================================
 * OFFERS & COUPON ENGINE  (single source of truth for every price on the site)
 *
 * Offer types
 *   sitewide  – % or ₹ off every product
 *   products  – % or ₹ off selected products and/or whole categories
 *   combo     – buy a set of products together → combo price, % or ₹ off the set
 *   cart      – order total ≥ minimum → % (optional cap) or ₹ off the order
 *
 * Activation
 *   auto – applies automatically while live
 *   code – only applies when the customer enters the coupon code
 *
 * Pricing rules (applied in this order)
 *   1. Each product gets the single BEST product-level offer (sitewide/products).
 *   2. Combo offers apply on top, using those discounted prices.
 *   3. The single BEST order-total offer applies on what is left.
 *   A coupon simply unlocks its offer, which then competes under the same rules.
 *
 * Offer start/end times are interpreted in India time (Asia/Kolkata).
 * ============================================================================
 */

require_once __DIR__ . '/storage.php';

const OFFER_TYPES = ['sitewide', 'products', 'combo', 'cart'];
/** Storefront groups on the Offers page (Welcome lives in First Order Offer; free shipping in Free Shipping). */
const OFFER_CAMPAIGNS = ['product', 'combo', 'weekly', 'festival'];
const OFFER_TZ = 'Asia/Kolkata';
/** Where an offer may appear on the storefront (Part 2 §03 / appendix 3). */
const OFFER_PLACEMENTS = ['announcement', 'home', 'offers', 'product', 'cart'];
const OFFER_THEMES = ['emerald', 'gold', 'cream'];

/** Only images uploaded through the admin (uploads/offers/…) are accepted as offer creatives. */
function offerImagePath($v): string {
    $v = trim((string)$v);
    return preg_match('#^uploads/offers/[A-Za-z0-9_.-]+\.(jpe?g|png|webp)$#i', $v) ? $v : '';
}
/** Relative site links or https links only (never javascript: etc.). */
function offerSafeLink($v): string {
    $v = trim((string)$v);
    if ($v === '') return '';
    if (preg_match('#^https://[^\s"<>]+$#i', $v)) return mb_substr($v, 0, 300);
    if (preg_match('~^[A-Za-z0-9/_.\-?=&%#]+$~', $v) && strpos($v, '//') === false && stripos($v, 'javascript') === false) return mb_substr(ltrim($v, '/'), 0, 300);
    return '';
}

/* --------------------------------------------------------------------------
   Time helpers (India time, independent of the server's default timezone)
   -------------------------------------------------------------------------- */
function offerTz(): DateTimeZone {
    static $tz = null;
    return $tz ?: ($tz = new DateTimeZone(OFFER_TZ));
}

/** Parse 'Y-m-d\TH:i' (or any strtotime format) as India time. Empty → null. */
function offerTs(?string $s): ?int {
    $s = trim((string)$s);
    if ($s === '') return null;
    try {
        return (new DateTime($s, offerTz()))->getTimestamp();
    } catch (Throwable $e) {
        return null;
    }
}

function offerNowLocal(string $fmt = 'Y-m-d\TH:i'): string {
    return (new DateTime('now', offerTz()))->format($fmt);
}

function offerFormatLocal(?string $s, string $fmt = 'd M Y, h:i A'): string {
    $ts = offerTs($s);
    if ($ts === null) return '';
    return (new DateTime('@' . $ts))->setTimezone(offerTz())->format($fmt);
}

/* --------------------------------------------------------------------------
   Storage + one-time migration from the old single "global discount" system
   -------------------------------------------------------------------------- */
function loadOffers(): array {
    $path = storagePath('offers');
    if (!file_exists($path)) {
        $migrated = migrateLegacyCampaignsToOffers();
        saveOffers($migrated);
        return $migrated;
    }
    $list = readJsonLocked($path, []);
    return is_array($list) ? array_values(array_map('normalizeOffer', $list)) : [];
}

function saveOffers(array $offers): bool {
    return writeJsonLocked(storagePath('offers'), array_values($offers));
}

function migrateLegacyCampaignsToOffers(): array {
    $legacy = readJsonLocked(STORAGE_DIR . '/discount_campaigns.json', []);
    $out = [];
    foreach (($legacy['campaigns'] ?? []) as $c) {
        $out[] = normalizeOffer([
            'id' => (string)($c['id'] ?? newOfferId()),
            'name' => (string)($c['name'] ?? 'Site-wide offer'),
            'type' => 'sitewide',
            'activation' => 'auto',
            'discountType' => 'percent',
            'value' => floatval($c['discountPercent'] ?? 0),
            'startAt' => (string)($c['startDate'] ?? ''),
            'endAt' => (string)($c['endDate'] ?? ''),
            'enabled' => !empty($c['enabled']),
            'createdAt' => (string)($c['createdAt'] ?? date('c')),
            'updatedAt' => (string)($c['updatedAt'] ?? date('c')),
        ]);
    }
    return $out;
}

/** Multibyte-safe substring that also works on hosts without the mbstring extension. */
function offerStrCut(string $s, int $start, int $len): string {
    if (function_exists('mb_substr')) return mb_substr($s, $start, $len, 'UTF-8');
    preg_match_all('/./us', $s, $m);
    return implode('', array_slice($m[0], $start, $len));
}

function newOfferId(): string {
    return 'off_' . date('Ymd_His') . '_' . bin2hex(random_bytes(3));
}

function generateCouponCode(int $len = 8): string {
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // no 0/O/1/I confusion
    $code = '';
    for ($i = 0; $i < $len; $i++) {
        $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    return $code;
}

function normalizeCouponCode(string $code): string {
    return strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', trim($code)));
}

/** Fill defaults and coerce types so the rest of the engine can trust the shape. */
function normalizeOffer(array $o): array {
    $type = in_array($o['type'] ?? '', OFFER_TYPES, true) ? $o['type'] : 'sitewide';
    $dt = $o['discountType'] ?? 'percent';
    $allowedDt = $type === 'combo' ? ['percent', 'flat', 'fixed_price'] : ['percent', 'flat'];
    if (!in_array($dt, $allowedDt, true)) $dt = 'percent';

    $combo = [];
    foreach ((array)($o['comboItems'] ?? []) as $ci) {
        $pid = trim((string)($ci['id'] ?? ''));
        if ($pid !== '') $combo[] = ['id' => $pid, 'qty' => max(1, intval($ci['qty'] ?? 1))];
    }

    return [
        'id' => (string)($o['id'] ?? newOfferId()),
        'name' => trim((string)($o['name'] ?? '')) ?: 'Offer',
        'type' => $type,
        'activation' => ($o['activation'] ?? 'auto') === 'code' ? 'code' : 'auto',
        'code' => normalizeCouponCode((string)($o['code'] ?? '')),
        'discountType' => $dt,
        'value' => max(0, round(floatval($o['value'] ?? 0), 2)),
        'productIds' => array_values(array_unique(array_filter(array_map('strval', (array)($o['productIds'] ?? []))))),
        'categoryIds' => array_values(array_unique(array_filter(array_map('strval', (array)($o['categoryIds'] ?? []))))),
        'comboItems' => $combo,
        'minOrder' => max(0, round(floatval($o['minOrder'] ?? 0), 2)),
        'maxDiscount' => max(0, round(floatval($o['maxDiscount'] ?? 0), 2)),
        'usageLimit' => max(0, intval($o['usageLimit'] ?? 0)),
        'usedCount' => max(0, intval($o['usedCount'] ?? 0)),
        'startAt' => trim((string)($o['startAt'] ?? '')),
        'endAt' => trim((string)($o['endAt'] ?? '')),
        'enabled' => !empty($o['enabled']),
        // Final report §10A / §21 campaign fields (shown on the Offers page automatically)
        'campaign' => in_array($o['campaign'] ?? '', OFFER_CAMPAIGNS, true) ? $o['campaign'] : ($type === 'combo' ? 'combo' : 'product'),
        'priority' => max(0, min(999, intval($o['priority'] ?? 10))),
        'banner' => mb_substr(trim((string)($o['banner'] ?? '')), 0, 120),
        'terms' => mb_substr(trim((string)($o['terms'] ?? '')), 0, 600),
        // Part 2 §03: uploaded creatives, live code display and placements (one offer record for every placement)
        'imageDesktop' => offerImagePath($o['imageDesktop'] ?? ''),
        'imageMobile' => offerImagePath($o['imageMobile'] ?? ''),
        'imageAlt' => mb_substr(trim((string)($o['imageAlt'] ?? '')), 0, 160),
        'showCode' => !empty($o['showCode']),
        'placements' => array_key_exists('placements', $o)
            ? array_values(array_intersect(OFFER_PLACEMENTS, array_map('strval', (array)$o['placements'])))
            : (($o['activation'] ?? 'auto') === 'code' ? [] : ['offers']), // older offers: shown on the Offers page as before
        'announceText' => mb_substr(trim((string)($o['announceText'] ?? '')), 0, 140),
        'announceTheme' => in_array($o['announceTheme'] ?? '', OFFER_THEMES, true) ? $o['announceTheme'] : 'emerald',
        'linkUrl' => offerSafeLink($o['linkUrl'] ?? ''),
        'createdAt' => (string)($o['createdAt'] ?? date('c')),
        'updatedAt' => (string)($o['updatedAt'] ?? date('c')),
    ];
}

/* --------------------------------------------------------------------------
   Status
   -------------------------------------------------------------------------- */
/** LIVE | SCHEDULED | EXPIRED | PAUSED | USED_UP */
function offerStatus(array $o, ?int $now = null): string {
    $now = $now ?? time();
    if (empty($o['enabled'])) return 'PAUSED';
    $start = offerTs($o['startAt'] ?? '');
    $end = offerTs($o['endAt'] ?? '');
    if ($end !== null && $now > $end) return 'EXPIRED';
    if ($start !== null && $now < $start) return 'SCHEDULED';
    if (($o['usageLimit'] ?? 0) > 0 && ($o['usedCount'] ?? 0) >= $o['usageLimit']) return 'USED_UP';
    return 'LIVE';
}

function liveOffers(?array $offers = null, ?int $now = null): array {
    $offers = $offers ?? loadOffers();
    return array_values(array_filter($offers, fn($o) => offerStatus($o, $now) === 'LIVE'));
}

function offerBadge(array $o): string {
    $v = $o['value'];
    $num = fmod($v, 1.0) == 0.0 ? number_format($v, 0) : number_format($v, 2);
    if ($o['discountType'] === 'percent') return $num . '% OFF';
    if ($o['discountType'] === 'fixed_price') return 'Combo ₹' . $num;
    return '₹' . $num . ' OFF';
}

/** Human summary used in admin lists and on the site. */
function offerSummary(array $o, array $productNames = [], array $categoryNames = []): string {
    $badge = offerBadge($o);
    switch ($o['type']) {
        case 'sitewide':
            return "{$badge} on all products";
        case 'products':
            $parts = [];
            foreach ($o['categoryIds'] as $cid) $parts[] = $categoryNames[$cid] ?? $cid;
            foreach ($o['productIds'] as $pid) $parts[] = $productNames[$pid] ?? $pid;
            $list = implode(', ', array_slice($parts, 0, 4)) . (count($parts) > 4 ? ' +' . (count($parts) - 4) . ' more' : '');
            return "{$badge} on {$list}";
        case 'combo':
            $parts = [];
            foreach ($o['comboItems'] as $ci) $parts[] = ($ci['qty'] > 1 ? $ci['qty'] . '× ' : '') . ($productNames[$ci['id']] ?? $ci['id']);
            $what = $o['discountType'] === 'fixed_price' ? 'for ₹' . rtrim(rtrim(number_format($o['value'], 2), '0'), '.') : $badge;
            return 'Buy ' . implode(' + ', $parts) . ' together ' . $what;
        case 'cart':
            $cap = ($o['discountType'] === 'percent' && $o['maxDiscount'] > 0) ? ' (max ₹' . rtrim(rtrim(number_format($o['maxDiscount'], 2), '0'), '.') . ')' : '';
            if ($o['minOrder'] <= 0) return "{$badge}{$cap} on any order";
            return "{$badge}{$cap} on orders above ₹" . rtrim(rtrim(number_format($o['minOrder'], 2), '0'), '.');
    }
    return $badge;
}

/* --------------------------------------------------------------------------
   Product prices
   -------------------------------------------------------------------------- */
function productSellingPrice(array $p): float {
    foreach (['cartPrice', 'salePrice', 'offerPrice', 'regularPrice', 'mrp'] as $k) {
        if (isset($p[$k]) && floatval($p[$k]) > 0) return round(floatval($p[$k]), 2);
    }
    return 0.0;
}

function productMrp(array $p): float {
    foreach (['regularPrice', 'mrp'] as $k) {
        if (isset($p[$k]) && floatval($p[$k]) > 0) return round(floatval($p[$k]), 2);
    }
    return productSellingPrice($p);
}

function productIsActive(array $p): bool {
    return !(isset($p['active']) && $p['active'] === false);
}

function offerCoversProduct(array $o, array $p): bool {
    if ($o['type'] === 'sitewide') return true;
    if ($o['type'] !== 'products') return false;
    if (in_array((string)($p['id'] ?? ''), $o['productIds'], true)) return true;
    return in_array((string)($p['categoryId'] ?? ''), $o['categoryIds'], true);
}

function offerUnitDiscount(array $o, float $base): float {
    if ($base <= 0) return 0.0;
    $d = $o['discountType'] === 'percent' ? $base * min(100, $o['value']) / 100 : min($o['value'], $base);
    return round(max(0, $d), 2);
}

/** Best product-level offer among $candidateOffers for one product. */
function bestProductOffer(array $p, array $candidateOffers): ?array {
    $base = productSellingPrice($p);
    $best = null;
    foreach ($candidateOffers as $o) {
        if (!in_array($o['type'], ['sitewide', 'products'], true) || !offerCoversProduct($o, $p)) continue;
        $d = offerUnitDiscount($o, $base);
        if ($d > 0 && ($best === null || $d > $best['unitDiscount'])) {
            $best = ['offer' => $o, 'unitDiscount' => $d];
        }
    }
    return $best;
}

/** Price info for showing a product on the site (automatic offers only). */
function productDisplayPricing(array $p, ?array $autoLive = null): array {
    $autoLive = $autoLive ?? liveOffers();
    // Never show coupon-code offers on the site — they only apply after the code is entered.
    $autoLive = array_values(array_filter($autoLive, fn($o) => ($o['activation'] ?? 'auto') === 'auto'));
    $base = productSellingPrice($p);
    $best = bestProductOffer($p, $autoLive);
    if (!$best) {
        return ['price' => $base, 'basePrice' => $base, 'mrp' => productMrp($p), 'offer' => null];
    }
    $o = $best['offer'];
    return [
        'price' => round($base - $best['unitDiscount'], 2),
        'basePrice' => $base,
        'mrp' => productMrp($p),
        'offer' => [
            'id' => $o['id'],
            'name' => $o['name'],
            'badge' => offerBadge($o),
            'discountType' => $o['discountType'],
            'value' => $o['value'],
            'unitDiscount' => $best['unitDiscount'],
            'percent' => $base > 0 ? round($best['unitDiscount'] / $base * 100, 1) : 0,
            'endAt' => $o['endAt'],
        ],
    ];
}

/* --------------------------------------------------------------------------
   Cart pricing (authoritative — used by checkout quote and order creation)
   -------------------------------------------------------------------------- */
function findCouponOffer(string $code, array $offers): ?array {
    $code = normalizeCouponCode($code);
    if ($code === '') return null;
    foreach ($offers as $o) {
        if ($o['activation'] === 'code' && $o['code'] !== '' && $o['code'] === $code) return $o;
    }
    return null;
}

/**
 * Core calculation for a given set of active offers. Internal.
 * @return array lines, combos, cartOffer, totals
 */
function computeCartWithOffers(array $lines, array $activeOffers): array {
    // 1. Product-level
    $productDiscount = 0.0;
    $baseSubtotal = 0.0;
    $mrpTotal = 0.0;
    foreach ($lines as &$l) {
        $best = bestProductOffer($l['product'], $activeOffers);
        $l['unitDiscount'] = $best ? $best['unitDiscount'] : 0.0;
        $l['unitPrice'] = round($l['basePrice'] - $l['unitDiscount'], 2);
        $l['lineTotal'] = round($l['unitPrice'] * $l['qty'], 2);
        $l['offer'] = $best ? ['id' => $best['offer']['id'], 'name' => $best['offer']['name'], 'badge' => offerBadge($best['offer']), 'activation' => $best['offer']['activation']] : null;
        $baseSubtotal += $l['basePrice'] * $l['qty'];
        $mrpTotal += $l['mrp'] * $l['qty'];
        $productDiscount += $l['unitDiscount'] * $l['qty'];
    }
    unset($l);
    $afterProducts = round(array_sum(array_column($lines, 'lineTotal')), 2);

    // 2. Combos — biggest saving first, each unit of a product used by at most one combo
    $byId = [];
    foreach ($lines as $l) $byId[$l['id']] = $l;
    $remaining = array_map(fn($l) => $l['qty'], $byId);
    $comboCandidates = [];
    foreach ($activeOffers as $o) {
        if ($o['type'] !== 'combo' || count($o['comboItems']) === 0) continue;
        $bundleValue = 0.0;
        $ok = true;
        foreach ($o['comboItems'] as $ci) {
            if (!isset($byId[$ci['id']])) { $ok = false; break; }
            $bundleValue += $byId[$ci['id']]['unitPrice'] * $ci['qty'];
        }
        if (!$ok) continue;
        if ($o['discountType'] === 'fixed_price') $per = $bundleValue - $o['value'];
        elseif ($o['discountType'] === 'percent') $per = $bundleValue * min(100, $o['value']) / 100;
        else $per = min($o['value'], $bundleValue);
        $per = round(max(0, $per), 2);
        if ($per > 0) $comboCandidates[] = ['offer' => $o, 'per' => $per];
    }
    usort($comboCandidates, fn($a, $b) => $b['per'] <=> $a['per']);
    $combos = [];
    $comboDiscount = 0.0;
    foreach ($comboCandidates as $cc) {
        $bundles = PHP_INT_MAX;
        foreach ($cc['offer']['comboItems'] as $ci) {
            $bundles = min($bundles, intdiv($remaining[$ci['id']] ?? 0, $ci['qty']));
        }
        if ($bundles < 1) continue;
        foreach ($cc['offer']['comboItems'] as $ci) $remaining[$ci['id']] -= $bundles * $ci['qty'];
        $amt = round($cc['per'] * $bundles, 2);
        $comboDiscount += $amt;
        $combos[] = ['id' => $cc['offer']['id'], 'name' => $cc['offer']['name'], 'activation' => $cc['offer']['activation'], 'bundles' => $bundles, 'discount' => $amt];
    }
    $comboDiscount = round(min($comboDiscount, $afterProducts), 2);
    $afterCombos = round($afterProducts - $comboDiscount, 2);

    // 3. Best order-total offer
    $cartOffer = null;
    foreach ($activeOffers as $o) {
        if ($o['type'] !== 'cart' || $afterCombos < $o['minOrder'] || $afterCombos <= 0) continue;
        if ($o['discountType'] === 'percent') {
            $d = $afterCombos * min(100, $o['value']) / 100;
            if ($o['maxDiscount'] > 0) $d = min($d, $o['maxDiscount']);
        } else {
            $d = min($o['value'], $afterCombos);
        }
        $d = round(max(0, $d), 2);
        if ($d > 0 && ($cartOffer === null || $d > $cartOffer['discount'])) {
            $cartOffer = ['id' => $o['id'], 'name' => $o['name'], 'activation' => $o['activation'], 'discount' => $d];
        }
    }
    $cartDiscount = $cartOffer ? $cartOffer['discount'] : 0.0;
    $total = round(max(0, $afterCombos - $cartDiscount), 2);

    return [
        'lines' => $lines,
        'mrpTotal' => round($mrpTotal, 2),
        'baseSubtotal' => round($baseSubtotal, 2),
        'productDiscount' => round($productDiscount, 2),
        'afterProducts' => $afterProducts,
        'combos' => $combos,
        'comboDiscount' => $comboDiscount,
        'cartOffer' => $cartOffer,
        'cartDiscount' => $cartDiscount,
        'total' => $total,
    ];
}

/**
 * Price a cart.
 * @param array  $items       [['id'=>..., 'qty'=>...], ...] (extra keys ignored — never trusts prices)
 * @param string $couponCode  optional
 * @return array{ok:bool, error?:string, lines:array, ..., coupon:array}
 */
function priceCart(array $items, string $couponCode = '', ?array $products = null, ?array $offers = null, ?int $now = null): array {
    $products = $products ?? getStorage('products', []);
    $offers = $offers ?? loadOffers();
    $map = [];
    foreach ($products as $p) {
        if (!empty($p['id'])) $map[$p['id']] = $p;
    }

    // Merge duplicate ids, validate
    $qtyById = [];
    foreach ($items as $it) {
        $pid = trim((string)($it['id'] ?? ''));
        if ($pid === '') continue;
        $qtyById[$pid] = ($qtyById[$pid] ?? 0) + max(1, min(999, intval($it['qty'] ?? 1)));
    }
    $lines = [];
    $invalid = [];
    foreach ($qtyById as $pid => $qty) {
        $p = $map[$pid] ?? null;
        if (!$p || !productIsActive($p) || productSellingPrice($p) <= 0) {
            $invalid[] = $pid;
            continue;
        }
        $lines[] = [
            'id' => $pid,
            'name' => (string)($p['name'] ?? $pid),
            'image' => (string)($p['frontImage'] ?? ($p['image'] ?? '')),
            'qty' => $qty,
            'basePrice' => productSellingPrice($p),
            'mrp' => productMrp($p),
            'product' => $p,
        ];
    }

    $live = liveOffers($offers, $now);
    $auto = array_values(array_filter($live, fn($o) => $o['activation'] === 'auto'));
    $withoutCoupon = computeCartWithOffers($lines, $auto);

    $coupon = ['code' => normalizeCouponCode($couponCode), 'applied' => false, 'message' => '', 'offerId' => null, 'name' => null, 'discount' => 0.0];
    $result = $withoutCoupon;

    if ($coupon['code'] !== '') {
        $cOffer = findCouponOffer($coupon['code'], $offers);
        $cStatus = $cOffer ? offerStatus($cOffer, $now) : null;
        if (!$cOffer || $cStatus === 'PAUSED' || $cStatus === 'EXPIRED') {
            $coupon['message'] = 'This code is invalid or has expired.';
        } elseif ($cStatus === 'SCHEDULED') {
            $coupon['message'] = 'This code is not active yet. It starts on ' . offerFormatLocal($cOffer['startAt']) . '.';
        } elseif ($cStatus === 'USED_UP') {
            $coupon['message'] = 'This code has reached its usage limit.';
        } elseif ($cOffer['minOrder'] > 0 && $withoutCoupon['afterProducts'] < $cOffer['minOrder']) {
            $need = round($cOffer['minOrder'] - $withoutCoupon['afterProducts'], 2);
            $coupon['message'] = 'Add ₹' . number_format($need, 2) . ' more to use this code (minimum order ₹' . number_format($cOffer['minOrder'], 2) . ').';
        } else {
            $withCoupon = computeCartWithOffers($lines, array_merge($auto, [$cOffer]));
            $gain = round($withoutCoupon['total'] - $withCoupon['total'], 2);
            if ($gain > 0) {
                $result = $withCoupon;
                $coupon = array_merge($coupon, ['applied' => true, 'offerId' => $cOffer['id'], 'name' => $cOffer['name'], 'discount' => $gain,
                    'message' => 'Code applied! You save ₹' . number_format($gain, 2) . '.']);
            } else {
                $applies = false;
                foreach ($lines as $l) {
                    if (offerCoversProduct($cOffer, $l['product'])) { $applies = true; break; }
                }
                if ($cOffer['type'] === 'combo') {
                    $coupon['message'] = 'Add all the products of this combo to your cart to use this code.';
                } elseif ($cOffer['type'] === 'products' && !$applies) {
                    $coupon['message'] = "This code doesn't apply to the products in your cart.";
                } elseif ($cOffer['type'] === 'cart' && ($withoutCoupon['afterProducts'] - $withoutCoupon['comboDiscount']) < $cOffer['minOrder']) {
                    $need = $cOffer['minOrder'] - ($withoutCoupon['afterProducts'] - $withoutCoupon['comboDiscount']);
                    $coupon['message'] = 'Add ₹' . number_format(max(0, $need), 2) . ' more to use this code.';
                } else {
                    $coupon['message'] = 'Your cart already has a better offer than this code.';
                }
            }
        }
    }

    // Applied offers summary (for order records / usage counting)
    $applied = [];
    foreach ($result['lines'] as $l) {
        if ($l['offer']) {
            $oid = $l['offer']['id'];
            $applied[$oid] = $applied[$oid] ?? ['id' => $oid, 'name' => $l['offer']['name'], 'kind' => 'product', 'activation' => $l['offer']['activation'], 'amount' => 0.0];
            $applied[$oid]['amount'] = round($applied[$oid]['amount'] + $l['unitDiscount'] * $l['qty'], 2);
        }
    }
    foreach ($result['combos'] as $c) {
        $applied[$c['id']] = ['id' => $c['id'], 'name' => $c['name'], 'kind' => 'combo', 'activation' => $c['activation'], 'amount' => $c['discount']];
    }
    if ($result['cartOffer']) {
        $c = $result['cartOffer'];
        $applied[$c['id']] = ['id' => $c['id'], 'name' => $c['name'], 'kind' => 'cart', 'activation' => $c['activation'], 'amount' => $c['discount']];
    }

    // Public line shape (drop the raw product record)
    $outLines = array_map(function ($l) {
        return [
            'id' => $l['id'], 'name' => $l['name'], 'image' => $l['image'], 'qty' => $l['qty'],
            'mrp' => $l['mrp'], 'basePrice' => $l['basePrice'], 'unitDiscount' => $l['unitDiscount'],
            'unitPrice' => $l['unitPrice'], 'lineTotal' => $l['lineTotal'], 'offer' => $l['offer'],
        ];
    }, $result['lines']);

    $totalDiscount = round($result['productDiscount'] + $result['comboDiscount'] + $result['cartDiscount'], 2);

    return [
        'ok' => count($outLines) > 0,
        'invalidItems' => $invalid,
        'lines' => $outLines,
        'mrpTotal' => $result['mrpTotal'],
        'baseSubtotal' => $result['baseSubtotal'],
        'productDiscount' => $result['productDiscount'],
        'combos' => $result['combos'],
        'comboDiscount' => $result['comboDiscount'],
        'cartOffer' => $result['cartOffer'],
        'cartDiscount' => $result['cartDiscount'],
        'totalDiscount' => $totalDiscount,
        'total' => $result['total'],
        'appliedOffers' => array_values($applied),
        'coupon' => $coupon,
    ];
}

/** Count one use for each offer applied to a paid order (idempotent per order). */
function recordOfferUsageForOrder(array &$order): void {
    if (!empty($order['offerUsageCounted'])) return;
    $ids = array_column((array)($order['appliedOffers'] ?? []), 'id');
    if (!$ids) {
        $order['offerUsageCounted'] = true;
        return;
    }
    $offers = loadOffers();
    foreach ($offers as &$o) {
        if (in_array($o['id'], $ids, true)) {
            $o['usedCount'] = intval($o['usedCount']) + 1;
        }
    }
    unset($o);
    saveOffers($offers);
    $order['offerUsageCounted'] = true;
}

/** Public, customer-safe description of live AUTOMATIC offers (never exposes coupon codes). */
function publicLiveOffers(?array $offers = null): array {
    $products = getStorage('products', []);
    $categories = getStorage('categories', []);
    $pn = [];
    foreach ($products as $p) $pn[$p['id'] ?? ''] = $p['name'] ?? '';
    $cn = [];
    foreach ($categories as $c) $cn[$c['id'] ?? ''] = $c['name'] ?? '';
    $out = [];
    foreach (liveOffers($offers) as $o) {
        if ($o['activation'] !== 'auto') continue;
        $out[] = [
            'id' => $o['id'], 'name' => $o['name'], 'type' => $o['type'], 'badge' => offerBadge($o),
            'summary' => offerSummary($o, $pn, $cn), 'endAt' => $o['endAt'],
            'endsAtTs' => offerTs($o['endAt']),
            'productIds' => $o['type'] === 'combo' ? array_column($o['comboItems'], 'id') : $o['productIds'],
            'categoryIds' => $o['categoryIds'],
            'campaign' => $o['campaign'] ?? 'product', 'banner' => $o['banner'] ?? '', 'terms' => $o['terms'] ?? '',
            'priority' => (int)($o['priority'] ?? 10),
        ];
    }
    usort($out, fn($a, $b) => $b['priority'] <=> $a['priority']);
    return $out;
}


/**
 * Part 2 §03 / §04: every live offer the owner chose to show, with its creative, placements and (when allowed) its code.
 * Coupon codes are only included when the offer has "Show this code to customers" ticked.
 */
function publicPromos(?array $offers = null): array {
    $products = getStorage('products', []);
    $categories = getStorage('categories', []);
    $pn = array_column($products, 'name', 'id');
    $cn = array_column($categories, 'name', 'id');
    $out = [];
    foreach (liveOffers($offers) as $o) {
        $isCode = $o['activation'] === 'code';
        if ($isCode && !$o['showCode']) continue;
        if (!$o['placements']) continue;
        $pids = $o['type'] === 'combo' ? array_column($o['comboItems'], 'id') : $o['productIds'];
        $out[] = [
            'id' => $o['id'], 'name' => $o['name'], 'type' => $o['type'], 'activation' => $o['activation'],
            'code' => $isCode ? $o['code'] : '', 'badge' => offerBadge($o), 'summary' => offerSummary($o, $pn, $cn),
            'title' => $o['banner'] !== '' ? $o['banner'] : $o['name'], 'terms' => $o['terms'],
            'minOrder' => $o['minOrder'], 'endAt' => $o['endAt'], 'endsAtTs' => offerTs($o['endAt']),
            'productIds' => array_values($pids), 'categoryIds' => $o['categoryIds'], 'comboItems' => $o['comboItems'],
            'imageDesktop' => $o['imageDesktop'], 'imageMobile' => $o['imageMobile'], 'imageAlt' => $o['imageAlt'] !== '' ? $o['imageAlt'] : ($o['banner'] !== '' ? $o['banner'] : $o['name']),
            'placements' => $o['placements'], 'announceText' => $o['announceText'], 'announceTheme' => $o['announceTheme'],
            'linkUrl' => $o['linkUrl'], 'campaign' => $o['campaign'], 'priority' => (int)$o['priority'],
        ];
    }
    usort($out, fn($a, $b) => $b['priority'] <=> $a['priority']);
    return $out;
}
