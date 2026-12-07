<?php
// Mock session for agent
session_start();
$_SESSION['courier_agent_id'] = 'agent-1';

// Test new-orders.php, accepted-orders.php, tracking.php
$files = [
    __DIR__ . '/admin-courier/new-orders.php',
    __DIR__ . '/admin-courier/accepted-orders.php',
    __DIR__ . '/admin-courier/tracking.php'
];

foreach ($files as $f) {
    ob_start();
    try {
        include $f;
        $out = ob_get_clean();
        echo "SUCCESS: Loaded " . basename($f) . " (" . strlen($out) . " bytes rendered)\n";
    } catch (Throwable $e) {
        ob_end_clean();
        echo "ERROR in " . basename($f) . ": " . $e->getMessage() . "\n";
    }
}

unlink(__FILE__);
