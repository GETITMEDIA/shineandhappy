<?php
/* "Waiting to send to Courier Agent" panel — shown at the top of Orders & Dashboard.
   Only orders the owner has ACCEPTED are listed (new orders must be accepted first in Product Order List). */
require_once __DIR__ . '/../../backend/lib/order_flow.php';
$__all = getStorage('orders', []);
$__waiting = array_values(array_filter($__all, 'orderCourierPending'));
$__toAccept = count(array_filter($__all, 'orderAwaitingOwnerAccept'));
?>
<?php if ($__toAccept): ?>
<div class="ofl-flash ofl-flash--warn" style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;">
  <span>&#128230; <?php echo $__toAccept; ?> new order<?php echo $__toAccept > 1 ? 's are' : ' is'; ?> waiting for your acceptance.</span>
  <a href="order-list.php?tab=new" class="ofl-btn ofl-btn--accept" style="margin-left:auto;">Open Product Order List &rarr;</a>
</div>
<?php endif; ?>
<div class="adm-card" style="border:2px solid <?php echo $__waiting ? '#e9a23b' : '#a7f3d0'; ?>;background:<?php echo $__waiting ? '#fffaf0' : '#f0fdf6'; ?>;margin-bottom:18px;">
  <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:<?php echo $__waiting ? '12px' : '0'; ?>;">
    <h2 style="margin:0;font-size:1.1rem;">&#128666; Send to Courier Agent <span class="adm-pill" style="margin-left:6px;background:<?php echo $__waiting ? '#fde7c2' : '#d1fae5'; ?>;color:#7a4a00;"><?php echo count($__waiting); ?> waiting</span></h2>
    <a href="courier-dashboard.php" class="adm-btn adm-btn--ghost adm-btn--sm">Open Courier Agent Dashboard &rarr;</a>
  </div>
  <?php if (!$__waiting): ?>
    <p style="margin:6px 0 0;color:#166534;font-size:.9rem;">No accepted orders waiting. Accept new orders in <a href="order-list.php?tab=new"><strong>Product Order List</strong></a> &mdash; they then appear here, and the courier agent sees an order only after you press <strong>Send</strong>.</p>
  <?php else: ?>
    <form id="stcBulk" method="post" action="orders.php" onsubmit="var n=this.querySelectorAll('input[name=&quot;order_ids[]&quot;]:checked').length;if(!n){alert('Tick the orders you want to send today.');return false;}return confirm('Send '+n+' selected order(s) to the Courier Agent?');">
      <input type="hidden" name="csrf_token" value="<?php echo e(getCsrfToken()); ?>" />
      <input type="hidden" name="action" value="send_selected_to_courier" />
    </form>
    <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:10px;font-size:.88rem;color:#7a4a00;">
      <span>Tick only the orders the courier should handle today, then press <strong>Send selected</strong> &mdash; or use the Send button on one order.</span>
      <button type="submit" form="stcBulk" class="adm-btn adm-btn--primary adm-btn--sm" style="margin-left:auto;background:#0f3d2e;border-color:#0f3d2e;">&#128666; Send selected (<span id="stcCount">0</span>)</button>
    </div>
    <div style="display:grid;gap:8px;">
    <?php foreach ($__waiting as $__o): $__id = $__o['orderId'] ?? ''; ?>
      <div style="display:flex;align-items:center;gap:12px;flex-wrap:wrap;padding:10px 12px;border-radius:12px;background:#fff;border:1px solid #f1e3c7;">
        <input type="checkbox" form="stcBulk" name="order_ids[]" value="<?php echo e($__id); ?>" style="width:18px;height:18px;accent-color:#0f3d2e;" onchange="document.getElementById('stcCount').textContent=document.querySelectorAll('input[form=stcBulk]:checked').length" aria-label="Select <?php echo e($__id); ?>" />
        <strong style="font-family:var(--adm-font-mono);"><?php echo e($__id); ?></strong>
        <span><?php echo e($__o['customer']['name'] ?? ''); ?> &bull; <?php echo e($__o['shippingAddress']['city'] ?? ''); ?></span>
        <span style="color:var(--adm-ink-muted);font-size:.85rem;"><?php echo e(implode(', ', array_map(fn($i) => ($i['name'] ?? '') . ' ×' . intval($i['qty'] ?? 1), $__o['items'] ?? []))); ?></span>
        <strong style="margin-left:auto;">&#8377;<?php echo number_format(floatval($__o['finalAmount'] ?? 0), 2); ?></strong>
        <form method="post" action="orders.php" style="margin:0;" onsubmit="return confirm('Send order <?php echo e($__id); ?> to the Courier Agent?');">
          <input type="hidden" name="csrf_token" value="<?php echo e(getCsrfToken()); ?>" />
          <input type="hidden" name="action" value="send_to_courier" />
          <input type="hidden" name="order_id" value="<?php echo e($__id); ?>" />
          <button type="submit" class="adm-btn adm-btn--ghost adm-btn--sm">Send this one</button>
        </form>
      </div>
    <?php endforeach; ?>
    </div>
  <?php endif; ?>
</div>
