<?php
require_once __DIR__ . '/../backend/lib/security.php';

$products = getStorage('products', []);
$cat = trim($_GET['category'] ?? '');
$q = strtolower(trim($_GET['q'] ?? ''));

$filtered = array_values(array_filter($products, function ($p) use ($cat, $q) {
    if (isset($p['active']) && $p['active'] === false) return false;
    if ($cat !== '' && strcasecmp($p['categoryName'] ?? '', $cat) !== 0 && strcasecmp($p['category'] ?? '', $cat) !== 0) {
        return false;
    }
    if ($q !== '') {
        $hay = strtolower(($p['name'] ?? '') . ' ' . ($p['description'] ?? '') . ' ' . ($p['categoryName'] ?? ''));
        if (strpos($hay, $q) === false) return false;
    }
    return true;
}));

jsonResponse(['success' => true, 'count' => count($filtered), 'products' => $filtered]);
