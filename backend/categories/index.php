<?php
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

$file = __DIR__ . '/../../data/categories.json';
if (!file_exists($file)) {
    http_response_code(404);
    echo json_encode(['error' => 'Categories data file not found']);
    exit;
}

$categories = json_decode(file_get_contents($file), true);
$id = isset($_GET['id']) ? trim($_GET['id']) : '';
$slug = isset($_GET['slug']) ? trim($_GET['slug']) : '';

if ($id !== '' || $slug !== '') {
    foreach ($categories as $cat) {
        if (($id !== '' && $cat['id'] === $id) || ($slug !== '' && $cat['slug'] === $slug)) {
            echo json_encode($cat, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
            exit;
        }
    }
    http_response_code(404);
    echo json_encode(['error' => 'Category not found']);
    exit;
}

echo json_encode($categories, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
