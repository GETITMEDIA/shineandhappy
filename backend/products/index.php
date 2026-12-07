<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

require_once __DIR__ . '/../lib/discount.php';

$file = __DIR__ . '/../../data/products.json';
if (!file_exists($file)) {
    http_response_code(404);
    echo json_encode(['error' => 'Products data file not found']);
    exit;
}

$products = json_decode(file_get_contents($file), true);
if (!is_array($products)) {
    $products = [];
}

$activeDiscount = getActiveGlobalDiscount();

// Dynamically apply active discount if present
$products = array_map(function($p) use ($activeDiscount) {
    return applyDiscountToProduct($p, $activeDiscount);
}, $products);

$id = isset($_GET['id']) ? trim($_GET['id']) : '';
$slug = isset($_GET['slug']) ? trim($_GET['slug']) : '';
$categoryId = isset($_GET['categoryId']) ? trim($_GET['categoryId']) : '';
$category = isset($_GET['category']) ? trim($_GET['category']) : '';

if ($id !== '' || $slug !== '') {
    foreach ($products as $prod) {
        if (($id !== '' && $prod['id'] === $id) || ($slug !== '' && $prod['slug'] === $slug)) {
            echo json_encode($prod, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            exit;
        }
    }
    http_response_code(404);
    echo json_encode(['error' => 'Product not found']);
    exit;
}

if ($categoryId !== '' || $category !== '') {
    $filtered = array_values(array_filter($products, function ($p) use ($categoryId, $category) {
        if ($categoryId !== '' && $p['categoryId'] === $categoryId) return true;
        if ($category !== '' && ($p['category'] === $category || $p['categoryName'] === $category)) return true;
        return false;
    }));
    echo json_encode($filtered, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

echo json_encode($products, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
