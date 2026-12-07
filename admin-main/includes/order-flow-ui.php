<?php
/* Shared by "Product Order List" (order-list.php) and "Courier Sending Pending" (courier-pending.php). */
require_once __DIR__ . '/../../backend/lib/order_flow.php';
require_once __DIR__ . '/../../backend/lib/whatsapp.php';

/** Handle Accept / Send / Resend buttons, then redirect back (so a refresh never repeats an action). */
function handleOrderFlowPost(array $admin, string $backUrl): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') return;
    $flash = ['type' => 'err', 'text' => ''];
    $actor = $admin['name'] ?? 'Main Admin';
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $flash['text'] = 'Your session expired. Please try again.';
    } else {
        $action = (string)($_POST['flow_action'] ?? '');
        $id = trim((string)($_POST['order_id'] ?? ''));
        if ($action === 'accept') {
            $r = ownerAcceptOrder($id, $actor);
            if ($r['ok']) {
                $ws = $r['whatsapp']['status'] ?? '';
                $flash = ['type' => $ws === 'sent' ? 'ok' : 'warn', 'text' => "Order {$id} accepted. "
                    . ($ws === 'sent' ? 'The customer got the “order accepted” WhatsApp message.' : 'The WhatsApp message could not be sent automatically (' . ($r['whatsapp']['error'] ?: $ws) . '). Use “Open WhatsApp” on the order to send it yourself.')
                    . ' It is now in Courier Sending Pending.'];
            } else {
                $flash['text'] = $r['error'];
            }
        } elseif ($action === 'resend_wa') {
            $r = ownerResendAcceptWhatsApp($id, $actor);
            $ws = $r['whatsapp']['status'] ?? '';
            $flash = !$r['ok'] ? ['type' => 'err', 'text' => $r['error']]
                : ['type' => $ws === 'sent' ? 'ok' : 'warn', 'text' => $ws === 'sent' ? "WhatsApp sent again for {$id}." : "WhatsApp could not be sent for {$id} (" . ($r['whatsapp']['error'] ?: $ws) . '). Use “Open WhatsApp”.'];
        } elseif ($action === 'send' || $action === 'send_selected') {
            $ids = $action === 'send' ? [$id] : (array)($_POST['order_ids'] ?? []);
            $r = ownerSendToCourier($ids, $actor);
            if ($r['ok']) {
                $flash = ['type' => 'ok', 'text' => count($r['sent']) . ' order(s) sent to the Courier Agent: ' . implode(', ', $r['sent']) . '.'
                    . ($r['skipped'] ? ' Not sent (not accepted yet or already sent): ' . implode(', ', $r['skipped']) . '.' : '')];
            } else {
                $flash['text'] = $r['error'];
            }
        } else {
            $flash['text'] = 'Unknown action.';
        }
    }
    $_SESSION['order_flow_flash'] = $flash;
    header('Location: ' . $backUrl);
    exit;
}

function renderOrderFlowFlash(): void {
    $f = $_SESSION['order_flow_flash'] ?? null;
    unset($_SESSION['order_flow_flash']);
    if (!$f || ($f['text'] ?? '') === '') return;
    $cls = ['ok' => 'ofl-flash--ok', 'warn' => 'ofl-flash--warn'][$f['type']] ?? 'ofl-flash--err';
    echo '<div class="ofl-flash ' . $cls . '" role="status">' . e($f['text']) . '</div>';
}

function oflKg($g): string {
    return rtrim(rtrim(number_format(floatval($g) / 1000, 3, '.', ''), '0'), '.') . ' kg';
}

function oflWhen(?string $iso): string {
    if (!$iso) return '';
    $t = strtotime($iso);
    return $t ? date('d M Y, h:i A', $t) : $iso;
}

