<?php
/**
 * ============================================================================
 * COURIER PANEL — ORDERS BOARD
 * One page, five simple steps:  1 New → 2 Pack → 3 Ship → 4 On the way → 5 Delivered
 * Every paid order shows ALL its details (customer, address, items, payment
 * receipt, offers, courier, full timeline before → after). Orders can be hidden
 * and, once finished, deleted from this list (Main Admin keeps the record).
 * ============================================================================
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/../backend/lib/whatsapp.php';
// Main Admin can open this board inside the Main Admin panel (?embed=1)
$COURIER_EMBED = false;
if (!currentCourierAgent() && currentMainAdmin()) {
    $agent = currentMainAdmin();
    $COURIER_EMBED = true;
    $GLOBALS['COURIER_EMBED'] = true;
} else {
    $agent = requireCourierAgentPage();
}

// --- Lightweight poll for the "new paid order" alert -------------------------
if (isset($_GET['poll'])) {
    $newOnes = array_values(array_filter(courierVisibleOrders(), fn($o) => empty($o['courierHidden']) && courierOrderStage($o) === 'new'));
    $latest = $newOnes[0] ?? null;
    jsonResponse([
        'newCount' => count($newOnes),
        'latest' => $latest ? [
            'orderId' => $latest['orderId'] ?? '',
            'amount' => $latest['finalAmount'] ?? 0,
            'customer' => $latest['customer']['name'] ?? '',
            'city' => $latest['shippingAddress']['city'] ?? '',
        ] : null,
    ]);
}

// --- Hide / unhide / delete (from the courier list only) ---------------------
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $in = readJsonInput();
    if (!verifyCsrfToken($in['csrf_token'] ?? null)) jsonResponse(['error' => 'Security check failed. Please reload the page.'], 403);
    $action = (string)($in['action'] ?? '');
    $oid = trim((string)($in['orderId'] ?? ''));
    $orders = getStorage('orders', []);
    $found = false;
    foreach ($orders as &$o) {
        if (($o['orderId'] ?? '') !== $oid) continue;
        if (!orderSentToCourier($o)) break;
        $found = true;
        if ($action === 'hide') { $o['courierHidden'] = true; }
        elseif ($action === 'unhide') { $o['courierHidden'] = false; }
        elseif ($action === 'delete') {
            if (!in_array(courierOrderStage($o), ['done', 'cancelled'], true)) {
                jsonResponse(['error' => 'Only delivered or cancelled orders can be deleted.'], 400);
            }
            $o['courierDeletedAt'] = date('c');
            $o['courierDeletedBy'] = $agent['name'] ?? 'Courier Agent';
        } else {
            jsonResponse(['error' => 'Unknown action.'], 400);
        }
        $o['updatedAt'] = date('c');
        break;
    }
    unset($o);
    if (!$found) jsonResponse(['error' => 'Order not found.'], 404);
    saveStorage('orders', $orders);
    jsonResponse(['success' => true]);
}

// --- Data for the page ---------------------------------------------------------
$all = courierVisibleOrders();
$counts = getCourierOrderCounts();
$tabs = [
    'new' => ['1', 'New orders', 'Check & accept'],
    'packing' => ['2', 'Pack', 'Pack the parcel'],
    'ship' => ['3', 'Ship', 'Give to courier + tracking no.'],
    'transit' => ['4', 'On the way', 'Update until delivered'],
    'done' => ['5', 'Delivered', 'Finished orders'],
];
$tab = (string)($_GET['tab'] ?? '');
if (!in_array($tab, ['new', 'packing', 'ship', 'transit', 'done', 'cancelled', 'hidden', 'all'], true)) {
    $tab = 'all';
    foreach (['new', 'packing', 'ship', 'transit'] as $t) { if ($counts[$t] > 0) { $tab = $t; break; } }
}
$list = array_values(array_filter($all, function ($o) use ($tab) {
    $hidden = !empty($o['courierHidden']);
    if ($tab === 'hidden') return $hidden;
    if ($hidden) return false;
    return $tab === 'all' || courierOrderStage($o) === $tab;
}));

$couriers = array_values(array_filter(getStorage('couriers', []), fn($c) => ($c['active'] ?? true) !== false));
$trackingAll = getStorage('tracking', []);
$stageIndex = ['new' => 0, 'packing' => 1, 'ship' => 2, 'transit' => 3, 'done' => 4, 'cancelled' => -1];
$stageLabels = ['New', 'Packed', 'Shipped', 'On the way', 'Delivered'];

$money = function ($v): string {
    $v = floatval($v);
    return '₹' . (fmod($v, 1.0) == 0.0 ? number_format($v, 0) : number_format($v, 2));
};
$when = function (?string $iso): string {
    if (!$iso) return '—';
    $ts = strtotime($iso);
    if (!$ts) return (string)$iso;
    return (new DateTime('@' . $ts))->setTimezone(new DateTimeZone('Asia/Kolkata'))->format('d M Y, h:i A');
};

renderCourierHeader('Orders', 'orders', $agent);
?>
<div id="caFeedback"></div>

<div class="ax-head" style="margin-bottom:1rem;">
  <div>
    <h1>Orders</h1>
    <p>Orders arrive here after the Main Admin sends them. Work through the steps from left to right. Customers get WhatsApp &amp; email updates at every step.</p>
  </div>
  <div class="ax-head__actions">
    <input type="search" class="adm-input" id="caSearch" placeholder="Search order, name, phone, city…" aria-label="Search orders" style="min-width:260px;" />
  </div>
</div>

<nav class="ca-flow" aria-label="Order steps">
  <?php foreach ($tabs as $k => [$num, $name, $hint]): ?>
    <a href="orders.php?tab=<?php echo $k; ?>" class="<?php echo $tab === $k ? 'is-active' : ''; ?>">
      <span class="ca-flow__step">Step <?php echo $num; ?></span>
      <span class="ca-flow__name"><?php echo e($name); ?></span>
      <span class="ca-flow__hint"><?php echo e($hint); ?></span>
      <span class="ca-flow__count"><?php echo intval($counts[$k]); ?></span>
    </a>
  <?php endforeach; ?>
</nav>

<div class="ax-toolbar">
  <div class="ax-tabs" role="tablist" aria-label="More lists">
    <a class="ax-tab <?php echo $tab === 'all' ? 'is-active' : ''; ?>" href="orders.php?tab=all">All orders<span class="ax-tab__count"><?php echo count(array_filter($all, fn($o) => empty($o['courierHidden']))); ?></span></a>
    <a class="ax-tab <?php echo $tab === 'cancelled' ? 'is-active' : ''; ?>" href="orders.php?tab=cancelled">Cancelled<span class="ax-tab__count"><?php echo $counts['cancelled']; ?></span></a>
    <a class="ax-tab <?php echo $tab === 'hidden' ? 'is-active' : ''; ?>" href="orders.php?tab=hidden">Hidden<span class="ax-tab__count"><?php echo $counts['hidden']; ?></span></a>
  </div>
</div>

<?php if (!$list): ?>
  <div class="ax-empty">
    <?php echo $tab === 'new' ? '🎉 No new orders right now. New paid orders appear here automatically (with a sound alert).' : 'No orders in this list.'; ?>
  </div>
<?php endif; ?>

<div class="ca-orders" id="caOrders">
<?php foreach ($list as $o):
    $oid = (string)($o['orderId'] ?? '');
    $stage = courierOrderStage($o);
    $si = $stageIndex[$stage];
    $c = $o['customer'] ?? [];
    $sa = $o['shippingAddress'] ?? [];
    $items = $o['items'] ?? [];
    $pb = is_array($o['priceBreakdown'] ?? null) ? $o['priceBreakdown'] : [];
    $itemsTotal = 0;
    foreach ($items as $it) $itemsTotal += floatval($it['lineTotal'] ?? (floatval($it['price'] ?? 0) * intval($it['qty'] ?? 1)));
    $orderDiscount = round(floatval($pb['comboDiscount'] ?? 0) + floatval($pb['cartDiscount'] ?? 0), 2);
    $addrParts = array_filter([
        trim(($sa['house'] ?? '') . ', ' . ($sa['street'] ?? ''), ', '),
        $sa['postOffice'] ?? '',
        $sa['district'] ?? '',
        trim(($sa['city'] ?? '') . (!empty($sa['pincode']) ? ' - ' . $sa['pincode'] : '')),
        $sa['state'] ?? '',
    ]);
    $phone = preg_replace('/\D+/', '', (string)($c['mobile'] ?? ''));
    $wa = buildOrderWhatsAppInfo($o);
    $timeline = $trackingAll[$oid] ?? [];
    $selCourierId = $o['actualCourierId'] ?? ($o['selectedCourierId'] ?? ($o['selectedCourier']['id'] ?? ''));
    $search = strtolower($oid . ' ' . ($c['name'] ?? '') . ' ' . $phone . ' ' . ($sa['city'] ?? '') . ' ' . ($sa['pincode'] ?? '') . ' ' . implode(' ', array_column($items, 'name')));
?>
  <article class="ca-order <?php echo $stage === 'new' ? 'is-new' : ''; ?>" id="order-<?php echo e($oid); ?>" data-search="<?php echo e($search); ?>">
    <div class="ca-order__head">
      <div>
        <div class="ca-order__id"><?php echo e($oid); ?></div>
        <div class="ca-order__date">Paid <?php echo e($when($o['paidAt'] ?? ($o['createdAt'] ?? ''))); ?></div>
      </div>
      <div class="ca-order__amount">
        <b><?php echo e($money($o['finalAmount'] ?? 0)); ?></b>
        <span class="ca-paid">✓ Payment received</span>
        <?php if (!empty($o['courierHidden'])): ?><span class="ax-chip ax-chip--hidden">Hidden</span><?php endif; ?>
      </div>
    </div>

    <div class="ca-progress <?php echo $stage === 'cancelled' ? 'is-cancelled' : ''; ?>" aria-label="Progress">
      <?php foreach ($stageLabels as $i => $lbl): ?>
        <span class="<?php echo $si >= 0 && $i < $si ? 'is-done' : ($si === $i ? ($stage === 'done' ? 'is-done' : 'is-current') : ''); ?>"><?php echo $stage === 'cancelled' && $i === 0 ? 'Cancelled' : e($lbl); ?></span>
      <?php endforeach; ?>
    </div>

    <div class="ca-order__body">
      <div class="ca-box">
        <h4>Deliver to</h4>
        <p><strong><?php echo e($c['name'] ?? 'Customer'); ?></strong></p>
        <?php foreach ($addrParts as $ap): ?><p><?php echo e($ap); ?></p><?php endforeach; ?>
        <p>📞 <a href="tel:<?php echo e($phone); ?>"><?php echo e($c['mobile'] ?? ''); ?></a></p>
        <?php if (!empty($c['email'])): ?><p style="font-size:0.8rem;color:var(--adm-ink-muted);"><?php echo e($c['email']); ?></p><?php endif; ?>
      </div>
      <div class="ca-box">
        <h4>Items to pack (<?php echo array_sum(array_map(fn($i) => intval($i['qty'] ?? 1), $items)); ?>)</h4>
        <div class="ca-items">
          <?php foreach ($items as $it): ?>
            <div class="ca-item">
              <?php if (!empty($it['image'])): ?><img src="../<?php echo e($it['image']); ?>" alt="" loading="lazy" /><?php endif; ?>
              <span class="ca-item__name"><?php echo e($it['name'] ?? 'Product'); ?><?php if (!empty($it['offerName'])): ?><br /><small style="color:#047857;"><?php echo e($it['offerName']); ?></small><?php endif; ?></span>
              <span class="ca-item__qty">× <?php echo intval($it['qty'] ?? 1); ?></span>
            </div>
          <?php endforeach; ?>
        </div>
        <p style="margin-top:0.5rem;font-size:0.8rem;color:var(--adm-ink-muted);">Parcel weight: <?php echo e(rtrim(rtrim(number_format(floatval($o['totalWeightGrams'] ?? 0) / 1000, 3, '.', ''), '0'), '.') . ' kg'); ?> (<?php echo e(rtrim(rtrim(number_format(floatval($o['totalWeightGrams'] ?? 0), 2, '.', ''), '0'), '.')); ?> g)</p>
      </div>
      <div class="ca-box">
        <h4>Payment</h4>
        <div class="ca-money"><span>Products</span><span><?php echo e($money($itemsTotal)); ?></span></div>
        <?php if ($orderDiscount > 0): ?><div class="ca-money ca-money--save"><span>Offer / coupon<?php echo !empty($o['couponCode']) ? ' (' . e($o['couponCode']) . ')' : ''; ?></span><span>−<?php echo e($money($orderDiscount)); ?></span></div><?php endif; ?>
        <div class="ca-money"><span>Courier charge</span><span><?php echo e($money($o['courierCharge'] ?? 0)); ?></span></div>
        <div class="ca-money ca-money--total"><span>Total paid</span><span><?php echo e($money($o['finalAmount'] ?? 0)); ?></span></div>
        <p style="font-size:0.78rem;color:var(--adm-ink-muted);margin-top:0.4rem;">Customer chose: <strong><?php echo e($o['selectedCourierName'] ?? ($o['selectedCourier']['name'] ?? '—')); ?></strong></p>
      </div>
    </div>

    <?php /* ---------------- STEP ACTION ---------------- */ ?>
    <?php if ($stage === 'new'): ?>
      <div class="ca-action">
        <div class="ca-action__title">Step 1 — Check the order and accept it<small>Accepting tells the customer the order is confirmed and sends the order details to the owner.</small></div>
        <div class="ca-action__row">
          <button type="button" class="adm-btn adm-btn--green ca-big" data-act="accept" data-id="<?php echo e($oid); ?>">✓ Accept order</button>
          <button type="button" class="adm-btn adm-btn--ghost" data-act="reject" data-id="<?php echo e($oid); ?>">Cannot deliver — reject</button>
        </div>
      </div>
    <?php elseif ($stage === 'packing'): ?>
      <div class="ca-action">
        <div class="ca-action__title">Step 2 — Pack the parcel<small>Pack the items listed above. Adding a photo of the packed parcel is optional but recommended.</small></div>
        <div class="ca-action__row">
          <label class="adm-btn adm-btn--ghost" style="cursor:pointer;">📷 Add parcel photo<input type="file" accept="image/jpeg,image/png,image/webp" hidden data-upload="package_image" data-id="<?php echo e($oid); ?>" /></label>
          <button type="button" class="adm-btn adm-btn--primary ca-big" data-act="packed" data-id="<?php echo e($oid); ?>">📦 Mark as packed</button>
        </div>
      </div>
    <?php elseif ($stage === 'ship'): ?>
      <div class="ca-action">
        <div class="ca-action__title">Step 3 — Hand over to the courier<small>Enter the courier company and the tracking number from the courier receipt. The customer receives the tracking link.</small></div>
        <div class="ca-action__row" data-ship-form="<?php echo e($oid); ?>">
          <div class="ax-field"><label>Courier company</label>
            <select class="adm-input" name="courier">
              <?php foreach ($couriers as $cr): ?><option value="<?php echo e($cr['id']); ?>" <?php echo $cr['id'] === $selCourierId ? 'selected' : ''; ?>><?php echo e($cr['name']); ?></option><?php endforeach; ?>
            </select>
          </div>
          <div class="ax-field"><label>Tracking number *</label><input class="adm-input" name="tracking" type="text" maxlength="40" value="<?php echo e($o['trackingId'] ?? ''); ?>" placeholder="From the courier receipt" /></div>
          <div class="ax-field"><label>Expected delivery</label><input class="adm-input" name="eta" type="date" value="<?php echo e($o['expectedDeliveryDate'] ?? date('Y-m-d', strtotime('+3 days'))); ?>" /></div>
        </div>
        <div class="ca-action__row">
          <label class="adm-btn adm-btn--ghost" style="cursor:pointer;">🧾 Add courier receipt photo<input type="file" accept="image/jpeg,image/png,image/webp" hidden data-upload="courier_proof" data-id="<?php echo e($oid); ?>" /></label>
          <button type="button" class="adm-btn adm-btn--primary ca-big" data-act="ship" data-id="<?php echo e($oid); ?>">🚚 Mark as shipped</button>
        </div>
      </div>
    <?php elseif ($stage === 'transit'): ?>
      <div class="ca-action">
        <div class="ca-action__title">Step 4 — Update the delivery<small>Now: <strong><?php echo e($o['orderStatus'] ?? 'Shipped'); ?></strong><?php echo !empty($o['trackingId']) ? ' • Tracking ' . e($o['trackingId']) . ' (' . e($o['actualCourierName'] ?? '') . ')' : ''; ?>. Press “Delivered” once the customer has the parcel.</small></div>
        <div class="ca-action__row">
          <div class="ax-field" style="max-width:300px;"><label>Current location (optional)</label><input class="adm-input" type="text" maxlength="80" data-location="<?php echo e($oid); ?>" placeholder="e.g. Chennai hub" /></div>
          <button type="button" class="adm-btn adm-btn--ghost" data-act="status" data-status="In Transit" data-id="<?php echo e($oid); ?>">In transit</button>
          <button type="button" class="adm-btn adm-btn--ghost" data-act="status" data-status="Out for Delivery" data-id="<?php echo e($oid); ?>">Out for delivery</button>
          <button type="button" class="adm-btn adm-btn--green ca-big" data-act="status" data-status="Delivered" data-id="<?php echo e($oid); ?>">✓ Delivered</button>
        </div>
        <?php if (empty($o['trackingId'])): ?><div class="ax-warn">No tracking number yet. Add it under “Full order details → Change courier / tracking”.</div><?php endif; ?>
      </div>
    <?php elseif ($stage === 'done'): ?>
      <div class="ca-action ca-action--done">
        <div class="ca-action__title">✓ Delivered <?php echo e($when($o['deliveredAt'] ?? ($o['updatedAt'] ?? ''))); ?><small>This order is finished. You can delete it from your list — the Main Admin keeps the record.</small></div>
      </div>
    <?php else: ?>
      <div class="ca-action ca-action--cancel">
        <div class="ca-action__title">Cancelled<small><?php echo e($o['rejectionReason'] ?? 'Order cancelled.'); ?></small></div>
      </div>
    <?php endif; ?>

    <details class="ca-details">
      <summary>Full order details, payment receipt &amp; history</summary>
      <div class="ca-details__grid">
        <div>
          <h4 class="ax-label">Payment receipt</h4>
          <dl class="ca-kv">
            <dt>Status</dt><dd><strong style="color:#047857;">Paid</strong> — <?php echo e($money($o['finalAmount'] ?? 0)); ?></dd>
            <dt>Paid at</dt><dd><?php echo e($when($o['paidAt'] ?? '')); ?></dd>
            <dt>Payment ID</dt><dd><?php echo e($o['razorpayPaymentId'] ?? '—'); ?></dd>
            <dt>Razorpay order</dt><dd><?php echo e($o['razorpayOrderId'] ?? '—'); ?></dd>
            <dt>Order placed</dt><dd><?php echo e($when($o['createdAt'] ?? '')); ?></dd>
            <?php if (!empty($o['couponCode'])): ?><dt>Coupon used</dt><dd><?php echo e($o['couponCode']); ?></dd><?php endif; ?>
            <?php if (!empty($o['appliedOffers'])): ?><dt>Offers</dt><dd><?php echo e(implode(', ', array_map(fn($a) => ($a['name'] ?? '') . ' (−' . $money($a['amount'] ?? 0) . ')', $o['appliedOffers']))); ?></dd><?php endif; ?>
          </dl>
          <h4 class="ax-label" style="margin-top:1rem;">Delivery</h4>
          <dl class="ca-kv">
            <dt>Customer chose</dt><dd><?php echo e($o['selectedCourierName'] ?? '—'); ?></dd>
            <dt>Shipped with</dt><dd><?php echo e($o['actualCourierName'] ?? '—'); ?></dd>
            <dt>Tracking number</dt><dd><?php echo e($o['trackingId'] ?? '—'); ?><?php if (!empty($o['actualTrackingUrl'])): ?> — <a href="<?php echo e($o['actualTrackingUrl']); ?>" target="_blank" rel="noopener">track ↗</a><?php endif; ?></dd>
            <dt>Shipped on</dt><dd><?php echo e($o['shippingDate'] ?? '—'); ?></dd>
            <dt>Expected</dt><dd><?php echo e($o['expectedDeliveryDate'] ?? '—'); ?></dd>
            <dt>Accepted by</dt><dd><?php echo e(($o['acceptedBy'] ?? '—') . (!empty($o['acceptedAt']) ? ' • ' . $when($o['acceptedAt']) : '')); ?></dd>
            <?php if (!empty($o['orderNotes']) || !empty($o['deliveryNotes'])): ?><dt>Notes</dt><dd><?php echo e(trim(($o['orderNotes'] ?? '') . ' ' . ($o['deliveryNotes'] ?? ''))); ?></dd><?php endif; ?>
          </dl>
          <?php if (in_array($stage, ['transit', 'done'], true)): ?>
            <details class="ax-more" style="margin-top:0.8rem;">
              <summary>Change courier / tracking</summary>
              <div class="ca-action__row" data-ship-form="<?php echo e($oid); ?>" style="margin-top:0.6rem;">
                <div class="ax-field"><label>Courier company</label>
                  <select class="adm-input" name="courier"><?php foreach ($couriers as $cr): ?><option value="<?php echo e($cr['id']); ?>" <?php echo $cr['id'] === $selCourierId ? 'selected' : ''; ?>><?php echo e($cr['name']); ?></option><?php endforeach; ?></select>
                </div>
                <div class="ax-field"><label>Tracking number *</label><input class="adm-input" name="tracking" type="text" maxlength="40" value="<?php echo e($o['trackingId'] ?? ''); ?>" /></div>
                <div class="ax-field"><label>Expected delivery</label><input class="adm-input" name="eta" type="date" value="<?php echo e($o['expectedDeliveryDate'] ?? ''); ?>" /></div>
                <button type="button" class="adm-btn adm-btn--ghost" data-act="retrack" data-id="<?php echo e($oid); ?>">Save</button>
              </div>
            </details>
          <?php endif; ?>
          <h4 class="ax-label" style="margin-top:1rem;">Message for the manufacturer</h4>
          <div class="ca-msg" id="mfr-<?php echo e($oid); ?>"><?php echo e($wa['manufacturerMessage'] ?? ''); ?></div>
          <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-copy-from="mfr-<?php echo e($oid); ?>">Copy message</button>
        </div>
        <div>
          <h4 class="ax-label">History (first → latest)</h4>
          <?php if ($timeline): ?>
            <ul class="ca-timeline">
              <li><b>Order paid</b><small><?php echo e($when($o['paidAt'] ?? ($o['createdAt'] ?? ''))); ?> • <?php echo e($money($o['finalAmount'] ?? 0)); ?></small></li>
              <?php foreach ($timeline as $step): ?>
                <li><b><?php echo e($step['status'] ?? ''); ?></b><?php echo e($step['description'] ?? ''); ?><br /><small><?php echo e(trim(($step['date'] ?? '') . ' ' . ($step['time'] ?? ''))); ?><?php echo !empty($step['location']) ? ' • ' . e($step['location']) : ''; ?><?php echo !empty($step['updatedBy']) ? ' • by ' . e($step['updatedBy']) : ''; ?></small>
                  <?php if (!empty($step['proofImage'])): ?><br /><a href="../<?php echo e($step['proofImage']); ?>" target="_blank" rel="noopener">View photo ↗</a><?php endif; ?></li>
              <?php endforeach; ?>
            </ul>
          <?php else: ?>
            <ul class="ca-timeline"><li><b>Order paid</b><small><?php echo e($when($o['paidAt'] ?? ($o['createdAt'] ?? ''))); ?></small></li></ul>
          <?php endif; ?>
          <?php if (!empty($o['packageImage']) || !empty($o['courierProofImage'])): ?>
            <h4 class="ax-label" style="margin-top:0.8rem;">Photos</h4>
            <div class="ca-proofs">
              <?php if (!empty($o['packageImage'])): ?><a href="../<?php echo e($o['packageImage']); ?>" target="_blank" rel="noopener" title="Packed parcel"><img src="../<?php echo e($o['packageImage']); ?>" alt="Packed parcel" /></a><?php endif; ?>
              <?php if (!empty($o['courierProofImage'])): ?><a href="../<?php echo e($o['courierProofImage']); ?>" target="_blank" rel="noopener" title="Courier receipt"><img src="../<?php echo e($o['courierProofImage']); ?>" alt="Courier receipt" /></a><?php endif; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </details>

    <div class="ca-order__foot">
      <div class="ca-tools">
        <?php if (!empty($wa['customerWaUrl'])): ?><a class="adm-btn adm-btn--sm ca-wa" href="<?php echo e($wa['customerWaUrl']); ?>" target="_blank" rel="noopener">WhatsApp customer</a><?php endif; ?>
        <?php if (!empty($wa['manufacturerWaUrl'])): ?><a class="adm-btn adm-btn--sm adm-btn--ghost" href="<?php echo e($wa['manufacturerWaUrl']); ?>" target="_blank" rel="noopener">Send details to owner</a><?php endif; ?>
        <a class="adm-btn adm-btn--sm adm-btn--ghost" href="tel:<?php echo e($phone); ?>">Call customer</a>
      </div>
      <div class="ca-tools">
        <?php if (!empty($o['courierHidden'])): ?>
          <button type="button" class="adm-btn adm-btn--sm adm-btn--ghost" data-act="unhide" data-id="<?php echo e($oid); ?>">Show again</button>
        <?php else: ?>
          <button type="button" class="adm-btn adm-btn--sm adm-btn--ghost" data-act="hide" data-id="<?php echo e($oid); ?>" title="Move to the Hidden list">Hide</button>
        <?php endif; ?>
        <?php if (in_array($stage, ['done', 'cancelled'], true)): ?>
          <button type="button" class="adm-btn adm-btn--sm adm-btn--danger" data-act="delete" data-id="<?php echo e($oid); ?>">Delete</button>
        <?php endif; ?>
      </div>
    </div>
  </article>
