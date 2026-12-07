<?php
/**
 * MANUAL COURIER TRACKING + CLAIMS (no courier API)
 * Staff/owner enter courier, AWB, receipt and status by hand after pickup.
 * Everything is recorded in order['shipmentHistory'] (never deleted) and in tracking.json (customer timeline).
 * Private files (receipts, claim photos) live in backend/storage/private — served only through
 * api/file.php after an ownership check.
 */
require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/courier_api.php';

const SHIP_SEQUENCE = ['Order Confirmed', 'Packed', 'Picked Up', 'Shipped', 'In Transit', 'Out for Delivery', 'Delivered'];
const SHIP_EXCEPTIONS = ['Delivery Attempt Failed', 'Delayed', 'RTO', 'Cancelled'];
const CLAIM_OPEN = ['Submitted', 'Under Review', 'Approved – Refund Pending'];

function shipPrivateDir(string $sub): string {
    $d = STORAGE_DIR . '/private/' . preg_replace('/[^a-z0-9_-]/i', '', $sub);
    if (!is_dir($d)) @mkdir($d, 0775, true);
    return $d;
}

/** Save an uploaded JPG/PNG/WEBP (and optionally PDF) privately. Returns ['ok','path','mime','name'] */
function shipSavePrivateFile(array $file, string $sub, string $prefix, bool $allowPdf = true, int $maxMb = 8): array {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) return ['ok' => false, 'error' => 'File upload failed.'];
    if (($file['size'] ?? 0) > $maxMb * 1024 * 1024) return ['ok' => false, 'error' => "File is larger than {$maxMb} MB."];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if ($allowPdf) $allowed['application/pdf'] = 'pdf';
    if (!isset($allowed[$mime])) return ['ok' => false, 'error' => 'Only JPG, PNG' . ($allowPdf ? ', PDF' : '') . ' or WEBP files are allowed.'];
    $name = preg_replace('/[^A-Za-z0-9_-]/', '', $prefix) . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(5)) . '.' . $allowed[$mime];
    $dir = shipPrivateDir($sub);
    if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) return ['ok' => false, 'error' => 'Could not store the file.'];
    return ['ok' => true, 'path' => $sub . '/' . $name, 'mime' => $mime, 'name' => basename((string)($file['name'] ?? $name))];
}

function shipCourierList(): array {
    $out = [];
    foreach (getStorage('couriers', []) as $c) if (!empty($c['active'])) $out[$c['id']] = $c;
    return $out;
}

/** Customer-safe shipment view of an order (no staff names, no other customers' details). */
function shipCustomerView(array $o, array $trackingAll, string $fileBase = 'api/file.php'): array {
    $s = $o['shipment'] ?? [];
    $parcels = [];
    foreach (($s['parcels'] ?? []) as $i => $p) {
        $parcels[] = [
            'courier' => $p['courierName'] ?? '',
            'awb' => $p['awb'] ?? '',
            'trackingUrl' => !empty($p['awb']) ? buildCourierTrackingUrl($p['courierId'] ?? '', $p['awb']) : '',
            'receiptUrl' => !empty($p['receipt']['path']) ? $fileBase . '?type=receipt&order=' . urlencode($o['orderId']) . '&parcel=' . $i : '',
            'receiptType' => !empty($p['receipt']['mime']) ? ($p['receipt']['mime'] === 'application/pdf' ? 'pdf' : 'image') : '',
        ];
    }
    // legacy single-AWB orders
    if (!$parcels && !empty($o['trackingId'])) {
        $cid = $o['actualCourierId'] ?? ($o['selectedCourierId'] ?? '');
        $parcels[] = ['courier' => $o['actualCourierName'] ?? ($o['selectedCourierName'] ?? ''), 'awb' => $o['trackingId'], 'trackingUrl' => buildCourierTrackingUrl($cid, $o['trackingId']), 'receiptUrl' => '', 'receiptType' => ''];
    }
    $timeline = [];
    foreach (($trackingAll[$o['orderId']] ?? []) as $t) {
        $timeline[] = ['status' => $t['status'] ?? '', 'at' => $t['eventAt'] ?? ($t['timestamp'] ?? ''), 'location' => $t['location'] ?? '', 'note' => $t['description'] ?? ''];
    }
    $last = $s['lastUpdatedAt'] ?? null;
    foreach ($timeline as $t) if (!$last || strtotime($t['at']) > strtotime($last)) $last = $t['at'];
    return [
        'parcels' => $parcels,
        'dispatchedAt' => $s['dispatchedAt'] ?? ($o['shippingDate'] ?? null),
        'deliveredAt' => $o['deliveredAt'] ?? null,
        'status' => $o['orderStatus'] ?? '',
        'lastUpdatedAt' => $last,
        'timeline' => $timeline,
        'manual' => true,
    ];
}

function shipCustomerOwnsOrder(array $o, array $customer): bool {
    if (($o['customerId'] ?? '') === ($customer['id'] ?? '')) return true;
    $em = strtolower($customer['email'] ?? '');
    $mo = preg_replace('/\D+/', '', $customer['mobile'] ?? '');
    if ($em !== '' && strtolower($o['customer']['email'] ?? '') === $em) return true;
    if ($mo !== '' && preg_replace('/\D+/', '', $o['customer']['mobile'] ?? '') === $mo) return true;
    return false;
}

/* ------------------------------------------------------------------ claims */
function claimsForOrder(string $orderId): array {
    return array_values(array_filter(getStorage('claims', []), function ($c) use ($orderId) { return ($c['orderId'] ?? '') === $orderId; }));
}
function claimCustomerView(array $c, string $fileBase = 'api/file.php'): array {
    $photos = [];
    foreach (($c['photos'] ?? []) as $i => $p) $photos[] = $fileBase . '?type=claim&claim=' . urlencode($c['id']) . '&n=' . $i;
    return [
        'id' => $c['id'], 'orderId' => $c['orderId'], 'type' => $c['type'], 'items' => $c['items'] ?? [],
        'reason' => $c['reason'] ?? '', 'description' => $c['description'] ?? '', 'resolution' => $c['resolution'] ?? 'Refund',
        'status' => $c['status'], 'decisionReason' => $c['decisionReason'] ?? '', 'refundAmount' => $c['refundAmount'] ?? null,
        'refundReference' => $c['refundReference'] ?? '', 'replacementOrderId' => $c['replacementOrderId'] ?? '',
        'videoLink' => $c['videoLink'] ?? '', 'photos' => $photos, 'createdAt' => $c['createdAt'], 'updatedAt' => $c['updatedAt'] ?? $c['createdAt'],
        'history' => array_map(function ($h) { return ['at' => $h['at'], 'status' => $h['status'], 'note' => $h['note'] ?? '']; }, $c['history'] ?? []),
    ];
}
