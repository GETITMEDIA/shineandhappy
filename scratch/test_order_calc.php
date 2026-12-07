<?php
require_once __DIR__ . '/../backend/lib/discount.php';
require_once __DIR__ . '/../backend/lib/storage.php';

$activeDiscount = getActiveGlobalDiscount();
echo "Active Discount: " . ($activeDiscount['active'] ? "YES ({$activeDiscount['discountPercent']}%)" : "NO") . "\n";

$testItems = [
    ['id' => 'oil-herbal-hair', 'qty' => 1],
    ['id' => 'soap-manjistha', 'qty' => 2]
];

$products = getStorage('products', []);
$productMap = [];
foreach ($products as $p) {
    $productMap[$p['id']] = $p;
}

$subtotal = 0;
$savings = 0;

foreach ($testItems as $item) {
    $prod = $productMap[$item['id']];
    $basePrice = floatval($prod['cartPrice']);
    if ($activeDiscount['active'] && $activeDiscount['discountPercent'] > 0) {
        $calc = calculateProductDiscount($basePrice, $activeDiscount['discountPercent']);
        $unitPrice = $calc['finalPrice'];
        $discAmount = $calc['discountAmount'];
    } else {
        $unitPrice = $basePrice;
        $discAmount = 0;
    }
    $lineTotal = round($unitPrice * $item['qty'], 2);
    $subtotal += $lineTotal;
    $savings += round($discAmount * $item['qty'], 2);
    echo "Item: {$prod['name']} | Base: ₹{$basePrice} | Discount: ₹{$discAmount} | Final: ₹{$unitPrice} x {$item['qty']} = ₹{$lineTotal}\n";
}

echo "Total Subtotal: ₹{$subtotal}\n";
echo "Total Savings: ₹{$savings}\n";
