<?php
/**
 * MANUAL COURIER TRACKING — Main Admin (no courier API)
 * After the courier partner picks up the parcel, staff/owner enter courier, AWB, receipt copy and status by hand.
 * Every change is written to order['shipmentHistory'] (never deleted) and to the customer's timeline.
 * Delivered does NOT credit points immediately — Shine Rewards waits for the return period + claim closure.
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/../backend/lib/shipment.php';
require_once __DIR__ . '/../backend/lib/whatsapp.php';
require_once __DIR__ . '/../backend/lib/mailer.php';
require_once __DIR__ . '/../backend/lib/rewards.php';
require_once __DIR__ . '/../backend/lib/stock_alerts.php';
$admin = requireMainAdminPage();
$actor = $admin['name'] ?? ($admin['email'] ?? 'Admin');

$flash = $_SESSION['sh_flash'] ?? null; unset($_SESSION['sh_flash']);
function shBack(string $oid, string $t, string $m) { $_SESSION['sh_flash'] = [$t, $m]; header('Location: shipments.php' . ($oid !== '' ? '?order=' . urlencode($oid) : '')); exit; }

$couriers = shCourierChoices();
function shCourierChoices(): array {
    $out = [];
    foreach (shipCourierList() as $id => $c) $out[$id] = $c['name'];
    $out['other'] = 'Other (type name)';
    return $out;
}
function shLocalToIso(string $v): string { $t = $v !== '' ? strtotime($v) : false; return date('c', $t ?: time()); }

/* ---------------- POST ---------------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $oid = trim((string)($_POST['orderId'] ?? ''));
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) shBack($oid, 'err', 'Invalid security token. Please try again.');
    $act = $_POST['act'] ?? '';
    $orders = getStorage('orders', []);
    $idx = -1;
    foreach ($orders as $i => $o) if (($o['orderId'] ?? '') === $oid) $idx = $i;
    if ($idx < 0) shBack('', 'err', 'Order not found.');
    $o = &$orders[$idx];
    $o['shipment'] = $o['shipment'] ?? ['parcels' => []];
    $o['shipmentHistory'] = $o['shipmentHistory'] ?? [];
    $hist = function (string $what, $old, $new, string $reason = '', array $extra = []) use (&$o, $actor) {
        $o['shipmentHistory'][] = array_merge(['at' => date('c'), 'by' => $actor, 'what' => $what, 'old' => $old, 'new' => $new, 'reason' => $reason], $extra);
    };
    $msg = 'Saved.';

    if ($act === 'parcel') {
        $n = (int)($_POST['parcel'] ?? -1);
        $isNew = $n < 0 || !isset($o['shipment']['parcels'][$n]);
        $p = $isNew ? [] : $o['shipment']['parcels'][$n];
        $cid = (string)($_POST['courierId'] ?? '');
        if (!isset($couriers[$cid])) shBack($oid, 'err', 'Please choose a courier partner.');
        $cname = $cid === 'other' ? trim((string)($_POST['courierOther'] ?? '')) : $couriers[$cid];
        if ($cname === '') shBack($oid, 'err', 'Please type the courier name.');
        $awb = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', (string)($_POST['awb'] ?? '')));
        if ($awb === '' || strlen($awb) > 40) shBack($oid, 'err', 'Please enter a valid AWB / tracking ID.');
        $reason = trim((string)($_POST['reason'] ?? ''));
        $changing = !$isNew && (($p['awb'] ?? '') !== $awb || ($p['courierId'] ?? '') !== $cid);
        if ($changing && $reason === '') shBack($oid, 'err', 'Please enter a reason for changing the courier / AWB.');
        $file = $_FILES['receipt'] ?? null;
        $receipt = $p['receipt'] ?? null;
        if ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $r = shipSavePrivateFile($file, 'receipts', 'rcpt_' . $oid, true, 8);
            if (!$r['ok']) shBack($oid, 'err', $r['error']);
            $hist($receipt ? 'Receipt replaced' : 'Receipt uploaded', $receipt['name'] ?? '', $r['name'], $reason);
            $receipt = ['path' => $r['path'], 'mime' => $r['mime'], 'name' => $r['name'], 'uploadedAt' => date('c'), 'by' => $actor];
        }
        if ($isNew) $hist('Parcel added', '', "$cname · $awb");
        elseif ($changing) $hist('Courier / AWB corrected', ($p['courierName'] ?? '') . ' · ' . ($p['awb'] ?? ''), "$cname · $awb", $reason);
        $np = ['courierId' => $cid === 'other' ? 'other' : $cid, 'courierName' => $cname, 'awb' => $awb, 'receipt' => $receipt, 'updatedAt' => date('c')];
        if ($isNew) $o['shipment']['parcels'][] = $np; else $o['shipment']['parcels'][$n] = $np;
        $first = $o['shipment']['parcels'][0];
        $o['trackingId'] = $first['awb'];
        $o['actualCourierId'] = $first['courierId'];
        $o['actualCourierName'] = $first['courierName'];
        $msg = $isNew ? 'Parcel added.' : 'Parcel updated.';
    }

    if ($act === 'dispatch') {
        $old = $o['shipment']['dispatchedAt'] ?? '';
        $o['shipment']['dispatchedAt'] = shLocalToIso((string)($_POST['dispatchAt'] ?? ''));
        $o['shipment']['dispatchedBy'] = trim((string)($_POST['staff'] ?? $actor)) ?: $actor;
        $o['shipment']['dispatchLocation'] = trim((string)($_POST['location'] ?? ''));
        $o['shippingDate'] = $o['shipment']['dispatchedAt'];
        $hist('Pickup / dispatch', $old, $o['shipment']['dispatchedAt'] . ' by ' . $o['shipment']['dispatchedBy'], trim((string)($_POST['reason'] ?? '')));
        $msg = 'Pickup / dispatch details saved.';
    }

    if ($act === 'status') {
        $status = (string)($_POST['status'] ?? '');
        if (!in_array($status, array_merge(SHIP_SEQUENCE, SHIP_EXCEPTIONS), true)) shBack($oid, 'err', 'Choose a valid status.');
        $eventAt = shLocalToIso((string)($_POST['eventAt'] ?? ''));
        if (strtotime($eventAt) > time() + 300) shBack($oid, 'err', 'Event date/time cannot be in the future.');
        $loc = trim((string)($_POST['location'] ?? ''));
        $remarks = trim((string)($_POST['remarks'] ?? ''));
        $reason = trim((string)($_POST['reason'] ?? ''));
        $old = $o['orderStatus'] ?? '';
        $oi = array_search($old, SHIP_SEQUENCE, true); $ni = array_search($status, SHIP_SEQUENCE, true);
        $isCorrection = $oi !== false && $ni !== false && $ni < $oi;
        if ($isCorrection && $reason === '') shBack($oid, 'err', 'Moving the status backwards is a correction — please enter the correction reason.');
        if (in_array($status, ['Picked Up', 'Shipped', 'In Transit', 'Out for Delivery'], true) && empty($o['shipment']['parcels'])) shBack($oid, 'err', 'Add the courier name and AWB first.');
        if ($status === 'Cancelled' && $reason === '' && $remarks === '') shBack($oid, 'err', 'Please enter the cancellation reason in remarks.');
        $proof = '';
        if ($status === 'Delivered') {
            $o['deliveredAt'] = $eventAt;
            $f = $_FILES['proof'] ?? null;
            if ($f && ($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $r = shipSavePrivateFile($f, 'receipts', 'pod_' . $oid, true, 8);
                if (!$r['ok']) shBack($oid, 'err', $r['error']);
                $o['shipment']['deliveryProof'] = ['path' => $r['path'], 'mime' => $r['mime'], 'name' => $r['name'], 'uploadedAt' => date('c'), 'by' => $actor];
            }
        } elseif ($old === 'Delivered' && $status !== 'Delivered') {
            $hist('Delivered date cleared', $o['deliveredAt'] ?? '', '', $reason ?: 'Status corrected');
            unset($o['deliveredAt']);
        }
        if ($status === 'Cancelled') { $o['cancelReason'] = $remarks ?: $reason; $o['cancelledAt'] = $eventAt; }
        $o['orderStatus'] = $status;
        // stock: cancelled => quantity back in stock; cancel corrected => take it out again
        if ($status === 'Cancelled' && $old !== 'Cancelled') stockRestoreForOrder($o);
        elseif ($old === 'Cancelled' && $status !== 'Cancelled') stockDeductForOrder($o);
        if ($loc !== '') $o['currentLocation'] = $loc;
        $o['shipment']['lastUpdatedAt'] = date('c');
        $o['updatedAt'] = date('c');
        $hist($isCorrection ? 'Status corrected' : 'Status updated', $old, $status, $reason, ['eventAt' => $eventAt, 'location' => $loc, 'remarks' => $remarks]);
        // customer timeline (manual entry, event time as entered)
        $tr = getStorage('tracking', []);
        $tr[$oid] = $tr[$oid] ?? [];
        $tr[$oid][] = ['id' => 'TRK-' . bin2hex(random_bytes(4)), 'status' => $status, 'location' => $loc, 'date' => date('d-m-Y', strtotime($eventAt)), 'time' => date('h:i A', strtotime($eventAt)), 'timestamp' => date('c'), 'eventAt' => $eventAt, 'description' => $remarks !== '' ? $remarks : ($isCorrection ? 'Status corrected: ' . $reason : "Status updated to {$status}."), 'proofImage' => '', 'updatedBy' => 'Shine & Happy team (manual update)', 'manual' => true];
        saveStorage('tracking', $tr);
        // notifications: once per order + status + event time (no duplicates)
        if (!empty($_POST['notify'])) {
            $key = md5($oid . '|' . $status . '|' . $eventAt);
            $o['notifiedKeys'] = $o['notifiedKeys'] ?? [];
            if (!in_array($key, $o['notifiedKeys'], true)) {
                $o['notifiedKeys'][] = $key;
                try {
                    $awb = $o['shipment']['parcels'][0]['awb'] ?? '';
                    $txt = "Status: {$status}" . ($awb ? " · AWB {$awb}" : '') . ($remarks ? " · {$remarks}" : '');
                    dispatchWhatsAppTrackingUpdated($o, $status, $loc, $txt);
                    sendEmailViaPhpMailerOrSmtp($o['customer']['email'] ?? '', "Order {$oid}: {$status} | Shine & Happy", '<p>Hello ' . e($o['customer']['name'] ?? 'Customer') . ',</p><p>Your order <strong>' . e($oid) . '</strong> is now <strong>' . e($status) . '</strong>.</p><p>' . e($remarks) . '</p><p>See the full timeline in My Account → My Orders → Track Shipment.</p>', 'customer', $oid, 'manual_tracking');
                    $msg = 'Status saved and customer notified.';
                } catch (\Throwable $ex) { $msg = 'Status saved. Notification could not be sent: ' . $ex->getMessage(); }
            } else $msg = 'Status saved (customer was already notified for this update).';
        } else $msg = 'Status saved.';
    }
    unset($o);
    saveStorage('orders', $orders);
    try { rewardsSync(); } catch (\Throwable $e) {}
    shBack($oid, 'ok', $msg);
}

/* ---------------- VIEW ---------------- */
$orders = getStorage('orders', []);
$trackingAll = getStorage('tracking', []);
$csrf = getCsrfToken();
$oid = trim((string)($_GET['order'] ?? ''));
$order = null; foreach ($orders as $o) if (($o['orderId'] ?? '') === $oid) $order = $o;
renderMainAdminHeader('Manual Courier Tracking', 'shipments', $admin);
$dt = function ($iso) { return $iso ? date('d M Y, h:i A', strtotime($iso)) : '—'; };
?>
<style>
.sh-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:.8rem}
.sh-f{display:grid;gap:.3rem;font-weight:700;font-size:.85rem;color:#33443c}
.sh-note{color:#5f6d66;font-size:.88rem;line-height:1.55}
.sh-seq{display:flex;flex-wrap:wrap;gap:.35rem;margin:.6rem 0}
.sh-seq span{padding:.35rem .7rem;border-radius:999px;background:#eef2ef;color:#5f6d66;font-size:.78rem;font-weight:700}
.sh-seq span.on{background:#103D30;color:#E6C77E}.sh-seq span.ex{background:#fdecea;color:#b42318}
.sh-parcel{border:1px solid #e3e9e5;border-radius:12px;padding:.9rem;margin-bottom:.8rem;background:#fbfcfb}
</style>
<?php if ($flash): ?><div class="adm-alert adm-alert--<?php echo $flash[0] === 'ok' ? 'ok' : 'err'; ?>"><?php echo e($flash[1]); ?></div><?php endif; ?>

<?php if (!$order): $q = strtolower(trim((string)($_GET['q'] ?? ''))); $fs = (string)($_GET['status'] ?? ''); ?>
<div class="adm-card">
  <h2>Manual Courier Tracking</h2>
  <p class="sh-note">No courier API is used. After pickup, open the order, enter the courier partner, AWB / tracking ID and upload the courier receipt (JPG/PNG/PDF). Update each status with the real event date and time. Customers see exactly what you enter — it is never shown as “live” tracking.</p>
  <form method="get" style="display:flex;gap:.5rem;flex-wrap:wrap;margin:.6rem 0 1rem">
    <input class="adm-input" style="max-width:320px" name="q" value="<?php echo e($q); ?>" placeholder="Order ID, customer name, phone or AWB">
    <select class="adm-input" name="status" style="max-width:220px"><option value="">All statuses</option><?php foreach (array_merge(SHIP_SEQUENCE, SHIP_EXCEPTIONS) as $s): ?><option <?php echo $fs === $s ? 'selected' : ''; ?>><?php echo e($s); ?></option><?php endforeach; ?></select>
    <button class="adm-btn adm-btn--primary adm-btn--sm">Search</button>
  </form>
  <div class="adm-table-wrap"><table class="adm-table"><thead><tr><th>Order</th><th>Customer</th><th>Status</th><th>Courier · AWB</th><th>Receipt</th><th>Last updated</th><th></th></tr></thead><tbody>
  <?php $n = 0; foreach (array_reverse($orders) as $o):
      if (!in_array($o['paymentStatus'] ?? '', ['Paid', 'Refunded', 'Partially Refunded'], true)) continue;
      $p0 = $o['shipment']['parcels'][0] ?? null;
      $hay = strtolower(($o['orderId'] ?? '') . ' ' . ($o['customer']['name'] ?? '') . ' ' . ($o['customer']['mobile'] ?? '') . ' ' . ($o['trackingId'] ?? '') . ' ' . implode(' ', array_column($o['shipment']['parcels'] ?? [], 'awb')));
      if ($q !== '' && strpos($hay, $q) === false) continue;
      if ($fs !== '' && ($o['orderStatus'] ?? '') !== $fs) continue; $n++; ?>
    <tr><td><b><?php echo e($o['orderId']); ?></b><br><small><?php echo e(date('d M Y', strtotime($o['createdAt']))); ?></small></td><td><?php echo e($o['customer']['name'] ?? ''); ?><br><small><?php echo e(($o['shippingAddress']['city'] ?? '') . ', ' . ($o['shippingAddress']['state'] ?? '')); ?></small></td>
      <td><span class="adm-pill adm-pill--<?php echo ($o['orderStatus'] ?? '') === 'Delivered' ? 'delivered' : (in_array($o['orderStatus'] ?? '', SHIP_EXCEPTIONS, true) ? 'cancelled' : 'new'); ?>"><?php echo e($o['orderStatus'] ?? ''); ?></span></td>
      <td><?php echo $p0 ? e($p0['courierName'] . ' · ' . $p0['awb']) . (count($o['shipment']['parcels']) > 1 ? ' <small>+' . (count($o['shipment']['parcels']) - 1) . ' parcel(s)</small>' : '') : (!empty($o['trackingId']) ? e(($o['actualCourierName'] ?? '') . ' · ' . $o['trackingId']) : '<small>Not entered</small>'); ?></td>
      <td><?php echo !empty($p0['receipt']) ? '✓' : '—'; ?></td><td><small><?php echo e($dt($o['shipment']['lastUpdatedAt'] ?? ($o['updatedAt'] ?? ''))); ?></small></td>
      <td><a class="adm-btn adm-btn--ghost adm-btn--sm" href="shipments.php?order=<?php echo urlencode($o['orderId']); ?>">Manage</a></td></tr>
  <?php endforeach; if (!$n): ?><tr><td colspan="7">No paid orders match.</td></tr><?php endif; ?>
  </tbody></table></div>
</div>
<?php else: $s = $order['shipment'] ?? ['parcels' => []]; $cur = $order['orderStatus'] ?? ''; ?>
<p><a href="shipments.php">← All shipments</a></p>
<div class="adm-card">
  <h2>Order <?php echo e($order['orderId']); ?> <span class="adm-pill adm-pill--new"><?php echo e($cur); ?></span></h2>
  <p class="sh-note"><?php echo e($order['customer']['name'] ?? ''); ?> · <?php echo e(($order['shippingAddress']['city'] ?? '') . ', ' . ($order['shippingAddress']['state'] ?? '') . ' ' . ($order['shippingAddress']['pincode'] ?? '')); ?> · Paid <?php echo e($dt($order['paidAt'] ?? $order['createdAt'])); ?> · Customer selected: <?php echo e($order['selectedCourierName'] ?? '—'); ?></p>
  <div class="sh-seq"><?php $ci = array_search($cur, SHIP_SEQUENCE, true); foreach (SHIP_SEQUENCE as $i => $st): ?><span class="<?php echo $ci !== false && $i <= $ci ? 'on' : ''; ?>"><?php echo e($st); ?></span><?php endforeach; ?><?php if (in_array($cur, SHIP_EXCEPTIONS, true)): ?><span class="ex"><?php echo e($cur); ?></span><?php endif; ?></div>
</div>

<div class="adm-card">
  <h2>1 · Courier, AWB &amp; receipt</h2>
  <?php foreach (array_merge($s['parcels'] ?? [], [null]) as $i => $p): $new = $p === null; ?>
  <form method="post" enctype="multipart/form-data" class="sh-parcel">
    <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="act" value="parcel"><input type="hidden" name="orderId" value="<?php echo e($order['orderId']); ?>"><input type="hidden" name="parcel" value="<?php echo $new ? -1 : $i; ?>">
    <b><?php echo $new ? (empty($s['parcels']) ? 'Parcel details' : '+ Add another parcel') : 'Parcel ' . ($i + 1); ?></b>
    <div class="sh-grid" style="margin-top:.5rem">
      <label class="sh-f">Courier partner<select class="adm-input" name="courierId" required><option value="">Select…</option><?php foreach ($couriers as $k => $v): ?><option value="<?php echo e($k); ?>" <?php echo !$new && ($p['courierId'] ?? '') === $k ? 'selected' : ''; ?>><?php echo e($v); ?></option><?php endforeach; ?></select></label>
      <label class="sh-f">If “Other”: courier name<input class="adm-input" name="courierOther" value="<?php echo !$new && ($p['courierId'] ?? '') === 'other' ? e($p['courierName']) : ''; ?>"></label>
      <label class="sh-f">AWB / tracking ID<input class="adm-input" name="awb" required maxlength="40" value="<?php echo $new ? '' : e($p['awb']); ?>"></label>
      <label class="sh-f">Courier receipt (JPG/PNG/PDF, max 8 MB)<input class="adm-input" type="file" name="receipt" accept="image/jpeg,image/png,image/webp,application/pdf"></label>
      <?php if (!$new): ?><label class="sh-f">Reason (required when changing courier / AWB)<input class="adm-input" name="reason" maxlength="200"></label><?php endif; ?>
    </div>
    <?php if (!$new && !empty($p['receipt'])): ?><p class="sh-note">Receipt: <a href="../api/file.php?type=receipt&order=<?php echo urlencode($order['orderId']); ?>&parcel=<?php echo $i; ?>" target="_blank" rel="noopener"><?php echo e($p['receipt']['name']); ?></a> · uploaded <?php echo e($dt($p['receipt']['uploadedAt'])); ?> by <?php echo e($p['receipt']['by']); ?> (upload a new file to replace)</p><?php endif; ?>
    <p class="sh-note">Please crop or cover other customers' details on the receipt before uploading — the customer can open this file.</p>
    <button class="adm-btn adm-btn--primary adm-btn--sm"><?php echo $new ? 'Save parcel' : 'Update parcel'; ?></button>
  </form>
  <?php endforeach; ?>
</div>

<form method="post" class="adm-card">
  <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="act" value="dispatch"><input type="hidden" name="orderId" value="<?php echo e($order['orderId']); ?>">
  <h2>2 · Pickup / dispatch</h2>
  <div class="sh-grid">
    <label class="sh-f">Date &amp; time<input class="adm-input" type="datetime-local" name="dispatchAt" value="<?php echo e(date('Y-m-d\TH:i', strtotime($s['dispatchedAt'] ?? 'now'))); ?>" required></label>
    <label class="sh-f">Staff<input class="adm-input" name="staff" value="<?php echo e($s['dispatchedBy'] ?? $actor); ?>"></label>
    <label class="sh-f">Location (optional)<input class="adm-input" name="location" value="<?php echo e($s['dispatchLocation'] ?? ''); ?>"></label>
    <?php if (!empty($s['dispatchedAt'])): ?><label class="sh-f">Reason for change<input class="adm-input" name="reason"></label><?php endif; ?>
  </div>
  <button class="adm-btn adm-btn--primary adm-btn--sm" style="margin-top:.8rem">Save pickup details</button>
</form>

<form method="post" enctype="multipart/form-data" class="adm-card">
  <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="act" value="status"><input type="hidden" name="orderId" value="<?php echo e($order['orderId']); ?>">
  <h2>3 · Status update</h2>
  <p class="sh-note">Sequence: <?php echo e(implode(' → ', SHIP_SEQUENCE)); ?>. Exceptions: <?php echo e(implode(', ', SHIP_EXCEPTIONS)); ?>. For <b>Delivered</b>, enter the actual delivery date/time (optional proof). Points are credited only after the return / claim period.</p>
  <div class="sh-grid">
    <label class="sh-f">Status<select class="adm-input" name="status" required><optgroup label="Sequence"><?php foreach (SHIP_SEQUENCE as $st): ?><option <?php echo $st === $cur ? 'selected' : ''; ?>><?php echo e($st); ?></option><?php endforeach; ?></optgroup><optgroup label="Exceptions"><?php foreach (SHIP_EXCEPTIONS as $st): ?><option <?php echo $st === $cur ? 'selected' : ''; ?>><?php echo e($st); ?></option><?php endforeach; ?></optgroup></select></label>
    <label class="sh-f">Event date &amp; time<input class="adm-input" type="datetime-local" name="eventAt" value="<?php echo date('Y-m-d\TH:i'); ?>" max="<?php echo date('Y-m-d\TH:i', time() + 300); ?>" required></label>
    <label class="sh-f">Location<input class="adm-input" name="location" maxlength="80"></label>
    <label class="sh-f">Remarks (shown to customer)<input class="adm-input" name="remarks" maxlength="200"></label>
    <label class="sh-f">Correction reason (if fixing a wrong status)<input class="adm-input" name="reason" maxlength="200"></label>
    <label class="sh-f">Delivery proof (optional, for Delivered)<input class="adm-input" type="file" name="proof" accept="image/jpeg,image/png,image/webp,application/pdf"></label>
  </div>
  <label style="display:flex;gap:.5rem;align-items:center;margin:.8rem 0;font-weight:700"><input type="checkbox" name="notify" value="1" checked> Notify customer (WhatsApp / email if configured — sent once per update)</label>
  <button class="adm-btn adm-btn--primary">Save status</button>
</form>

<div class="adm-card">
  <h2>Customer view — timeline</h2>
  <div class="adm-table-wrap"><table class="adm-table"><thead><tr><th>Event time</th><th>Status</th><th>Location</th><th>Note</th></tr></thead><tbody>
  <?php $tl = $trackingAll[$order['orderId']] ?? []; foreach (array_reverse($tl) as $t): ?><tr><td><?php echo e($dt($t['eventAt'] ?? $t['timestamp'])); ?></td><td><?php echo e($t['status']); ?></td><td><?php echo e($t['location']); ?></td><td><small><?php echo e($t['description']); ?></small></td></tr><?php endforeach; if (!$tl): ?><tr><td colspan="4">No updates yet.</td></tr><?php endif; ?>
  </tbody></table></div>
</div>
<div class="adm-card">
  <h2>Audit history <small style="font-weight:500">(never deleted)</small></h2>
  <div class="adm-table-wrap"><table class="adm-table"><thead><tr><th>Saved</th><th>By</th><th>Change</th><th>Old</th><th>New</th><th>Event time</th><th>Reason / remarks</th></tr></thead><tbody>
  <?php $h = $order['shipmentHistory'] ?? []; foreach (array_reverse($h) as $x): ?><tr><td><?php echo e($dt($x['at'])); ?></td><td><?php echo e($x['by']); ?></td><td><?php echo e($x['what']); ?></td><td><?php echo e((string)$x['old']); ?></td><td><b><?php echo e((string)$x['new']); ?></b></td><td><?php echo e(isset($x['eventAt']) ? $dt($x['eventAt']) : ''); ?></td><td><small><?php echo e(trim(($x['reason'] ?? '') . ' ' . ($x['remarks'] ?? ''))); ?></small></td></tr><?php endforeach; if (!$h): ?><tr><td colspan="7">No changes recorded yet.</td></tr><?php endif; ?>
  </tbody></table></div>
</div>
<?php endif; ?>
<?php renderMainAdminFooter(); ?>
