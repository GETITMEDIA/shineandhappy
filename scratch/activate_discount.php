<?php
require_once __DIR__ . '/../backend/lib/discount.php';

$now = time();
$startDate = date('Y-m-d\TH:i', strtotime('2026-11-22 00:00:00'));
$endDate = date('Y-m-d\TH:i', strtotime('2026-11-26 23:59:59'));

$campaign = [
    'id' => 'camp_20261122_site15',
    'name' => 'Site-Wide 15% OFF - 4 Days Special',
    'discountPercent' => 15,
    'startDate' => '2026-11-22T00:00',
    'endDate' => '2026-11-26T23:59',
    'durationDays' => 4,
    'enabled' => true,
    'status' => 'ACTIVE',
    'createdAt' => date('c'),
    'updatedAt' => date('c')
];

$data = [
    'activeCampaignId' => 'camp_20261122_site15',
    'globalEnabled' => true,
    'campaigns' => [$campaign]
];

saveDiscountData($data);

$active = getActiveGlobalDiscount();
echo "Active Discount Result:\n";
echo json_encode($active, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
