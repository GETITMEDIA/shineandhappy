<?php
/**
 * RETURNS, DAMAGE CLAIMS & REFUNDS — Main Admin
 * Customer submits a claim (photos) from My Account → Returns & Refunds.
 * Statuses: Submitted → Under Review → Approved – Refund Pending → Refunded / Replacement Sent · Rejected · Closed
 * While a claim is open, Shine Points for that order stay on hold. Refunded product value reverses only those products' points.
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/../backend/lib/shipment.php';
require_once __DIR__ . '/../backend/lib/rewards.php';
$admin = requireMainAdminPage();
$actor = $admin['name'] ?? ($admin['email'] ?? 'Admin');
$flash = $_SESSION['cl_flash'] ?? null; unset($_SESSION['cl_flash']);
$STATUSES = ['Submitted', 'Under Review', 'Approved – Refund Pending', 'Refunded', 'Replacement Sent', 'Rejected', 'Closed'];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $id = (string)($_POST['id'] ?? '');
    $back = function ($t, $m) use ($id) { $_SESSION['cl_flash'] = [$t, $m]; header('Location: claims.php?id=' . urlencode($id)); exit; };
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) $back('err', 'Invalid security token.');
    $claims = getStorage('claims', []);
    $ci = -1; foreach ($claims as $i => $c) if ($c['id'] === $id) $ci = $i;
    if ($ci < 0) $back('err', 'Claim not found.');
    $c = &$claims[$ci];
    $st = (string)($_POST['status'] ?? '');
    if (!in_array($st, $STATUSES, true)) $back('err', 'Choose a status.');
    $reason = trim((string)($_POST['decisionReason'] ?? ''));
    if (in_array($st, ['Rejected', 'Approved – Refund Pending', 'Refunded', 'Replacement Sent'], true) && $reason === '') $back('err', 'Please enter the approval / rejection reason (shown to the customer).');
    $amt = $_POST['refundAmount'] ?? '';
    $orders = getStorage('orders', []);
    $oi = -1; foreach ($orders as $i => $o) if ($o['orderId'] === $c['orderId']) $oi = $i;
    if ($amt !== '') {
        $amt = round(max(0, (float)$amt), 2);
        $max = (float)($orders[$oi]['productSubtotal'] ?? 0);
        if ($amt > $max) $back('err', 'Refund product amount cannot exceed the order product subtotal (₹' . $max . ').');
        $c['refundAmount'] = $amt;
    }
    $ref = trim((string)($_POST['refundReference'] ?? ''));
    if ($ref !== '') $c['refundReference'] = $ref;
    $rep = trim((string)($_POST['replacementOrderId'] ?? ''));
    if ($rep !== '') $c['replacementOrderId'] = $rep;
    if ($st === 'Refunded' && empty($c['refundReference'])) $back('err', 'Enter the refund reference (Razorpay refund ID / UTR).');
    $old = $c['status'];
    $c['status'] = $st; $c['decisionReason'] = $reason; $c['updatedAt'] = date('c');
    $c['history'][] = ['at' => date('c'), 'status' => $st, 'by' => $actor, 'note' => $reason . ($amt !== '' ? " · refund ₹{$amt}" : '') . ($ref ? " · ref {$ref}" : '')];
    $c['resolution'] = in_array($st, ['Replacement Sent'], true) ? 'Replacement' : ($c['resolution'] ?? 'Refund');
    $cl = $c; unset($c);
    saveStorage('claims', $claims);
    // Reflect the refund on the order → Shine Rewards reverses only the refunded product value
    if ($oi >= 0 && $st === 'Refunded') {
        $total = 0.0;
        foreach ($claims as $x) if ($x['orderId'] === $cl['orderId'] && $x['status'] === 'Refunded') $total += (float)($x['refundAmount'] ?? 0);
        $orders[$oi]['refundedProductAmount'] = $total;
        $orders[$oi]['refundedAmount'] = $total;
        $orders[$oi]['refundStatus'] = 'Refunded';
        $orders[$oi]['refundReference'] = $cl['refundReference'];
        if ($total >= (float)$orders[$oi]['productSubtotal'] - 0.01) $orders[$oi]['paymentStatus'] = 'Refunded';
        else $orders[$oi]['paymentStatus'] = 'Partially Refunded';
        $orders[$oi]['updatedAt'] = date('c');
        saveStorage('orders', $orders);
    } elseif ($oi >= 0 && $st === 'Approved – Refund Pending') {
        $orders[$oi]['refundStatus'] = 'Refund approved — processing'; saveStorage('orders', $orders);
    }
    try { rewardsSync(); } catch (\Throwable $e) {}
    $back('ok', "Claim {$id}: {$old} → {$st}.");
}

$claims = array_reverse(getStorage('claims', []));
$id = (string)($_GET['id'] ?? '');
$csrf = getCsrfToken();
$dt = function ($iso) { return $iso ? date('d M Y, h:i A', strtotime($iso)) : '—'; };
renderMainAdminHeader('Returns & Claims', 'claims', $admin);
?>
<?php if ($flash): ?><div class="adm-alert adm-alert--<?php echo $flash[0] === 'ok' ? 'ok' : 'err'; ?>"><?php echo e($flash[1]); ?></div><?php endif; ?>
<div class="adm-card">
  <h2>Returns, damage claims &amp; refunds</h2>
  <p style="color:#5f6d66">Policy: damage / wrong / missing product claims must be reported within 24 hours of delivery with the order ID and unboxing video. Shine Points for the order stay on hold while a claim is open. A refund reverses only the refunded product value's points; cash refunds are never reduced for points.</p>
  <div class="adm-table-wrap"><table class="adm-table"><thead><tr><th>Request</th><th>Order</th><th>Type</th><th>Resolution</th><th>Status</th><th>Submitted</th><th></th></tr></thead><tbody>
  <?php foreach ($claims as $c): ?><tr><td><b><?php echo e($c['id']); ?></b></td><td><?php echo e($c['orderId']); ?></td><td><?php echo e($c['type']); ?></td><td><?php echo e($c['resolution'] ?? ''); ?></td><td><span class="adm-pill adm-pill--<?php echo in_array($c['status'], CLAIM_OPEN, true) ? 'new' : ($c['status'] === 'Rejected' ? 'cancelled' : 'delivered'); ?>"><?php echo e($c['status']); ?></span></td><td><?php echo e($dt($c['createdAt'])); ?></td><td><a class="adm-btn adm-btn--ghost adm-btn--sm" href="claims.php?id=<?php echo urlencode($c['id']); ?>">Open</a></td></tr><?php endforeach; if (!$claims): ?><tr><td colspan="7">No claims yet.</td></tr><?php endif; ?>
  </tbody></table></div>
</div>
<?php foreach ($claims as $c): if ($c['id'] !== $id) continue; ?>
<div class="adm-card">
  <h2>Claim <?php echo e($c['id']); ?> · Order <?php echo e($c['orderId']); ?></h2>
  <p><b><?php echo e($c['type']); ?></b> · wants <b><?php echo e($c['resolution']); ?></b> · products: <?php echo e(implode(', ', $c['items'])); ?></p>
  <p style="white-space:pre-wrap"><?php echo e($c['description']); ?></p>
  <?php if (!empty($c['videoLink'])): ?><p>Unboxing video: <a href="<?php echo e($c['videoLink']); ?>" target="_blank" rel="noopener noreferrer"><?php echo e($c['videoLink']); ?></a></p><?php endif; ?>
  <div style="display:flex;gap:.6rem;flex-wrap:wrap"><?php foreach ($c['photos'] as $i => $p): ?><a href="../api/file.php?type=claim&claim=<?php echo urlencode($c['id']); ?>&n=<?php echo $i; ?>" target="_blank" rel="noopener"><img src="../api/file.php?type=claim&claim=<?php echo urlencode($c['id']); ?>&n=<?php echo $i; ?>" alt="Claim photo <?php echo $i + 1; ?>" style="width:120px;height:120px;object-fit:cover;border-radius:10px;border:1px solid #ddd"></a><?php endforeach; ?></div>
  <form method="post" style="margin-top:1rem">
    <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="id" value="<?php echo e($c['id']); ?>">
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:.8rem">
      <label>Status<select class="adm-input" name="status"><?php foreach ($STATUSES as $s): ?><option <?php echo $s === $c['status'] ? 'selected' : ''; ?>><?php echo e($s); ?></option><?php endforeach; ?></select></label>
      <label>Refund product amount (₹, excl. shipping)<input class="adm-input" type="number" step="0.01" min="0" name="refundAmount" value="<?php echo e((string)($c['refundAmount'] ?? '')); ?>"></label>
      <label>Refund reference<input class="adm-input" name="refundReference" value="<?php echo e($c['refundReference'] ?? ''); ?>"></label>
      <label>Replacement order ID<input class="adm-input" name="replacementOrderId" value="<?php echo e($c['replacementOrderId'] ?? ''); ?>"></label>
    </div>
    <label style="display:block;margin-top:.8rem">Approval / rejection reason (shown to customer)<textarea class="adm-input" name="decisionReason" rows="2" style="width:100%"><?php echo e($c['decisionReason'] ?? ''); ?></textarea></label>
    <button class="adm-btn adm-btn--primary" style="margin-top:.8rem">Save decision</button>
  </form>
  <h3 style="margin-top:1.2rem">History</h3>
  <ul><?php foreach (array_reverse($c['history']) as $h): ?><li><?php echo e($dt($h['at']) . ' · ' . $h['status'] . ' · ' . ($h['by'] ?? '') . ($h['note'] ? ' — ' . $h['note'] : '')); ?></li><?php endforeach; ?></ul>
</div>
<?php endforeach; ?>
<?php renderMainAdminFooter(); ?>
