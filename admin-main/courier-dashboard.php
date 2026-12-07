<?php
/**
 * MAIN ADMIN — Courier Agent Dashboard
 * The Courier Agent's order board, shown inside the Main Admin panel.
 * Shows only the orders the Main Admin has sent to the courier ("Send to Courier Agent").
 */
require_once __DIR__ . '/includes/layout.php';
$admin = requireMainAdminPage();

$waiting = 0; $withCourier = 0;
foreach (getStorage('orders', []) as $o) {
    if (($o['paymentStatus'] ?? '') !== 'Paid' || ($o['orderStatus'] ?? '') === 'Cancelled') continue;
    if (orderSentToCourier($o)) $withCourier++; else $waiting++;
}

renderMainAdminHeader('Courier Agent Dashboard', 'courier_dashboard', $admin);
?>
<div class="adm-card" style="display:flex;flex-wrap:wrap;gap:14px;align-items:center;justify-content:space-between;margin-bottom:16px;">
  <div>
    <h2 style="margin:0 0 4px;font-size:1.15rem;">Courier Agent Dashboard</h2>
    <p style="margin:0;color:var(--adm-ink-muted);font-size:.9rem;">This is exactly what the courier agent sees. New paid orders reach it only after you press <strong>&#128666; Send to Courier Agent</strong> in <a href="orders.php">Orders &amp; Payments</a>.</p>
  </div>
  <div style="display:flex;gap:10px;flex-wrap:wrap;">
    <a href="orders.php" class="adm-btn adm-btn--ghost adm-btn--sm">&#9203; Waiting to send: <strong><?php echo $waiting; ?></strong></a>
    <span class="adm-btn adm-btn--green adm-btn--sm" style="pointer-events:none;">&#128666; With courier: <strong><?php echo $withCourier; ?></strong></span>
  </div>
</div>
<iframe src="../admin-courier/orders.php?embed=1" title="Courier Agent Dashboard" id="courierFrame"
  style="width:100%;height:calc(100vh - 230px);min-height:620px;border:1px solid var(--adm-border, #e5e7eb);border-radius:16px;background:#fff;"></iframe>
<?php renderMainAdminFooter(); ?>
