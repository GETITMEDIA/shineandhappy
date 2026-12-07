<?php
/**
 * REVIEWS API (/api/reviews.php)
 * GET  — approved reviews only (public). Admin controls are never exposed here.
 * POST — logged-in customer submits rating + text + optional photo → status "pending" until approved.
 */
require_once __DIR__ . '/../backend/lib/security.php';
require_once __DIR__ . '/../backend/lib/reviews.php';
startSecureSession();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $limit = max(1, min(200, intval($_GET['limit'] ?? 60)));
    $page = max(1, intval($_GET['page'] ?? 1));
    $pid = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_GET['productId'] ?? ''));
    $sort = (string)($_GET['sort'] ?? 'recent');                 // recent | high | low
    $withPhotos = !empty($_GET['photos']);
    $verifiedOnly = !empty($_GET['verified']);
    $featured = !empty($_GET['featured']);                       // homepage: admin-featured reviews first
    $minStars = max(0, min(5, intval($_GET['stars'] ?? 0)));
    $all = reviewsLoad();
    $summary = reviewsSummary($all);
    $rows = [];
    foreach ($all as $r) {
        if (($r['status'] ?? '') !== 'approved') continue;           // pending / hidden / rejected are never public
        if ($pid !== '' && ($r['productId'] ?? '') !== $pid) continue; // product pages: only that product's reviews
        if ($withPhotos && !reviewsApprovedPhotos($r)) continue;
        if ($verifiedOnly && empty($r['verified'])) continue;
        if ($minStars && (int)($r['rating'] ?? 0) !== $minStars) continue;
        $rows[] = $r;
    }
    usort($rows, function ($a, $b) use ($sort, $featured) {
        if ($featured && !empty($a['featured']) !== !empty($b['featured'])) return !empty($b['featured']) <=> !empty($a['featured']);
        if ($sort === 'high' || $sort === 'low') {
            $c = (int)($a['rating'] ?? 0) <=> (int)($b['rating'] ?? 0);
            if ($c !== 0) return $sort === 'high' ? -$c : $c;
        }
        return strcmp((string)($b['createdAt'] ?? ''), (string)($a['createdAt'] ?? ''));
    });
    $total = count($rows);
    $out = array_map('reviewsPublicShape', array_slice($rows, ($page - 1) * $limit, $limit));
    header('Cache-Control: no-cache');
    jsonResponse(['success' => true, 'reviews' => $out, 'total' => $summary['overall']['approved'], 'matching' => $total, 'page' => $page,
        'pages' => max(1, (int)ceil($total / $limit)), 'overall' => $summary['overall'],
        'product' => $pid !== '' ? ($summary['products'][$pid] ?? ['count' => 0, 'rated' => 0, 'avg' => null, 'hist' => [5 => 0, 4 => 0, 3 => 0, 2 => 0, 1 => 0]]) : null]);
}

$customer = currentCustomer();
if (!$customer) {
    jsonResponse(['error' => 'Please log in to share your experience.'], 401);
}
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '') {
    $oh = (string)parse_url($origin, PHP_URL_HOST) . (parse_url($origin, PHP_URL_PORT) ? ':' . parse_url($origin, PHP_URL_PORT) : '');
    if (strcasecmp($oh, $_SERVER['HTTP_HOST'] ?? '') !== 0) jsonResponse(['error' => 'Forbidden'], 403);
}

$rating = intval($_POST['rating'] ?? 0);
$text = trim((string)($_POST['text'] ?? ''));
$title = mb_substr(trim(strip_tags((string)($_POST['title'] ?? ''))), 0, 100);
$productId = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_POST['productId'] ?? ''));
if ($rating < 1 || $rating > 5) jsonResponse(['error' => 'Please choose a rating from 1 to 5 stars.'], 400);
if (mb_strlen($text) < 10 || mb_strlen($text) > 1200) jsonResponse(['error' => 'Please write between 10 and 1200 characters.'], 400);

