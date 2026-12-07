<?php
/**
 * WISHLIST API (/api/wishlist.php)
 * Logged-in customers: wishlist saved on the customer record (per account only).
 * Guests keep their wishlist in the browser; it is merged into the account at login.
 */
require_once __DIR__ . '/../backend/lib/security.php';
startSecureSession();

$customer = currentCustomer();
if (!$customer) {
    jsonResponse(['error' => 'Please log in to save your wishlist to your account.', 'ids' => null], 401);
}

$customers = getStorage('customers', []);
$idx = -1;
foreach ($customers as $i => $c) {
    if (($c['id'] ?? '') === $customer['id']) { $idx = $i; break; }
}
if ($idx < 0) jsonResponse(['error' => 'Customer account not found.'], 404);

$valid = [];
foreach (getStorage('products', []) as $p) {
    if (!empty($p['id'])) $valid[$p['id']] = true;
}
$clean = function ($ids) use ($valid) {
    $out = [];
    foreach ((array)$ids as $id) {
        $id = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)$id);
        if ($id !== '' && isset($valid[$id]) && !in_array($id, $out, true)) $out[] = $id;
    }
    return array_slice($out, 0, 200);
};

$list = $clean($customers[$idx]['wishlist'] ?? []);

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    jsonResponse(['success' => true, 'ids' => $list]);
}

// Same-site requests only (simple CSRF guard for a low-risk preference list)
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '') {
    $oh = (string)parse_url($origin, PHP_URL_HOST) . (parse_url($origin, PHP_URL_PORT) ? ':' . parse_url($origin, PHP_URL_PORT) : '');
    if (strcasecmp($oh, $_SERVER['HTTP_HOST'] ?? '') !== 0) jsonResponse(['error' => 'Forbidden'], 403);
}

$in = readJsonInput();
$action = (string)($in['action'] ?? '');
$pid = $clean([$in['productId'] ?? ''])[0] ?? '';

if ($action === 'add' && $pid !== '') {
    $list = array_values(array_unique(array_merge([$pid], $list)));
} elseif ($action === 'remove' && $pid !== '') {
    $list = array_values(array_filter($list, fn($x) => $x !== $pid));
} elseif ($action === 'merge') {
    $list = $clean(array_merge($list, (array)($in['ids'] ?? [])));
} else {
    jsonResponse(['error' => 'Unsupported wishlist action.'], 400);
}

$customers[$idx]['wishlist'] = $list;
saveStorage('customers', $customers);
jsonResponse(['success' => true, 'ids' => $list]);
