<?php
/**
 * STOCK ALERTS — Main Admin
 * Shows every low-stock message (every 100 sold, 100 left, 50 left, out of stock)
 * and the live stock of all products. Messages are created automatically when
 * orders are paid (see backend/lib/stock_alerts.php).
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/../backend/lib/stock_alerts.php';
$admin = requireMainAdminPage();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $act = (string)($_POST['action'] ?? '');
        if ($act === 'read_all') stockAlertsMarkRead(null);
        elseif ($act === 'read_one') stockAlertsMarkRead((string)($_POST['id'] ?? ''));
        $_SESSION['stk_flash'] = $act === 'read_all' ? 'All stock messages marked as read.' : 'Message marked as read.';
    }
    header('Location: stock-alerts.php');
    exit;
}

$flash = $_SESSION['stk_flash'] ?? null; unset($_SESSION['stk_flash']);
$alerts = stockAlertsAll();
$unread = count(array_filter($alerts, fn($a) => empty($a['read'])));
$products = array_values(array_filter(getStorage('products', []), fn($p) => isset($p['stock'])));
usort($products, fn($a, $b) => intval($a['stock']) <=> intval($b['stock']));
$csrf = getCsrfToken();
$dt = fn($iso) => $iso ? date('d M Y, h:i A', strtotime($iso)) : '—';
$levelLabel = ['out' => 'Out of stock', 'critical' => '50 or less', 'low' => '100 or less', 'info' => 'Sold update'];

renderMainAdminHeader('Stock Alerts', 'stock_alerts', $admin);
?>
<?php if ($flash): ?><div class="adm-alert adm-alert--ok" role="status"><?php echo e($flash); ?></div><?php endif; ?>

<div class="adm-card">
  <div class="stk-head">
    <div>
      <h2>Stock messages <?php if ($unread): ?><span class="stk-count"><?php echo $unread; ?> new</span><?php endif; ?></h2>
      <p class="stk-note">A message comes automatically when customers buy and the stock goes down: after every <b>100 sold</b> (700 → 600 → 500 …), and when only <b>100</b>, <b>50</b> or <b>0</b> are left. Change the full stock (700 / 500 / 300) in <a href="products.php">Products &amp; Prices</a> → Stock quantity. A cancelled paid order puts its quantity back.</p>
    </div>
    <?php if ($unread): ?>
    <form method="post"><input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="action" value="read_all"><button class="adm-btn adm-btn--ghost adm-btn--sm" type="submit">Mark all as read</button></form>
    <?php endif; ?>
  </div>

  <?php if (!$alerts): ?>
    <p class="stk-empty">No stock messages yet. They will appear here as soon as a product's stock goes down by 100, or reaches 100 / 50 / 0.</p>
  <?php else: ?>
  <ul class="stk-list">
    <?php foreach (array_slice($alerts, 0, 200) as $a): ?>
    <li class="stk-item stk-item--<?php echo e($a['level'] ?? 'info'); ?> <?php echo empty($a['read']) ? 'is-new' : ''; ?>">
      <span class="stk-item__lv"><?php echo e($levelLabel[$a['level'] ?? 'info'] ?? ''); ?></span>
      <div class="stk-item__body">
        <b><?php echo e($a['title'] ?? ''); ?></b>
        <span><?php echo e($a['message'] ?? ''); ?></span>
        <small><?php echo e($dt($a['createdAt'] ?? '')); ?><?php if (!empty($a['orderId'])): ?> · after order <?php echo e($a['orderId']); ?><?php endif; ?></small>
      </div>
      <div class="stk-item__act">
        <a class="adm-btn adm-btn--ghost adm-btn--sm" href="products.php?edit=<?php echo urlencode($a['productId'] ?? ''); ?>">Restock</a>
        <?php if (empty($a['read'])): ?>
        <form method="post"><input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="action" value="read_one"><input type="hidden" name="id" value="<?php echo e($a['id'] ?? ''); ?>"><button class="adm-btn adm-btn--ghost adm-btn--sm" type="submit">Mark read</button></form>
        <?php endif; ?>
      </div>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</div>

<div class="adm-card">
  <h2>Live stock of all products</h2>
  <p class="stk-note">Lowest stock first. "Full stock" is the quantity you last entered (700 / 500 / 300).</p>
  <div class="adm-table-wrap"><table class="adm-table">
    <thead><tr><th>Product</th><th>Left</th><th>Full stock</th><th>Sold</th><th style="min-width:160px">Stock level</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($products as $p):
      $s = intval($p['stock']); $base = max(intval($p['stockBase'] ?? 0), $s); $lv = stockAlertLevel($s);
      $pct = $base > 0 ? round($s / $base * 100) : 0; ?>
      <tr>
        <td><b><?php echo e($p['name'] ?? ''); ?></b></td>
        <td><span class="stk-badge stk-badge--<?php echo e($lv); ?>"><?php echo $s; ?></span></td>
        <td><?php echo $base; ?></td>
        <td><?php echo max(0, $base - $s); ?></td>
        <td><span class="stk-bar"><i class="stk-bar--<?php echo e($lv); ?>" style="width:<?php echo $pct; ?>%"></i></span></td>
        <td><a class="adm-btn adm-btn--ghost adm-btn--sm" href="products.php?edit=<?php echo urlencode($p['id'] ?? ''); ?>">Edit stock</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div>
<?php renderMainAdminFooter(); ?>
