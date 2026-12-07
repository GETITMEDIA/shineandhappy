<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/../backend/lib/courier_api.php';
require_once __DIR__ . '/../backend/lib/whatsapp.php';
$admin = requireMainAdminPage();
// Shine Rewards: after any order change on this page, settle points (delivery → credit, cancel → reverse/restore)
require_once __DIR__ . '/../backend/lib/rewards.php';
register_shutdown_function(function () { try { rewardsSync(); } catch (\Throwable $e) {} });

$orders = getStorage('orders', []);
$couriers = getStorage('couriers', []);
$payments = getStorage('payments', []);
$payMap = [];
foreach ($payments as $pay) {
    $payMap[$pay['orderId'] ?? ''] = $pay;
}

$msg = '';
$err = '';

// Handle AJAX actions for saving & sending independent WhatsApp options
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        jsonResponse(['success' => false, 'error' => 'Invalid CSRF token.'], 403);
    }
    $action = trim($_POST['action'] ?? '');
    $orderId = trim($_POST['order_id'] ?? '');
    $optionKey = trim($_POST['option_key'] ?? '');

    if ($action === 'save_wa_option') {
        $recipient = trim($_POST['recipient'] ?? '');
        $message = trim($_POST['message'] ?? '');
        $res = saveOrderWhatsAppOption($orderId, $optionKey, $recipient, $message);
        jsonResponse($res);
    } elseif ($action === 'send_wa_option') {
        $recipient = trim($_POST['recipient'] ?? '');
        $message = trim($_POST['message'] ?? '');
        $res = sendSingleWhatsAppOption($orderId, $optionKey, $recipient, $message);
        jsonResponse($res);
    }
    jsonResponse(['success' => false, 'error' => 'Unknown action.'], 400);
}

// Standard POST actions (Save Tracking, Accept Order, or Form Fallback for WhatsApp)
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $err = 'Invalid CSRF token.';
    } else {
        $action = trim($_POST['action'] ?? '');
        $orderId = trim($_POST['order_id'] ?? '');

        if ($action === 'save_tracking') {
            $courierId = trim($_POST['actual_courier_id'] ?? '');
            $trackingId = trim($_POST['tracking_id'] ?? '');
            $orderStatus = trim($_POST['order_status'] ?? '');
            $expectedDate = trim($_POST['expected_delivery_date'] ?? '');

            if ($orderId === '' || $courierId === '') {
                $err = 'Order ID and Courier Service are required.';
            } elseif ($trackingId !== '' && !validateTrackingId($trackingId)) {
                $err = 'Invalid Tracking ID format. Use 5–35 alphanumeric characters (hyphens/underscores allowed).';
            } else {
                $courierObj = getCourierById($courierId);
                $updated = false;
                foreach ($orders as &$ord) {
                    if (($ord['orderId'] ?? '') === $orderId) {
                        $ord['actualCourierId'] = $courierId;
                        $ord['actualCourierName'] = $courierObj['name'] ?? $courierId;
                        $ord['trackingId'] = $trackingId;
                        $ord['actualTrackingUrl'] = $trackingId !== '' ? buildCourierTrackingUrl($courierId, $trackingId) : '';
                        if ($orderStatus !== '') $ord['orderStatus'] = $orderStatus;
                        if ($orderStatus === 'Delivered' && empty($ord['deliveredAt'])) $ord['deliveredAt'] = date('c');
                        if ($expectedDate !== '') $ord['expectedDeliveryDate'] = $expectedDate;
                        $ord['updatedAt'] = date('c');
                        $updated = true;
                        break;
                    }
                }
                unset($ord);

                if ($updated) {
                    saveStorage('orders', $orders);
                    appendOrderTrackingStep(
                        $orderId,
                        $orderStatus ?: 'Shipment Booked',
                        'Admin Dispatch',
                        'Courier: ' . ($courierObj['name'] ?? $courierId) . ($trackingId ? " | Tracking ID: {$trackingId}" : ''),
                        '',
                        $admin['name'] ?? 'Main Admin'
                    );

                    $matchedOrd = null;
                    foreach ($orders as $xo) {
                        if (($xo['orderId'] ?? '') === $orderId) { $matchedOrd = $xo; break; }
                    }
                    if ($matchedOrd) {
                        try {
                            if ($orderStatus === 'Order Confirmed') {
                                dispatchWhatsAppOrderAccepted($matchedOrd, $admin['name'] ?? 'Main Admin');
                            } elseif (in_array($orderStatus, ['Shipped', 'Picked Up'], true)) {
                                dispatchWhatsAppOrderShipped($matchedOrd);
                            } elseif ($orderStatus !== '') {
                                dispatchWhatsAppTrackingUpdated(
                                    $matchedOrd,
                                    $orderStatus,
                                    'Admin Dispatch',
                                    'Courier: ' . ($courierObj['name'] ?? $courierId) . ($trackingId ? " | AWB: {$trackingId}" : '')
                                );
                            }
                        } catch (\Throwable $waEx) {}
                    }
                    $msg = "Saved courier tracking details for Order {$orderId}.";
                } else {
                    $err = 'Order not found.';
                }
            }
        } elseif ($action === 'recall_from_courier') {
            $done = [];
            foreach ($orders as &$ord) {
                if (($ord['orderId'] ?? '') !== $orderId) continue;
                unset($ord['sentToCourierAt'], $ord['sentToCourierBy']);
                $ord['updatedAt'] = date('c');
                $done[] = $ord['orderId'];
            }
            unset($ord);
            if ($done) {
                saveStorage('orders', $orders);
                $msg = 'Order ' . $done[0] . ' taken back — the courier agent no longer sees it (it is back in Courier Sending Pending).';
            } else {
                $err = 'No matching orders were changed.';
            }
        } elseif ($action === 'send_selected_to_courier' || $action === 'send_to_courier') {
            // Owner flow: only orders the owner has ACCEPTED can be sent to the courier agent
            $ids = $action === 'send_to_courier' ? [$orderId] : (array)($_POST['order_ids'] ?? []);
            $r = ownerSendToCourier($ids, $admin['name'] ?? 'Main Admin');
            if ($r['ok']) {
                $msg = count($r['sent']) . ' order(s) sent to the Courier Agent: ' . implode(', ', $r['sent']) . '.'
                    . ($r['skipped'] ? ' Not sent (accept them first, or already sent): ' . implode(', ', $r['skipped']) . '.' : '');
            } else {
                $err = $r['error'];
            }
        } elseif ($action === 'accept_order') {
            $r = ownerAcceptOrder($orderId, $admin['name'] ?? 'Main Admin');
            if ($r['ok']) {
                $ws = $r['whatsapp']['status'] ?? '';
                $msg = "Order {$orderId} accepted. " . ($ws === 'sent'
                    ? 'The customer got the “order accepted” WhatsApp message.'
                    : 'WhatsApp could not be sent automatically (' . ($r['whatsapp']['error'] ?: $ws) . ') — open it in Product Order List to send it yourself.')
                    . ' Next: send it to the courier from Courier Sending Pending.';
            } else {
                $err = $r['error'];
            }
        } elseif (in_array($action, ['save_wa_customer', 'save_wa_owner', 'save_wa_shipping'], true)) {
            $optKey = str_replace('save_wa_', '', $action);
            $rec = trim($_POST[$optKey . '_recipient'] ?? '');
            $tx = trim($_POST[$optKey . '_message'] ?? '');
            $r = saveOrderWhatsAppOption($orderId, $optKey, $rec, $tx);
            if (!empty($r['success'])) $msg = $r['message']; else $err = $r['error'] ?? 'Save failed.';
        } elseif (in_array($action, ['send_wa_customer', 'send_wa_owner', 'send_wa_shipping'], true)) {
            $optKey = str_replace('send_wa_', '', $action);
            $rec = trim($_POST[$optKey . '_recipient'] ?? '');
            $tx = trim($_POST[$optKey . '_message'] ?? '');
            $r = sendSingleWhatsAppOption($orderId, $optKey, $rec, $tx);
            if (!empty($r['success'])) $msg = $r['message']; else $err = $r['error'] ?? 'Send failed.';
        }
    }
}

