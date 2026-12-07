<?php
/**
 * Complete Verification of all 13 Admin Pages & Core API Endpoints
 */
error_reporting(E_ALL & ~E_NOTICE & ~E_WARNING);

require_once __DIR__ . '/../backend/lib/security.php';
require_once __DIR__ . '/../backend/lib/storage.php';
require_once __DIR__ . '/../backend/lib/whatsapp.php';
require_once __DIR__ . '/../backend/lib/mailer.php';
require_once __DIR__ . '/../backend/lib/courier_api.php';

startSecureSession();

$mainAdminUser = [
    'id' => 'ADM-001',
    'name' => 'Main Website Administrator',
    'email' => 'admin@shineandhappy.com',
    'role' => 'admin_main',
];

$courierAgentUser = [
    'id' => 'AGT-001',
    'name' => 'Primary Dispatch Agent',
    'email' => 'courier@shineandhappy.com',
    'role' => 'admin_courier',
];

$results = [];

function testRenderPage(string $relPath, string $role, array $expectedStrings): void {
    global $results, $mainAdminUser, $courierAgentUser;
    
    $_SESSION = [];
    if ($role === 'main') {
        $_SESSION['auth_admin_main'] = $mainAdminUser;
    } else {
        $_SESSION['auth_admin_courier'] = $courierAgentUser;
    }
    $_SESSION['csrf_token'] = 'test_token_' . $role;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = '/' . $relPath;

    ob_start();
    $fullPath = __DIR__ . '/../' . $relPath;
    try {
        include $fullPath;
        $html = ob_get_clean();
        $ok = true;
        $missing = [];
        foreach ($expectedStrings as $exp) {
            if (strpos($html, $exp) === false) {
                $ok = false;
                $missing[] = $exp;
            }
        }
        $bytes = strlen($html);
        $results[] = [
            'target' => $relPath,
            'role' => $role,
            'passed' => $ok,
            'bytes' => $bytes,
            'note' => $ok ? "Rendered {$bytes} bytes ok" : ("Missing: " . implode(', ', $missing))
        ];
        echo ($ok ? "[PASS] " : "[FAIL] ") . "{$relPath} ({$role}) — " . ($ok ? "{$bytes} bytes" : implode(', ', $missing)) . "\n";
    } catch (\Throwable $e) {
        ob_end_clean();
        $results[] = [
            'target' => $relPath,
            'role' => $role,
            'passed' => false,
            'bytes' => 0,
            'note' => "Exception: " . $e->getMessage()
        ];
        echo "[FAIL] {$relPath} ({$role}) — Exception: " . $e->getMessage() . "\n";
    }
}

echo "========================================================\n";
echo "VERIFYING ALL ADMIN PAGES IN BOTH ADMIN PANELS\n";
echo "========================================================\n\n";

echo "--- 1. Main Admin Panel (7 Pages) ---\n";
testRenderPage('admin-main/dashboard.php', 'main', ['Dashboard Overview', 'Total Products', 'Total Orders']);
testRenderPage('admin-main/products.php', 'main', ['Products &amp; Stock Management', 'All Products', 'Add New Product']);
testRenderPage('admin-main/categories.php', 'main', ['Category Management', 'All Categories', 'Add New Category']);
testRenderPage('admin-main/orders.php', 'main', ['Orders, Payments &amp; Courier Tracking', 'Order ID', 'Customer']);
testRenderPage('admin-main/customers.php', 'main', ['Customer Directory', 'Registered Customers', 'Total Spend']);
testRenderPage('admin-main/couriers.php', 'main', ['Five Courier Services Configuration', 'Courier 1', 'ST Courier']);
testRenderPage('admin-main/settings.php', 'main', ['Website, WhatsApp, Email &amp; Backup Settings', 'WhatsApp Business Cloud API', 'Website Settings']);

echo "\n--- 2. Courier Admin Panel (6 Pages) ---\n";
testRenderPage('admin-courier/dashboard.php', 'courier', ['Courier Dispatch Dashboard', 'New Orders', 'Delivered Orders']);
testRenderPage('admin-courier/new-orders.php', 'courier', ['New Paid Orders']);
testRenderPage('admin-courier/accepted-orders.php', 'courier', ['Accepted Orders']);
testRenderPage('admin-courier/processing.php', 'courier', ['Processing &amp; Packing Orders']);
testRenderPage('admin-courier/shipped-orders.php', 'courier', ['Shipped &amp; In-Transit Orders']);
testRenderPage('admin-courier/tracking.php', 'courier', ['Courier Assignment, Proof Upload &amp; Tracking', 'Select Order to Manage']);

echo "\n========================================================\n";
$passedCount = count(array_filter($results, fn($r) => $r['passed']));
$totalCount = count($results);
echo "ADMIN PAGES VERIFICATION: {$passedCount} / {$totalCount} PASSED\n";
echo "========================================================\n";
