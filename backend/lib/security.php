<?php
/**
 * ============================================================================
 * SECURITY, ROLE-BASED AUTHENTICATION, CSRF & UPLOAD VALIDATION
 * ============================================================================
 */

require_once __DIR__ . '/storage.php';

function startSecureSession(): void {
    if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
        $sessDir = LEGACY_DATA_DIR . '/sessions';
        if (!is_dir($sessDir)) {
            @mkdir($sessDir, 0775, true);
        }
        if (is_dir($sessDir) && is_writable($sessDir)) {
            @session_save_path($sessDir);
        }
        @ini_set('session.use_strict_mode', '1');
        @ini_set('session.cookie_httponly', '1');
        @ini_set('session.cookie_path', '/');
        @ini_set('session.cookie_samesite', 'Lax');
        // Final report §13: secure session cookie on HTTPS
        if ((!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')) @ini_set('session.cookie_secure', '1');
        @session_start();
    }
    if (!isset($_SESSION) || !is_array($_SESSION)) {
        $_SESSION = [];
    }
}

function getCsrfToken(): string {
    startSecureSession();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrfToken(?string $token = null): bool {
    startSecureSession();
    $candidate = $token ?? ($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    if (empty($_SESSION['csrf_token']) || !is_string($candidate) || $candidate === '') {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $candidate);
}

function e(?string $str): string {
    return htmlspecialchars((string)$str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function jsonResponse(array $payload, int $status = 200): void {
    http_response_code($status);
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    $host = $_SERVER['HTTP_HOST'] ?? '';
    $originHost = $origin !== '' ? (string)parse_url($origin, PHP_URL_HOST) . ((parse_url($origin, PHP_URL_PORT)) ? ':' . parse_url($origin, PHP_URL_PORT) : '') : '';
    if ($origin !== '' && $host !== '' && strcasecmp($originHost, $host) === 0) {
        header("Access-Control-Allow-Origin: $origin");
        header('Access-Control-Allow-Credentials: true');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, X-Customer-ID, X-Customer-Email');
    }
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}

function readJsonInput(): array {
    $raw = file_get_contents('php://input');
    $decoded = json_decode($raw ?: '', true);
    if (is_array($decoded)) {
        return $decoded;
    }
    return is_array($_POST) ? $_POST : [];
}

/* --------------------------------------------------------------------------
   Role-Based Session Helpers
   -------------------------------------------------------------------------- */
function currentMainAdmin(): ?array {
    startSecureSession();
    $u = $_SESSION['auth_admin_main'] ?? null;
    return (is_array($u) && ($u['role'] ?? '') === 'admin_main') ? $u : null;
}

function currentCourierAgent(): ?array {
    startSecureSession();
    $u = $_SESSION['auth_admin_courier'] ?? null;
    return (is_array($u) && ($u['role'] ?? '') === 'admin_courier') ? $u : null;
}

function currentCustomer(): ?array {
    startSecureSession();
    $u = $_SESSION['glowora_user'] ?? null;
    if (is_array($u) && !empty($u['id'])) {
        return $u;
    }

    // Security: a customer session is only created by a real login (OTP / password / Google).
    // Identity headers or URL parameters are never trusted, so one customer can never read another's data.
    return null;
}

function requireMainAdminPage(string $loginUrl = 'login.php'): array {
    $admin = currentMainAdmin();
    if (!$admin) {
        header('Location: ' . $loginUrl);
        exit;
    }
    return $admin;
}

function requireCourierAgentPage(string $loginUrl = 'login.php'): array {
    $agent = currentCourierAgent();
    if (!$agent) {
        header('Location: ' . $loginUrl);
        exit;
    }
    return $agent;
}

function requireMainAdminApi(): array {
    $admin = currentMainAdmin();
    if (!$admin) {
        jsonResponse(['error' => 'Unauthorized: Main Admin authentication required.'], 401);
    }
    return $admin;
}

/* --------------------------------------------------------------------------
   Order hand-off: Main Admin -> Courier Agent
   New paid orders stay with the Main Admin. They reach the Courier panel only
   after the Main Admin presses "Send to Courier Agent" (sets sentToCourierAt).
   Orders created before this flow existed keep their old behaviour.
   -------------------------------------------------------------------------- */
if (!defined('COURIER_HANDOFF_SINCE')) {
    define('COURIER_HANDOFF_SINCE', '2026-11-26T00:00:00');
}

function orderSentToCourier(array $o): bool {
    return !empty($o['sentToCourierAt']);
}

/** Courier agents may only act on orders the Main Admin has sent to them. */
function guardCourierOrderAccess(array $actor, string $orderId): void {
    if (($actor['role'] ?? '') !== 'admin_courier' || $orderId === '') return;
    foreach (getStorage('orders', []) as $o) {
        if (($o['orderId'] ?? '') === $orderId) {
            if (!orderSentToCourier($o)) {
                jsonResponse(['error' => 'This order has not been sent to the courier agent yet.'], 403);
            }
            return;
        }
    }
}

function requireCourierOrMainApi(): array {
    $agent = currentCourierAgent();
    if ($agent) {
        return $agent;
    }
    $admin = currentMainAdmin();
    if ($admin) {
        return $admin;
    }
    jsonResponse(['error' => 'Unauthorized: Courier Agent or Main Admin authentication required.'], 401);
}

/* --------------------------------------------------------------------------
   Secure Image Upload Helper
   -------------------------------------------------------------------------- */
function handleSecureImageUpload(array $file, string $subFolder, string $prefix = 'img'): array {
    if (empty($file) || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'No file uploaded.'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'File upload failed with error code ' . intval($file['error'])];
    }
    if (($file['size'] ?? 0) > 5 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Image exceeds 5MB maximum allowed size.'];
    }

    $allowedMimes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if (!isset($allowedMimes[$mime])) {
        return ['ok' => false, 'error' => 'Invalid image type. Only JPG, PNG, and WEBP are allowed.'];
    }

    $safeFolder = preg_replace('/[^a-zA-Z0-9_-]/', '', $subFolder);
    $targetDir = UPLOADS_DIR . '/' . $safeFolder;
    if (!is_dir($targetDir)) {
        @mkdir($targetDir, 0775, true);
    }

    $ext = $allowedMimes[$mime];
    $filename = $prefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $destPath = $targetDir . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        return ['ok' => false, 'error' => 'Failed to save uploaded image.'];
    }

    return [
        'ok' => true,
        'relativePath' => 'uploads/' . $safeFolder . '/' . $filename,
        'filename' => $filename,
    ];
}

/* --------------------------------------------------------------------------
   Secure Video Upload Helper (MP4, WebM — max 50MB)
   -------------------------------------------------------------------------- */
function handleSecureVideoUpload(array $file, string $subFolder = 'products', string $prefix = 'prod_vid'): array {
    if (empty($file) || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
        return ['ok' => false, 'error' => 'No video file uploaded.'];
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['ok' => false, 'error' => 'Video upload failed with error code ' . intval($file['error'])];
    }
    if (($file['size'] ?? 0) > 50 * 1024 * 1024) {
        return ['ok' => false, 'error' => 'Video exceeds 50MB maximum allowed size.'];
    }

    $allowedMimes = [
        'video/mp4'  => 'mp4',
        'video/webm' => 'webm',
    ];

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    if (!isset($allowedMimes[$mime])) {
        return ['ok' => false, 'error' => 'Invalid video type. Only MP4 and WebM are allowed.'];
    }

    $safeFolder = preg_replace('/[^a-zA-Z0-9_-]/', '', $subFolder);
    $targetDir = UPLOADS_DIR . '/' . $safeFolder;
    if (!is_dir($targetDir)) {
        @mkdir($targetDir, 0775, true);
    }

    $ext = $allowedMimes[$mime];
    $filename = $prefix . '_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $destPath = $targetDir . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destPath)) {
        return ['ok' => false, 'error' => 'Failed to save uploaded video.'];
    }

    return [
        'ok' => true,
        'relativePath' => 'uploads/' . $safeFolder . '/' . $filename,
        'filename' => $filename,
    ];
}
