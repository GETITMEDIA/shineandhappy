<?php
/**
 * Shine Rewards daily job — run once a day (e.g. Hostinger cron: php /path/backend/cron/rewards_daily.php)
 * Credits delivered orders after the return window, expires 365-day batches,
 * sends 30/7-day expiry reminders, recalculates tiers. Safe to run any number of times.
 */
if (PHP_SAPI !== 'cli' && !isset($_GET['key'])) { http_response_code(403); exit('CLI only'); }
require_once __DIR__ . '/../lib/rewards.php';
$r = rewardsSync();
echo 'Shine Rewards sync ' . $r['at'] . ' — ' . $r['changes'] . " change(s)\n";