$product = null;
foreach (getStorage('products', []) as $p) {
    if (($p['id'] ?? '') === $productId) { $product = $p; break; }
}
if (!$product) jsonResponse(['error' => 'Please select a valid product.'], 400);

// Simple rate limit: max 5 submissions per customer per 24 h
$list = reviewsLoad();
$recent = 0;
foreach ($list as $r) {
    if (($r['customerId'] ?? '') === $customer['id'] && strtotime((string)($r['createdAt'] ?? '')) > time() - 86400) $recent++;
}
if ($recent >= 5) jsonResponse(['error' => 'You have reached today\'s review limit. Please try again tomorrow.'], 429);

// No duplicates: one review per product per customer (a pending or published one blocks a second)
foreach ($list as $r) {
    if (($r['customerId'] ?? '') === $customer['id'] && ($r['productId'] ?? '') === $productId && in_array($r['status'] ?? '', ['pending', 'approved'], true)) {
        jsonResponse(['error' => ($r['status'] === 'pending' ? 'Your review of this product is already waiting for approval.' : 'You have already reviewed this product. Thank you!')], 409);
    }
}

// Up to 5 optional photos (JPG / PNG / WebP, 5 MB each), checked on the server, location data removed, kept private until approved
$files = [];
if (!empty($_FILES['photos']) && is_array($_FILES['photos']['name'] ?? null)) {
    foreach ($_FILES['photos']['name'] as $k => $nm) {
        if (($_FILES['photos']['error'][$k] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
        $files[] = ['name' => $nm, 'type' => $_FILES['photos']['type'][$k], 'tmp_name' => $_FILES['photos']['tmp_name'][$k], 'error' => $_FILES['photos']['error'][$k], 'size' => $_FILES['photos']['size'][$k]];
    }
} elseif (!empty($_FILES['photo']) && ($_FILES['photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    $files[] = $_FILES['photo'];
}
if (count($files) > 5) jsonResponse(['error' => 'You can add up to 5 photos.'], 400);
if ($files && empty($_POST['photoConsent'])) jsonResponse(['error' => 'Please tick the box to agree that your photos may be published with your review.'], 400);
$photos = [];
foreach ($files as $f) {
    $sv = reviewsSavePhoto($f);
    if (!$sv['ok']) {
        foreach ($photos as $done) @unlink(APP_ROOT . '/' . $done['path']);
        jsonResponse(['error' => $sv['error']], 400);
    }
    $photos[] = ['path' => $sv['path'], 'status' => 'pending'];
}
$photo = '';

[$verified, $orderRef] = reviewsIsVerifiedPurchase((string)$customer['id'], $productId);
$customers = getStorage('customers', []);
$display = '';
foreach ($customers as $c) {
    if (($c['id'] ?? '') === $customer['id']) {
        $n = trim((string)($c['name'] ?? ''));
        $m = preg_replace('/\D+/', '', (string)($c['mobile'] ?? ''));
        $display = ($n !== '' && !preg_match('/^\+?\d[\d\s-]{5,}$/', $n)) ? $n : ($m !== '' ? 'Shine ' . substr($m, -4) : 'Shine Member');
        break;
    }
}

$list[] = [
    'id' => 'RV-' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 8)),
    'customerId' => (string)$customer['id'],
    'name' => $display ?: 'Shine Member',
    'rating' => $rating,
    'title' => $title,
    'text' => strip_tags($text),
    'photos' => $photos,
    'productId' => $productId,
    'product' => (string)($product['name'] ?? ''),
    'productImage' => (string)($product['image'] ?? ''),
    'photo' => $photo,
    'verified' => $verified,
    'orderRef' => $orderRef,
    'source' => 'Website',
    'status' => 'pending',
    'moderationReason' => '',
    'createdAt' => date('c'),
    'history' => [['at' => date('c'), 'by' => 'customer', 'action' => 'submitted']],
];
reviewsSave($list);
jsonResponse(['success' => true, 'message' => 'Thank you! Your review has been received and will appear after approval.']);
