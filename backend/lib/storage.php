<?php
/**
 * ============================================================================
 * FILE-LOCKED JSON STORAGE ENGINE & SEEDER
 * Stores all application data in /backend/storage/*.json with flock() locking
 * and keeps /data/products.json, /data/orders.json, /data/users.json in sync
 * for seamless compatibility with the existing frontend.
 * ============================================================================
 */

// India store: all dates/times (orders, courier events, rewards expiry) are in Indian Standard Time
date_default_timezone_set('Asia/Kolkata');

define('APP_ROOT', realpath(__DIR__ . '/../..'));
define('STORAGE_DIR', APP_ROOT . '/backend/storage');
define('LEGACY_DATA_DIR', APP_ROOT . '/data');
define('UPLOADS_DIR', APP_ROOT . '/uploads');

function ensureStorageDirs(): void {
    $dirs = [
        STORAGE_DIR,
        STORAGE_DIR . '/backups',
        LEGACY_DATA_DIR,
        LEGACY_DATA_DIR . '/sessions',
        UPLOADS_DIR,
        UPLOADS_DIR . '/avatars',
        UPLOADS_DIR . '/products',
        UPLOADS_DIR . '/courier-proofs',
        UPLOADS_DIR . '/shipment-images',
    ];
    foreach ($dirs as $d) {
        if (!is_dir($d)) {
            @mkdir($d, 0775, true);
        }
    }
}

function storagePath(string $name): string {
    ensureStorageDirs();
    return STORAGE_DIR . '/' . basename($name, '.json') . '.json';
}

function readJsonLocked(string $filePath, $default = []) {
    if (!file_exists($filePath)) {
        return $default;
    }
    $fp = @fopen($filePath, 'rb');
    if (!$fp) {
        return $default;
    }
    $data = $default;
    if (flock($fp, LOCK_SH)) {
        $size = filesize($filePath);
        $raw = $size > 0 ? fread($fp, $size) : '';
        flock($fp, LOCK_UN);
        if ($raw !== '' && $raw !== false) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $data = $decoded;
            }
        }
    }
    fclose($fp);
    return $data;
}

function writeJsonLocked(string $filePath, $data): bool {
    $dir = dirname($filePath);
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    $fp = @fopen($filePath, 'c+b');
    if (!$fp) {
        return false;
    }
    $ok = false;
    if (flock($fp, LOCK_EX)) {
        ftruncate($fp, 0);
        rewind($fp);
        $json = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if ($json !== false) {
            fwrite($fp, $json);
            fflush($fp);
            $ok = true;
        }
        flock($fp, LOCK_UN);
    }
    fclose($fp);
    return $ok;
}

function getStorage(string $name, $default = []) {
    seedStorageIfEmpty();
    return readJsonLocked(storagePath($name), $default);
}