<?php endforeach; ?>
</div>

<script>
(function () {
  var csrf = document.getElementById('admCsrfToken').value;
  var fb = document.getElementById('caFeedback');
  function say(msg, ok) {
    fb.innerHTML = '<div class="adm-alert ' + (ok ? 'adm-alert--ok' : 'adm-alert--err') + '" role="status"></div>';
    fb.firstChild.textContent = msg;
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }
  function post(url, body) {
    body.csrf_token = csrf;
    return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) })
      .then(function (r) { return r.json().catch(function () { return { error: 'Server error (' + r.status + ')' }; }); });
  }
  function done(res, okMsg) {
    if (res && res.success) { sessionStorage.setItem('caFlash', okMsg); location.reload(); }
    else say((res && res.error) || 'Something went wrong. Please try again.', false);
  }
  var flash = sessionStorage.getItem('caFlash');
  if (flash) { sessionStorage.removeItem('caFlash'); say(flash, true); }

  function shipFields(id, scope) {
    var box = (scope || document).querySelector('[data-ship-form="' + id + '"]');
    return { courier: box.querySelector('[name=courier]').value, tracking: box.querySelector('[name=tracking]').value.trim(), eta: box.querySelector('[name=eta]').value };
  }

  document.getElementById('caOrders').addEventListener('click', function (e) {
    var b = e.target.closest('[data-act]');
    if (!b) return;
    var id = b.getAttribute('data-id'), act = b.getAttribute('data-act');
    var card = document.getElementById('order-' + id);
    if (act === 'accept') {
      b.disabled = true;
      post('../api/accept-order.php', { orderId: id }).then(function (r) { done(r, 'Order ' + id + ' accepted. Customer and owner have been notified. Next: pack it (Step 2).'); });
    } else if (act === 'reject') {
      var reason = prompt('Why can this order not be delivered? (the customer will see this reason)');
      if (!reason) return;
      post('../api/reject-order.php', { orderId: id, reason: reason }).then(function (r) { done(r, 'Order ' + id + ' cancelled.'); });
    } else if (act === 'packed') {
      b.disabled = true;
      post('../api/update-tracking.php', { orderId: id, status: 'Packed', location: 'Shine & Happy packing desk', description: 'Order packed and ready to hand over to the courier.' })
        .then(function (r) { done(r, 'Order ' + id + ' packed. Next: hand it to the courier (Step 3).'); });
    } else if (act === 'ship' || act === 'retrack') {
      var f = shipFields(id, act === 'retrack' ? b.parentNode.parentNode : card);
      if (!f.tracking) { say('Please enter the tracking number from the courier receipt.', false); return; }
      b.disabled = true;
      var body = { orderId: id, actualCourierId: f.courier, trackingId: f.tracking, expectedDeliveryDate: f.eta };
      if (act === 'ship') { body.orderStatus = 'Shipped'; body.shippingDate = new Date().toISOString().slice(0, 10); body.currentLocation = 'Handed to courier'; }
      post('../api/assign-courier.php', body).then(function (r) { done(r, act === 'ship' ? 'Order ' + id + ' shipped. The customer received the tracking number.' : 'Courier details updated for ' + id + '.'); });
    } else if (act === 'status') {
      var st = b.getAttribute('data-status');
      if (st === 'Delivered' && !confirm('Confirm: the customer has received order ' + id + '?')) return;
      var locEl = card.querySelector('[data-location="' + id + '"]');
      b.disabled = true;
      post('../api/update-tracking.php', { orderId: id, status: st, location: locEl ? locEl.value.trim() : '', description: st === 'Delivered' ? 'Parcel delivered to the customer.' : 'Shipment status: ' + st + '.' })
        .then(function (r) { done(r, 'Order ' + id + ' updated to “' + st + '”.'); });
    } else if (act === 'hide' || act === 'unhide') {
      post('orders.php', { action: act, orderId: id }).then(function (r) { done(r, act === 'hide' ? 'Order ' + id + ' hidden. Find it under “Hidden”.' : 'Order ' + id + ' is visible again.'); });
    } else if (act === 'delete') {
      if (!confirm('Delete order ' + id + ' from your list? The Main Admin still keeps the record.')) return;
      post('orders.php', { action: 'delete', orderId: id }).then(function (r) { done(r, 'Order ' + id + ' deleted from your list.'); });
    }
  });

  // Photo uploads (parcel photo / courier receipt)
  document.querySelectorAll('[data-upload]').forEach(function (input) {
    input.addEventListener('change', function () {
      if (!input.files[0]) return;
      var fd = new FormData();
      fd.append('csrf_token', csrf); fd.append('orderId', input.getAttribute('data-id'));
      fd.append('proofType', input.getAttribute('data-upload')); fd.append('image', input.files[0]);
      fetch('../api/upload-proof.php', { method: 'POST', credentials: 'same-origin', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (r) { done(r, 'Photo saved for order ' + input.getAttribute('data-id') + '.'); })
        .catch(function () { say('Photo upload failed. Please try a smaller JPG/PNG.', false); });
    });
  });

  // Copy manufacturer message
  document.querySelectorAll('[data-copy-from]').forEach(function (b) {
    b.addEventListener('click', function () {
      var t = document.getElementById(b.getAttribute('data-copy-from')).textContent;
      var ok = function () { b.textContent = 'Copied ✓'; setTimeout(function () { b.textContent = 'Copy message'; }, 1500); };
      if (navigator.clipboard) navigator.clipboard.writeText(t).then(ok, ok); else ok();
    });
  });

  // Search
  var s = document.getElementById('caSearch');
  s.addEventListener('input', function () {
    var q = s.value.trim().toLowerCase();
    document.querySelectorAll('#caOrders .ca-order').forEach(function (c) { c.style.display = !q || c.getAttribute('data-search').indexOf(q) >= 0 ? '' : 'none'; });
  });
})();
</script>
<?php renderCourierFooter($counts['new']); ?>