// Reload orders from storage
$orders = getStorage('orders', []);
$editOrder = null;
$selectedOrderId = trim($_GET['track'] ?? ($_GET['manage_wa'] ?? ''));

if ($selectedOrderId !== '') {
    foreach ($orders as &$o) {
        if (($o['orderId'] ?? '') === $selectedOrderId) {
            ensureOrderWhatsAppOptions($o);
            $editOrder = $o;
            break;
        }
    }
    unset($o);
}

$ordersDesc = array_reverse($orders);
$csrf = getCsrfToken();
renderMainAdminHeader('Orders, 3-Channel WhatsApp & Courier Tracking', 'orders', $admin);
?>
<?php if (!$editOrder) include __DIR__ . '/includes/send-to-courier-panel.php'; ?>
<div id="waGlobalAlert" class="adm-alert" style="display:none;"></div>
<?php if ($msg): ?><div class="adm-alert adm-alert--ok"><?php echo e($msg); ?></div><?php endif; ?>
<?php if ($err): ?><div class="adm-alert adm-alert--err"><?php echo e($err); ?></div><?php endif; ?>

<?php if ($editOrder): ?>
  <?php
    $oid = $editOrder['orderId'];
    $waOpts = ensureOrderWhatsAppOptions($editOrder);
    $cOpt = $waOpts['customer'];
    $oOpt = $waOpts['owner'];
    $sOpt = $waOpts['shipping'];
    $cUrl = buildWhatsAppDirectUrl($cOpt['recipient'], $cOpt['message']);
    $oUrl = buildWhatsAppDirectUrl($oOpt['recipient'], $oOpt['message']);
    $sUrl = buildWhatsAppDirectUrl($sOpt['recipient'], $sOpt['message']);
  ?>
  <!-- ORDER SUMMARY HEADER -->
  <div class="adm-order-summary-card">
    <div class="adm-order-summary-top">
      <div>
        <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;margin-bottom:6px;">
          <span class="adm-oid-badge" style="font-size:0.92rem;padding:0.25rem 0.65rem;">Order #<?php echo e($oid); ?></span>
          <span class="adm-pill <?php echo ($editOrder['paymentStatus'] ?? '') === 'Paid' ? 'adm-pill--paid' : 'adm-pill--new'; ?>">
            <span class="adm-status-dot" style="background:<?php echo ($editOrder['paymentStatus'] ?? '') === 'Paid' ? '#10b981' : '#f59e0b'; ?>;"></span>
            <?php echo e($editOrder['paymentStatus'] ?? 'Pending'); ?>
          </span>
          <span class="adm-pill adm-pill--transit"><?php echo e($editOrder['orderStatus'] ?? 'New'); ?></span>
        </div>
        <h2 style="margin:0;font-size:1.45rem;font-weight:800;color:var(--adm-ink-primary);">
          Customer: <?php echo e($editOrder['customer']['name'] ?? 'Customer'); ?>
        </h2>
      </div>
      <div style="display:flex;gap:8px;flex-wrap:wrap;">
        <a href="#waSections" class="adm-btn adm-btn--primary">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2z"></path></svg>
          WhatsApp messages &darr;
        </a>
        <a href="orders.php" class="adm-btn adm-btn--ghost">&larr; Back to All Orders</a>
      </div>
    </div>

    <?php
      $sa = $editOrder['shippingAddress'] ?? [];
      $ordPin = $sa['pincode'] ?? ($editOrder['deliveryInfo']['pincode'] ?? '');
      $ordState = $sa['state'] ?? ($editOrder['deliveryInfo']['state'] ?? '');
      $ordDistrict = $sa['district'] ?? ($sa['city'] ?? '');
      $ordCity = $sa['city'] ?? '';
      $ordPo = $sa['postOffice'] ?? '';
      $ordWeight = floatval($editOrder['totalWeightGrams'] ?? 0);
      $ordCourier = $editOrder['selectedCourierName'] ?? ($editOrder['selectedCourier']['name'] ?? '—');
      $ordBaseCourier = floatval($editOrder['baseCourierCharge'] ?? ($editOrder['selectedCourier']['baseCharge'] ?? ($editOrder['courierCharge'] ?? 0)));
      $ordAddSlabs = intval($editOrder['additionalWeightSlabs'] ?? ($editOrder['selectedCourier']['additionalWeightSlabs'] ?? 0));
      $ordAddCharge = floatval($editOrder['additionalWeightCharge'] ?? ($editOrder['selectedCourier']['additionalWeightCharge'] ?? 0));
      $ordTotalCourier = floatval($editOrder['courierCharge'] ?? ($editOrder['totalCourierCharge'] ?? 0));
      $ordSubtotal = floatval($editOrder['productSubtotal'] ?? 0);
      $ordFinal = floatval($editOrder['finalAmount'] ?? 0);
    ?>
    <div class="adm-order-summary-grid">
      <div class="adm-summary-col">
        <span class="adm-summary-col-title">Customer &amp; Location</span>
        <div><strong>Name:</strong> <?php echo e($editOrder['customer']['name'] ?? 'Customer'); ?></div>
        <div><strong>Phone:</strong> <a href="tel:<?php echo e($editOrder['customer']['mobile'] ?? ''); ?>" style="color:var(--adm-brand);text-decoration:none;font-weight:600;"><?php echo e($editOrder['customer']['mobile'] ?? ''); ?></a></div>
        <div><strong>Email:</strong> <span style="color:var(--adm-ink-secondary);"><?php echo e($editOrder['customer']['email'] ?? ''); ?></span></div>
        <div style="margin-top:4px;font-size:0.8rem;color:var(--adm-ink-secondary);">
          <strong>PIN Code:</strong> <?php echo e($ordPin); ?> &bull; <strong>State:</strong> <?php echo e($ordState); ?><br>
          <strong>District:</strong> <?php echo e($ordDistrict); ?> &bull; <strong>City:</strong> <?php echo e($ordCity); ?>
          <?php if ($ordPo !== ''): ?><br><strong>Post Office:</strong> <?php echo e($ordPo); ?><?php endif; ?>
        </div>
      </div>
      <div class="adm-summary-col">
        <span class="adm-summary-col-title">Complete Delivery Address</span>
        <div style="color:var(--adm-ink-secondary);line-height:1.45;"><?php echo e($editOrder['deliveryInfo']['deliveryAddress'] ?? 'Address on file'); ?></div>
        <div style="margin-top:6px;font-size:0.8rem;color:var(--adm-ink-secondary);">
          <strong>Selected Courier:</strong> <?php echo e($ordCourier); ?><br>
          <strong>Total Parcel Weight:</strong> <?php echo e(rtrim(rtrim(number_format($ordWeight / 1000, 3, '.', ''), '0'), '.') . ' kg'); ?> <small style="color:#6b7280">(<?php echo e(rtrim(rtrim(number_format($ordWeight, 2, '.', ''), '0'), '.')); ?> g)</small>
        </div>
      </div>
      <div class="adm-summary-col">
        <span class="adm-summary-col-title">Ordered Items (<?php echo count($editOrder['items'] ?? []); ?>)</span>
        <div style="display:flex;flex-direction:column;gap:4px;">
          <?php foreach (($editOrder['items'] ?? []) as $it): ?>
            <span class="adm-item-tag">&bull; <?php echo e($it['name'] ?? ''); ?> &times; <strong><?php echo intval($it['qty'] ?? 1); ?></strong> (&#8377;<?php echo number_format(floatval($it['price'] ?? 0), 2); ?> &bull; <?php echo e(rtrim(rtrim(number_format(floatval($it['weightGrams'] ?? 100), 2, '.', ''), '0'), '.')); ?>g)</span>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="adm-summary-col">
        <span class="adm-summary-col-title">Courier &amp; Payment Breakdown</span>
        <div style="color:var(--adm-ink-secondary);font-size:0.82rem;">Product Subtotal: <strong>&#8377;<?php echo number_format($ordSubtotal, 2); ?></strong></div>
        <?php if (!empty($editOrder['appliedOffers'])): ?>
          <div style="color:#047857;font-size:0.8rem;margin-top:2px;">Offers: <?php echo e(implode(' + ', array_map(fn($ao) => ($ao['name'] ?? '') . ' (-₹' . number_format(floatval($ao['amount'] ?? 0), 2) . ')', $editOrder['appliedOffers']))); ?></div>
        <?php endif; ?>
        <?php if (!empty($editOrder['couponCode'])): ?>
          <div style="font-size:0.8rem;margin-top:2px;">Coupon used: <strong style="font-family:monospace;"><?php echo e($editOrder['couponCode']); ?></strong></div>
        <?php endif; ?>
        <div style="color:var(--adm-ink-secondary);font-size:0.82rem;">Base Courier (up to 700g): <strong>&#8377;<?php echo number_format($ordBaseCourier, 2); ?></strong></div>
        <div style="color:var(--adm-ink-secondary);font-size:0.82rem;">Addl. Slabs (<?php echo $ordAddSlabs; ?> &times; 700g): <strong>&#8377;<?php echo number_format($ordAddCharge, 2); ?></strong></div>
        <div style="color:var(--adm-ink-secondary);font-size:0.82rem;">Total Courier Charge: <strong>&#8377;<?php echo number_format($ordTotalCourier, 2); ?></strong></div>
        <div style="margin-top:4px;">
          <strong style="color:var(--adm-brand);font-size:1.15rem;letter-spacing:-0.02em;">Final Order Amount: &#8377;<?php echo number_format($ordFinal, 2); ?></strong>
        </div>
      </div>
    </div>
  </div>

  <!-- THREE SEPARATE EDITABLE WHATSAPP SECTIONS -->
  <div id="waSections" class="adm-wa-section-wrap">
    <div class="adm-wa-header-banner">
      <div>
        <h2>
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#25D366" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path></svg>
          WhatsApp messages for this order
        </h2>
        <p>
          Pick a tab below. Check the number and the message, then press Send. Customer and Owner messages go automatically; Dispatch is sent only when you press Send.
        </p>
      </div>
      <div>
        <span class="adm-live-badge" style="background:rgba(255,255,255,0.12);color:#ffffff;border-color:rgba(255,255,255,0.2);">
          Order: #<?php echo e($oid); ?>
        </span>
      </div>
    </div>

    <div class="wa-tabs" role="tablist" aria-label="WhatsApp messages">
      <button type="button" class="wa-tab" data-wa-tab="customer" role="tab"><span class="wa-tab__label">1 &middot; Customer</span><span class="wa-tab__st <?php echo $cOpt['status'] === 'sent' ? 'is-sent' : ''; ?>"><?php echo e(ucfirst($cOpt['status'])); ?></span></button>
      <button type="button" class="wa-tab" data-wa-tab="owner" role="tab"><span class="wa-tab__label">2 &middot; Owner</span><span class="wa-tab__st <?php echo $oOpt['status'] === 'sent' ? 'is-sent' : ''; ?>"><?php echo e(ucfirst($oOpt['status'])); ?></span></button>
      <button type="button" class="wa-tab" data-wa-tab="shipping" role="tab"><span class="wa-tab__label">3 &middot; Dispatch</span><span class="wa-tab__st <?php echo $sOpt['status'] === 'sent' ? 'is-sent' : 'is-todo'; ?>"><?php echo e(ucfirst(str_replace('_', ' ', $sOpt['status']))); ?></span></button>
    </div>

    <div class="adm-wa-grid is-tabbed">

      <!-- OPTION 1: CUSTOMER WHATSAPP MESSAGE -->
      <div class="adm-wa-card adm-wa-card--customer" data-wa-panel="customer">
        <div class="adm-wa-card-header">
          <div class="adm-wa-card-title-group">
            <div class="adm-wa-card-icon">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
            </div>
            <div>
              <h3 class="adm-wa-card-title">Option 1: Customer WhatsApp</h3>
              <span class="adm-wa-card-sub">Order confirmation &amp; receipt message</span>
            </div>
          </div>
          <div class="adm-wa-badge-stack">
            <span class="adm-wa-type-tag adm-wa-type-tag--auto">AUTOMATIC</span>
            <span id="c_status_badge" class="adm-pill <?php echo ($cOpt['status'] === 'sent') ? 'adm-pill--paid' : 'adm-pill--unconfigured'; ?>">
              <?php echo e(ucfirst($cOpt['status'])); ?>
            </span>
          </div>
        </div>

        <div class="adm-wa-card-body">
          <div id="c_alert" class="adm-alert" style="display:none;margin-bottom:0.85rem;font-size:0.82rem;"></div>

          <div class="adm-field">
            <label for="c_recipient">Customer Recipient WhatsApp Number</label>
            <input type="text" id="c_recipient" class="adm-input" value="<?php echo e($cOpt['recipient']); ?>" placeholder="e.g. 919876543210" />
          </div>

          <div class="adm-field">
            <label for="c_message">Customer Message (Editable Content)</label>
            <textarea id="c_message" class="adm-textarea"><?php echo e($cOpt['message']); ?></textarea>
          </div>

          <div class="adm-wa-meta-box">
            <div class="adm-wa-meta-row">
              <span class="adm-wa-meta-label">⚡ Auto-Dispatched:</span>
              <span class="adm-wa-meta-val" style="color:#047857;"><?php echo !empty($cOpt['autoSent']) ? '&check; Dispatched on Confirmation' : 'Pending payment trigger'; ?></span>
            </div>
            <div class="adm-wa-meta-row">
              <span class="adm-wa-meta-label">🕒 Last Sent:</span>
              <span class="adm-wa-meta-val" id="c_last_sent"><?php echo e($cOpt['lastSentAt'] ? substr($cOpt['lastSentAt'], 0, 19) : '—'); ?></span>
            </div>
            <?php if (!empty($cOpt['lastError'])): ?>
              <div class="adm-wa-error-alert">
                <strong>Notice:</strong> <?php echo e($cOpt['lastError']); ?>
              </div>
            <?php endif; ?>
          </div>

          <div class="adm-wa-btn-row">
            <button type="button" class="adm-btn adm-btn--ghost" onclick="ajaxWaAction('customer', 'save')">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
              Save Message
            </button>
            <button type="button" class="adm-btn adm-btn--primary" onclick="ajaxWaAction('customer', 'send')">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
              Send WhatsApp
            </button>
            <a id="c_link" href="<?php echo e($cUrl); ?>" target="_blank" rel="noopener noreferrer" class="adm-btn adm-btn--whatsapp" title="Open in WhatsApp Web">
              Open Web &nearr;
            </a>
          </div>

          <?php if (!empty($cOpt['history'])): ?>
            <details class="adm-wa-history">
              <summary>View Message History (<?php echo count($cOpt['history']); ?> records)</summary>
              <div class="adm-wa-history-list">
                <?php foreach (array_reverse($cOpt['history']) as $h): ?>
                  <div class="adm-wa-history-item">
                    <span><?php echo e(substr($h['sentAt'] ?? '', 0, 16)); ?></span> &bull; <strong><?php echo e($h['status'] ?? ''); ?></strong><br>
                    <span style="color:#64748b;"><?php echo e($h['recipient'] ?? ''); ?></span>
                  </div>
                <?php endforeach; ?>
              </div>
            </details>
          <?php endif; ?>
        </div>
      </div>

      <!-- OPTION 2: OWNER WHATSAPP NOTIFICATION -->
      <div class="adm-wa-card adm-wa-card--owner" data-wa-panel="owner">
        <div class="adm-wa-card-header">
          <div class="adm-wa-card-title-group">
            <div class="adm-wa-card-icon">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
            </div>
            <div>
              <h3 class="adm-wa-card-title">Option 2: Owner WhatsApp</h3>
              <span class="adm-wa-card-sub">New order business alert to owner</span>
            </div>
          </div>
          <div class="adm-wa-badge-stack">
            <span class="adm-wa-type-tag adm-wa-type-tag--auto">AUTOMATIC</span>
            <span id="o_status_badge" class="adm-pill <?php echo ($oOpt['status'] === 'sent') ? 'adm-pill--paid' : 'adm-pill--unconfigured'; ?>">
              <?php echo e(ucfirst($oOpt['status'])); ?>
            </span>
          </div>
        </div>

        <div class="adm-wa-card-body">
          <div id="o_alert" class="adm-alert" style="display:none;margin-bottom:0.85rem;font-size:0.82rem;"></div>

          <div class="adm-field">
            <label for="o_recipient">Owner Recipient WhatsApp Number</label>
            <input type="text" id="o_recipient" class="adm-input" value="<?php echo e($oOpt['recipient']); ?>" placeholder="e.g. 919487281913" />
          </div>

          <div class="adm-field">
            <label for="o_message">Owner Message (Editable Content)</label>
            <textarea id="o_message" class="adm-textarea"><?php echo e($oOpt['message']); ?></textarea>
          </div>

          <div class="adm-wa-meta-box">
            <div class="adm-wa-meta-row">
              <span class="adm-wa-meta-label">⚡ Auto-Dispatched:</span>
              <span class="adm-wa-meta-val" style="color:#1d4ed8;"><?php echo !empty($oOpt['autoSent']) ? '&check; Dispatched on Confirmation' : 'Pending payment trigger'; ?></span>
            </div>
            <div class="adm-wa-meta-row">
              <span class="adm-wa-meta-label">🕒 Last Sent:</span>
              <span class="adm-wa-meta-val" id="o_last_sent"><?php echo e($oOpt['lastSentAt'] ? substr($oOpt['lastSentAt'], 0, 19) : '—'); ?></span>
            </div>
            <?php if (!empty($oOpt['lastError'])): ?>
              <div class="adm-wa-error-alert">
                <strong>Notice:</strong> <?php echo e($oOpt['lastError']); ?>
              </div>
            <?php endif; ?>
          </div>

          <div class="adm-wa-btn-row">
            <button type="button" class="adm-btn adm-btn--ghost" onclick="ajaxWaAction('owner', 'save')">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
              Save Message
            </button>
            <button type="button" class="adm-btn adm-btn--primary" onclick="ajaxWaAction('owner', 'send')">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
              Send WhatsApp
            </button>
            <a id="o_link" href="<?php echo e($oUrl); ?>" target="_blank" rel="noopener noreferrer" class="adm-btn adm-btn--whatsapp" title="Open in WhatsApp Web">
              Open Web &nearr;
            </a>
          </div>

          <?php if (!empty($oOpt['history'])): ?>
            <details class="adm-wa-history">
              <summary>View Message History (<?php echo count($oOpt['history']); ?> records)</summary>
              <div class="adm-wa-history-list">
                <?php foreach (array_reverse($oOpt['history']) as $h): ?>
                  <div class="adm-wa-history-item">
                    <span><?php echo e(substr($h['sentAt'] ?? '', 0, 16)); ?></span> &bull; <strong><?php echo e($h['status'] ?? ''); ?></strong><br>
                    <span style="color:#64748b;"><?php echo e($h['recipient'] ?? ''); ?></span>
                  </div>
                <?php endforeach; ?>
              </div>
            </details>
          <?php endif; ?>
        </div>
      </div>

      <!-- OPTION 3: DISPATCH WHATSAPP MESSAGE (MANUAL ONLY) -->
      <div class="adm-wa-card adm-wa-card--shipping" data-wa-panel="shipping">
        <div class="adm-wa-card-header">
          <div class="adm-wa-card-title-group">
            <div class="adm-wa-card-icon">
              <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
            </div>
            <div>
              <h3 class="adm-wa-card-title">Option 3: Dispatch</h3>
              <span class="adm-wa-card-sub">Parcel details to the dispatch team &middot; <b>88383 39381</b></span>
            </div>
          </div>
          <div class="adm-wa-badge-stack">
            <span class="adm-wa-type-tag adm-wa-type-tag--manual">MANUAL ONLY</span>
            <span id="s_status_badge" class="adm-pill <?php echo ($sOpt['status'] === 'sent') ? 'adm-pill--paid' : 'adm-pill--not_sent'; ?>">
              <?php echo e(ucfirst(str_replace('_', ' ', $sOpt['status']))); ?>
            </span>
          </div>
        </div>

        <div class="adm-wa-card-body">
          <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:var(--adm-radius-sm);padding:0.65rem 0.85rem;margin-bottom:0.9rem;font-size:0.78rem;color:#92400e;line-height:1.45;">
            <strong>&bull; Sent only by you:</strong> this Dispatch message is <em>never sent automatically</em>. Check the message, then press <strong>"Send to Dispatch"</strong>. It goes to the Dispatch number below (default <strong>88383 39381</strong>).
          </div>

          <div id="s_alert" class="adm-alert" style="display:none;margin-bottom:0.85rem;font-size:0.82rem;"></div>

          <div class="adm-field">
            <label for="s_recipient">Dispatch WhatsApp Number</label>
            <input type="text" id="s_recipient" class="adm-input" value="<?php echo e($sOpt['recipient']); ?>" placeholder="918838339381" />
          </div>

          <div class="adm-field">
            <label for="s_message">Dispatch Message (Editable)</label>
            <textarea id="s_message" class="adm-textarea"><?php echo e($sOpt['message']); ?></textarea>
          </div>

          <div class="adm-wa-meta-box">
            <div class="adm-wa-meta-row">
              <span class="adm-wa-meta-label">⚡ Auto-Sending:</span>
              <span class="adm-wa-meta-val" style="color:#b45309;">Disabled (Controlled Manual Dispatch)</span>
            </div>
            <div class="adm-wa-meta-row">
              <span class="adm-wa-meta-label">🕒 Last Sent:</span>
              <span class="adm-wa-meta-val" id="s_last_sent"><?php echo e($sOpt['lastSentAt'] ? substr($sOpt['lastSentAt'], 0, 19) : 'Not sent yet'); ?></span>
            </div>
            <?php if (!empty($sOpt['lastError'])): ?>
              <div class="adm-wa-error-alert">
                <strong>Notice:</strong> <?php echo e($sOpt['lastError']); ?>
              </div>
            <?php endif; ?>
          </div>

          <div class="adm-wa-btn-row">
            <button type="button" class="adm-btn adm-btn--ghost" onclick="ajaxWaAction('shipping', 'save')">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
              Save Message
            </button>
            <button type="button" class="adm-btn adm-btn--green" onclick="ajaxWaAction('shipping', 'send')">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"></line><polygon points="22 2 15 22 11 13 2 9 22 2"></polygon></svg>
              Send to Dispatch
            </button>
            <a id="s_link" href="<?php echo e($sUrl); ?>" target="_blank" rel="noopener noreferrer" class="adm-btn adm-btn--whatsapp" title="Open in WhatsApp Web">
              Open Web &nearr;
            </a>
          </div>

          <?php if (!empty($sOpt['history'])): ?>
            <details class="adm-wa-history">
              <summary>View Message History (<?php echo count($sOpt['history']); ?> records)</summary>
              <div class="adm-wa-history-list">
                <?php foreach (array_reverse($sOpt['history']) as $h): ?>
                  <div class="adm-wa-history-item">
                    <span><?php echo e(substr($h['sentAt'] ?? '', 0, 16)); ?></span> &bull; <strong><?php echo e($h['status'] ?? ''); ?></strong><br>
                    <span style="color:#64748b;"><?php echo e($h['recipient'] ?? ''); ?></span>
                  </div>
                <?php endforeach; ?>
              </div>
            </details>
          <?php endif; ?>
        </div>
      </div>

    </div>
  </div>

  <!-- COURIER TRACKING ASSIGNMENT -->
  <div class="adm-card">
    <div class="adm-card-header">
      <h2>
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="var(--adm-brand)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
        Courier Service &amp; Tracking Assignment: <?php echo e($oid); ?>
      </h2>
      <p>Assign courier partners, update airway bill numbers (AWB), and advance live shipment milestones.</p>
    </div>
    <form method="post" action="orders.php">
      <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>" />
      <input type="hidden" name="action" value="save_tracking" />
      <input type="hidden" name="order_id" value="<?php echo e($oid); ?>" />
      <div class="adm-form-grid" style="grid-template-columns:repeat(auto-fit, minmax(240px, 1fr));">
        <div class="adm-field">
          <label>Designated Courier Partner *</label>
          <select name="actual_courier_id" class="adm-select" required>
            <?php $curC = $editOrder['actualCourierId'] ?? ($editOrder['selectedCourierId'] ?? ''); ?>
            <?php foreach ($couriers as $c): ?>
              <option value="<?php echo e($c['id']); ?>" <?php echo $curC === $c['id'] ? 'selected' : ''; ?>><?php echo e($c['name']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="adm-field">
          <label>Tracking ID / AWB Number</label>
          <input type="text" name="tracking_id" class="adm-input" value="<?php echo e($editOrder['trackingId'] ?? ''); ?>" placeholder="e.g. DTDC-CHN-778899" />
        </div>
        <div class="adm-field">
          <label>Shipment Milestone Status</label>
          <select name="order_status" class="adm-select">
            <?php foreach (['Order Placed', 'Shipment Booked', 'Picked Up', 'In Transit', 'Out for Delivery', 'Delivered', 'Cancelled'] as $st): ?>
              <option value="<?php echo e($st); ?>" <?php echo ($editOrder['orderStatus'] ?? '') === $st ? 'selected' : ''; ?>><?php echo e($st); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="adm-field">
          <label>Expected Delivery Date</label>
          <input type="date" name="expected_delivery_date" class="adm-input" value="<?php echo e($editOrder['expectedDeliveryDate'] ?? ''); ?>" />
        </div>
      </div>
      <div style="margin-top:1.25rem;display:flex;gap:0.75rem;flex-wrap:wrap;">
        <button type="submit" class="adm-btn adm-btn--primary">
          <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11l5 5v11a2 2 0 0 1-2 2z"></path><polyline points="17 21 17 13 7 13 7 21"></polyline><polyline points="7 3 7 8 15 8"></polyline></svg>
          Save Tracking Details
        </button>
        <a href="orders.php" class="adm-btn adm-btn--ghost">Close Editor</a>
      </div>
    </form>
  </div>

  <script>
  (function () {
    var tabs = document.querySelectorAll('[data-wa-tab]');
    var panels = document.querySelectorAll('[data-wa-panel]');
    function show(key) {
      tabs.forEach(function (t) { var on = t.getAttribute('data-wa-tab') === key; t.classList.toggle('is-active', on); t.setAttribute('aria-selected', on ? 'true' : 'false'); });
      panels.forEach(function (p) { p.classList.toggle('is-active', p.getAttribute('data-wa-panel') === key); });
    }
    tabs.forEach(function (t) { t.addEventListener('click', function () { show(t.getAttribute('data-wa-tab')); }); });
    show(<?php echo json_encode(in_array($_GET['wa'] ?? '', ['customer', 'owner', 'shipping'], true) ? $_GET['wa'] : (($sOpt['status'] ?? '') === 'sent' ? 'customer' : 'shipping')); ?>);
  })();
  function ajaxWaAction(optKey, actionType) {
    var pfx = optKey === 'customer' ? 'c' : (optKey === 'owner' ? 'o' : 's');
    var rec = document.getElementById(pfx + '_recipient').value.trim();
    var msg = document.getElementById(pfx + '_message').value.trim();
    var alertEl = document.getElementById(pfx + '_alert');

    var fd = new FormData();
    fd.append('action', actionType === 'save' ? 'save_wa_option' : 'send_wa_option');
    fd.append('order_id', "<?php echo e($oid); ?>");
    fd.append('option_key', optKey);
    fd.append('recipient', rec);
    fd.append('message', msg);
    fd.append('csrf_token', "<?php echo e($csrf); ?>");

    fetch('orders.php', {
      method: 'POST',
      body: fd,
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
    .then(function(r) { return r.json(); })
    .then(function(res) {
      if (res.success) {
        alertEl.className = 'adm-alert adm-alert--ok';
        alertEl.innerText = res.message;
        alertEl.style.display = 'block';
        if (res.option) {
          if (res.option.lastSentAt) {
            document.getElementById(pfx + '_last_sent').innerText = res.option.lastSentAt.substring(0, 19);
          }
          if (res.option.status) {
            var stEl = document.getElementById(pfx + '_status_badge');
            stEl.innerText = res.option.status.toUpperCase();
            if (res.option.status === 'sent') stEl.className = 'adm-pill adm-pill--paid';
          }
        }
        if (res.directUrl) {
          document.getElementById(pfx + '_link').href = res.directUrl;
        }
      } else {
        alertEl.className = 'adm-alert adm-alert--err';
        alertEl.innerText = res.error || 'Action failed.';
        alertEl.style.display = 'block';
      }
    })
    .catch(function(err) {
      alertEl.className = 'adm-alert adm-alert--err';
      alertEl.innerText = 'Network error communicating with server.';
      alertEl.style.display = 'block';
    });
  }
  </script>
<?php endif; ?>

<?php if (!$editOrder): ?>
<!-- ORDERS LIST -->
<div class="adm-card" style="padding:0;overflow:hidden;">
  <div class="adm-table-toolbar">
    <div class="adm-search-wrap">
      <span class="adm-search-icon" aria-hidden="true">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"></circle><line x1="21" y1="21" x2="16.65" y2="16.65"></line></svg>
      </span>
      <input
        type="text"
        class="adm-search-input"
        placeholder="Search orders by ID, customer name, phone, courier..."
        data-ord-search
        aria-label="Search orders"
      />
    </div>

    <div style="display:flex;align-items:center;gap:0.75rem;flex-wrap:wrap;">
      <span style="font-size:0.8rem;color:var(--adm-ink-muted);">
        Total: <strong style="color:var(--adm-ink-primary);"><?php echo count($ordersDesc); ?></strong> orders
      </span>
      <a href="dashboard.php?export=csv" class="adm-btn adm-btn--green adm-btn--sm">
        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path><polyline points="7 10 12 15 17 10"></polyline><line x1="12" y1="15" x2="12" y2="3"></line></svg>
        Export CSV Report
      </a>
    </div>
  </div>

  <div class="ord-list" id="ordersTable">
    <?php if (empty($ordersDesc)): ?>
      <div class="ord-empty">No orders found yet.</div>
    <?php else: foreach ($ordersDesc as $o):
      $oid = $o['orderId'] ?? '';
      $pay = $payMap[$oid] ?? null;
      $wa = ensureOrderWhatsAppOptions($o);
      $cSt = $wa['customer']['status'] ?? 'pending';
      $oSt = $wa['owner']['status'] ?? 'pending';
      $sSt = $wa['shipping']['status'] ?? 'not_sent';
      $cInit = strtoupper(substr($o['customer']['name'] ?? 'C', 0, 1));
      $rowSa = $o['shippingAddress'] ?? [];
      $rowPin = $rowSa['pincode'] ?? '';
      $rowState = $rowSa['state'] ?? '';
      $rowDist = $rowSa['district'] ?? ($rowSa['city'] ?? '');
      $rowCity = $rowSa['city'] ?? '';
      $rowWeight = floatval($o['totalWeightGrams'] ?? 0);
      $rowBaseC = floatval($o['baseCourierCharge'] ?? ($o['selectedCourier']['baseCharge'] ?? ($o['courierCharge'] ?? 0)));
      $rowSlabs = intval($o['additionalWeightSlabs'] ?? ($o['selectedCourier']['additionalWeightSlabs'] ?? 0));
      $rowAddC = floatval($o['additionalWeightCharge'] ?? ($o['selectedCourier']['additionalWeightCharge'] ?? 0));
      $rowTotalC = floatval($o['courierCharge'] ?? 0);
      $rowSub = floatval($o['productSubtotal'] ?? 0);
      $rowPaid = ($o['paymentStatus'] ?? '') === 'Paid';
      $rowStage = orderAwaitingOwnerAccept($o) ? 'new' : (orderCourierPending($o) ? 'pending' : (orderSentToCourier($o) ? 'sent' : ''));
    ?>
      <article class="ord-card <?php echo $rowStage ? 'ord-card--' . $rowStage : ''; ?>">
        <header class="ord-card__head">
          <div class="ord-card__id">
            <strong><?php echo e($oid); ?></strong>
            <span><?php echo e(substr($o['createdAt'] ?? '', 0, 16)); ?></span>
          </div>
          <div class="ord-card__pills">
            <span class="adm-pill <?php echo $rowPaid ? 'adm-pill--paid' : 'adm-pill--pending'; ?>">
              <span class="adm-status-dot" style="background:<?php echo $rowPaid ? '#10b981' : '#3b82f6'; ?>;"></span>
              <?php echo e($o['paymentStatus'] ?? 'Pending'); ?>
            </span>
            <span class="adm-pill adm-pill--transit"><?php echo e($o['orderStatus'] ?? ''); ?></span>
          </div>
          <div class="ord-card__total">
            <b>&#8377;<?php echo number_format(floatval($o['finalAmount'] ?? 0), 2); ?></b>
            <span>Sub &#8377;<?php echo number_format($rowSub, 2); ?> + Ship &#8377;<?php echo number_format($rowTotalC, 2); ?></span>
            <?php if (!empty($o['couponCode'])): ?><span class="ord-coupon">Coupon: <?php echo e($o['couponCode']); ?></span><?php endif; ?>
          </div>
          <div class="ord-card__actions">
            <?php if (orderAwaitingOwnerAccept($o)): ?>
              <form method="post" action="orders.php" onsubmit="return confirm('Accept order <?php echo e($oid); ?>? The customer will get the “order accepted” WhatsApp message.');">
                <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>" />
                <input type="hidden" name="action" value="accept_order" />
                <input type="hidden" name="order_id" value="<?php echo e($oid); ?>" />
                <button type="submit" class="adm-btn adm-btn--green">
                  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
                  Accept Order
                </button>
              </form>
            <?php elseif (orderCourierPending($o)): ?>
              <form method="post" action="orders.php" onsubmit="return confirm('Send order <?php echo e($oid); ?> to the Courier Agent panel?');">
                <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>" />
                <input type="hidden" name="action" value="send_to_courier" />
                <input type="hidden" name="order_id" value="<?php echo e($oid); ?>" />
                <button type="submit" class="adm-btn adm-btn--primary" style="background:#0f3d2e;border-color:#0f3d2e;">&#128666; Send to Courier Agent</button>
              </form>
            <?php elseif ($rowPaid && ($o['orderStatus'] ?? '') !== 'Cancelled' && orderSentToCourier($o)): ?>
              <span class="adm-pill adm-pill--paid" title="<?php echo e('Sent ' . substr($o['sentToCourierAt'] ?? '', 0, 16)); ?>">&#128666; With Courier Agent</span>
              <form method="post" action="orders.php" onsubmit="return confirm('Take order <?php echo e($oid); ?> back from the courier agent?');">
                <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>" />
                <input type="hidden" name="action" value="recall_from_courier" />
                <input type="hidden" name="order_id" value="<?php echo e($oid); ?>" />
                <button type="submit" class="adm-btn adm-btn--ghost adm-btn--sm">&#8617; Take back</button>
              </form>
            <?php endif; ?>
            <a href="orders.php?track=<?php echo urlencode($oid); ?>#waSections" class="adm-btn adm-btn--ghost">
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"></path></svg>
              Manage 3 WA &amp; Tracking
            </a>
          </div>
          <?php if (orderAwaitingOwnerAccept($o)): ?><div class="ord-card__hint">Accept first &rarr; then send to courier</div><?php endif; ?>
        </header>

        <div class="ord-card__grid">
          <section class="ord-sec">
            <h4>Customer</h4>
            <div class="ord-cust">
              <span class="adm-customer-avatar" aria-hidden="true"><?php echo e($cInit); ?></span>
              <div>
                <b><?php echo e($o['customer']['name'] ?? 'Guest Customer'); ?></b>
                <span><?php echo e($o['customer']['mobile'] ?? ''); ?></span>
                <?php if (!empty($o['customer']['email'])): ?><span class="ord-break"><?php echo e($o['customer']['email']); ?></span><?php endif; ?>
              </div>
            </div>
            <?php if (!empty($o['deliveryInfo']['deliveryAddress'])): ?><p class="ord-addr"><?php echo e($o['deliveryInfo']['deliveryAddress']); ?></p><?php endif; ?>
            <?php if ($rowPin || $rowState): ?>
              <p class="ord-muted">PIN: <strong><?php echo e($rowPin); ?></strong> &bull; <?php echo e($rowCity); ?><?php echo ($rowDist && strcasecmp($rowDist, $rowCity) !== 0) ? ' (' . e($rowDist) . ')' : ''; ?>, <strong><?php echo e($rowState); ?></strong></p>
            <?php endif; ?>
          </section>

          <section class="ord-sec">
            <h4>Products</h4>
            <ul class="ord-items">
              <?php foreach (($o['items'] ?? []) as $it): ?>
                <li><span><?php echo e($it['name'] ?? ''); ?></span><b>&times; <?php echo intval($it['qty'] ?? 1); ?></b></li>
              <?php endforeach; ?>
            </ul>
            <p class="ord-muted">Total Weight: <strong><?php echo e(rtrim(rtrim(number_format($rowWeight / 1000, 3, '.', ''), '0'), '.') . ' kg'); ?></strong></p>
          </section>

          <section class="ord-sec">
            <h4>Courier</h4>
            <p>Selected: <strong><?php echo e($o['selectedCourierName'] ?? ($o['selectedCourier']['name'] ?? '')); ?></strong></p>
            <p class="ord-muted">Base &#8377;<?php echo number_format($rowBaseC, 0); ?> &middot; Extra (<?php echo $rowSlabs; ?>) &#8377;<?php echo number_format($rowAddC, 0); ?> &middot; Total <strong>&#8377;<?php echo number_format($rowTotalC, 0); ?></strong></p>
            <p>Actual: <strong><?php echo e($o['actualCourierName'] ?? '—'); ?></strong></p>
            <?php if (!empty($o['trackingId'])): ?><span class="adm-awb-chip">AWB: <?php echo e($o['trackingId']); ?></span><?php endif; ?>
          </section>

          <section class="ord-sec">
            <h4>Payment &amp; WhatsApp</h4>
            <p class="ord-muted ord-break" style="font-family:var(--adm-font-mono);"><?php echo e($o['razorpayPaymentId'] ?? ($pay['paymentId'] ?? '—')); ?></p>
            <div class="ord-wa">
              <span class="adm-wa-mini-pill <?php echo $cSt === 'sent' ? 'is-sent' : 'is-unconfigured'; ?>">
                <span class="adm-status-dot" style="background:<?php echo $cSt === 'sent' ? '#10b981' : '#94a3b8'; ?>;"></span>
                Cust: <?php echo e(ucfirst($cSt)); ?>
              </span>
              <span class="adm-wa-mini-pill <?php echo $oSt === 'sent' ? 'is-sent' : 'is-unconfigured'; ?>">
                <span class="adm-status-dot" style="background:<?php echo $oSt === 'sent' ? '#3b82f6' : '#94a3b8'; ?>;"></span>
                Owner: <?php echo e(ucfirst($oSt)); ?>
              </span>
              <span class="adm-wa-mini-pill <?php echo $sSt === 'sent' ? 'is-sent' : 'is-notsent'; ?>">
                <span class="adm-status-dot" style="background:<?php echo $sSt === 'sent' ? '#10b981' : '#f59e0b'; ?>;"></span>
                Dispatch: <?php echo e(ucfirst(str_replace('_', ' ', $sSt))); ?>
              </span>
            </div>
          </section>
        </div>
      </article>
    <?php endforeach; endif; ?>
    <div class="ord-empty" id="ordNoMatch" hidden>No orders match your search.</div>
  </div>
</div>
<script>
(function () {
  var input = document.querySelector('[data-ord-search]');
  if (!input) return;
  var cards = document.querySelectorAll('#ordersTable .ord-card');
  var none = document.getElementById('ordNoMatch');
  input.addEventListener('input', function () {
    var q = input.value.trim().toLowerCase(), shown = 0;
    cards.forEach(function (c) {
      var ok = !q || c.textContent.toLowerCase().indexOf(q) !== -1;
      c.style.display = ok ? '' : 'none';
      if (ok) shown++;
    });
    if (none) none.hidden = shown !== 0;
  });
})();
</script>
<?php endif; ?>
<?php renderMainAdminFooter(); ?>
