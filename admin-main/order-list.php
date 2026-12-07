<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/order-flow-ui.php';
$admin = requireMainAdminPage();

$tab = (string)($_GET['tab'] ?? 'new');
$tabs = [
    'new' => 'New — accept these',
    'pending' => 'Accepted · courier pending',
    'sent' => 'Sent to courier',
    'unpaid' => 'Payment not completed',
    'cancelled' => 'Cancelled',
    'all' => 'All orders',
];
if (!isset($tabs[$tab])) $tab = 'new';
handleOrderFlowPost($admin, 'order-list.php?tab=' . rawurlencode($tab));

$orders = getStorage('orders', []);
usort($orders, fn($a, $b) => strcmp($b['paidAt'] ?? ($b['createdAt'] ?? ''), $a['paidAt'] ?? ($a['createdAt'] ?? '')));
$counts = orderFlowCounts($orders);
$list = array_values(array_filter($orders, fn($o) => $tab === 'all' || orderOwnerStage($o) === $tab));
$csrf = getCsrfToken();

renderMainAdminHeader('Product Order List', 'order_list', $admin);
?>
<?php renderOrderFlowFlash(); ?>

<div class="ofl-intro">
  <div>
    <h2>Every product order, in one place</h2>
    <p>New paid orders arrive here. Press <b>Accept</b> &rarr; the customer gets the “order accepted” WhatsApp &rarr; the order moves to <a href="courier-pending.php"><b>Courier Sending Pending</b></a>, where you send it to the courier agent.</p>
  </div>
  <div class="ofl-flow" aria-hidden="true">
    <span>1 · Ordered</span><i>&rarr;</i><span>2 · You accept</span><i>&rarr;</i><span>3 · Send to courier</span>
  </div>
</div>

<nav class="ofl-tabs" aria-label="Order filters">
  <?php foreach ($tabs as $k => $label): ?>
    <a href="order-list.php?tab=<?php echo e($k); ?>" class="ofl-tab <?php echo $tab === $k ? 'is-active' : ''; ?> <?php echo $k === 'new' && $counts['new'] ? 'has-alert' : ''; ?>">
      <?php echo e($label); ?> <span class="ofl-tab__n"><?php echo intval($counts[$k]); ?></span>
    </a>
  <?php endforeach; ?>
</nav>

<?php renderOrderFlowSearch(); ?>

<?php if (!$list): ?>
  <div class="ofl-empty">
    <?php echo $tab === 'new' ? 'No new orders waiting for your acceptance. 🎉' : 'No orders in this list.'; ?>
  </div>
<?php else: ?>
  <div class="ofl-list">
    <?php foreach ($list as $o) renderOrderFlowCard($o, $csrf, 'order-list.php?tab=' . rawurlencode($tab)); ?>
  </div>
  <div class="ofl-empty" id="oflNoMatch" style="display:none;">No order matches your search.</div>
<?php endif; ?>

<?php renderMainAdminFooter(); ?>
