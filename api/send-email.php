<?php
require_once __DIR__ . '/../backend/lib/security.php';
require_once __DIR__ . '/../backend/lib/mailer.php';

requireCourierOrMainApi();
$in = readJsonInput();
if (!verifyCsrfToken($in['csrf_token'] ?? null)) {
    jsonResponse(['error' => 'Invalid CSRF token.'], 403);
}

$to = trim($in['to'] ?? '');
$subject = trim($in['subject'] ?? '');
$body = trim($in['body'] ?? '');
$orderId = trim($in['orderId'] ?? '');
if ($to === '' || $subject === '' || $body === '') {
    jsonResponse(['error' => 'Recipient email, subject, and body are required.'], 400);
}

$res = sendEmailViaPhpMailerOrSmtp($to, $subject, nl2br(e($body)), 'customer', $orderId, 'manual_email');
jsonResponse(['success' => true, 'result' => $res]);
