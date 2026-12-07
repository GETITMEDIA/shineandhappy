<?php
require_once __DIR__ . '/../backend/lib/security.php';
require_once __DIR__ . '/../backend/lib/whatsapp.php';

requireCourierOrMainApi();
$in = readJsonInput();
if (!verifyCsrfToken($in['csrf_token'] ?? null)) {
    jsonResponse(['error' => 'Invalid CSRF token.'], 403);
}

$to = trim($in['to'] ?? '');
$message = trim($in['message'] ?? '');
$orderId = trim($in['orderId'] ?? '');
if ($to === '' || $message === '') {
    jsonResponse(['error' => 'Recipient number and message are required.'], 400);
}

$res = sendWhatsAppCloudMessage($to, $message, 'customer', $orderId, 'manual_whatsapp');
jsonResponse(['success' => true, 'result' => $res]);
