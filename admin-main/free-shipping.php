<?php
/**
 * FREE SHIPPING — Main Admin (Final developer report §20 + §24)
 *   Tab 1  Offers → Free Shipping Campaigns   (buy 2 / 4 / 5 soaps, combo, full-day, festival …)
 *   Tab 2  Rewards → Membership Shipping Benefits  (Silver / Gold — separate switches, OFF at launch)
 * No code change is needed to create, preview, publish, pause or delete a rule.
 * The normal courier charge (ml → g, 700 g slab, courier rates) is never changed; one subsidy is taken off it.
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/../backend/lib/shipping_offers.php';
require_once __DIR__ . '/../backend/lib/rewards.php';
$admin = requireMainAdminPage();

$tab = ($_GET['tab'] ?? '') === 'membership' ? 'membership' : 'campaigns';
$products = array_values(array_filter(getStorage('products', []), fn($p) => !empty($p['id'])));
$categories = getStorage('categories', []);
$couriers = [];
foreach ((array)(json_decode((string)@file_get_contents(__DIR__ . '/../data/courier_pricing.json'), true)['couriers'] ?? []) as $c) $couriers[$c['id']] = $c['name'];
$rs = rewardsSettings();
$guardOn = !empty($rs['profitGuardEnabled']);

$types = ['buy_qty' => 'Buy 2 / 4 / 5 soaps (minimum quantity)', 'combo' => 'Combo offer', 'full_day' => 'Full-day free courier', 'festival' => 'Seasonal / festival offer', 'custom' => 'Custom rule'];
$audiences = ['all' => 'Everyone', 'members' => 'Logged-in customers', 'first_order' => 'First order only', 'silver_gold' => 'Silver & Gold Shine', 'gold' => 'Gold Shine only'];

function fsBack(string $tab, string $type, string $msg, string $extra = '') { $_SESSION['fs_flash'] = [$type, $msg]; header('Location: free-shipping.php?tab=' . $tab . $extra); exit; }

/** Shared rule fields from the form. */
function fsReadRule(array $r): array {
    $list = fn($k) => array_values(array_filter(array_map('strval', (array)($_POST[$k] ?? [])), fn($v) => $v !== ''));
    $r['productIds'] = $list('productIds');
    $r['categoryIds'] = $list('categoryIds');
    $r['couriers'] = $list('couriers');
    $r['pinPrefixes'] = array_values(array_filter(array_map(fn($v) => preg_replace('/\D+/', '', $v), preg_split('/[\s,]+/', (string)($_POST['pinPrefixes'] ?? ''))), fn($v) => $v !== ''));
    $r['minQty'] = max(0, (int)($_POST['minQty'] ?? 0));
    $r['minSpend'] = max(0, round((float)($_POST['minSpend'] ?? 0), 2));
    $r['subsidyCap'] = max(0, round((float)($_POST['subsidyCap'] ?? 0), 2));
    $r['usageLimit'] = max(0, (int)($_POST['usageLimit'] ?? 0));
    $r['priority'] = max(0, min(999, (int)($_POST['priority'] ?? 10)));
    $r['noExpiry'] = !empty($_POST['noExpiry']);
    $r['startAt'] = shipIstToUtc((string)($_POST['startAt'] ?? ''));
    $r['endAt'] = $r['noExpiry'] ? '' : shipIstToUtc((string)($_POST['endAt'] ?? ''));
    $r['terms'] = mb_substr(trim((string)($_POST['terms'] ?? '')), 0, 600);
    $r['mode'] = ($_POST['mode'] ?? '') === 'unlimited' ? 'unlimited' : 'conditions';
    $combo = [];
    foreach ((array)($_POST['comboId'] ?? []) as $i => $pid) {
        $pid = (string)$pid; $q = max(1, (int)(($_POST['comboQty'] ?? [])[$i] ?? 1));
        if ($pid !== '') $combo[] = ['id' => $pid, 'qty' => $q];
    }
    $r['combo'] = $combo;
    return $r;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) fsBack($tab, 'err', 'Session expired. Please try again.');
    $act = (string)($_POST['act'] ?? '');
    $d = loadShippingOffers();

    if ($act === 'membership') {
        foreach (['silver', 'gold'] as $k) {
            if (($_POST['tier'] ?? '') !== $k) continue;
            $r = fsReadRule($d['membership'][$k]);
            $r['enabled'] = !empty($_POST['enabled']);
            if ($r['enabled'] && $guardOn && ($miss = shipMissingCostProducts($r))) fsBack('membership', 'err', 'Cannot switch ON while the profit guard is ON: cost data is missing for ' . count($miss) . ' product(s) — ' . implode(', ', array_slice($miss, 0, 6)) . (count($miss) > 6 ? ' …' : '') . '. Add landed cost in Products & Prices.');
            $r['updatedAt'] = date('c');
            $d['membership'][$k] = $r;
            saveShippingOffers($d);
            fsBack('membership', 'ok', ($k === 'gold' ? 'Gold Shine' : 'Silver Shine') . ' shipping benefit saved — ' . ($r['enabled'] ? 'ON.' : 'OFF.'));
        }
    }

    if ($act === 'save') {
        $id = (string)($_POST['id'] ?? '');
        $idx = -1;
        foreach ($d['campaigns'] as $i => $c) if (($c['id'] ?? '') === $id) $idx = $i;
        $c = $idx >= 0 ? $d['campaigns'][$idx] : ['id' => 'FS-' . strtoupper(bin2hex(random_bytes(4))), 'status' => 'draft', 'usageCount' => 0, 'createdAt' => date('c')];
        $c = fsReadRule($c);
        $c['name'] = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 80);
        $c['type'] = array_key_exists($_POST['type'] ?? '', $types) ? $_POST['type'] : 'custom';
        $c['audience'] = array_key_exists($_POST['audience'] ?? '', $audiences) ? $_POST['audience'] : 'all';
        $c['banner'] = mb_substr(trim((string)($_POST['banner'] ?? '')), 0, 120);
        // Part 2 §03: optional campaign creative (desktop + mobile), alt text — code/terms stay as real text outside the image
        $c['imageAlt'] = mb_substr(trim(strip_tags((string)($_POST['imageAlt'] ?? ''))), 0, 160);
        foreach (['imageDesktop' => 'Desktop image', 'imageMobile' => 'Mobile image'] as $ik => $il) {
            if (!empty($_POST[$ik . '_remove'])) $c[$ik] = '';
            $f = $_FILES[$ik] ?? null;
            if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
            $up = handleSecureImageUpload($f, 'offers', 'ship');
            if (!$up['ok']) fsBack('campaigns', 'err', $il . ': ' . $up['error'], $idx >= 0 ? '&edit=' . urlencode($id) : '&new=1');
            $c[$ik] = $up['relativePath'];
        }
        $c['updatedAt'] = date('c');
        if ($c['name'] === '') fsBack('campaigns', 'err', 'Please give the campaign a name.', $idx >= 0 ? '&edit=' . urlencode($id) : '&new=1');
        if ($c['type'] === 'combo' && !$c['combo']) fsBack('campaigns', 'err', 'A combo campaign needs at least one product in the combo.', '&edit=' . urlencode($c['id']));
        if (!$c['noExpiry'] && $c['endAt'] !== '' && $c['startAt'] !== '' && strtotime($c['endAt']) <= strtotime($c['startAt'])) fsBack('campaigns', 'err', 'End time must be after the start time.', '&edit=' . urlencode($c['id']));
        if ($idx >= 0) $d['campaigns'][$idx] = $c; else $d['campaigns'][] = $c;
        saveShippingOffers($d);
        fsBack('campaigns', 'ok', 'Campaign saved as ' . strtoupper($c['status']) . '.', '&preview=' . urlencode($c['id']));
    }

    if (in_array($act, ['publish', 'pause', 'draft', 'delete'], true)) {
        $id = (string)($_POST['id'] ?? '');
        foreach ($d['campaigns'] as $i => &$c) {
            if (($c['id'] ?? '') !== $id) continue;
            if ($act === 'delete') { array_splice($d['campaigns'], $i, 1); break; }
            if ($act === 'publish' && $guardOn && ($miss = shipMissingCostProducts($c))) fsBack('campaigns', 'err', 'Cannot publish while the profit guard is ON: cost data is missing for ' . count($miss) . ' product(s) — ' . implode(', ', array_slice($miss, 0, 6)) . (count($miss) > 6 ? ' …' : '') . '. Add landed cost in Products & Prices.');
            $c['status'] = ['publish' => 'published', 'pause' => 'paused', 'draft' => 'draft'][$act];
            $c['updatedAt'] = date('c');
        }
        unset($c);
        saveShippingOffers($d);
        fsBack('campaigns', 'ok', $act === 'delete' ? 'Campaign deleted.' : 'Campaign is now ' . strtoupper(['publish' => 'published', 'pause' => 'paused', 'draft' => 'draft'][$act]) . '.');
    }
    fsBack($tab, 'err', 'Unknown action.');
}