/** One order as a card. Buttons are at the top right, so nothing needs sideways scrolling. */
function renderOrderFlowCard(array $o, string $csrf, string $backUrl, bool $selectable = false): void {
    $id = (string)($o['orderId'] ?? '');
    $stage = orderOwnerStage($o);
    $c = $o['customer'] ?? [];
    $sa = $o['shippingAddress'] ?? [];
    $addr = trim((string)($o['deliveryInfo']['deliveryAddress'] ?? ''));
    if ($addr === '') $addr = implode(', ', array_filter([$sa['house'] ?? '', $sa['street'] ?? '', $sa['city'] ?? '', $sa['state'] ?? '', $sa['pincode'] ?? '']));
    $stageLabel = [
        'new' => ['Waiting for your acceptance', 'ofl-chip--new'],
        'pending' => ['Accepted · not sent to courier', 'ofl-chip--pending'],
        'sent' => ['Sent to courier agent', 'ofl-chip--sent'],
        'unpaid' => ['Payment not completed', 'ofl-chip--muted'],
        'cancelled' => ['Cancelled', 'ofl-chip--muted'],
    ][$stage];
    $wa = $o['ownerAcceptWhatsApp'] ?? null;
    $waLink = buildWhatsAppDirectUrl((string)($c['mobile'] ?? ''), buildOwnerAcceptCustomerText($o));
    $courierName = $o['selectedCourierName'] ?? ($o['selectedCourier']['name'] ?? '');
    ?>
    <article class="ofl-card ofl-card--<?php echo e($stage); ?>" data-ofl-search="<?php echo e(strtolower($id . ' ' . ($c['name'] ?? '') . ' ' . ($c['mobile'] ?? '') . ' ' . ($sa['city'] ?? '') . ' ' . ($sa['pincode'] ?? '') . ' ' . implode(' ', array_map(fn($i) => $i['name'] ?? '', $o['items'] ?? [])))); ?>">
      <header class="ofl-card__head">
        <?php if ($selectable): ?>
          <input type="checkbox" class="ofl-check" form="oflBulk" name="order_ids[]" value="<?php echo e($id); ?>" aria-label="Select order <?php echo e($id); ?>" />
        <?php endif; ?>
        <div class="ofl-card__id">
          <strong><?php echo e($id); ?></strong>
          <span><?php echo e(oflWhen($o['paidAt'] ?? ($o['createdAt'] ?? ''))); ?></span>
        </div>
        <span class="ofl-chip <?php echo $stageLabel[1]; ?>"><?php echo e($stageLabel[0]); ?></span>
        <div class="ofl-card__actions">
          <?php if ($stage === 'new'): ?>
            <form method="post" action="<?php echo e($backUrl); ?>" onsubmit="return confirm('Accept order <?php echo e($id); ?>?\n\nThe customer will get the “order accepted” WhatsApp message.');">
              <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>" />
              <input type="hidden" name="flow_action" value="accept" />
              <input type="hidden" name="order_id" value="<?php echo e($id); ?>" />
              <button type="submit" class="ofl-btn ofl-btn--accept">&#10003; Accept &amp; send WhatsApp</button>
            </form>
          <?php elseif ($stage === 'pending'): ?>
            <form method="post" action="<?php echo e($backUrl); ?>" onsubmit="return confirm('Send order <?php echo e($id); ?> to the Courier Agent now?');">
              <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>" />
              <input type="hidden" name="flow_action" value="send" />
              <input type="hidden" name="order_id" value="<?php echo e($id); ?>" />
              <button type="submit" class="ofl-btn ofl-btn--send">&#128666; Send to courier agent</button>
            </form>
          <?php endif; ?>
          <a class="ofl-btn ofl-btn--ghost" href="orders.php?track=<?php echo urlencode($id); ?>#waSections">Full details</a>
        </div>
      </header>

      <div class="ofl-card__grid">
        <div class="ofl-cell">
          <span class="ofl-label">Customer</span>
          <b><?php echo e($c['name'] ?? 'Customer'); ?></b>
          <?php if (!empty($c['mobile'])): ?><a href="tel:<?php echo e($c['mobile']); ?>"><?php echo e($c['mobile']); ?></a><?php endif; ?>
          <small><?php echo e($addr); ?></small>
          <?php if (!empty($sa['pincode']) || !empty($sa['state'])): ?><small>PIN <b><?php echo e($sa['pincode'] ?? ''); ?></b> · <?php echo e($sa['state'] ?? ''); ?></small><?php endif; ?>
        </div>
        <div class="ofl-cell">
          <span class="ofl-label">Products</span>
          <ul class="ofl-items">
            <?php foreach (($o['items'] ?? []) as $it): ?>
              <li><?php echo e($it['name'] ?? ''); ?> <b>× <?php echo intval($it['qty'] ?? 1); ?></b></li>
            <?php endforeach; ?>
          </ul>
          <small>Weight: <b><?php echo e(oflKg($o['totalWeightGrams'] ?? 0)); ?></b><?php echo $courierName ? ' · Courier chosen: <b>' . e($courierName) . '</b>' : ''; ?></small>
        </div>
        <div class="ofl-cell ofl-cell--money">
          <span class="ofl-label">Amount</span>
          <b class="ofl-amount">&#8377;<?php echo number_format(floatval($o['finalAmount'] ?? 0), 2); ?></b>
          <small>Products &#8377;<?php echo number_format(floatval($o['productSubtotal'] ?? 0), 2); ?> + Shipping &#8377;<?php echo number_format(floatval($o['courierCharge'] ?? 0), 2); ?></small>
          <small>Payment: <b class="<?php echo ($o['paymentStatus'] ?? '') === 'Paid' ? 'ofl-ok' : 'ofl-bad'; ?>"><?php echo e($o['paymentStatus'] ?? 'Pending'); ?></b></small>
        </div>
        <div class="ofl-cell">
          <span class="ofl-label">Progress</span>
          <ol class="ofl-steps">
            <?php if (($o['paymentStatus'] ?? '') === 'Paid'): ?>
              <li class="is-done">Ordered &amp; paid</li>
            <?php else: ?>
              <li class="is-now">Ordered — payment <?php echo e(strtolower((string)($o['paymentStatus'] ?? 'pending'))); ?></li>
            <?php endif; ?>
            <li class="<?php echo orderOwnerAccepted($o) ? 'is-done' : ($stage === 'new' ? 'is-now' : ''); ?>">Accepted by you<?php echo !empty($o['ownerAcceptedAt']) ? ' <small>' . e(oflWhen($o['ownerAcceptedAt'])) . '</small>' : ''; ?></li>
            <li class="<?php echo orderSentToCourier($o) ? 'is-done' : ($stage === 'pending' ? 'is-now' : ''); ?>">Sent to courier<?php echo !empty($o['sentToCourierAt']) ? ' <small>' . e(oflWhen($o['sentToCourierAt'])) . '</small>' : ''; ?></li>
          </ol>
          <?php if (orderOwnerAccepted($o) && $stage !== 'cancelled'): ?>
            <div class="ofl-wa">
              <?php if ($wa && ($wa['status'] ?? '') === 'sent'): ?>
                <span class="ofl-ok">&#10003; “Accepted” WhatsApp sent to customer</span>
              <?php elseif ($wa): ?>
                <span class="ofl-bad">WhatsApp not sent<?php echo !empty($wa['error']) ? ': ' . e(mb_strimwidth((string)$wa['error'], 0, 90, '…')) : ''; ?></span>
              <?php else: ?>
                <span class="ofl-muted">Accepted before this panel existed</span>
              <?php endif; ?>
              <?php if (!$wa || ($wa['status'] ?? '') !== 'sent'): ?>
                <span class="ofl-wa__btns">
                  <?php if ($wa): ?>
                  <form method="post" action="<?php echo e($backUrl); ?>">
                    <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>" />
                    <input type="hidden" name="flow_action" value="resend_wa" />
                    <input type="hidden" name="order_id" value="<?php echo e($id); ?>" />
                    <button type="submit" class="ofl-link">Resend</button>
                  </form>
                  <?php endif; ?>
                  <?php if ($waLink): ?><a class="ofl-link" href="<?php echo e($waLink); ?>" target="_blank" rel="noopener">Open WhatsApp</a><?php endif; ?>
                </span>
              <?php endif; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>
    </article>
    <?php
}

function renderOrderFlowSearch(): void {
    ?>
    <div class="ofl-search">
      <input type="search" id="oflSearch" placeholder="Search by order ID, name, phone, city, PIN or product…" aria-label="Search orders" />
    </div>
    <script>
    (function () {
      var q = document.getElementById('oflSearch'); if (!q) return;
      q.addEventListener('input', function () {
        var v = q.value.trim().toLowerCase(), shown = 0;
        document.querySelectorAll('.ofl-card').forEach(function (c) {
          var ok = !v || (c.getAttribute('data-ofl-search') || '').indexOf(v) !== -1;
          c.style.display = ok ? '' : 'none'; if (ok) shown++;
        });
        var none = document.getElementById('oflNoMatch'); if (none) none.style.display = shown ? 'none' : 'block';
      });
    })();
    </script>
    <?php
}
