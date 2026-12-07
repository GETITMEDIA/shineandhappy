<?php
/**
 * ============================================================================
 * LIVE CATALOG (JavaScript)
 * Replaces the static js/catalog-data.js on every page. Built on each request
 * from the admin-managed storage, so product / price / category / offer changes
 * made in the Admin Panel appear on the website immediately.
 *
 * Exposes the same globals the storefront already uses:
 *   window.GLOWORA_CATEGORIES, window.GLOWORA_PRODUCTS, window.SHINE_PRODUCTS
 * plus window.GLOWORA_LIVE_OFFERS (automatic offers only — never coupon codes).
 * ============================================================================
 */
error_reporting(0);
@ini_set('display_errors', '0');

header('Content-Type: application/javascript; charset=utf-8');
header('Cache-Control: no-cache, must-revalidate');
header('X-Content-Type-Options: nosniff');

function catalogStaticFallback(): void {
    $static = __DIR__ . '/../js/catalog-data.js';
    if (is_readable($static)) {
        readfile($static);
    } else {
        echo "window.GLOWORA_CATEGORIES = window.GLOWORA_CATEGORIES || [];\nwindow.GLOWORA_PRODUCTS = window.GLOWORA_PRODUCTS || [];\nwindow.SHINE_PRODUCTS = window.GLOWORA_PRODUCTS;\n";
    }
}

/** Serve the lightweight .webp copy of a product image when one exists next to the original. */
function catalogWebpPath($path) {
    if (!is_string($path) || !preg_match('/\.(png|jpe?g)$/i', $path)) return $path;
    $webp = preg_replace('/\.(png|jpe?g)$/i', '.webp', $path);
    $abs = __DIR__ . '/../' . ltrim(rawurldecode($webp), '/');
    return is_file($abs) ? $webp : $path;
}
function catalogPreferWebp(array $p): array {
    foreach (['image', 'frontImage', 'backImage', 'sideImage1', 'sideImage2', 'leftImage', 'rightImage', 'cutout'] as $k) {
        if (isset($p[$k])) $p[$k] = catalogWebpPath($p[$k]);
    }
    foreach (['gallery', 'galleryImages'] as $k) {
        if (isset($p[$k]) && is_array($p[$k])) $p[$k] = array_map('catalogWebpPath', $p[$k]);
    }
    return $p;
}

