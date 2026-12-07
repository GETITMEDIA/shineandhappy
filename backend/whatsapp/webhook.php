<?php
/**
 * ============================================================================
 * SHINE & HAPPY — META WHATSAPP CLOUD API WEBHOOK
 * Public URL:  https://<your-domain>/backend/whatsapp/webhook.php
 *
 * GET  : Meta verification handshake (hub.mode / hub.verify_token / hub.challenge)
 * POST : Webhook events. Signature (X-Hub-Signature-256) is checked with the
 *        Meta App Secret before anything is processed. Message status events
 *        (sent / delivered / read / failed) update the matching record in
 *        backend/storage/notifications.json (matched by WhatsApp message id).
 *
 * Secrets are read server-side only (never sent to the browser):
 *   backend/storage/settings.json  → whatsapp.webhookVerifyToken, whatsapp.appSecret
 *   (set them in Main Admin → Settings & Backup → WhatsApp), or environment
 *   variables WHATSAPP_WEBHOOK_VERIFY_TOKEN / WHATSAPP_APP_SECRET.
 * ============================================================================
 */
declare(strict_types=1);

error_reporting(0);
@ini_set('display_errors', '0');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

require_once __DIR__ . '/../lib/storage.php';

const WA_WEBHOOK_LOG = 'whatsapp_webhook_log';   // backend/storage/whatsapp_webhook_log.json
const WA_WEBHOOK_SEEN = 'whatsapp_webhook_seen'; // de-duplication keys
const WA_LOG_MAX = 1000;
const WA_SEEN_MAX = 5000;
const WA_MAX_BODY = 1048576; // 1 MB

function waWebhookSecrets(): array {
    $settings = getStorage('settings', []);
    $wa = is_array($settings['whatsapp'] ?? null) ? $settings['whatsapp'] : [];
    $verify = trim((string)($wa['webhookVerifyToken'] ?? ''));
    if ($verify === '') $verify = trim((string)(getenv('WHATSAPP_WEBHOOK_VERIFY_TOKEN') ?: ''));
    $secret = trim((string)($wa['appSecret'] ?? ''));
    if ($secret === '') $secret = trim((string)(getenv('WHATSAPP_APP_SECRET') ?: ''));
    return ['verifyToken' => $verify, 'appSecret' => $secret];
}

function waRespond(int $code, string $body = ''): void {
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    echo $body;
    exit;
}

/** Append to the webhook log (masked phone numbers, no secrets, capped size). */
function waLog(array $entry): void {
    try {
        $logs = getStorage(WA_WEBHOOK_LOG, []);
        if (!is_array($logs)) $logs = [];
        $entry['at'] = date('c');
        $logs[] = $entry;
        if (count($logs) > WA_LOG_MAX) $logs = array_slice($logs, -WA_LOG_MAX);
        saveStorage(WA_WEBHOOK_LOG, $logs);
    } catch (\Throwable $e) { /* logging must never break the webhook */ }
}

function waMask(string $phone): string {
    $d = preg_replace('/\D/', '', $phone);
    return strlen($d) > 4 ? str_repeat('•', strlen($d) - 4) . substr($d, -4) : $d;
}

/* ------------------------------------------------------------------ GET ---- */
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    // PHP turns "hub.mode" into "hub_mode" in $_GET
    $mode = (string)($_GET['hub_mode'] ?? '');
    $token = (string)($_GET['hub_verify_token'] ?? '');
    $challenge = (string)($_GET['hub_challenge'] ?? '');
    $secrets = waWebhookSecrets();

    if ($secrets['verifyToken'] === '') {
        waLog(['type' => 'verify', 'result' => 'rejected', 'reason' => 'verify token not configured']);
        waRespond(403, 'Forbidden');
    }
    if ($mode === 'subscribe' && $token !== '' && hash_equals($secrets['verifyToken'], $token) && preg_match('/^[A-Za-z0-9_\-]{1,256}$/', $challenge)) {
        waLog(['type' => 'verify', 'result' => 'ok']);
        waRespond(200, $challenge);
    }
    waLog(['type' => 'verify', 'result' => 'rejected', 'reason' => 'mode/token mismatch']);
    waRespond(403, 'Forbidden');
}

if ($method !== 'POST') {
    header('Allow: GET, POST');
    waRespond(405, 'Method Not Allowed');
}

/* ----------------------------------------------------------------- POST ---- */
$raw = file_get_contents('php://input', false, null, 0, WA_MAX_BODY + 1);
if ($raw === false || $raw === '' || strlen($raw) > WA_MAX_BODY) {
    waRespond(400, 'Bad Request');
}

// 1. Signature check — X-Hub-Signature-256: sha256=<hex HMAC of the raw body with the App Secret>
$secrets = waWebhookSecrets();
$sigHeader = (string)($_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '');
if ($secrets['appSecret'] === '') {
    waLog(['type' => 'event', 'result' => 'rejected', 'reason' => 'app secret not configured']);
    waRespond(403, 'Forbidden');
}
$expected = 'sha256=' . hash_hmac('sha256', $raw, $secrets['appSecret']);
if ($sigHeader === '' || !hash_equals($expected, strtolower($sigHeader))) {
    waLog(['type' => 'event', 'result' => 'rejected', 'reason' => 'invalid signature']);
    waRespond(401, 'Invalid signature');
}

