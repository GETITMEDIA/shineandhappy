<?php
/**
 * ============================================================================
 * COURIER AGENT PANEL — shared layout
 * Simple navigation: Orders board (step-by-step) + read-only Account.
 * Uses the same design system as the Main Admin panel.
 * ============================================================================
 */
require_once __DIR__ . '/../../backend/lib/security.php';

/** Which step of the delivery flow an order is in (for the courier board). */
function courierOrderStage(array $o): string {
    $st = (string)($o['orderStatus'] ?? '');
    $acc = (string)($o['agentAcceptanceStatus'] ?? 'Pending');
    if ($st === 'Cancelled' || $acc === 'Rejected') return 'cancelled';
    // The real delivery status wins (older orders were sometimes shipped without "Accept")
    if ($st === 'Delivered') return 'done';
    if (in_array($st, ['Shipped', 'Picked Up', 'In Transit', 'Reached Destination Hub', 'Out for Delivery'], true)) return 'transit';
    if ($st === 'Packed') return 'ship';
    if ($acc === 'Pending') return 'new';
    return 'packing';
}

/** Orders the courier works with: paid orders that were not deleted from the courier list. */
function courierVisibleOrders(): array {
    $out = [];
    foreach (getStorage('orders', []) as $o) {
        if (($o['paymentStatus'] ?? '') !== 'Paid') continue;
        if (!empty($o['courierDeletedAt'])) continue;
        if (!orderSentToCourier($o)) continue; // only orders the Main Admin sent
        $out[] = $o;
    }
    usort($out, fn($a, $b) => strcmp($b['paidAt'] ?? ($b['createdAt'] ?? ''), $a['paidAt'] ?? ($a['createdAt'] ?? '')));
    return $out;
}

function getCourierOrderCounts(): array {
    $counts = ['new' => 0, 'packing' => 0, 'ship' => 0, 'transit' => 0, 'done' => 0, 'cancelled' => 0, 'hidden' => 0];
    foreach (courierVisibleOrders() as $o) {
        if (!empty($o['courierHidden'])) { $counts['hidden']++; continue; }
        $counts[courierOrderStage($o)]++;
    }
    return $counts;
}

function renderCourierHeader(string $pageTitle, string $activeNav, array $agent): void {
    $embed = !empty($GLOBALS['COURIER_EMBED']);
    $csrf = getCsrfToken();
    $counts = getCourierOrderCounts();
    $nav = [
        'orders' => ['Orders', 'orders.php', $counts['new'] ?: null, '<path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/>'],
    ];
    ?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?php echo e($pageTitle); ?> | Courier Panel — Shine &amp; Happy</title>
  <link rel="icon" type="image/png" href="../image/logo/favicon.png" />
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@500;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="../admin-main/assets/admin.css" />
  <link rel="stylesheet" href="../admin-main/assets/main-panel.css" />
  <link rel="stylesheet" href="../admin-main/assets/admin-ui.css" />
  <link rel="stylesheet" href="assets/courier.css" />
  <link rel="stylesheet" href="../admin-main/assets/theme.css?v=3" />
</head>
<body class="adm-body<?php echo $embed ? ' ca-embed' : ''; ?>">
<?php if ($embed): ?><style>.ca-embed .adm-sidebar,.ca-embed .adm-sidebar-backdrop,.ca-embed .adm-topbar{display:none!important}.ca-embed .adm-shell{display:block}.ca-embed .adm-main{margin:0!important;width:100%!important}.ca-embed .adm-content-container{padding-top:12px}</style><?php endif; ?>
<div class="adm-sidebar-backdrop" id="admSidebarBackdrop"></div>
<div class="adm-shell">
  <aside class="adm-sidebar" id="admSidebar">
    <a href="orders.php" class="adm-brand" aria-label="Courier Panel home">
      <div class="adm-brand__logo-wrap"><img src="../image/logo/logo.jpeg" alt="Shine &amp; Happy" class="adm-brand__logo" /></div>
      <div class="adm-brand__info">
        <span class="adm-brand__title">Shine &amp; Happy</span>
        <span class="adm-brand__sub">Courier Panel</span>
      </div>
    </a>
    <nav class="adm-nav" aria-label="Courier navigation">
      <span class="adm-nav-section-title">WORK</span>
      <?php foreach ($nav as $key => $info): ?>
        <a href="<?php echo e($info[1]); ?>" class="adm-nav-item <?php echo $activeNav === $key ? 'is-active' : ''; ?>">
          <span class="adm-nav-icon"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?php echo $info[3]; ?></svg></span>
          <span class="adm-nav-label"><?php echo e($info[0]); ?></span>
          <?php if ($info[2] !== null): ?><span class="adm-nav-badge" id="caNavNewBadge"><?php echo intval($info[2]); ?> new</span><?php endif; ?>
        </a>
      <?php endforeach; ?>
      <span class="adm-nav-section-title">TODAY</span>
      <div class="ca-side-counts">
        <a href="orders.php?tab=new"><span>New</span><b><?php echo $counts['new']; ?></b></a>
        <a href="orders.php?tab=packing"><span>To pack</span><b><?php echo $counts['packing']; ?></b></a>
        <a href="orders.php?tab=ship"><span>To ship</span><b><?php echo $counts['ship']; ?></b></a>
        <a href="orders.php?tab=transit"><span>On the way</span><b><?php echo $counts['transit']; ?></b></a>
      </div>
    </nav>
    <div class="adm-sidebar-footer">
      <div class="adm-user-card">
        <div class="adm-user-avatar"><?php echo strtoupper(substr($agent['name'] ?? 'C', 0, 1)); ?></div>
        <div class="adm-user-info">
          <span class="adm-user-name"><?php echo e($agent['name'] ?? 'Courier Agent'); ?></span>
          <span class="adm-user-role"><span class="adm-status-dot" aria-hidden="true"></span> Courier Agent</span>
        </div>
        <a href="login.php?logout=1" class="adm-user-logout-btn" title="Log out" aria-label="Log out">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><polyline points="16 17 21 12 16 7"/><line x1="21" y1="12" x2="9" y2="12"/></svg>
        </a>
      </div>
    </div>
  </aside>
  <main class="adm-main">
    <header class="adm-topbar">
      <div class="adm-topbar-left">
        <button type="button" class="adm-mobile-toggle" id="admMobileToggleBtn" aria-label="Open menu">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/></svg>
        </button>
        <div>
          <nav class="adm-breadcrumbs" aria-label="Breadcrumb"><a href="orders.php">Courier Panel</a><span class="adm-breadcrumbs-sep">/</span><span class="adm-breadcrumbs-current"><?php echo e($pageTitle); ?></span></nav>
          <h1><?php echo e($pageTitle); ?></h1>
        </div>
      </div>
      <div class="adm-topbar__meta">
        <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" id="caSoundBtn" title="Play the new-order alert sound">🔔 Test alert</button>
        <a href="login.php?logout=1" class="adm-btn adm-btn--ghost adm-btn--sm">Logout</a>
      </div>
    </header>
    <div class="adm-content-container">
      <input type="hidden" id="admCsrfToken" value="<?php echo e($csrf); ?>" />
      <div id="caNewOrderToast" class="ca-toast" role="status" aria-live="polite"></div>
<?php
}

