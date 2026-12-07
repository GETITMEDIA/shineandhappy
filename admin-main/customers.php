<?php
require_once __DIR__ . '/includes/layout.php';
$admin = requireMainAdminPage();

$customers = getStorage('customers', []);
$orders = getStorage('orders', []);

$statsByCust = [];
foreach ($orders as $o) {
    $cid = $o['customerId'] ?? strtolower($o['customer']['email'] ?? '');
    if (!isset($statsByCust[$cid])) $statsByCust[$cid] = ['count' => 0, 'spend' => 0];
    $statsByCust[$cid]['count']++;
    if (($o['paymentStatus'] ?? '') === 'Paid') {
        $statsByCust[$cid]['spend'] += intval($o['finalAmount'] ?? 0);
    }
}

renderMainAdminHeader('Customer Directory', 'customers', $admin);
?>
<div class="adm-card">
  <h2>Registered Customers (<?php echo count($customers); ?>)</h2>
  <div class="adm-table-wrap">
    <table class="adm-table">
      <thead>
        <tr>
          <th>Customer ID</th>
          <th>Name</th>
          <th>Email</th>
          <th>Mobile</th>
          <th>Orders</th>
          <th>Total Spend</th>
          <th>Joined</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($customers)): ?>
          <tr><td colspan="7" style="color:#655d69;">No registered customers yet.</td></tr>
        <?php else: foreach (array_reverse($customers) as $c):
          $cid = $c['id'] ?? strtolower($c['email'] ?? '');
          $st = $statsByCust[$cid] ?? ['count' => 0, 'spend' => 0];
        ?>
          <tr>
            <td><code><?php echo e($c['id'] ?? ''); ?></code></td>
            <td><strong><?php echo e($c['name'] ?? ''); ?></strong></td>
            <td><?php echo e($c['email'] ?? ''); ?></td>
            <td><?php echo e($c['mobile'] ?? ''); ?></td>
            <td><?php echo $st['count']; ?></td>
            <td><strong>&#8377;<?php echo number_format($st['spend']); ?></strong></td>
            <td><small><?php echo e(substr($c['createdAt'] ?? '', 0, 10)); ?></small></td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>
<?php renderMainAdminFooter(); ?>
