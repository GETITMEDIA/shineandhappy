<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/../backend/lib/discount.php';
$admin = requireMainAdminPage();

$products = getStorage('products', []);
$customers = getStorage('customers', []);
$orders = getStorage('orders', []);
$payments = getStorage('payments', []);
$activeDiscount = getActiveGlobalDiscount();

$totalRevenue = 0;
$paidOrdersCount = 0;
foreach ($orders as $o) {
    if (($o['paymentStatus'] ?? '') === 'Paid') {
        $totalRevenue += intval($o['finalAmount'] ?? 0);
        $paidOrdersCount++;
    }
}

// Handle CSV Report Download
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="orders_report_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Order ID', 'Date', 'Customer', 'Phone', 'Email', 'Selected Courier', 'Actual Courier', 'Tracking ID', 'Payment Status', 'Order Status', 'Total Amount (INR)']);
    foreach ($orders as $o) {
        fputcsv($out, [
            $o['orderId'] ?? '',
            $o['createdAt'] ?? '',
            $o['customer']['name'] ?? '',
            $o['customer']['mobile'] ?? '',
            $o['customer']['email'] ?? '',
            $o['selectedCourierName'] ?? ($o['selectedCourier']['name'] ?? ''),
            $o['actualCourierName'] ?? '',
            $o['trackingId'] ?? '',
            $o['paymentStatus'] ?? '',
            $o['orderStatus'] ?? '',
            $o['finalAmount'] ?? 0,
        ]);
    }
    fclose($out);
    exit;
}

renderMainAdminHeader('Dashboard Overview', 'dashboard', $admin);
?>
<?php include __DIR__ . '/includes/send-to-courier-panel.php'; ?>
<div class="adm-stats">
  <div class="adm-stat">
    <div class="adm-stat__top">
      <span class="adm-stat__label">Total Products</span>
      <span class="adm-stat__icon">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="16.5" y1="9.4" x2="7.5" y2="4.21"></line><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>
      </span>
    </div>
    <div class="adm-stat__value"><?php echo count($products); ?></div>
    <div class="adm-stat__sub">Active SKUs in inventory</div>
  </div>

  <div class="adm-stat">
    <div class="adm-stat__top">
      <span class="adm-stat__label">Total Customers</span>
      <span class="adm-stat__icon">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>
      </span>
    </div>
    <div class="adm-stat__value"><?php echo count($customers); ?></div>
    <div class="adm-stat__sub">Registered accounts on store</div>
  </div>

  <div class="adm-stat">
    <div class="adm-stat__top">
      <span class="adm-stat__label">Orders Placed</span>
      <span class="adm-stat__icon">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path><line x1="3" y1="6" x2="21" y2="6"></line><path d="M16 10a4 4 0 0 1-8 0"></path></svg>
      </span>
    </div>
    <div class="adm-stat__value"><?php echo count($orders); ?></div>
    <div class="adm-stat__sub"><span style="color:#047857;font-weight:700;"><?php echo $paidOrdersCount; ?> paid &amp; confirmed</span></div>
  </div>

  <div class="adm-stat">
    <div class="adm-stat__top">
      <span class="adm-stat__label">Gross Revenue</span>
      <span class="adm-stat__icon">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="1" x2="12" y2="23"></line><path d="M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"></path></svg>
      </span>
    </div>
    <div class="adm-stat__value">&#8377;<?php echo number_format($totalRevenue); ?></div>
    <div class="adm-stat__sub">All-time settled volume</div>
  </div>
</div>

