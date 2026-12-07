<?php
/**
 * PUBLIC SITE INFO (/api/site-info.php) — non-secret values managed in Main Admin > Settings.
 * Support hours are editable by the owner (never shown as 24/7).
 */
require_once __DIR__ . '/../backend/lib/security.php';
$settings = getStorage('settings', []);
$w = $settings['website'] ?? [];
header('Cache-Control: public, max-age=300');
jsonResponse([
    'supportHours' => (string)($w['supportHours'] ?? 'Monday–Saturday, 10 AM–6 PM IST; Sunday closed'),
    'supportPhone' => (string)($w['supportPhone'] ?? '+91 94872 81913'),
    'supportEmail' => (string)($w['supportEmail'] ?? 'shineandhappy05@gmail.com'),
    'whatsapp' => '919487281913',
    'instagram' => 'https://instagram.com/happyshine2025',
    // Final report §12: only the official Facebook page URL entered by the owner (Settings → Facebook Page URL); empty = links hidden
    'facebook' => (string)($w['facebookUrl'] ?? ''),
    'youtube' => (string)($w['youtubeUrl'] ?? ''),
    'since' => '13 June 2025',
]);