function syncCatalogJsCategories(array $categories): void {
    $catalogJsPath = APP_ROOT . '/js/catalog-data.js';
    if (!file_exists($catalogJsPath)) return;
    $content = file_get_contents($catalogJsPath);
    if ($content === false) return;
    $startMarker = 'window.GLOWORA_CATEGORIES = ';
    $endMarker = 'window.GLOWORA_PRODUCTS = ';
    $startPos = strpos($content, $startMarker);
    $endPos = strpos($content, $endMarker);
    if ($startPos === false || $endPos === false) return;
    $afterProducts = substr($content, $endPos);
    $json = json_encode($categories, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    $newContent = "window.GLOWORA_CATEGORIES = " . $json . ";\n\n" . $afterProducts;
    @file_put_contents($catalogJsPath, $newContent, LOCK_EX);
}

function syncCatalogJsProducts(array $products): void {
    $catalogJsPath = APP_ROOT . '/js/catalog-data.js';
    if (!file_exists($catalogJsPath)) return;
    $content = file_get_contents($catalogJsPath);
    if ($content === false) return;
    $marker = 'window.GLOWORA_PRODUCTS = ';
    $pos = strpos($content, $marker);
    if ($pos === false) return;
    $prefix = substr($content, 0, $pos + strlen($marker));
    $json = json_encode($products, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    $newContent = $prefix . $json . ";\n\nif (typeof window !== 'undefined') {\n  window.SHINE_PRODUCTS = window.GLOWORA_PRODUCTS;\n}\n";
    @file_put_contents($catalogJsPath, $newContent, LOCK_EX);
}

function saveStorage(string $name, $data): bool {
    $ok = writeJsonLocked(storagePath($name), $data);
    // Keep legacy /data/ files synchronized for existing frontend compatibility
    if ($name === 'orders') {
        writeJsonLocked(LEGACY_DATA_DIR . '/orders.json', $data);
    } elseif ($name === 'products') {
        writeJsonLocked(LEGACY_DATA_DIR . '/products.json', $data);
        syncCatalogJsProducts($data);
    } elseif ($name === 'categories') {
        writeJsonLocked(LEGACY_DATA_DIR . '/categories.json', $data);
        syncCatalogJsCategories($data);
    } elseif ($name === 'customers') {
        writeJsonLocked(LEGACY_DATA_DIR . '/users.json', $data);
    }
    return $ok;
}

function seedStorageIfEmpty(): void {
    static $seeded = false;
    if ($seeded) {
        return;
    }
    $seeded = true;
    ensureStorageDirs();

    // 1. Admins (Default: admin@shineandhappy.com / ShineAdmin@2026)
    $adminsFile = storagePath('admins');
    if (!file_exists($adminsFile)) {
        writeJsonLocked($adminsFile, [[
            'id' => 'ADM-001',
            'name' => 'Main Website Administrator',
            'email' => 'admin@shineandhappy.com',
            'username' => 'admin',
            'passwordHash' => password_hash('ShineAdmin@2026', PASSWORD_DEFAULT),
            'role' => 'admin_main',
            'createdAt' => date('c'),
        ]]);
    }

    // 2. Courier Agents (Default: courier@shineandhappy.com / Courier@2026)
    $agentsFile = storagePath('agents');
    if (!file_exists($agentsFile)) {
        writeJsonLocked($agentsFile, [[
            'id' => 'AGT-001',
            'name' => 'Primary Dispatch Agent',
            'email' => 'courier@shineandhappy.com',
            'username' => 'courier',
            'phone' => '919487281913',
            'passwordHash' => password_hash('Courier@2026', PASSWORD_DEFAULT),
            'role' => 'admin_courier',
            'active' => true,
            'createdAt' => date('c'),
        ]]);
    }

    // 3. Couriers (5 configurable couriers synced with existing frontend IDs)
    $couriersFile = storagePath('couriers');
    if (!file_exists($couriersFile)) {
        writeJsonLocked($couriersFile, [
            [
                'id' => 'st_courier',
                'name' => 'ST Courier',
                'trackingUrlTemplate' => 'https://stcourier.com/track/shipment?awb={TRACKING_ID}',
                'apiEnabled' => false,
                'apiEndpoint' => '',
                'apiKey' => '',
                'active' => true,
                'regions' => ['Tamil Nadu', 'Pondicherry', 'Puducherry'],
                'charges' => ['tn' => 60, 'south' => 90, 'roi' => 150, 'extraPer100g' => 10],
            ],
            [
                'id' => 'french_express',
                'name' => 'French Express',
                'trackingUrlTemplate' => 'https://www.franchexpress.com/track/{TRACKING_ID}',
                'apiEnabled' => false,
                'apiEndpoint' => '',
                'apiKey' => '',
                'active' => true,
                'regions' => ['Tamil Nadu', 'Pondicherry', 'Puducherry'],
                'charges' => ['tn' => 60, 'south' => 90, 'roi' => 150, 'extraPer100g' => 10],
            ],
            [
                'id' => 'professional_courier',
                'name' => 'Professional Courier',
                'trackingUrlTemplate' => 'https://www.tpcindia.com/track?awb={TRACKING_ID}',
                'apiEnabled' => false,
                'apiEndpoint' => '',
                'apiKey' => '',
                'active' => true,
                'regions' => ['Tamil Nadu', 'KL, KA, AP, TS', 'Rest of India'],
                'charges' => ['tn' => 60, 'south' => 90, 'roi' => 150, 'extraPer100g' => 10],
            ],
            [
                'id' => 'dtdc',
                'name' => 'DTDC Courier',
                'trackingUrlTemplate' => 'https://www.dtdc.in/tracking.asp?strCnno={TRACKING_ID}',
                'apiEnabled' => false,
                'apiEndpoint' => '',
                'apiKey' => '',
                'active' => true,
                'regions' => ['Tamil Nadu', 'KL, KA, AP, TS', 'Rest of India'],
                'charges' => ['tn' => 60, 'south' => 90, 'roi' => 150, 'extraPer100g' => 10],
            ],
            [
                'id' => 'india_post',
                'name' => 'India Post',
                'trackingUrlTemplate' => 'https://www.indiapost.gov.in/_layouts/15/dop.portal.tracking/trackconsignment.aspx?consignment={TRACKING_ID}',
                'apiEnabled' => false,
                'apiEndpoint' => '',
                'apiKey' => '',
                'active' => true,
                'regions' => ['Tamil Nadu', 'KL, KA, AP, TS', 'Rest of India'],
                'charges' => ['tn' => 60, 'south' => 90, 'roi' => 150, 'extraPer100g' => 10],
            ],
        ]);
    }

    // 4. Settings (Website, Razorpay, WhatsApp 3 numbers, SMTP Email, Courier defaults)
    $settingsFile = storagePath('settings');
    if (!file_exists($settingsFile)) {
        writeJsonLocked($settingsFile, [
            'website' => [
                'brandName' => 'Shine & Happy (Greenlake Naturals)',
                'supportPhone' => '+91 94872 81913',
                'supportEmail' => 'shineandhappy05@gmail.com',
                'instagram' => '@happyshine2025',
                'originLocation' => 'Tamil Nadu, India',
                'currency' => 'INR',
            ],
            'razorpay' => [
                'mode' => defined('RAZORPAY_MODE') ? RAZORPAY_MODE : 'TEST',
                'keyId' => defined('RAZORPAY_KEY_ID') ? RAZORPAY_KEY_ID : '',
                'keySecret' => defined('RAZORPAY_KEY_SECRET') ? RAZORPAY_KEY_SECRET : '',
            ],
            'whatsapp' => [
                'enabled' => true,
                'apiVersion' => defined('WHATSAPP_API_VERSION') ? WHATSAPP_API_VERSION : 'v19.0',
                'phoneNumberId' => defined('WHATSAPP_PHONE_NUMBER_ID') ? WHATSAPP_PHONE_NUMBER_ID : '',
                'accessToken' => defined('WHATSAPP_ACCESS_TOKEN') ? WHATSAPP_ACCESS_TOKEN : '',
                'ownerNumber' => defined('OWNER_WHATSAPP_NUMBER') ? OWNER_WHATSAPP_NUMBER : '919487281913',
                'agentNumber' => '919487281913',
                'customerTemplate' => defined('WHATSAPP_CUSTOMER_TEMPLATE') ? WHATSAPP_CUSTOMER_TEMPLATE : 'order_confirmation_template',
                'ownerTemplate' => defined('WHATSAPP_OWNER_TEMPLATE') ? WHATSAPP_OWNER_TEMPLATE : 'new_order_owner_alert',
                'agentTemplate' => 'new_order_agent_alert',
            ],
            'email' => [
                'enabled' => true,
                'ownerEmail' => defined('OWNER_EMAIL') ? OWNER_EMAIL : 'shineandhappy05@gmail.com',
                'fromEmail' => defined('SMTP_FROM_EMAIL') ? SMTP_FROM_EMAIL : 'no-reply@shineandhappy.com',
                'fromName' => defined('SMTP_FROM_NAME') ? SMTP_FROM_NAME : 'Shine & Happy (Greenlake Naturals)',
                'smtpHost' => defined('SMTP_HOST') ? SMTP_HOST : '',
                'smtpPort' => defined('SMTP_PORT') ? SMTP_PORT : 587,
                'smtpUsername' => defined('SMTP_USERNAME') ? SMTP_USERNAME : '',
                'smtpPassword' => defined('SMTP_PASSWORD') ? SMTP_PASSWORD : '',
                'smtpEncryption' => 'tls',
            ],
            'courierDefaults' => [
                'tnBaseCharge' => 60,
                'southBaseCharge' => 90,
                'roiBaseCharge' => 150,
                'extraPer100g' => 10,
                'freeShippingThreshold' => 0,
            ],
        ]);
    }

    // 5. Initialize Products from /data/products.json if present
    $productsFile = storagePath('products');
    if (!file_exists($productsFile)) {
        $legacyProducts = readJsonLocked(LEGACY_DATA_DIR . '/products.json', []);
        foreach ($legacyProducts as &$p) {
            if (!isset($p['stock'])) {
                $p['stock'] = 50;
            }
            if (!isset($p['active'])) {
                $p['active'] = true;
            }
        }
        unset($p);
        writeJsonLocked($productsFile, $legacyProducts);
    }

    // 6. Initialize Customers from /data/users.json if present
    $customersFile = storagePath('customers');
    if (!file_exists($customersFile)) {
        $legacyUsers = readJsonLocked(LEGACY_DATA_DIR . '/users.json', []);
        writeJsonLocked($customersFile, $legacyUsers);
    }

    // 7. Initialize Orders from /data/orders.json if present
    $ordersFile = storagePath('orders');
    if (!file_exists($ordersFile)) {
        $legacyOrders = readJsonLocked(LEGACY_DATA_DIR . '/orders.json', []);
        writeJsonLocked($ordersFile, $legacyOrders);
    }

    // 8. Initialize Categories from /data/categories.json if present
    $categoriesFile = storagePath('categories');
    if (!file_exists($categoriesFile)) {
        $legacyCategories = readJsonLocked(LEGACY_DATA_DIR . '/categories.json', []);
        writeJsonLocked($categoriesFile, $legacyCategories);
    }

    // 9. Initialize empty ledgers
    foreach (['payments', 'tracking', 'notifications'] as $ledger) {
        $f = storagePath($ledger);
        if (!file_exists($f)) {
            writeJsonLocked($f, []);
        }
    }
}

function createJsonBackupZip(): ?string {
    ensureStorageDirs();
    $backupName = 'backup_' . date('Ymd_His') . '.json';
    $bundle = [
        'generatedAt' => date('c'),
        'admins' => readJsonLocked(storagePath('admins'), []),
        'agents' => readJsonLocked(storagePath('agents'), []),
        'customers' => readJsonLocked(storagePath('customers'), []),
        'categories' => readJsonLocked(storagePath('categories'), []),
        'products' => readJsonLocked(storagePath('products'), []),
        'orders' => readJsonLocked(storagePath('orders'), []),
        'payments' => readJsonLocked(storagePath('payments'), []),
        'couriers' => readJsonLocked(storagePath('couriers'), []),
        'tracking' => readJsonLocked(storagePath('tracking'), []),
        'notifications' => readJsonLocked(storagePath('notifications'), []),
        'settings' => readJsonLocked(storagePath('settings'), []),
    ];
    $dest = STORAGE_DIR . '/backups/' . $backupName;
    if (writeJsonLocked($dest, $bundle)) {
        return $dest;
    }
    return null;
}
