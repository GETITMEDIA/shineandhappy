<?php
/**
 * ============================================================================
 * WEBSITE-WIDE AUTOMATIC DISCOUNT MANAGEMENT SYSTEM
 * Handles global promotional discounts, campaigns, scheduling, expiration,
 * and secure price calculations.
 * ============================================================================
 */

require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/offers.php';

function discountStoragePath(): string {
    return STORAGE_DIR . '/discount_campaigns.json';
}

function legacyDiscountPath(): string {
    return LEGACY_DATA_DIR . '/discount_campaigns.json';
}

/**
 * Load all discount configuration and campaigns.
 */
function loadDiscountData(): array {
    $default = [
        'activeCampaignId' => null,
        'globalEnabled' => false,
        'campaigns' => []
    ];
    $data = readJsonLocked(discountStoragePath(), $default);
    if (!is_array($data)) {
        $data = $default;
    }
    if (!isset($data['campaigns']) || !is_array($data['campaigns'])) {
        $data['campaigns'] = [];
    }
    return $data;
}

/**
 * Save discount data locked and sync with legacy data dir.
 */
function saveDiscountData(array $data): bool {
    $ok = writeJsonLocked(discountStoragePath(), $data);
    @writeJsonLocked(legacyDiscountPath(), $data);
    return $ok;
}

/**
 * Get the currently active global discount (if any) with auto-expiration check.
 * Evaluates live timestamps against start & end date.
 */
function getActiveGlobalDiscount(): array {
    // Now backed by the offers engine: the best LIVE automatic site-wide % offer
    // is reported as the "global campaign" (used by banners, dashboard, discount API).
    $now = time();
    $best = null;
    foreach (liveOffers(null, $now) as $o) {
        if ($o['activation'] === 'auto' && $o['type'] === 'sitewide' && $o['discountType'] === 'percent' && $o['value'] > 0) {
            if ($best === null || $o['value'] > $best['value']) $best = $o;
        }
    }

    if ($best !== null) {
        $endTs = offerTs($best['endAt']);
        $startTs = offerTs($best['startAt']);
        $rem = $endTs !== null ? max(0, $endTs - $now) : 0;
        $days = ($startTs !== null && $endTs !== null) ? max(1, (int)round(($endTs - $startTs) / 86400)) : 0;
        return [
            'active' => true,
            'status' => 'ACTIVE',
            'campaignId' => $best['id'],
            'campaignName' => $best['name'],
            'discountPercent' => floatval($best['value']),
            'startDate' => $best['startAt'],
            'endDate' => $best['endAt'],
            'durationDays' => $days,
            'remainingSeconds' => $rem,
            'remainingText' => $endTs !== null ? formatRemainingTime($rem) : 'No end date',
            'campaign' => $best
        ];
    }

    return [
        'active' => false,
        'status' => 'INACTIVE',
        'campaignId' => null,
        'campaignName' => null,
        'discountPercent' => 0,
        'startDate' => null,
        'endDate' => null,
        'durationDays' => 0,
        'remainingSeconds' => 0,
        'remainingText' => 'No active offer',
        'campaign' => null
    ];
}

/**
 * Format remaining seconds into a clean human readable string.
 */
function formatRemainingTime(int $seconds): string {
    if ($seconds <= 0) return 'Expired';
    $days = floor($seconds / 86400);
    $hours = floor(($seconds % 86400) / 3600);
    $minutes = floor(($seconds % 3600) / 60);

    $parts = [];
    if ($days > 0) $parts[] = "{$days}d";
    if ($hours > 0 || $days > 0) $parts[] = "{$hours}h";
    $parts[] = "{$minutes}m";

    return implode(' ', $parts);
}

/**
 * Calculate discounted price safely with 2-decimal precision.
 * Accepts either a numeric percentage or an active discount array.
 */
