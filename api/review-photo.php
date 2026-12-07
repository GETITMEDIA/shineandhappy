<?php
/**
 * REVIEW PHOTOS (/api/review-photo.php?id=RV-…&n=0)
 * Customers' photos stay private until the admin approves BOTH the review and that photo.
 * The main admin can open any photo (to moderate it). Files live outside the public folders.
 */
require_once __DIR__ . '/../backend/lib/security.php';
require_once __DIR__ . '/../backend/lib/reviews.php';
startSecureSession();

$id = (string)($_GET['id'] ?? '');
$n = (int)($_GET['n'] ?? 0);
$isAdmin = (bool)currentMainAdmin();
$path = '';
foreach (reviewsLoad() as $r) {
    if (($r['id'] ?? '') !== $id) continue;
    if ($n === -1) {
        // older single-photo reviews
        if ($isAdmin || ($r['status'] ?? '') === 'approved') $path = (string)($r['photo'] ?? '');
    } else {
        $ph = $r['photos'][$n] ?? null;
        if ($ph && ($isAdmin || (($r['status'] ?? '') === 'approved' && ($ph['status'] ?? '') === 'approved'))) $path = (string)($ph['path'] ?? '');
    }
    break;
}
$base = realpath(APP_ROOT);
$abs = $path !== '' ? realpath(APP_ROOT . '/' . $path) : false;
if (!$abs || strpos($abs, $base) !== 0 || !is_file($abs)) { http_response_code(404); exit('Not found'); }
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($abs);
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) { http_response_code(404); exit('Not found'); }
header('Content-Type: ' . $mime);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: ' . ($isAdmin ? 'private, no-store' : 'public, max-age=3600'));
readfile($abs);