$payload = json_decode($raw, true);
if (!is_array($payload) || ($payload['object'] ?? '') !== 'whatsapp_business_account') {
    waLog(['type' => 'event', 'result' => 'ignored', 'reason' => 'not a whatsapp_business_account payload']);
    waRespond(200, 'OK');
}

// 2. Serialise processing so two deliveries of the same event cannot race.
$lockPath = (defined('STORAGE_DIR') ? STORAGE_DIR : __DIR__ . '/../storage') . '/whatsapp_webhook.lock';
$lock = @fopen($lockPath, 'c');
if ($lock) @flock($lock, LOCK_EX);

$seen = getStorage(WA_WEBHOOK_SEEN, []);
if (!is_array($seen)) $seen = [];
$seenSet = array_flip($seen);

$notifications = getStorage('notifications', []);
if (!is_array($notifications)) $notifications = [];
$byMsgId = [];
foreach ($notifications as $i => $n) {
    if (!empty($n['messageId'])) $byMsgId[(string)$n['messageId']] = $i;
}

$statusRank = ['sent' => 1, 'delivered' => 2, 'read' => 3, 'failed' => 4];
$changed = false;
$summary = ['statuses' => 0, 'duplicates' => 0, 'updated' => 0, 'unmatched' => 0, 'messages' => 0];

foreach ((array)($payload['entry'] ?? []) as $entry) {
    foreach ((array)($entry['changes'] ?? []) as $change) {
        if (($change['field'] ?? '') !== 'messages') continue;
        $value = (array)($change['value'] ?? []);

        // 3. Delivery status updates for messages we sent
        foreach ((array)($value['statuses'] ?? []) as $st) {
            $msgId = (string)($st['id'] ?? '');
            $status = strtolower((string)($st['status'] ?? ''));
            if ($msgId === '' || !isset($statusRank[$status])) continue;
            $summary['statuses']++;

            $key = 'st:' . $msgId . ':' . $status;
            if (isset($seenSet[$key])) { $summary['duplicates']++; continue; }
            $seenSet[$key] = true;
            $seen[] = $key;

            $ts = isset($st['timestamp']) ? date('c', (int)$st['timestamp']) : date('c');
            $err = '';
            if ($status === 'failed' && !empty($st['errors'][0])) {
                $e0 = $st['errors'][0];
                $err = trim('Meta Error (' . ($e0['code'] ?? '') . '): ' . ($e0['title'] ?? '') . ' ' . ($e0['error_data']['details'] ?? ''));
            }

            if (isset($byMsgId[$msgId])) {
                $i = $byMsgId[$msgId];
                $n = $notifications[$i];
                $hist = is_array($n['deliveryHistory'] ?? null) ? $n['deliveryHistory'] : [];
                $hist[] = ['status' => $status, 'at' => $ts];
                $n['deliveryHistory'] = $hist;
                $n[$status . 'At'] = $ts;
                // never move backwards (e.g. a late "delivered" after "read"); "failed" always wins
                $cur = $statusRank[strtolower((string)($n['deliveryStatus'] ?? ''))] ?? 0;
                if ($statusRank[$status] >= $cur) $n['deliveryStatus'] = $status;
                if ($status === 'failed') { $n['status'] = 'failed'; if ($err) $n['error'] = $err; }
                $notifications[$i] = $n;
                $changed = true;
                $summary['updated']++;
            } else {
                $summary['unmatched']++;
            }
            waLog(['type' => 'status', 'messageId' => $msgId, 'status' => $status, 'recipient' => waMask((string)($st['recipient_id'] ?? '')), 'matched' => isset($byMsgId[$msgId]), 'error' => $err]);
        }

        // 4. Incoming customer messages — log only (no automatic reply)
        foreach ((array)($value['messages'] ?? []) as $m) {
            $mid = (string)($m['id'] ?? '');
            if ($mid === '') continue;
            $key = 'in:' . $mid;
            if (isset($seenSet[$key])) { $summary['duplicates']++; continue; }
            $seenSet[$key] = true;
            $seen[] = $key;
            $summary['messages']++;
            waLog(['type' => 'incoming', 'messageId' => $mid, 'from' => waMask((string)($m['from'] ?? '')), 'kind' => (string)($m['type'] ?? ''), 'text' => mb_substr((string)($m['text']['body'] ?? ''), 0, 300)]);
        }
    }
}

if ($changed) saveStorage('notifications', $notifications);
if (count($seen) > WA_SEEN_MAX) $seen = array_slice($seen, -WA_SEEN_MAX);
saveStorage(WA_WEBHOOK_SEEN, array_values($seen));

if ($lock) { @flock($lock, LOCK_UN); @fclose($lock); }

waLog(['type' => 'event', 'result' => 'processed'] + $summary);
waRespond(200, 'OK');
