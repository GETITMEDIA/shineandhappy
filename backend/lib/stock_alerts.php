<?php
/**
 * ============================================================================
 * STOCK COUNT + LOW-STOCK ALERTS (Main Admin)
 *
 * - When an order is PAID, each product's stock goes down by the quantity bought
 *   (once per order — duplicate payment callbacks / webhooks never count twice).
 * - When a paid order is CANCELLED, the quantity goes back into stock.
 * - Every time the stock drops past a level, an alert is saved for the Main Admin:
 *     • every 100 units sold  (700 → 600 → 500 … , 500 → 400 …, 300 → 200 …)
 *     • 100 left  (low stock)
 *     • 50 left   (very low — restock now)
 *     • 0 left    (out of stock)
 * - "Full stock" (stockBase) = the quantity the admin last typed in
 *   Products & Prices (700 / 500 / 300 …). It is used to show "sold X of Y".
 *
 * Alerts are stored in /backend/storage/stock_alerts.json and shown in the
 * Main Admin header (bell + pop-up) and on the Stock Alerts page.
 * ============================================================================
 */
require_once __DIR__ . '/storage.php';

const STOCK_ALERT_STEP = 100;          // alert after every 100 units sold
const STOCK_ALERT_LOW_LEVELS = [100, 50, 0];
const STOCK_ALERTS_KEEP = 500;         // keep the latest 500 alerts

/** Quantity per product id for an order. */
function stockOrderQuantities(array $order): array {
    $q = [];
    foreach ((array)($order['items'] ?? []) as $it) {
        $id = (string)($it['id'] ?? ($it['productId'] ?? ''));
        $n = intval($it['qty'] ?? ($it['quantity'] ?? 0));
        if ($id === '' || $n <= 0) continue;
        $q[$id] = ($q[$id] ?? 0) + $n;
    }
    return $q;
}

/** Severity for the remaining quantity. */
function stockAlertLevel(int $stock): string {
    if ($stock <= 0) return 'out';
    if ($stock <= 50) return 'critical';
    if ($stock <= 100) return 'low';
    return 'info';
}

/**
 * Levels crossed when stock goes from $old down to $new (old > level >= new).
 * Returns the lowest crossed level, or null when no level was crossed.
 */
function stockCrossedLevel(int $old, int $new): ?int {
    if ($new >= $old) return null;
    $crossed = null;
    foreach (STOCK_ALERT_LOW_LEVELS as $lv) {
        if ($old > $lv && $new <= $lv) $crossed = $crossed === null ? $lv : min($crossed, $lv);
    }
    // every multiple of 100 between new and old (e.g. 700 → 598 crosses 600)
    $m = intdiv(max($new, 0) + STOCK_ALERT_STEP - 1, STOCK_ALERT_STEP) * STOCK_ALERT_STEP;
    if ($m < $old && $m >= $new && $m > 0) $crossed = $crossed === null ? $m : min($crossed, $m);
    return $crossed;
}

function stockAlertMessage(string $name, int $stock, int $base): array {
    $sold = max(0, $base - $stock);
    $level = stockAlertLevel($stock);
    if ($level === 'out') {
        $title = "{$name} — OUT OF STOCK";
        $text = "All {$base} sold. Customers cannot get this product until you add new stock.";
    } elseif ($level === 'critical') {
        $title = "{$name} — only {$stock} left";
        $text = "Very low stock: {$sold} of {$base} sold. Please restock now.";
    } elseif ($level === 'low') {
        $title = "{$name} — {$stock} left";
        $text = "Low stock: {$sold} of {$base} sold. Plan a restock soon.";
    } else {
        $title = "{$name} — {$sold} sold, {$stock} left";
        $text = "Stock went down by {$sold} from {$base}.";
    }
    return [$title, $text, $level, $sold];
}

/**
 * Apply stock changes for one order. $sign = -1 (sold) or +1 (returned to stock).
 * Saves products + alerts. Returns the alerts created.
 */
function stockApplyOrder(array $order, int $sign): array {
    $qty = stockOrderQuantities($order);
    if (!$qty) return [];
    $products = getStorage('products', []);
    $alerts = [];
    $changed = false;
    foreach ($products as &$p) {
        $pid = (string)($p['id'] ?? '');
        $n = $qty[$pid] ?? ($qty[(string)($p['slug'] ?? '')] ?? 0);
        if ($n <= 0 || !isset($p['stock'])) continue;   // stock not tracked for this product
        $old = intval($p['stock']);
        $base = intval($p['stockBase'] ?? 0);
        if ($base <= 0) $base = max($old, 0);           // first time: current stock is the full stock
        $new = max(0, $old + $sign * $n);
        $p['stock'] = $new;
        $p['stockBase'] = max($base, $new);
        $p['stockUpdatedAt'] = date('c');
        $changed = true;
        if ($sign < 0 && stockCrossedLevel($old, $new) !== null) {
            [$title, $text, $level, $sold] = stockAlertMessage((string)($p['name'] ?? $pid), $new, $p['stockBase']);
            $alerts[] = [
                'id' => 'STK-' . date('YmdHis') . '-' . bin2hex(random_bytes(3)),
                'productId' => $pid,
                'productName' => (string)($p['name'] ?? $pid),
                'image' => (string)($p['frontImage'] ?? ($p['image'] ?? '')),
                'level' => $level,
                'stock' => $new,
                'stockBase' => intval($p['stockBase']),
                'sold' => $sold,
                'title' => $title,
                'message' => $text,
                'orderId' => (string)($order['orderId'] ?? ''),
                'createdAt' => date('c'),
                'read' => false,
            ];
        }
    }
    unset($p);
    if ($changed) saveStorage('products', $products);
    if ($alerts) stockAlertsAdd($alerts);
    return $alerts;
}

