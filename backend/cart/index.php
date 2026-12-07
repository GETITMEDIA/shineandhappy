<?php
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../lib/discount.php';
require_once __DIR__ . '/../courier/index.php'; // shared ml / g / kg weight conversion
initGloworaSession();
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

$productsFile = __DIR__ . '/../../data/products.json';
$cartFile = __DIR__ . '/../../data/cart.json';
$products = file_exists($productsFile) ? json_decode(file_get_contents($productsFile), true) : [];
if (!is_array($products)) $products = [];

$activeDiscount = getActiveGlobalDiscount();

if (!isset($_SESSION['glowora_cart'])) {
    if (file_exists($cartFile)) {
        $saved = json_decode(file_get_contents($cartFile), true);
        $_SESSION['glowora_cart'] = is_array($saved) ? $saved : [];
    } else {
        $_SESSION['glowora_cart'] = [];
    }
}

// Recalculate cart item prices according to active discount state dynamically
function normalizeCartItemPrices(array &$cart, array $activeDiscount, array $productsMap): void {
    foreach ($cart as &$item) {
        $pid = $item['id'] ?? '';
        $matchedProd = $productsMap[$pid] ?? null;
        if (!$matchedProd) {
            continue;
        }
        // Price from the offers engine (best automatic product-level offer)
        $pr = productDisplayPricing($matchedProd);
        $basePrice = $pr['basePrice'];

        $item['originalPrice'] = $basePrice;
        if ($pr['offer']) {
            $item['price'] = $pr['price'];
            $item['discountPercent'] = $pr['offer']['percent'];
            $item['discountAmount'] = $pr['offer']['unitDiscount'];
            $item['isDiscountActive'] = true;
        } else {
            $item['price'] = $basePrice;
            $item['discountPercent'] = 0;
            $item['discountAmount'] = 0;
            $item['isDiscountActive'] = false;
        }
    }
    unset($item);
}

$prodMap = [];
foreach ($products as $p) {
    $prodMap[$p['id']] = $p;
}
normalizeCartItemPrices($_SESSION['glowora_cart'], $activeDiscount, $prodMap);

function buildCartResponse($cart, $activeDiscount) {
    $totalCount = 0;
    $subtotal = 0;
    $originalSubtotal = 0;
    $totalWeight = 0;

    foreach ($cart as $item) {
        $qty = intval($item['qty']);
        $price = floatval($item['price']);
        $orig = floatval($item['originalPrice'] ?? $price);
        $weight = parseProductWeightGrams($item, 100.0); // grams, decimals kept (ml / kg / mg converted)

        $totalCount += $qty;
        $subtotal += round($price * $qty, 2);
        $originalSubtotal += round($orig * $qty, 2);
        $totalWeight = round($totalWeight + $weight * $qty, 4);
    }

    $subtotal = round($subtotal, 2);
    $originalSubtotal = round($originalSubtotal, 2);
    $savings = round(max(0, $originalSubtotal - $subtotal), 2);

    return [
        'items' => array_values($cart),
        'totalCount' => $totalCount,
        'subtotal' => $subtotal,
        'originalSubtotal' => $originalSubtotal,
        'savings' => $savings,
        'discount' => [
            'active' => !empty($activeDiscount['active']),
            'percent' => $activeDiscount['discountPercent'] ?? 0,
            'campaignName' => $activeDiscount['campaignName'] ?? null
        ],
        'totalWeight' => $totalWeight,
        'totalWeightKg' => gramsToKg($totalWeight)
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = file_get_contents('php://input');
    $payload = json_decode($raw, true);
    if (!is_array($payload)) {
        $payload = $_POST;
    }

    $action = $payload['action'] ?? 'add';
    $productId = trim($payload['productId'] ?? '');
    $quantity = isset($payload['quantity']) ? intval($payload['quantity']) : 1;

    if ($action === 'sync' && isset($payload['items']) && is_array($payload['items'])) {
        $_SESSION['glowora_cart'] = $payload['items'];
        normalizeCartItemPrices($_SESSION['glowora_cart'], $activeDiscount, $prodMap);
    } elseif ($action === 'clear') {
        $_SESSION['glowora_cart'] = [];
    } elseif ($productId !== '') {
        $matchedProduct = null;
        foreach ($products as $p) {
            if ($p['id'] === $productId || $p['slug'] === $productId) {
                $matchedProduct = $p;
                break;
            }
        }

        if ($matchedProduct) {
            $foundIndex = -1;
            foreach ($_SESSION['glowora_cart'] as $idx => $ci) {
                if ($ci['id'] === $matchedProduct['id']) {
                    $foundIndex = $idx;
                    break;
                }
            }

            $pr = productDisplayPricing($matchedProduct);
            $basePrice = $pr['basePrice'];
            if ($pr['offer']) {
                $effectivePrice = $pr['price'];
                $discountPct = $pr['offer']['percent'];
                $discountAmt = $pr['offer']['unitDiscount'];
            } else {
                $effectivePrice = $basePrice;
                $discountPct = 0;
                $discountAmt = 0;
            }

            if ($action === 'add') {
                $addQty = max(1, $quantity);
                if ($foundIndex >= 0) {
                    $_SESSION['glowora_cart'][$foundIndex]['qty'] += $addQty;
                } else {
                    $_SESSION['glowora_cart'][] = [
                        'id' => $matchedProduct['id'],
                        'name' => $matchedProduct['name'],
                        'image' => $matchedProduct['frontImage'] ?? $matchedProduct['image'],
                        'originalPrice' => $basePrice,
                        'price' => $effectivePrice,
                        'discountPercent' => $discountPct,
                        'discountAmount' => $discountAmt,
                        'isDiscountActive' => !empty($activeDiscount['active']),
                        'size' => $matchedProduct['size'] ?? '',
                        'weightGrams' => $matchedProduct['weightGrams'] ?? 100,
                        'qty' => $addQty
                    ];
                }
            } elseif ($action === 'update') {
                if ($foundIndex >= 0) {
                    if ($quantity <= 0) {
                        array_splice($_SESSION['glowora_cart'], $foundIndex, 1);
                    } else {
                        $_SESSION['glowora_cart'][$foundIndex]['qty'] = $quantity;
                    }
                }
            } elseif ($action === 'remove') {
                if ($foundIndex >= 0) {
                    array_splice($_SESSION['glowora_cart'], $foundIndex, 1);
                }
            }
        }
    }

    @file_put_contents($cartFile, json_encode(array_values($_SESSION['glowora_cart']), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

echo json_encode(buildCartResponse($_SESSION['glowora_cart'], $activeDiscount), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
