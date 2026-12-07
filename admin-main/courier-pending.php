<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/order-flow-ui.php';
$admin = requireMainAdminPage();
handleOrderFlowPost($admin, 'courier-pending.php');

$orders = getStorage('orders', []);
usort($orders, fn($a, $b) => strcmp($a['ownerAcceptedAt'] ?? ($a['paidAt'] ?? ''), $b['ownerAcceptedAt'] ?? ($b['paidAt'] ?? '')));
$pending = array_values(array_filter($orders, 'orderCourierPending'));
$csrf = getCsrfToken();

renderMainAdminHeader('Courier Sending Pending', 'courier_pending', $admin);
?>
<?php renderOrderFlowFlash(); ?>

<div class="ofl-intro ofl-intro--pending">
  <div>
    <h2>Accepted by you — not yet sent to the courier agent</h2>
    <p>The courier agent cannot see these orders yet. Tick the orders and press <b>Send selected</b>, or press <b>Send to courier agent</b> on one order. Only after you send will they appear in the Courier Agent dashboard.</p>
  </div>
  <a class="ofl-btn ofl-btn--ghost" href="order-list.php?tab=new">&larr; Product Order List</a>
</div>

<?php if (!$pending): ?>
  <div class="ofl-empty">Nothing pending. Every accepted order has been sent to the courier agent. ✅</div>
<?php else: ?>
  <form id="oflBulk" method="post" action="courier-pending.php" onsubmit="var n=document.querySelectorAll('.ofl-check:checked').length;if(!n){alert('Tick the orders you want to send.');return false;}return confirm('Send '+n+' order(s) to the Courier Agent now?');">
    <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>" />
    <input type="hidden" name="flow_action" value="send_selected" />
  </form>
  <div class="ofl-bulkbar">
    <label class="ofl-bulkbar__all"><input type="checkbox" id="oflAll" /> Select all (<?php echo count($pending); ?>)</label>
    <span class="ofl-bulkbar__hint"><span id="oflSel">0</span> selected</span>
    <button type="submit" form="oflBulk" class="ofl-btn ofl-btn--send">&#128666; Send selected to courier agent</button>
  </div>
  <?php renderOrderFlowSearch(); ?>
  <div class="ofl-list">
    <?php foreach ($pending as $o) renderOrderFlowCard($o, $csrf, 'courier-pending.php', true); ?>
  </div>
  <div class="ofl-empty" id="oflNoMatch" style="display:none;">No order matches your search.</div>
  <script>
  (function () {
    var all = document.getElementById('oflAll'), sel = document.getElementById('oflSel');
    var boxes = function () { return Array.prototype.slice.call(document.querySelectorAll('.ofl-check')); };
    var upd = function () { var n = boxes().filter(function (b) { return b.checked; }).length; sel.textContent = n; all.checked = n && n === boxes().length; };
    all.addEventListener('change', function () { boxes().forEach(function (b) { if (b.closest('.ofl-card').style.display !== 'none') b.checked = all.checked; }); upd(); });
    boxes().forEach(function (b) { b.addEventListener('change', upd); });
  })();
  </script>
<?php endif; ?>

<?php renderMainAdminFooter(); ?>