try {
    require_once __DIR__ . '/../backend/lib/offers.php';

    $products = getStorage('products', []);
    $categories = getStorage('categories', []);
    if (!is_array($products) || count($products) === 0) {
        catalogStaticFallback();
        exit;
    }

    $offers = loadOffers();
    $autoLive = array_values(array_filter(liveOffers($offers), fn($o) => $o['activation'] === 'auto'));

    // Part 2: approved-review ratings per product, and New Launch status (IST schedule)
    require_once __DIR__ . '/../backend/lib/reviews.php';
    $rvSum = reviewsSummary();
    $istNow = new DateTime('now', new DateTimeZone('Asia/Kolkata'));
    $istTs = function ($v) { try { return $v !== '' ? (new DateTime($v, new DateTimeZone('Asia/Kolkata')))->getTimestamp() : null; } catch (Exception $e) { return null; } };

    $outProducts = [];
    $countByCat = [];
    foreach ($products as $p) {
        if (!is_array($p) || empty($p['id']) || !productIsActive($p)) continue;
        $pr = productDisplayPricing($p, $autoLive);
        $p['basePrice'] = $pr['basePrice'];
        $p['livePrice'] = $pr['price'];
        $p['offer'] = $pr['offer'];
        if (empty($p['slug'])) $p['slug'] = $p['id'];
        $ls = $istTs((string)($p['launchStart'] ?? '')); $le = $istTs((string)($p['launchEnd'] ?? ''));
        $p['isNewLaunch'] = !empty($p['launchEnabled']) && ($ls === null || $ls <= $istNow->getTimestamp()) && ($le === null || $le > $istNow->getTimestamp());
        if (!$p['isNewLaunch']) unset($p['launchBadge']);
        $rs = $rvSum['products'][$p['id']] ?? null;
        $p['rating'] = ['avg' => $rs['avg'] ?? null, 'rated' => (int)($rs['rated'] ?? 0), 'count' => (int)($rs['count'] ?? 0)];
        $p = catalogPreferWebp($p);
        $outProducts[] = $p;
        $cid = (string)($p['categoryId'] ?? '');
        $countByCat[$cid] = ($countByCat[$cid] ?? 0) + 1;
    }

    $outCategories = [];
    foreach ((array)$categories as $c) {
        if (!is_array($c) || empty($c['id'])) continue;
        if (isset($c['active']) && $c['active'] === false) continue;
        $c['productCount'] = $countByCat[$c['id']] ?? 0;
        foreach (['image', 'thumbnail', 'img', 'banner'] as $ck) { if (isset($c[$ck])) $c[$ck] = catalogWebpPath($c[$ck]); }
        $outCategories[] = $c;
    }

    // Hero slider (managed in Main Admin > Hero Slider). Slides whose product is
    // hidden in Products & Prices are left out automatically.
    $activeIds = [];
    foreach ($outProducts as $op) $activeIds[$op['id']] = true;
    $heroOut = [];
    $heroSlides = getStorage('hero_slides', []);
    if (is_array($heroSlides)) {
        foreach ($heroSlides as $hs) {
            if (!is_array($hs) || empty($hs['enabled']) || empty($hs['cutout'])) continue;
            $hpid = (string)($hs['productId'] ?? '');
            if ($hpid !== '' && empty($activeIds[$hpid])) continue;
            $heroOut[] = [
                'index' => count($heroOut),
                'id' => $hpid,
                'name' => (string)($hs['name'] ?? ''),
                'shortName' => (string)($hs['name'] ?? ''),
                'category' => (string)($hs['label'] ?? ''),
                'price' => (float)($hs['price'] ?? 0),
                'mrp' => (float)($hs['mrp'] ?? 0),
                'cutout' => (string)$hs['cutout'],
                'cardBg' => (string)($hs['cardBg'] ?? ''),
                'originalImage' => (string)(($hs['cardBg'] ?? '') ?: $hs['cutout']),
            ];
        }
    }

    $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP;
    $js = "/* Shine & Happy live catalog */\n"
        . 'window.SH_HERO_PRODUCTS = ' . json_encode($heroOut, $flags) . ";\n"
        . 'window.GLOWORA_CATEGORIES = ' . json_encode($outCategories, $flags) . ";\n"
        . 'window.GLOWORA_PRODUCTS = ' . json_encode($outProducts, $flags) . ";\n"
        . "window.SHINE_PRODUCTS = window.GLOWORA_PRODUCTS;\n"
        . 'window.GLOWORA_LIVE_OFFERS = ' . json_encode(publicLiveOffers($offers), $flags) . ";\n"
        // Part 2 §03/§04: offers the owner chose to show (creative, code, placements) — expired offers are never included
        . 'window.SH_PROMOS = ' . json_encode(publicPromos($offers), $flags) . ";\n"
        // Part 2 §07: Complete Your Routine — live automatic combo offers (the server applies the bundle price at checkout)
        . 'window.SH_BUNDLES = ' . json_encode(array_values(array_map(fn($o) => ['id' => $o['id'], 'name' => $o['banner'] !== '' ? $o['banner'] : $o['name'], 'items' => $o['comboItems'], 'discountType' => $o['discountType'], 'value' => $o['value'], 'terms' => $o['terms']], array_filter(liveOffers($offers), fn($o) => $o['type'] === 'combo' && $o['activation'] === 'auto' && count($o['comboItems']) > 1))), $flags) . ";\n"
        . 'window.SH_REVIEW_SUMMARY = ' . json_encode($rvSum['overall'], $flags) . ";\n"
        . "window.GLOWORA_CATALOG_SOURCE = 'live';\n";
    // Offers page (final report §10 / §21 / §23): permanent welcome offer, membership benefits, free shipping campaigns
    try {
        require_once __DIR__ . '/../backend/lib/first_order.php';
        require_once __DIR__ . '/../backend/lib/rewards.php';
        require_once __DIR__ . '/../backend/lib/shipping_offers.php';
        $fo = loadFirstOrderOffer(); $rs = rewardsSettings();
        $js .= 'window.SH_OFFERS_PAGE = ' . json_encode([
            'welcome' => ['enabled' => $fo['enabled'], 'percent' => $fo['percent'], 'name' => $fo['name']],
            'membership' => ['enabled' => !empty($rs['tiersEnabled']), 'earnPercent' => round((int)$rs['earnPer100'] * (float)$rs['pointValue'], 2),
                'silver' => ['label' => rewardsTierLabel('Shine Silver'), 'percent' => rewardsTierDiscount('Shine Silver', $rs), 'threshold' => (float)$rs['silverThreshold']],
                'gold' => ['label' => rewardsTierLabel('Shine Gold'), 'percent' => rewardsTierDiscount('Shine Gold', $rs), 'threshold' => (float)$rs['goldThreshold']]],
            'shipping' => activeShippingCampaigns(),
        ], $flags) . ";\n";
    } catch (Throwable $e) { /* offers page falls back to the product list */ }
    // Courier rates saved in Main Admin -> Couriers, so the checkout preview matches what the server charges
    try {
        require_once __DIR__ . '/../backend/courier/index.php';
        $pf = __DIR__ . '/../data/courier_pricing.json';
        $cfg = is_readable($pf) ? json_decode((string)file_get_contents($pf), true) : null;
        if (is_array($cfg) && function_exists('applyAdminCourierRates')) {
            $cfg = applyAdminCourierRates($cfg);
            $rates = ['inactive' => []];
            foreach ((array)getStorage('couriers', []) as $c) {
                if (isset($c['active']) && $c['active'] === false) $rates['inactive'][] = normalizeCourierId(strval($c['id'] ?? ''));
            }
            foreach ($cfg['regions'] as $reg) {
                $extra = [];
                foreach ($reg['permittedCouriers'] as $cid) $extra[$cid] = intval($reg['additionalChargePerCourier'][$cid] ?? $reg['additionalChargePer700g']);
                $rates[$reg['zoneId']] = ['base' => array_map('intval', $reg['baseCharges']), 'extra' => $extra];
            }
            $js .= 'window.SH_COURIER_RATES = ' . json_encode($rates, $flags) . ";\n";
        }
    } catch (Throwable $e) { /* checkout falls back to its built-in rates */ }

    $etag = '"' . md5($js) . '"';
    header('ETag: ' . $etag);
    if (trim($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === $etag) {
        http_response_code(304);
        exit;
    }
    echo $js;
} catch (Throwable $e) {
    catalogStaticFallback();
}
