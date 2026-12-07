<?php
require_once __DIR__ . '/../backend/lib/security.php';
require_once __DIR__ . '/../backend/lib/whatsapp.php';
require_once __DIR__ . '/../backend/lib/courier_api.php';

$actor = requireCourierOrMainApi();
if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    jsonResponse(['error' => 'Invalid CSRF token.'], 403);
}

$orderId = trim($_POST['orderId'] ?? '');
guardCourierOrderAccess($actor, $orderId);
$proofType = trim($_POST['proofType'] ?? 'courier_proof'); // 'courier_proof' or 'package_image'
if ($orderId === '' || empty($_FILES['image'])) {
    jsonResponse(['error' => 'orderId and image file are required.'], 400);
}

$folder = ($proofType === 'package_image') ? 'shipment-images' : 'courier-proofs';
$upload = handleSecureImageUpload($_FILES['image'], $folder, $orderId . '_' . $proofType);
if (!$upload['ok']) {
    jsonResponse(['error' => $upload['error']], 400);
}

$orders = getStorage('orders', []);
$updated = null;
foreach ($orders as &$o) {
    if (($o['orderId'] ?? '') === $orderId) {
        if ($proofType === 'package_image') {
            $o['packageImage'] = $upload['relativePath'];
        } else {
            $o['courierProofImage'] = $upload['relativePath'];
        }
        $o['updatedAt'] = date('c');
        $updated = $o;
        break;
    }
}
unset($o);

if (!$updated) {
    jsonResponse(['error' => 'Order not found.'], 404);
}

saveStorage('orders', $orders);
appendOrderTrackingStep(
    $orderId,
    $updated['orderStatus'] ?? 'Shipped',
    $updated['currentLocation'] ?? 'Dispatch Hub',
    ($proofType === 'package_image' ? 'Package image uploaded.' : 'Courier receipt / shipping proof uploaded.'),
    $upload['relativePath'],
    $actor['name'] ?? 'Courier Agent'
);
notifyCustomerWhatsAppEvent($updated, 'proof_uploaded', 'Shipping proof image has been uploaded for your parcel.');

jsonResponse(['success' => true, 'path' => $upload['relativePath'], 'order' => $updated]);