$flash = $_SESSION['fs_flash'] ?? null; unset($_SESSION['fs_flash']);
$d = loadShippingOffers();
$csrf = getCsrfToken();
$now = time();
$editing = null;
if (!empty($_GET['new'])) $editing = ['id' => '', 'name' => '', 'type' => 'buy_qty', 'audience' => 'all', 'status' => 'draft', 'priority' => 10, 'noExpiry' => false, 'mode' => 'conditions', 'minQty' => 2];
foreach ($d['campaigns'] as $c) if (($c['id'] ?? '') === ($_GET['edit'] ?? '')) $editing = $c;
$istFmt = fn($v) => $v ? shipUtcToIst($v, 'd M Y, h:i A') . ' IST' : '—';

renderMainAdminHeader('Free Shipping', 'free_shipping', $admin);

/** Condition fields shared by both tabs. */
function fsConditionFields(array $r, array $products, array $categories, array $couriers): void { ?>
  <div class="fs-grid">
    <label>Mode
      <select class="adm-input" name="mode">
        <option value="conditions" <?php echo ($r['mode'] ?? 'conditions') !== 'unlimited' ? 'selected' : ''; ?>>Only when the conditions below are met</option>
        <option value="unlimited" <?php echo ($r['mode'] ?? '') === 'unlimited' ? 'selected' : ''; ?>>Unlimited — every eligible order (even one soap)</option>
      </select></label>
    <label>Minimum quantity of eligible products<input class="adm-input" type="number" min="0" name="minQty" value="<?php echo (int)($r['minQty'] ?? 0); ?>"><small>e.g. 2, 4 or 5 soaps · 0 = no minimum</small></label>
    <label>Minimum spend on eligible products (₹)<input class="adm-input" type="number" min="0" step="1" name="minSpend" value="<?php echo e((string)($r['minSpend'] ?? 0)); ?>"><small>0 = no minimum</small></label>
    <label>Maximum shipping subsidy (₹)<input class="adm-input" type="number" min="0" step="1" name="subsidyCap" value="<?php echo e((string)($r['subsidyCap'] ?? 0)); ?>"><small>0 = full courier charge</small></label>
    <label>Usage limit (orders)<input class="adm-input" type="number" min="0" name="usageLimit" value="<?php echo (int)($r['usageLimit'] ?? 0); ?>"><small>0 = no limit · used so far: <?php echo (int)($r['usageCount'] ?? 0); ?></small></label>
    <label>Priority<input class="adm-input" type="number" min="0" max="999" name="priority" value="<?php echo (int)($r['priority'] ?? 10); ?>"><small>Higher wins when two rules match — shipping is never discounted twice</small></label>
    <label>Start (IST)<input class="adm-input" type="datetime-local" name="startAt" value="<?php echo e(shipUtcToIst((string)($r['startAt'] ?? ''))); ?>"><small>Empty = from publishing</small></label>
    <label>End (IST)<input class="adm-input" type="datetime-local" name="endAt" value="<?php echo e(shipUtcToIst((string)($r['endAt'] ?? ''))); ?>"><span class="fs-check"><input type="checkbox" name="noExpiry" value="1" <?php echo !empty($r['noExpiry']) ? 'checked' : ''; ?>> No expiry</span></label>
    <label>PIN codes (optional)<input class="adm-input" name="pinPrefixes" value="<?php echo e(implode(', ', (array)($r['pinPrefixes'] ?? []))); ?>" placeholder="e.g. 600, 641001"><small>Full PIN or starting digits · empty = every serviceable PIN</small></label>
  </div>
  <div class="fs-grid fs-grid--2">
    <label>Eligible products <small>(none picked = all products)</small>
      <select class="adm-input fs-multi" name="productIds[]" multiple size="7">
        <?php foreach ($products as $p): ?><option value="<?php echo e($p['id']); ?>" <?php echo in_array($p['id'], (array)($r['productIds'] ?? []), true) ? 'selected' : ''; ?>><?php echo e($p['name'] ?? $p['id']); ?></option><?php endforeach; ?>
      </select></label>
    <label>Eligible categories <small>(e.g. soaps)</small>
      <select class="adm-input fs-multi" name="categoryIds[]" multiple size="7">
        <?php foreach ($categories as $c): ?><option value="<?php echo e($c['id'] ?? ''); ?>" <?php echo in_array($c['id'] ?? '', (array)($r['categoryIds'] ?? []), true) ? 'selected' : ''; ?>><?php echo e($c['name'] ?? $c['id'] ?? ''); ?></option><?php endforeach; ?>
      </select></label>
  </div>
  <div class="fs-grid fs-grid--2">
    <fieldset class="fs-box"><legend>Couriers <small>(none ticked = all couriers)</small></legend>
      <?php foreach ($couriers as $cid => $cn): ?><label class="fs-check"><input type="checkbox" name="couriers[]" value="<?php echo e($cid); ?>" <?php echo in_array($cid, (array)($r['couriers'] ?? []), true) ? 'checked' : ''; ?>> <?php echo e($cn); ?></label><?php endforeach; ?>
    </fieldset>
    <fieldset class="fs-box"><legend>Exact combo <small>(every product with at least this quantity)</small></legend>
      <?php $combo = array_values((array)($r['combo'] ?? [])); for ($i = 0; $i < 4; $i++): $cl = $combo[$i] ?? ['id' => '', 'qty' => 1]; ?>
        <div class="fs-combo"><select class="adm-input" name="comboId[]"><option value="">—</option><?php foreach ($products as $p): ?><option value="<?php echo e($p['id']); ?>" <?php echo $cl['id'] === $p['id'] ? 'selected' : ''; ?>><?php echo e($p['name'] ?? $p['id']); ?></option><?php endforeach; ?></select><input class="adm-input" type="number" min="1" name="comboQty[]" value="<?php echo (int)$cl['qty']; ?>" aria-label="Quantity"></div>
      <?php endfor; ?>
    </fieldset>
  </div>
  <label class="fs-full">Terms shown to customers<textarea class="adm-input" name="terms" rows="2" maxlength="600"><?php echo e((string)($r['terms'] ?? '')); ?></textarea></label>
<?php }
?>
<style>
.fs-tabs{display:flex;gap:.4rem;margin:0 0 1rem;flex-wrap:wrap}.fs-tabs a{padding:.5rem 1rem;border-radius:999px;border:1px solid #dfe8e3;text-decoration:none;color:#103D30;font-weight:700;background:#fff}.fs-tabs a.is-on{background:#103D30;color:#fff;border-color:#103D30}
.fs-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;margin:.8rem 0}.fs-grid--2{grid-template-columns:repeat(auto-fit,minmax(300px,1fr))}
.fs-grid label,.fs-full{display:grid;gap:4px;font-weight:600;font-size:13.5px;color:#103D30}.fs-grid small,.fs-full small{font-weight:500;color:#7a8781;font-size:12px}
.fs-full{margin:.6rem 0}.fs-multi{min-height:150px}.fs-box{border:1px solid #e3ebe6;border-radius:12px;padding:.6rem .9rem}.fs-box legend{font-weight:700;font-size:13.5px;color:#103D30;padding:0 .3rem}
.fs-grid .fs-check,.fs-check{display:flex !important;flex-direction:row;align-items:center;gap:8px;font-weight:500;font-size:13px;margin:.25rem 0}.fs-check input{width:auto !important;height:auto;margin:0;flex:none}.fs-combo{display:grid;grid-template-columns:1fr 80px;gap:6px;margin:.25rem 0}
.fs-st{display:inline-block;padding:2px 10px;border-radius:999px;font-size:11.5px;font-weight:800;text-transform:uppercase}.fs-st--published{background:#dcfce7;color:#166534}.fs-st--draft{background:#eef2f0;color:#4b5a53}.fs-st--paused{background:#fef3c7;color:#92400e}.fs-st--expired{background:#fde2e2;color:#b91c1c}
.fs-actions{display:flex;gap:.35rem;flex-wrap:wrap}.fs-actions form{margin:0}.fs-note{color:#5f6d66;font-size:13.5px;line-height:1.55}
.fs-preview{display:flex;gap:1rem;align-items:center;padding:1rem 1.2rem;border-radius:16px;background:linear-gradient(135deg,#fdf6e9,#f1f7f2);border:1px solid #e8dcc2;max-width:560px}.fs-preview b{display:block;color:#103D30;font-size:16px}.fs-preview span{color:#5f6d66;font-size:13px}.fs-preview i{font-style:normal;font-size:26px}
.fs-tier{border-left:5px solid #9ca3af}.fs-tier.is-on{border-left-color:#16a34a}
</style>

<?php if ($flash): ?><div class="adm-alert adm-alert--<?php echo $flash[0] === 'ok' ? 'ok' : 'err'; ?>" role="status"><?php echo e($flash[1]); ?></div><?php endif; ?>

<nav class="fs-tabs">
  <a href="free-shipping.php" class="<?php echo $tab === 'campaigns' ? 'is-on' : ''; ?>">Offers → Free Shipping Campaigns</a>
  <a href="free-shipping.php?tab=membership" class="<?php echo $tab === 'membership' ? 'is-on' : ''; ?>">Rewards → Membership Shipping Benefits</a>
</nav>

<?php if ($tab === 'campaigns'): ?>
<div class="adm-card">
  <div style="display:flex;justify-content:space-between;gap:1rem;flex-wrap:wrap;align-items:flex-start">
    <div><h2 style="margin:0">Free Shipping Campaigns</h2>
    <p class="fs-note">Examples: buy 2 soaps → free courier · buy 4 soaps → free courier · six-item combo → free courier · one-day free courier · festival offer. A new campaign is saved as <b>Draft</b>; it reaches customers only after you press <b>Publish</b>. Published campaigns appear on the Offers page automatically and disappear when they expire, are paused or reach their usage limit. The normal courier charge is calculated first (ml → g, 700 g slab and courier rates unchanged); the subsidy is then taken off once.<?php if ($guardOn): ?> <b>Profit guard is ON</b> — a campaign can be published only when every product it covers has cost data.<?php endif; ?></p></div>
    <a class="adm-btn adm-btn--primary" href="free-shipping.php?new=1">+ New campaign</a>
  </div>

  <?php if (!$d['campaigns']): ?>
    <p class="stk-empty" style="padding:1rem;border-radius:12px;background:#f6faf8;color:#5f6d66;text-align:center">No free shipping campaigns yet. Customers pay the normal courier charge.</p>
  <?php else: ?>
  <div class="adm-table-wrap"><table class="adm-table">
    <thead><tr><th>Campaign</th><th>Status</th><th>Condition</th><th>Dates (IST)</th><th>Used</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($d['campaigns'] as $c):
      $st = $c['status'] ?? 'draft';
      if ($st === 'published' && empty($c['noExpiry']) && !empty($c['endAt']) && strtotime($c['endAt']) <= $now) $st = 'expired';
      $cond = ($c['mode'] ?? '') === 'unlimited' ? 'Every eligible order' : (trim(((int)($c['minQty'] ?? 0) ? 'Min ' . (int)$c['minQty'] . ' items' : '') . ((float)($c['minSpend'] ?? 0) ? ' · Min ₹' . number_format((float)$c['minSpend']) : '') . (!empty($c['combo']) ? ' · Combo' : ''), ' ·') ?: 'Every eligible order'); ?>
      <tr>
        <td><b><?php echo e($c['name'] ?? ''); ?></b><br><small><?php echo e($types[$c['type'] ?? 'custom'] ?? ''); ?> · <?php echo e($audiences[$c['audience'] ?? 'all'] ?? ''); ?> · priority <?php echo (int)($c['priority'] ?? 10); ?></small></td>
        <td><span class="fs-st fs-st--<?php echo e($st); ?>"><?php echo e($st); ?></span></td>
        <td><?php echo e($cond); ?><?php echo (float)($c['subsidyCap'] ?? 0) ? '<br><small>up to ₹' . e((string)$c['subsidyCap']) . '</small>' : ''; ?></td>
        <td><small><?php echo e($istFmt($c['startAt'] ?? '')); ?><br>→ <?php echo !empty($c['noExpiry']) ? 'No expiry' : e($istFmt($c['endAt'] ?? '')); ?></small></td>
        <td><?php echo (int)($c['usageCount'] ?? 0); ?><?php echo (int)($c['usageLimit'] ?? 0) ? ' / ' . (int)$c['usageLimit'] : ''; ?></td>
        <td><div class="fs-actions">
          <a class="adm-btn adm-btn--ghost adm-btn--sm" href="free-shipping.php?edit=<?php echo urlencode($c['id']); ?>">Edit</a>
          <a class="adm-btn adm-btn--ghost adm-btn--sm" href="free-shipping.php?preview=<?php echo urlencode($c['id']); ?>">Preview</a>
          <?php foreach (($c['status'] ?? 'draft') === 'published' ? ['pause' => 'Pause'] : ['publish' => 'Publish'] as $a => $l): ?>
          <form method="post"><input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="act" value="<?php echo $a; ?>"><input type="hidden" name="id" value="<?php echo e($c['id']); ?>"><button class="adm-btn adm-btn--<?php echo $a === 'publish' ? 'primary' : 'ghost'; ?> adm-btn--sm"><?php echo $l; ?></button></form>
          <?php endforeach; ?>
          <form method="post" onsubmit="return confirm('Delete this campaign?');"><input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?php echo e($c['id']); ?>"><button class="adm-btn adm-btn--ghost adm-btn--sm">Delete</button></form>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>

<?php foreach ($d['campaigns'] as $c): if (($c['id'] ?? '') !== ($_GET['preview'] ?? '')) continue; ?>
<div class="adm-card">
  <h2>Preview — how it appears on the Offers page</h2>
  <div class="fs-preview"><i aria-hidden="true">🚚</i><div><b><?php echo e(($c['banner'] ?? '') ?: ($c['name'] ?? '')); ?></b><span><?php echo e(($c['terms'] ?? '') ?: 'Free shipping on eligible orders.'); ?></span><?php if (empty($c['noExpiry']) && !empty($c['endAt'])): ?><span> · Ends <?php echo e($istFmt($c['endAt'])); ?></span><?php endif; ?></div></div>
  <p class="fs-note" style="margin-top:.6rem">Status: <b><?php echo e(strtoupper($c['status'] ?? 'draft')); ?></b><?php echo ($c['status'] ?? 'draft') !== 'published' ? ' — customers do not see it until you publish.' : '.'; ?></p>
</div>
<?php endforeach; ?>

<?php if ($editing !== null): ?>
<form method="post" class="adm-card" enctype="multipart/form-data">
  <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="act" value="save"><input type="hidden" name="id" value="<?php echo e($editing['id']); ?>">
  <h2><?php echo $editing['id'] ? 'Edit campaign' : 'New campaign (saved as Draft)'; ?></h2>
  <div class="fs-grid">
    <label>Campaign name<input class="adm-input" name="name" maxlength="80" required value="<?php echo e($editing['name'] ?? ''); ?>" placeholder="e.g. Buy 4 soaps — free courier"></label>
    <label>Type<select class="adm-input" name="type"><?php foreach ($types as $k => $l): ?><option value="<?php echo $k; ?>" <?php echo ($editing['type'] ?? '') === $k ? 'selected' : ''; ?>><?php echo e($l); ?></option><?php endforeach; ?></select></label>
    <label>Audience<select class="adm-input" name="audience"><?php foreach ($audiences as $k => $l): ?><option value="<?php echo $k; ?>" <?php echo ($editing['audience'] ?? 'all') === $k ? 'selected' : ''; ?>><?php echo e($l); ?></option><?php endforeach; ?></select></label>
    <label>Banner text (Offers page)<input class="adm-input" name="banner" maxlength="120" value="<?php echo e($editing['banner'] ?? ''); ?>" placeholder="e.g. Free courier on any 4 soaps"></label>
  </div>
  <fieldset class="of-creative" style="margin:14px 0;border:1px solid #e5dcc8;border-radius:12px;padding:12px 14px">
    <legend style="font-weight:800;padding:0 6px">Campaign image (Offers page) — optional</legend>
    <p class="adm-hint" style="margin:0 0 8px">JPG, PNG or WebP up to 5 MB. Suggested desktop 1920 × 600 px, mobile 1080 × 1350 px. Terms stay as real text below the image.</p>
    <div class="fs-grid">
    <?php foreach (['imageDesktop' => 'Desktop image', 'imageMobile' => 'Mobile image'] as $ik => $il): $cur = (string)($editing[$ik] ?? ''); ?>
      <label><?php echo $il; ?><input class="adm-input" type="file" name="<?php echo $ik; ?>" accept="image/jpeg,image/png,image/webp">
        <?php if ($cur !== ''): ?><span style="display:flex;align-items:center;gap:8px;margin-top:6px"><img src="../<?php echo e($cur); ?>" alt="" style="width:90px;height:50px;object-fit:cover;border-radius:6px"><span><input type="checkbox" name="<?php echo $ik; ?>_remove" value="1"> Remove</span></span><?php endif; ?>
      </label>
    <?php endforeach; ?>
      <label>Image alt text<input class="adm-input" name="imageAlt" maxlength="160" value="<?php echo e($editing['imageAlt'] ?? ''); ?>" placeholder="Describe the image for screen readers"></label>
    </div>
  </fieldset>
  <?php fsConditionFields($editing, $products, $categories, $couriers); ?>
  <button class="adm-btn adm-btn--primary">Save campaign</button>
  <a class="adm-btn adm-btn--ghost" href="free-shipping.php">Cancel</a>
</form>
<?php endif; ?>

<?php else: ?>
<div class="adm-card">
  <h2 style="margin-top:0">Membership Shipping Benefits</h2>
  <p class="fs-note">Free shipping for Silver Shine and Gold Shine members. Each has its own switch and both are <b>OFF at launch</b>. Turning Gold ON does not change Silver. Unlimited mode covers every eligible order, even one soap. When OFF, members pay the normal courier charge. Only one shipping subsidy is ever applied to an order (the higher-priority rule wins).<?php if ($guardOn): ?> <b>Profit guard is ON</b> — a benefit can be switched on only when the products it covers have cost data.<?php endif; ?></p>
</div>
<?php foreach (['silver' => 'Silver Shine', 'gold' => 'Gold Shine'] as $k => $label): $r = $d['membership'][$k]; ?>
<form method="post" class="adm-card fs-tier <?php echo !empty($r['enabled']) ? 'is-on' : ''; ?>">
  <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="act" value="membership"><input type="hidden" name="tier" value="<?php echo $k; ?>">
  <h2 style="margin-top:0"><?php echo e($label); ?> — free shipping <span class="fs-st fs-st--<?php echo !empty($r['enabled']) ? 'published' : 'draft'; ?>"><?php echo !empty($r['enabled']) ? 'ON' : 'OFF'; ?></span></h2>
  <label class="fs-check" style="font-weight:700;font-size:14px"><input type="checkbox" name="enabled" value="1" <?php echo !empty($r['enabled']) ? 'checked' : ''; ?>> <?php echo e($label); ?> free shipping is ON</label>
  <?php fsConditionFields($r, $products, $categories, $couriers); ?>
  <button class="adm-btn adm-btn--primary">Save <?php echo e($label); ?></button>
</form>
<?php endforeach; ?>
<?php endif; ?>

<?php renderMainAdminFooter(); ?>
