<?php
/**
 * Public Discount Status API
 * Returns active global discount parameters in JSON format.
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type');

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(200);
    exit;
}

require_once __DIR__ . '/../lib/discount.php';

$discount = getActiveGlobalDiscount();

echo json_encode([
    'success' => true,
    'active' => $discount['active'],
    'status' => $discount['status'],
    'discountPercent' => $discount['discountPercent'],
    'campaignId' => $discount['campaignId'],
    'campaignName' => $discount['campaignName'],
    'startDate' => $discount['startDate'],
    'endDate' => $discount['endDate'],
    'durationDays' => $discount['durationDays'],
    'remainingSeconds' => $discount['remainingSeconds'],
    'remainingText' => $discount['remainingText'],
    'serverTime' => date('Y-m-d\TH:i:s')
], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