/**
 * Run $fn while holding an exclusive lock, with the per-order stock ledger
 * (orderId => 'deducted' | 'restored'). The payment callback and the Razorpay
 * webhook can arrive at the same moment — the lock + ledger make sure an order
 * is counted only once.
 */
function stockWithLedger(callable $fn) {
    $fp = @fopen(storagePath('stock_ledger') . '.lock', 'c');
    if ($fp) flock($fp, LOCK_EX);
    try {
        $ledger = getStorage('stock_ledger', []);
        if (!is_array($ledger)) $ledger = [];
        $result = $fn($ledger);
        saveStorage('stock_ledger', $ledger);
        return $result;
    } finally {
        if ($fp) { flock($fp, LOCK_UN); fclose($fp); }
    }
}

/** Call when an order becomes PAID. Safe to call many times for the same order. */
function stockDeductForOrder(array &$order): void {
    if (!empty($order['stockDeducted'])) return;
    if (($order['paymentStatus'] ?? '') !== 'Paid') return;
    $oid = (string)($order['orderId'] ?? '');
    if ($oid === '') return;
    try {
        stockWithLedger(function (array &$ledger) use ($order, $oid) {
            if (($ledger[$oid] ?? '') === 'deducted') return; // already counted by the other request
            stockApplyOrder($order, -1);
            $ledger[$oid] = 'deducted';
        });
        $order['stockDeducted'] = true;
        $order['stockDeductedAt'] = date('c');
    } catch (\Throwable $ex) {
        error_log('stock deduct: ' . $ex->getMessage());
    }
}

/** Call when a paid order is CANCELLED: puts the quantity back. Safe to call many times. */
function stockRestoreForOrder(array &$order): void {
    $oid = (string)($order['orderId'] ?? '');
    if ($oid === '' || empty($order['stockDeducted'])) return;
    try {
        stockWithLedger(function (array &$ledger) use ($order, $oid) {
            if (($ledger[$oid] ?? '') !== 'deducted') return;
            stockApplyOrder($order, +1);
            $ledger[$oid] = 'restored';
        });
        $order['stockDeducted'] = false;
        $order['stockRestoredAt'] = date('c');
    } catch (\Throwable $ex) {
        error_log('stock restore: ' . $ex->getMessage());
    }
}

/**
 * Products page: the admin typed a new stock value.
 * Raising the stock (restock) makes it the new full stock; the alerts start again from there.
 */
function stockOnAdminSave(array &$p, ?int $oldStock): void {
    if (!isset($p['stock'])) { unset($p['stockBase']); return; }
    $new = intval($p['stock']);
    if ($oldStock === null || $new !== $oldStock) {
        $base = intval($p['stockBase'] ?? 0);
        // restock (or first time set) => this is the new full stock (700 / 500 / 300 …)
        if ($oldStock === null || $new > $oldStock || $new > $base) $p['stockBase'] = $new;
        $p['stockUpdatedAt'] = date('c');
    }
}

/* ---------------------------- alert storage ---------------------------- */

function stockAlertsAll(): array {
    $a = getStorage('stock_alerts', []);
    return is_array($a) ? $a : [];
}

function stockAlertsAdd(array $new): void {
    $all = array_merge($new, stockAlertsAll());      // newest first
    saveStorage('stock_alerts', array_slice($all, 0, STOCK_ALERTS_KEEP));
}

function stockAlertsUnread(): array {
    return array_values(array_filter(stockAlertsAll(), fn($a) => empty($a['read'])));
}

/** Mark one alert (id) or all alerts (null) as read. */
function stockAlertsMarkRead(?string $id = null): void {
    $all = stockAlertsAll();
    foreach ($all as &$a) {
        if ($id === null || ($a['id'] ?? '') === $id) { $a['read'] = true; $a['readAt'] = $a['readAt'] ?? date('c'); }
    }
    unset($a);
    saveStorage('stock_alerts', $all);
}

/** Products that are at or under 100 right now (lowest first). */
function stockLowProducts(int $limit = 100): array {
    $out = [];
    foreach (getStorage('products', []) as $p) {
        if (!isset($p['stock'])) continue;
        $s = intval($p['stock']);
        if ($s <= $limit) $out[] = $p;
    }
    usort($out, fn($a, $b) => intval($a['stock']) <=> intval($b['stock']));
    return $out;
}
