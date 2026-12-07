<?php
require_once __DIR__ . '/../config.php';
initGloworaSession();
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$ordersFile = __DIR__ . '/../../data/orders.json';
$orders = file_exists($ordersFile) ? json_decode(file_get_contents($ordersFile), true) : [];
if (!is_array($orders)) $orders = [];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $scope = $_GET['scope'] ?? 'customer';
    $orderId = trim($_GET['orderId'] ?? '');

    if ($orderId !== '') {
        foreach ($orders as $ord) {
            if ($ord['orderId'] === $orderId) {
                echo json_encode($ord, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
                exit;
            }
        }
        http_response_code(404);
        echo json_encode(['error' => 'Order not found']);
        exit;
    }

    if ($scope === 'admin') {
        // Return all orders newest first for the Website Owner Admin Order Management view
        echo json_encode(array_reverse($orders), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit;
    }

    // Customer scope: return orders belonging to logged-in customer
    if (!isset($_SESSION['glowora_user'])) {
        echo json_encode([]);
        exit;
    }
    $cid = $_SESSION['glowora_user']['id'];
    $email = strtolower($_SESSION['glowora_user']['email']);
    $custOrders = array_values(array_filter($orders, function ($o) use ($cid, $email) {
        return ($o['customerId'] ?? '') === $cid || strtolower($o['customer']['email'] ?? '') === $email;
    }));
    echo json_encode(array_reverse($custOrders), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

// POST: Admin Order Status & Consignment Tracking ID Update
$raw = file_get_contents('php://input');
$payload = json_decode($raw, true);
if (!is_array($payload)) $payload = $_POST;

$action = trim($payload['action'] ?? '');
$orderId = trim($payload['orderId'] ?? '');

if ($action === 'update_order' && $orderId !== '') {
    $newStatus = trim($payload['orderStatus'] ?? '');
    $trackingId = trim($payload['trackingId'] ?? '');

    $updatedOrder = null;
    foreach ($orders as &$ord) {
        if ($ord['orderId'] === $orderId) {
            if ($newStatus !== '') $ord['orderStatus'] = $newStatus;
            if ($trackingId !== '') $ord['trackingId'] = $trackingId;
            $ord['updatedAt'] = date('c');
            $updatedOrder = $ord;
            break;
        }
    }
    unset($ord);

    if (!$updatedOrder) {
        http_response_code(404);
        echo json_encode(['error' => 'Order not found']);
        exit;
    }

    file_put_contents($ordersFile, json_encode($orders, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    echo json_encode(['success' => true, 'order' => $updatedOrder], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

http_response_code(400);
echo json_encode(['error' => 'Invalid order management action.']);