function calculateProductDiscount(float $originalPrice, $discountPercentOrArray): array {
    $pct = is_array($discountPercentOrArray) ? floatval($discountPercentOrArray['discountPercent'] ?? 0) : floatval($discountPercentOrArray);
    $pct = max(0, min(100, $pct));
    $discountAmount = round($originalPrice * ($pct / 100), 2);
    $finalPrice = round(max(0, $originalPrice - $discountAmount), 2);

    return [
        'hasDiscount' => ($pct > 0),
        'originalPrice' => $originalPrice,
        'discountPercent' => $pct,
        'discountAmount' => $discountAmount,
        'finalPrice' => $finalPrice,
        'badge' => $pct > 0 ? "{$pct}% OFF" : ''
    ];
}

/**
 * Dynamically attach discount metadata to a product object without altering disk storage.
 */
function applyDiscountToProduct(array $product, ?array $activeDiscount = null): array {
    // $activeDiscount kept for backward compatibility; pricing now comes from the offers engine.
    $pr = productDisplayPricing($product);
    $base = $pr['basePrice'];
    $product['originalSellingPrice'] = $base;
    $product['mrpDisplay'] = '₹' . number_format($pr['mrp'], 2);
    if ($pr['offer']) {
        $product['isGlobalDiscountActive'] = true;
        $product['globalDiscountPercent'] = $pr['offer']['percent'];
        $product['discountAmount'] = $pr['offer']['unitDiscount'];
        $product['effectivePrice'] = $pr['price'];
        $product['salePrice'] = $pr['price'];
        $product['cartPrice'] = $pr['price'];
        $product['priceDisplay'] = '₹' . number_format($pr['price'], 2);
        $product['originalPriceDisplay'] = '₹' . number_format($base, 2);
        $product['discountBadge'] = $pr['offer']['badge'];
        $product['offer'] = $pr['offer'];
    } else {
        $product['isGlobalDiscountActive'] = false;
        $product['globalDiscountPercent'] = 0;
        $product['discountAmount'] = 0;
        $product['effectivePrice'] = $base;
        $product['priceDisplay'] = '₹' . number_format($base, 2);
        $product['discountBadge'] = null;
        $product['offer'] = null;
    }
    return $product;
}

/**
 * Get comprehensive analytics and history for the Admin Panel.
 */
function getAdminDiscountOverview(): array {
    $data = loadDiscountData();
    $active = getActiveGlobalDiscount();
    $now = time();

    $products = getStorage('products', []);
    $totalProducts = count($products);

    $upcoming = [];
    $history = [];

    foreach ($data['campaigns'] as $c) {
        $startTs = strtotime($c['startDate'] ?? '1970-01-01');
        $endTs = strtotime($c['endDate'] ?? '1970-01-01');
        $isEnabled = !empty($c['enabled']);

        if ($active['active'] && $c['id'] === $active['campaignId']) {
            continue; // Active one shown in top spotlight
        }

        if ($isEnabled && $now < $startTs) {
            $c['status'] = 'SCHEDULED';
            $c['remainingTimeText'] = 'Starts in ' . formatRemainingTime($startTs - $now);
            $upcoming[] = $c;
        } else {
            if ($now > $endTs) {
                $c['status'] = 'EXPIRED';
            } elseif (!$isEnabled) {
                $c['status'] = 'PAUSED';
            }
            $history[] = $c;
        }
    }

    // Sort upcoming by start date ascending
    usort($upcoming, function($a, $b) {
        return strtotime($a['startDate']) - strtotime($b['startDate']);
    });

    // Sort history by updated/created descending
    usort($history, function($a, $b) {
        return strtotime($b['endDate'] ?? '1970-01-01') - strtotime($a['endDate'] ?? '1970-01-01');
    });

    return [
        'active' => $active,
        'totalProducts' => $totalProducts,
        'upcoming' => $upcoming,
        'history' => $history,
        'allCampaigns' => $data['campaigns']
    ];
}