function renderCourierFooter(int $initialNewCount = -1): void {
    if ($initialNewCount < 0) $initialNewCount = getCourierOrderCounts()['new'];
    ?>    </div>
  </main>
</div>
<script>
(function () {
  // Mobile menu
  var sb = document.getElementById('admSidebar'), bd = document.getElementById('admSidebarBackdrop'), tg = document.getElementById('admMobileToggleBtn');
  function closeSb() { if (sb) sb.classList.remove('is-open'); if (bd) bd.classList.remove('is-open'); }
  if (tg) tg.addEventListener('click', function () { sb.classList.add('is-open'); bd.classList.add('is-open'); });
  if (bd) bd.addEventListener('click', closeSb);

  // New paid order alert (checks every 15 seconds)
  var lastNew = <?php echo intval($initialNewCount); ?>;
  var toast = document.getElementById('caNewOrderToast');
  function beep() {
    try {
      var C = window.AudioContext || window.webkitAudioContext; if (!C) return;
      var ctx = new C();
      [523.25, 659.25, 783.99].forEach(function (f, i) {
        var o = ctx.createOscillator(), g = ctx.createGain();
        o.frequency.value = f; g.gain.setValueAtTime(0.14, ctx.currentTime + i * 0.12);
        g.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + i * 0.12 + 0.25);
        o.connect(g); g.connect(ctx.destination); o.start(ctx.currentTime + i * 0.12); o.stop(ctx.currentTime + i * 0.12 + 0.26);
      });
    } catch (e) {}
  }
  var sbtn = document.getElementById('caSoundBtn'); if (sbtn) sbtn.addEventListener('click', beep);
  function poll() {
    fetch('orders.php?poll=1', { credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        if (!d || typeof d.newCount !== 'number') return;
        var badge = document.getElementById('caNavNewBadge');
        if (badge) badge.textContent = d.newCount + ' new';
        if (d.newCount > lastNew && d.latest && toast) {
          toast.innerHTML = '<strong>💰 New paid order received!</strong><div>' + d.latest.orderId + ' • ₹' + d.latest.amount + '</div><div class="ca-toast__sub">' + (d.latest.customer || '') + ' — ' + (d.latest.city || '') + '</div><a href="orders.php?tab=new" class="adm-btn adm-btn--primary adm-btn--sm">Open new orders</a>';
          toast.classList.add('is-open');
          beep();
        }
        lastNew = d.newCount;
      }).catch(function () {});
  }
  setInterval(poll, 15000);
})();
</script>
</body>
</html>
<?php
}
