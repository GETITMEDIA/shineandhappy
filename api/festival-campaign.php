<?php
/**
 * Festival & Special Offers Campaign API
 * Returns active campaign config for the frontend, or saves updates from Admin.
 */
require_once __DIR__ . '/../backend/lib/security.php';
startSecureSession();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$defaultCampaign = [
    'campaignEnabled' => false,
    'introAnimationEnabled' => true,
    'promotionalPopupEnabled' => true,
    'fireworksEnabled' => true,
    'decorationsEnabled' => true,
    'backgroundEffectsEnabled' => true,
    'animationDuration' => 4,
    'popupDelay' => 2,
    'theme' => 'diwali',
    'heading' => 'Grand Diwali Festive Utsav',
    'subtitle' => 'Light Up Your Natural Glow with Herbal Pureness',
    'description' => 'Celebrate the Festival of Lights with 100% handmade, artisanal botanical skincare & haircare.',
    'discountDetails' => 'FLAT 35% OFF • CODE: DIWALI35',
    'ctaButtonText' => 'Shop Festive Specials',
    'productOrCategory' => 'all',
    'destinationLink' => 'index.html#bestsellers-section',
    'popupImage' => 'image/all_cat_banner/Serum_banner_01.png',
    'backgroundImage' => '',
    'startDate' => '2026-11-01T00:00',
    'endDate' => '2026-12-31T23:59',
    'displayFrequency' => 'once_per_session',
    'priority' => 'high',
    'selectedProductId' => 'soap-herbal-veppalai'
];

if ($method === 'GET') {
    $campaign = getStorage('festival_campaign', $defaultCampaign);
    if (!is_array($campaign)) {
        $campaign = $defaultCampaign;
    }

    // Date range validation
    $now = date('Y-m-d\TH:i');
    $startDate = $campaign['startDate'] ?? '';
    $endDate = $campaign['endDate'] ?? '';

    $isWithinDates = true;
    if (!empty($startDate) && $now < $startDate) {
        $isWithinDates = false;
    }
    if (!empty($endDate) && $now > $endDate) {
        $isWithinDates = false;
    }

    $campaign['isActiveNow'] = !empty($campaign['campaignEnabled']) && $isWithinDates;

    // Attach mini product preview if specified
    $productId = $campaign['selectedProductId'] ?? '';
    if (!empty($productId) && $productId !== 'none') {
        $products = getStorage('products', []);
        foreach ($products as $p) {
            if (($p['id'] ?? '') === $productId) {
                $campaign['productPreview'] = [
                    'id' => $p['id'],
                    'name' => $p['name'] ?? '',
                    'categoryName' => $p['categoryName'] ?? '',
                    'salePrice' => $p['salePrice'] ?? ($p['offerPrice'] ?? ($p['cartPrice'] ?? 149)),
                    'regularPrice' => $p['regularPrice'] ?? ($p['mrp'] ?? 199),
                    'image' => $p['image'] ?? ($p['images']['front'] ?? ''),
                    'size' => $p['size'] ?? ''
                ];
                break;
            }
        }
    }

    echo json_encode([
        'ok' => true,
        'campaign' => $campaign
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($method === 'POST') {
    // Authenticate admin session or CSRF
    $admin = currentMainAdmin();
    $inputJson = file_get_contents('php://input');
    $postData = json_decode($inputJson, true);
    if (!is_array($postData)) {
        $postData = $_POST;
    }

    $csrfToken = $postData['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    $isValidCsrf = !empty($csrfToken) && verifyCsrfToken($csrfToken);

    if (!$admin && !$isValidCsrf) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Unauthorized or invalid CSRF token.']);
        exit;
    }

    $existing = getStorage('festival_campaign', $defaultCampaign);
    if (!is_array($existing)) {
        $existing = $defaultCampaign;
    }

    $allowedThemes = ['diwali', 'christmas', 'new_year', 'pongal', 'custom'];
    $theme = trim($postData['theme'] ?? ($existing['theme'] ?? 'diwali'));
    if (!in_array($theme, $allowedThemes, true)) {
        $theme = 'diwali';
    }

    $allowedFrequencies = ['always', 'once_per_session', 'once_per_day'];
    $freq = trim($postData['displayFrequency'] ?? ($existing['displayFrequency'] ?? 'once_per_session'));
    if (!in_array($freq, $allowedFrequencies, true)) {
        $freq = 'once_per_session';
    }

    $updated = [
        'campaignEnabled' => !empty($postData['campaignEnabled']),
        'introAnimationEnabled' => !empty($postData['introAnimationEnabled']),
        'promotionalPopupEnabled' => !empty($postData['promotionalPopupEnabled']),
        'fireworksEnabled' => !empty($postData['fireworksEnabled']),
        'decorationsEnabled' => !empty($postData['decorationsEnabled']),
        'backgroundEffectsEnabled' => !empty($postData['backgroundEffectsEnabled']),
        'animationDuration' => max(1, min(15, intval($postData['animationDuration'] ?? 4))),
        'popupDelay' => max(0, min(10, intval($postData['popupDelay'] ?? 2))),
        'theme' => $theme,
        'heading' => trim($postData['heading'] ?? 'Grand Festive Celebration'),
        'subtitle' => trim($postData['subtitle'] ?? ''),
        'description' => trim($postData['description'] ?? ''),
        'discountDetails' => trim($postData['discountDetails'] ?? ''),
        'ctaButtonText' => trim($postData['ctaButtonText'] ?? 'Shop Now'),
        'productOrCategory' => trim($postData['productOrCategory'] ?? 'all'),
        'destinationLink' => trim($postData['destinationLink'] ?? 'index.html#bestsellers-section'),
        'popupImage' => trim($postData['popupImage'] ?? 'image/all_cat_banner/Serum_banner_01.png'),
        'backgroundImage' => trim($postData['backgroundImage'] ?? ''),
        'startDate' => trim($postData['startDate'] ?? date('Y-m-d\T00:00')),
        'endDate' => trim($postData['endDate'] ?? date('Y-m-d\T23:59', strtotime('+30 days'))),
        'displayFrequency' => $freq,
        'priority' => trim($postData['priority'] ?? 'high'),
        'selectedProductId' => trim($postData['selectedProductId'] ?? '')
    ];

    saveStorage('festival_campaign', $updated);

    // Sync static fallback in /data/festival_campaign.json
    $syncPath = APP_ROOT . '/data/festival_campaign.json';
    @file_put_contents($syncPath, json_encode($updated, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

    echo json_encode([
        'ok' => true,
        'message' => 'Festival campaign settings updated successfully.',
        'campaign' => $updated
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit;
}