<div class="adm-card" style="display:flex;flex-wrap:wrap;gap:1rem;align-items:center;justify-content:space-between;">
  <div>
    <h2 style="margin-bottom:0.25rem;">
      <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--adm-brand)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
      Quick Management &amp; Reports
    </h2>
    <p style="margin:0;font-size:0.84rem;color:var(--adm-ink-muted);">Export full order/revenue CSV reports or jump directly to products, couriers, or marketing campaigns.</p>
  </div>
  <div style="display:flex;gap:0.65rem;flex-wrap:wrap;">
    <a href="dashboard.php?export=csv" class="adm-btn adm-btn--green">
      <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
      Download CSV Report
    </a>
    <?php $liveOfferCount = count(liveOffers()); ?>
    <a href="offers.php" class="adm-btn adm-btn--ghost" style="<?php echo $liveOfferCount ? 'border-color:#10b981;color:#047857;background:#ecfdf5;' : ''; ?>">
      🏷️ Offers &amp; Coupons <?php echo $liveOfferCount ? '(' . $liveOfferCount . ' LIVE)' : '(none live)'; ?>
    </a>
    <a href="festival-campaign.php" class="adm-btn adm-btn--ghost">🎆 Festival &amp; Offers</a>
    <a href="products.php" class="adm-btn adm-btn--primary">+ Manage Products</a>
    <a href="settings.php" class="adm-btn adm-btn--ghost">Settings &amp; Backup</a>
  </div>
</div>

<div class="adm-card" style="padding:0;overflow:hidden;">
  <div class="adm-table-toolbar">
    <div>
      <h2 style="font-size:1.15rem;margin:0;">Recent Store Orders</h2>
      <span style="font-size:0.78rem;color:var(--adm-ink-muted);">Showing the 10 most recent customer transactions</span>
    </div>
    <a href="orders.php" class="adm-btn adm-btn--ghost adm-btn--sm">View All Orders &rarr;</a>
  </div>

  <div class="adm-table-wrap" style="border:0;border-radius:0;">
    <table class="adm-table">
      <thead>
        <tr>
          <th>Order ID</th>
          <th>Customer</th>
          <th>Courier (Selected / Actual)</th>
          <th>Payment</th>
          <th>Status</th>
          <th>Amount</th>
        </tr>
      </thead>
      <tbody>
        <?php $recent = array_slice(array_reverse($orders), 0, 10); ?>
        <?php if (empty($recent)): ?>
          <tr><td colspan="6" style="text-align:center;padding:2rem;color:var(--adm-ink-muted);">No orders placed yet.</td></tr>
        <?php else: foreach ($recent as $o):
          $oid = $o['orderId'] ?? '';
          $cInit = strtoupper(substr($o['customer']['name'] ?? 'C', 0, 1));
        ?>
          <tr>
            <td>
              <span class="adm-oid-badge"><?php echo e($oid); ?></span>
              <span class="adm-oid-date"><?php echo e(substr($o['createdAt'] ?? '', 0, 16)); ?></span>
            </td>
            <td>
              <div class="adm-customer-cell">
                <span class="adm-customer-avatar"><?php echo e($cInit); ?></span>
                <div>
                  <span class="adm-customer-name"><?php echo e($o['customer']['name'] ?? 'Customer'); ?></span>
                  <span class="adm-customer-contact"><?php echo e($o['customer']['mobile'] ?? ''); ?></span>
                </div>
              </div>
            </td>
            <td>
              <div class="adm-courier-cell">
                <span style="color:var(--adm-ink-muted);font-size:0.75rem;">Selected:</span> <?php echo e($o['selectedCourierName'] ?? ($o['selectedCourier']['name'] ?? '')); ?><br>
                <span style="color:var(--adm-ink-muted);font-size:0.75rem;">Actual:</span> <strong><?php echo e($o['actualCourierName'] ?? '—'); ?></strong>
              </div>
            </td>
            <td>
              <span class="adm-pill <?php echo ($o['paymentStatus'] ?? '') === 'Paid' ? 'adm-pill--paid' : 'adm-pill--pending'; ?>">
                <span class="adm-status-dot" style="background:<?php echo ($o['paymentStatus'] ?? '') === 'Paid' ? '#10b981' : '#3b82f6'; ?>;"></span>
                <?php echo e($o['paymentStatus'] ?? 'Pending'); ?>
              </span>
            </td>
            <td>
              <span class="adm-pill adm-pill--transit"><?php echo e($o['orderStatus'] ?? ''); ?></span>
            </td>
            <td>
              <span class="adm-total-amount">&#8377;<?php echo intval($o['finalAmount'] ?? 0); ?></span>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php renderMainAdminFooter(); ?>
