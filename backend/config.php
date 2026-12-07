<?php
/**
 * ============================================================================
 * GLOWORA / SHINE & HAPPY (GREENLAKE NATURALS) — SERVER CONFIGURATION
 * Configure Razorpay, SMTP Email, and Official WhatsApp Cloud API Credentials
 * ============================================================================
 */

// 1. RAZORPAY CONFIGURATION (Server-Side Only — Never Expose Key Secret)
// Keys are loaded from backend/storage/settings.json first, then env vars, then these defaults.
define('RAZORPAY_KEY_ID', getenv('RAZORPAY_KEY_ID') ?: 'rzp_live_U2pPEX0NGLoitu');
define('RAZORPAY_KEY_SECRET', getenv('RAZORPAY_KEY_SECRET') ?: 'e3frm6k2dMtltjFOQDLYgiJs');
define('RAZORPAY_WEBHOOK_SECRET', getenv('RAZORPAY_WEBHOOK_SECRET') ?: 'e3frm6k2dMtltjFOQDLYgiJs');
define('RAZORPAY_CURRENCY', 'INR');
define('RAZORPAY_MODE', 'LIVE');

// 2. EMAIL / SMTP CONFIGURATION
define('OWNER_EMAIL', getenv('OWNER_EMAIL') ?: 'shineandhappy05@gmail.com');
define('SMTP_FROM_EMAIL', getenv('SMTP_FROM_EMAIL') ?: 'no-reply@shineandhappy.com');
define('SMTP_FROM_NAME', 'Shine & Happy (Greenlake Naturals)');
define('SMTP_HOST', getenv('SMTP_HOST') ?: 'YOUR_SMTP_HOST_HERE');
define('SMTP_PORT', getenv('SMTP_PORT') ?: 587);
define('SMTP_USERNAME', getenv('SMTP_USERNAME') ?: 'YOUR_SMTP_USERNAME_HERE');
define('SMTP_PASSWORD', getenv('SMTP_PASSWORD') ?: 'YOUR_SMTP_PASSWORD_HERE');

// 3. OFFICIAL WHATSAPP BUSINESS CLOUD API CONFIGURATION
define('WHATSAPP_API_VERSION', 'v19.0');
define('WHATSAPP_PHONE_NUMBER_ID', getenv('WHATSAPP_PHONE_NUMBER_ID') ?: 'YOUR_WHATSAPP_PHONE_NUMBER_ID_HERE');
define('WHATSAPP_ACCESS_TOKEN', getenv('WHATSAPP_ACCESS_TOKEN') ?: 'YOUR_WHATSAPP_ACCESS_TOKEN_HERE');
define('OWNER_WHATSAPP_NUMBER', getenv('OWNER_WHATSAPP_NUMBER') ?: '919487281913');
define('OWNER_WHATSAPP_NUMBER_2', getenv('OWNER_WHATSAPP_NUMBER_2') ?: '');
define('WHATSAPP_CUSTOMER_TEMPLATE', getenv('WHATSAPP_CUSTOMER_TEMPLATE') ?: 'order_confirmation_template');
define('WHATSAPP_OWNER_TEMPLATE', getenv('WHATSAPP_OWNER_TEMPLATE') ?: 'new_order_owner_alert');

// Helper to initialize self-contained PHP session inside data/sessions
function initGloworaSession(): void {
    error_reporting(0);
    @ini_set('display_errors', '0');
    static $initialized = false;
    if ($initialized) {
        return;
    }
    $initialized = true;
    if (session_status() === PHP_SESSION_NONE) {
        $sessDir = __DIR__ . '/../data/sessions';
        if (!is_dir($sessDir)) {
            @mkdir($sessDir, 0777, true);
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

// Helper to verify authenticated customer from PHP session or verified users.json record
function getAuthenticatedCustomer(array $payload = []): ?array {
    if (isset($_SESSION['glowora_user']) && is_array($_SESSION['glowora_user']) && !empty($_SESSION['glowora_user']['id'])) {
        return $_SESSION['glowora_user'];
    }
    // Security: a customer is identified ONLY by the server-side login session.
    // (IDs / emails sent by the browser are never trusted — they allowed account impersonation.)
    return null;
}

// Helper to check if real Razorpay keys are configured
function isRazorpayConfigured(): bool {
    return RAZORPAY_KEY_ID !== '' &&
           RAZORPAY_KEY_ID !== 'YOUR_RAZORPAY_KEY_ID_HERE' &&
           RAZORPAY_KEY_SECRET !== '' &&
           RAZORPAY_KEY_SECRET !== 'YOUR_RAZORPAY_KEY_SECRET_HERE';
}

// Helper to check if Official WhatsApp Cloud API is configured
function isWhatsAppApiConfigured(): bool {
    return WHATSAPP_PHONE_NUMBER_ID !== '' &&
           WHATSAPP_PHONE_NUMBER_ID !== 'YOUR_WHATSAPP_PHONE_NUMBER_ID_HERE' &&
           WHATSAPP_ACCESS_TOKEN !== '' &&
           WHATSAPP_ACCESS_TOKEN !== 'YOUR_WHATSAPP_ACCESS_TOKEN_HERE';
}

// Helper to check if SMTP is configured
function isSmtpConfigured(): bool {
    return SMTP_HOST !== '' &&
           SMTP_HOST !== 'YOUR_SMTP_HOST_HERE' &&
           SMTP_USERNAME !== '' &&
           SMTP_USERNAME !== 'YOUR_SMTP_USERNAME_HERE';
}
