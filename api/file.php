<?php
/**
 * PRIVATE FILE ACCESS (/api/file.php)
 *   ?type=receipt&order=ID&parcel=N   courier receipt copy
 *   ?type=claim&claim=ID&n=N          claim photo
 * Customers can open only files of their own orders/claims. Main admin can open everything.
 */
require_once __DIR__ . '/../backend/lib/security.php';
require_once __DIR__ . '/../backend/lib/shipment.php';
startSecureSession();

$admin = currentMainAdmin();
$customer = currentCustomer();
if (!$admin && !$customer) { http_response_code(401); exit('Please log in.'); }

$type = $_GET['type'] ?? '';
$path = '';
if ($type === 'receipt') {
    $oid = (string)($_GET['order'] ?? '');
    $n = (int)($_GET['parcel'] ?? 0);
    foreach (getStorage('orders', []) as $o) {
        if (($o['orderId'] ?? '') !== $oid) continue;
        if (!$admin && !shipCustomerOwnsOrder($o, $customer)) break;
        $path = $o['shipment']['parcels'][$n]['receipt']['path'] ?? '';
    }
} elseif ($type === 'claim') {
    $id = (string)($_GET['claim'] ?? '');
    $n = (int)($_GET['n'] ?? 0);
    foreach (getStorage('claims', []) as $c) {
        if (($c['id'] ?? '') !== $id) continue;
        if (!$admin && ($c['customerId'] ?? '') !== ($customer['id'] ?? '')) break;
        $path = $c['photos'][$n]['path'] ?? '';
    }
}
$full = $path !== '' ? realpath(STORAGE_DIR . '/private/' . $path) : false;
$base = realpath(STORAGE_DIR . '/private');
if (!$full || !$base || strpos($full, $base) !== 0 || !is_file($full)) { http_response_code(404); exit('File not found.'); }
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($full);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true)) { http_response_code(415); exit; }
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($full));
header('Content-Disposition: inline; filename="' . basename($full) . '"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($full);
