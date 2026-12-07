<?php
/**
 * SHINE REWARDS MANAGEMENT — Main Admin
 * Tabs: Dashboard · Program settings · Membership · Customers & ledger · Orders & claims · Reports · Content · Notifications · Access · Audit log
 * Permissions: Owner = everything · Staff = view + manual adjustments · View only = read
 * Settings are versioned with an effective date; credited points are never silently changed.
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/../backend/lib/rewards.php';
$admin = requireMainAdminPage();

/* ---------- permissions ---------- */
$admins = getStorage('admins', []);
function rwRoleOf(array $a, array $admins): string {
    foreach ($admins as $x) if (($x['id'] ?? '') === ($a['id'] ?? '')) $a = $x;
    if (!empty($a['rewardsRole'])) return $a['rewardsRole'];
    $first = $admins[0]['id'] ?? '';
    return (($a['id'] ?? '') === $first) ? 'owner' : 'view';
}
$role = rwRoleOf($admin, $admins);
$isOwner = $role === 'owner';
$canAdjust = $isOwner || $role === 'staff';
$actor = ($admin['name'] ?? 'Admin') . ' <' . ($admin['email'] ?? '') . '>';

$tab = preg_replace('/[^a-z]/', '', $_GET['tab'] ?? 'dashboard') ?: 'dashboard';
$flash = $_SESSION['rw_flash'] ?? null; unset($_SESSION['rw_flash']);
function rwBack(string $tab, string $type, string $msg, string $extra = '') { $_SESSION['rw_flash'] = [$type, $msg]; header('Location: rewards.php?tab=' . $tab . $extra); exit; }

$cur = rewardsSettings();
$clean = function (array $s) { unset($s['_version'], $s['_launchedAt']); return $s; };

/* ---------- CSV export ---------- */
if (($_GET['export'] ?? '') === 'csv') {
    $from = strtotime(($_GET['from'] ?? date('Y-m-01')) . ' 00:00:00');
    $to = strtotime(($_GET['to'] ?? date('Y-m-d')) . ' 23:59:59');
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="shine-rewards-' . date('Ymd', $from) . '-' . date('Ymd', $to) . '.csv"');
    $out = fopen('php://output', 'w');
    fputcsv($out, ['Date', 'Entry ID', 'Event ID', 'Rule version', 'Customer ID', 'Type', 'Status', 'Points', 'Rate (pts/100)', 'Value (INR)', 'Order ID', 'Expires', 'Actor', 'Note']);
    foreach (getStorage('rewards_ledger', []) as $e) {
        $t = strtotime($e['creditedAt'] ?? $e['createdAt']);
        if ($t < $from || $t > $to) continue;
        fputcsv($out, [date('Y-m-d H:i', $t), $e['id'], $e['eventId'] ?? ($e['key'] ?? ''), $e['ruleVersion'] ?? '', $e['customerId'], $e['type'], $e['status'], $e['points'], $e['rate'] ?? '', round(abs($e['points']) * ($e['pointValue'] ?? $cur['pointValue']), 2), $e['orderId'] ?? '', isset($e['expiresAt']) ? date('Y-m-d', strtotime($e['expiresAt'])) : '', $e['actor'] ?? '', $e['note'] ?? '']);
    }
    fclose($out);
    exit;
}

/* ---------- POST actions ---------- */
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) rwBack($tab, 'err', 'Invalid security token. Please try again.');
    $act = $_POST['act'] ?? '';

    if ($act === 'sync') { $r = rewardsSync(); rewardsAudit($actor, 'sync', 'Manual sync — ' . $r['changes'] . ' change(s)'); rwBack($tab, 'ok', 'Rewards updated: ' . $r['changes'] . ' change(s).'); }

    if ($act === 'adjust') {
        if (!$canAdjust) rwBack($tab, 'err', 'You do not have permission to adjust points.');
        $cid = trim($_POST['customerId'] ?? '');
        $pts = (int)($_POST['points'] ?? 0) * (($_POST['direction'] ?? 'add') === 'deduct' ? -1 : 1);
        if (empty($_POST['confirm'])) rwBack('customers', 'err', 'Please tick the confirmation box.', '&cid=' . urlencode($cid));
        $r = rewardsManualAdjust($cid, $pts, trim($_POST['reason'] ?? ''), trim($_POST['orderRef'] ?? ''), $actor);
        rwBack('customers', $r['ok'] ? 'ok' : 'err', $r['ok'] ? 'Adjustment saved and logged.' : $r['error'], '&cid=' . urlencode($cid));
    }

    if ($act === 'tier') {
        $cid = trim($_POST['customerId'] ?? '');
        if (!$isOwner) rwBack('customers', 'err', 'Only the owner can change a customer\'s tier.', '&cid=' . urlencode($cid));
        if (empty($_POST['confirm'])) rwBack('customers', 'err', 'Please tick the confirmation box.', '&cid=' . urlencode($cid));
        $r = rewardsSetTier($cid, (string)($_POST['tier'] ?? ''), (int)($_POST['days'] ?? 0), trim($_POST['reason'] ?? ''), $actor);
        rwBack('customers', $r['ok'] ? 'ok' : 'err', $r['ok'] ? 'Tier change saved and logged.' : $r['error'], '&cid=' . urlencode($cid));
    }

    if (in_array($act, ['settings', 'membership', 'content', 'notifications'], true)) {
        if (!$isOwner) rwBack($tab, 'err', 'Only the owner can change Shine Rewards settings.');
        $new = $clean($cur);
        $num = function ($k, $min = 0) use (&$new) { if (isset($_POST[$k])) $new[$k] = max($min, (float)$_POST[$k]); };
        $int = function ($k, $min = 0) use (&$new) { if (isset($_POST[$k])) $new[$k] = max($min, (int)$_POST[$k]); };
        if ($act === 'settings') {
            foreach (['programEnabled', 'earningEnabled', 'redemptionEnabled', 'welcomeExistingCustomers'] as $b) $new[$b] = !empty($_POST[$b]);
            $int('welcomePoints'); $num('pointValue', 0.01); $int('earnPer100'); $num('minOrder'); $int('minRedeemPoints', 1);
            $num('maxRedeemPercent'); $new['maxRedeemPercent'] = min(100, $new['maxRedeemPercent']);
            $int('validityDays', 1); $int('returnWindowDays'); $int('pendingPaymentReleaseMinutes', 10);
        } elseif ($act === 'membership') {
            $new['tiersEnabled'] = !empty($_POST['tiersEnabled']);
            $num('silverThreshold'); $num('goldThreshold'); $int('membershipValidityDays', 1);
            // Final report §23: tier discounts (on current selling price) + common earning rate for every tier
            $num('silverDiscountPercent'); $num('goldDiscountPercent');
            $new['silverDiscountPercent'] = min(90, $new['silverDiscountPercent']); $new['goldDiscountPercent'] = min(90, $new['goldDiscountPercent']);
            $new['silverEarnPer100'] = $new['goldEarnPer100'] = (int)$new['earnPer100'];
            $new['memberDiscountStacking'] = !empty($_POST['memberDiscountStacking']);
            // §19 profit guard
            $new['profitGuardEnabled'] = !empty($_POST['profitGuardEnabled']);
            $num('paymentFeePercent'); $num('minContributionPercent');
            foreach (['memberBenefits', 'silverBenefits', 'goldBenefits'] as $k) $new[$k] = trim((string)($_POST[$k] ?? ''));
            if ($new['goldThreshold'] <= $new['silverThreshold']) rwBack($tab, 'err', 'Gold threshold must be higher than Silver.');
        } elseif ($act === 'content') {
            $c = $new['content'];
            $c['homepageVisible'] = !empty($_POST['homepageVisible']);
            foreach (['stripTitle', 'stripTagline', 'ctaText', 'ctaTextLoggedIn', 'terms'] as $k) $c[$k] = trim((string)($_POST[$k] ?? ''));
            $faq = [];
            foreach ((array)($_POST['faq_q'] ?? []) as $i => $q) { $q = trim($q); $a = trim($_POST['faq_a'][$i] ?? ''); if ($q !== '' && $a !== '') $faq[] = ['q' => $q, 'a' => $a]; }
            $c['faq'] = $faq;
            $new['content'] = $c;
        } elseif ($act === 'notifications') {
            foreach ($new['notifications'] as $k => $t) { $new['notifications'][$k] = ['enabled' => !empty($_POST['n_' . $k . '_on']), 'text' => trim((string)($_POST['n_' . $k . '_text'] ?? $t['text']))]; }
        }
        $eff = trim($_POST['effectiveFrom'] ?? '');
        $effTs = $eff !== '' ? strtotime($eff) : time();
        if (!$effTs || $effTs < time() - 120) $effTs = time();
        $note = trim($_POST['note'] ?? '');
        // Preview & confirm step for program / membership rules
        if (in_array($act, ['settings', 'membership'], true) && empty($_POST['confirmed'])) {
            $_SESSION['rw_preview'] = ['act' => $act, 'new' => $new, 'effectiveFrom' => date('c', $effTs), 'note' => $note];
            header('Location: rewards.php?tab=' . $tab . '&preview=1'); exit;
        }
        rewardsSaveSettingsVersion($new, date('c', $effTs), $actor, $note ?: ucfirst($act) . ' updated');
        unset($_SESSION['rw_preview']);
        rwBack($tab, 'ok', 'Saved as a new settings version, effective ' . date('d M Y, h:i A', $effTs) . '. Points already credited are not changed.');
    }
    if ($act === 'confirm_preview') {
        if (!$isOwner) rwBack($tab, 'err', 'Only the owner can change Shine Rewards settings.');
        $p = $_SESSION['rw_preview'] ?? null;
        if (!$p) rwBack($tab, 'err', 'Nothing to confirm. Please submit the form again.');
        rewardsSaveSettingsVersion($p['new'], $p['effectiveFrom'], $actor, $p['note'] ?: ucfirst($p['act']) . ' updated');
        unset($_SESSION['rw_preview']);
        rwBack($tab, 'ok', 'Confirmed. New settings version effective ' . date('d M Y, h:i A', strtotime($p['effectiveFrom'])) . '.');
    }
    if ($act === 'cancel_preview') { unset($_SESSION['rw_preview']); rwBack($tab, 'ok', 'Changes discarded.'); }

    if ($act === 'access') {
        if (!$isOwner) rwBack($tab, 'err', 'Only the owner can change access.');
        $list = getStorage('admins', []);
        foreach ($list as $i => $a) {
            if (($a['id'] ?? '') === ($admin['id'] ?? '')) continue; // owner cannot demote themself here
            $r = $_POST['role'][$a['id']] ?? null;
            if (in_array($r, ['owner', 'staff', 'view'], true) && ($a['rewardsRole'] ?? '') !== $r) { $list[$i]['rewardsRole'] = $r; rewardsAudit($actor, 'access', 'Set ' . ($a['email'] ?? $a['id']) . ' → ' . $r); }
        }
        saveStorage('admins', $list);
        rwBack($tab, 'ok', 'Access updated.');
    }
}

/* ---------- data ---------- */
rewardsSync();
$cur = rewardsSettings();
$ledger = getStorage('rewards_ledger', []);
$customers = getStorage('customers', []);
$custMap = []; foreach ($customers as $c) $custMap[$c['id']] = $c;
$members = getStorage('rewards_members', []);
$orders = getStorage('orders', []);
$ordMap = []; foreach ($orders as $o) $ordMap[$o['orderId']] = $o;
$pv = (float)$cur['pointValue'];
$money = function ($v) { return '₹' . number_format((float)$v, 2); };
$fmt = function ($n) { return number_format((int)$n); };
$dt = function ($iso) { return $iso ? date('d M Y', strtotime($iso)) : '—'; };

renderMainAdminHeader('Shine Rewards Management', 'rewards', $admin);
$tabs = ['dashboard' => 'Dashboard', 'settings' => 'Program settings', 'membership' => 'Membership', 'customers' => 'Customers & ledger', 'orders' => 'Orders & claims', 'reports' => 'Reports', 'content' => 'Content', 'notifications' => 'Notifications', 'access' => 'Access', 'audit' => 'Audit log'];
$csrf = getCsrfToken();
?>
<style>
.rw-tabs{display:flex;flex-wrap:wrap;gap:.4rem;margin:0 0 1rem}
.rw-tabs a{padding:.5rem .9rem;border-radius:999px;border:1px solid #d9e2dc;background:#fff;color:#103D30;font-weight:700;font-size:.85rem;text-decoration:none}
.rw-tabs a.is-on{background:#103D30;color:#E6C77E;border-color:#103D30}
.rw-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(230px,1fr));gap:.9rem}
.rw-field{display:grid;gap:.3rem;font-weight:700;font-size:.85rem;color:#33443c}
.rw-field small{font-weight:500;color:#6b7a72}
.rw-check{display:flex;gap:.5rem;align-items:center;font-weight:700;font-size:.9rem}
.rw-note{color:#5f6d66;font-size:.88rem;line-height:1.55}
.rw-role{display:inline-block;padding:.25rem .6rem;border-radius:999px;background:#103D30;color:#E6C77E;font-size:.75rem;font-weight:800;letter-spacing:.05em;text-transform:uppercase}
.rw-diff td.old{color:#9a3412;text-decoration:line-through}.rw-diff td.new{color:#166534;font-weight:800}
.rw-pos{color:#166534;font-weight:800}.rw-neg{color:#b42318;font-weight:800}
.rw-faq-row{display:grid;grid-template-columns:1fr 2fr;gap:.5rem;margin-bottom:.5rem}
@media(max-width:700px){.rw-faq-row{grid-template-columns:1fr}}
</style>
<?php if ($flash): ?><div class="adm-alert adm-alert--<?php echo $flash[0] === 'ok' ? 'ok' : 'err'; ?>"><?php echo e($flash[1]); ?></div><?php endif; ?>
<div class="adm-card" style="padding-bottom:.6rem">
  <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap">
    <div><h2 style="margin:0">Shine Rewards</h2><p class="rw-note" style="margin:.2rem 0 0">Shop • Earn • Redeem • Repeat — settings version <b>v<?php echo (int)$cur['_version']; ?></b> · program <b><?php echo $cur['programEnabled'] ? 'ON' : 'PAUSED'; ?></b> · earning <b><?php echo $cur['earningEnabled'] ? 'ON' : 'OFF'; ?></b> · redemption <b><?php echo $cur['redemptionEnabled'] ? 'ON' : 'OFF'; ?></b> · tiers <b><?php echo $cur['tiersEnabled'] ? 'ON (Silver ' . (float)$cur['silverDiscountPercent'] . '% · Gold ' . (float)$cur['goldDiscountPercent'] . '% off)' : 'OFF'; ?></b></p></div>
    <div style="display:flex;gap:.5rem;align-items:center"><span class="rw-role">Your access: <?php echo e($role); ?></span>
      <form method="post"><input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="act" value="sync"><button class="adm-btn adm-btn--ghost adm-btn--sm">Run daily update now</button></form></div>
  </div>
  <nav class="rw-tabs" style="margin-top:1rem"><?php foreach ($tabs as $k => $v): ?><a href="rewards.php?tab=<?php echo $k; ?>" class="<?php echo $tab === $k ? 'is-on' : ''; ?>"><?php echo e($v); ?></a><?php endforeach; ?></nav>
</div>

<?php
/* ================= PREVIEW ================= */
if (!empty($_GET['preview']) && !empty($_SESSION['rw_preview'])):
    $p = $_SESSION['rw_preview']; $old = $clean($cur);
?>
<div class="adm-card">
  <h2>Preview changes</h2>
  <p class="rw-note">Effective from <b><?php echo e(date('d M Y, h:i A', strtotime($p['effectiveFrom']))); ?></b>. Orders placed before this time keep the old rules; points already credited keep their value and expiry.</p>
  <div class="adm-table-wrap"><table class="adm-table rw-diff"><thead><tr><th>Setting</th><th>Current</th><th>New</th></tr></thead><tbody>
  <?php $n = 0; foreach ($p['new'] as $k => $v): if (is_array($v)) continue; $ov = $old[$k] ?? null; if ($ov == $v) continue; $n++; ?>
    <tr><td><?php echo e($k); ?></td><td class="old"><?php echo e(is_bool($ov) ? ($ov ? 'ON' : 'OFF') : (string)$ov); ?></td><td class="new"><?php echo e(is_bool($v) ? ($v ? 'ON' : 'OFF') : (string)$v); ?></td></tr>
  <?php endforeach; if (!$n): ?><tr><td colspan="3">No value changes (a new version will still be recorded).</td></tr><?php endif; ?>
  </tbody></table></div>
  <div style="display:flex;gap:.6rem;margin-top:1rem">
    <form method="post"><input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="act" value="confirm_preview"><button class="adm-btn adm-btn--primary">Confirm &amp; save version</button></form>
    <form method="post"><input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="act" value="cancel_preview"><button class="adm-btn adm-btn--ghost">Discard</button></form>
  </div>
</div>
<?php endif; ?>

<?php
/* ================= DASHBOARD ================= */
if ($tab === 'dashboard'):
    $tot = ['available' => 0, 'pending' => 0, 'reserved' => 0, 'redeemed' => 0, 'expired' => 0, 'reversed' => 0, 'negative' => 0];
    $exp30 = 0;
    foreach ($customers as $c) { $b = rewardsBalance($c['id'], $ledger); foreach ($tot as $k => $_) $tot[$k] += $b[$k]; }
    foreach ($ledger as $e) if (rewardsIsBatch($e) && $e['remaining'] > 0 && strtotime($e['expiresAt']) - time() <= 30 * 86400 && strtotime($e['expiresAt']) > time()) $exp30 += $e['remaining'];
    $tiers = ['Shine Member' => 0, 'Shine Silver' => 0, 'Shine Gold' => 0];
    foreach ($customers as $c) $tiers[rewardsMember($c['id'], $cur)['tier']]++;
?>
<div class="adm-stats">
  <?php foreach ([['Members', $fmt(count($customers)), 'Member ' . $tiers['Shine Member'] . ' · Silver ' . $tiers['Shine Silver'] . ' · Gold ' . $tiers['Shine Gold']], ['Available points', $fmt($tot['available']), $money($tot['available'] * $pv) . ' outstanding liability'], ['Pending points', $fmt($tot['pending']), $money($tot['pending'] * $pv) . ' if all are credited'], ['Redeemed', $fmt($tot['redeemed']), $money($tot['redeemed'] * $pv) . ' reward cost'], ['Expiring in 30 days', $fmt($exp30), $money($exp30 * $pv)], ['Expired / Reversed', $fmt($tot['expired']) . ' / ' . $fmt($tot['reversed']), 'Negative balances: ' . $fmt($tot['negative']) . ' pts'], ['Reserved at checkout', $fmt($tot['reserved']), 'Awaiting payment']] as $s): ?>
  <div class="adm-stat"><div class="adm-stat__top"><span class="adm-stat__label"><?php echo e($s[0]); ?></span></div><div class="adm-stat__value"><?php echo e($s[1]); ?></div><div class="adm-stat__sub"><?php echo e($s[2]); ?></div></div>
  <?php endforeach; ?>
</div>
<div class="adm-card">
  <h2>Total reward liability</h2>
  <p style="font-size:1.6rem;font-weight:800;color:#103D30;margin:.2rem 0"><?php echo $money(($tot['available'] + $tot['pending']) * $pv); ?></p>
  <p class="rw-note">Available <?php echo $money($tot['available'] * $pv); ?> + pending <?php echo $money($tot['pending'] * $pv); ?>. Last automatic update: <?php echo e(@file_get_contents(STORAGE_DIR . '/rewards_last_sync.txt') ?: '—'); ?>. Points are updated whenever orders change and by the daily job <code>backend/cron/rewards_daily.php</code> (add it to Hostinger → Cron Jobs, once a day).</p>
</div>
<?php endif; ?>

<?php
/* ================= SETTINGS ================= */
if ($tab === 'settings'):
    $ro = $isOwner ? '' : 'disabled';
    $store = rewardsSettingsStore();
?>
<form method="post" class="adm-card">
  <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="act" value="settings">
  <h2>Program settings</h2>
  <p class="rw-note">Changes are saved as a new version with an effective date. Orders keep the rules in force when they were placed. Pausing the program keeps every valid balance safe.</p>
  <div class="rw-grid" style="margin:.8rem 0">
    <?php foreach (['programEnabled' => 'Program enabled', 'earningEnabled' => 'Earning enabled', 'redemptionEnabled' => 'Redemption enabled', 'welcomeExistingCustomers' => 'Welcome points also for customers registered before launch'] as $k => $l): ?>
      <label class="rw-check"><input type="checkbox" name="<?php echo $k; ?>" value="1" <?php echo $cur[$k] ? 'checked' : ''; ?> <?php echo $ro; ?>> <?php echo e($l); ?></label>
    <?php endforeach; ?>
  </div>
  <div class="rw-grid">
    <?php foreach ([['welcomePoints', 'Welcome points', '1', 'One time, verified registration'], ['pointValue', 'Point value (₹)', '0.01', '1 point = ₹'], ['earnPer100', 'Points per ₹100 (Member)', '1', 'Base earn rate'], ['minOrder', 'Minimum product subtotal to redeem (₹)', '1', 'Before redemption, excluding shipping'], ['minRedeemPoints', 'Minimum points to redeem', '1', ''], ['maxRedeemPercent', 'Maximum redemption (% of product subtotal)', '0.1', ''], ['validityDays', 'Points validity (days)', '1', 'From credit date, per batch'], ['returnWindowDays', 'Return / claim period after delivery (days)', '1', 'Points become available after this'], ['pendingPaymentReleaseMinutes', 'Release unpaid reservations after (minutes)', '1', '']] as $f): ?>
      <label class="rw-field"><?php echo e($f[1]); ?><input class="adm-input" type="number" step="<?php echo $f[2]; ?>" min="0" name="<?php echo $f[0]; ?>" value="<?php echo e((string)$cur[$f[0]]); ?>" <?php echo $ro; ?>><?php if ($f[3]): ?><small><?php echo e($f[3]); ?></small><?php endif; ?></label>
    <?php endforeach; ?>
  </div>
  <div class="rw-grid" style="margin-top:1rem">
    <label class="rw-field">Effective from<input class="adm-input" type="datetime-local" name="effectiveFrom" value="<?php echo date('Y-m-d\TH:i'); ?>" <?php echo $ro; ?>><small>Now or a future date/time</small></label>
    <label class="rw-field">Reason / note<input class="adm-input" name="note" maxlength="200" placeholder="Why is this changing?" <?php echo $ro; ?>></label>
  </div>
  <?php if ($isOwner): ?><button class="adm-btn adm-btn--primary" style="margin-top:1rem">Preview changes</button><?php else: ?><p class="rw-note">Only the owner can change settings.</p><?php endif; ?>
</form>
<div class="adm-card">
  <h2>Version history</h2>
  <div class="adm-table-wrap"><table class="adm-table"><thead><tr><th>Version</th><th>Effective from</th><th>Saved</th><th>By</th><th>Note</th><th>Key values</th></tr></thead><tbody>
  <?php foreach (array_reverse($store['versions']) as $v): $vs = array_replace_recursive(rewardsDefaultSettings(), $v['settings']); ?>
    <tr><td><b>v<?php echo (int)$v['version']; ?></b><?php echo (int)$v['version'] === (int)$cur['_version'] ? ' <span class="adm-pill adm-pill--delivered">in force</span>' : (strtotime($v['effectiveFrom']) > time() ? ' <span class="adm-pill adm-pill--new">scheduled</span>' : ''); ?></td><td><?php echo e(date('d M Y, h:i A', strtotime($v['effectiveFrom']))); ?></td><td><?php echo e(date('d M Y, h:i A', strtotime($v['createdAt']))); ?></td><td><?php echo e($v['createdBy']); ?></td><td><?php echo e($v['note']); ?></td>
    <td style="font-size:.8rem"><?php echo e("welcome {$vs['welcomePoints']} · ₹100={$vs['earnPer100']} · 1pt=₹{$vs['pointValue']} · min ₹{$vs['minOrder']} / {$vs['minRedeemPoints']}pts · max {$vs['maxRedeemPercent']}% · {$vs['validityDays']}d · tiers " . ($vs['tiersEnabled'] ? 'on' : 'off')); ?></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
</div>
<?php endif; ?>

<?php
/* ================= MEMBERSHIP ================= */
if ($tab === 'membership'): $ro = $isOwner ? '' : 'disabled'; ?>
<form method="post" class="adm-card">
  <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="act" value="membership">
  <h2>Membership tiers</h2>
  <p class="rw-note">Shine (free) · <b>Silver Shine</b> — 5% off · <b>Gold Shine</b> — 10% off every eligible purchase while the membership is active. Everyone earns the same rate (<b><?php echo (int)$cur['earnPer100']; ?> points per ₹100</b> — change it in Settings). The discount is taken from the current selling price (never MRP) and applies from the next eligible order. Membership year starts on the customer's registration date; at each anniversary the tier is set from the previous 12 months' eligible spending. Customers get reminders 30 and 7 days before renewal and a message on upgrade / downgrade. The ₹50,000 rewards cycle is separate; unused wallet points are always kept.</p>
  <label class="rw-check" style="margin:.6rem 0"><input type="checkbox" name="tiersEnabled" value="1" <?php echo $cur['tiersEnabled'] ? 'checked' : ''; ?> <?php echo $ro; ?>> Enable Silver Shine &amp; Gold Shine</label>
  <div class="rw-grid">
    <?php foreach ([['silverThreshold', 'Silver Shine — annual eligible spending (₹)'], ['silverDiscountPercent', 'Silver Shine — discount % on every eligible purchase'], ['goldThreshold', 'Gold Shine — annual eligible spending (₹)'], ['goldDiscountPercent', 'Gold Shine — discount % on every eligible purchase'], ['membershipValidityDays', 'Membership validity (days)']] as $f): ?>
      <label class="rw-field"><?php echo e($f[1]); ?><input class="adm-input" type="number" min="0" step="<?php echo strpos($f[0], 'Percent') ? '0.5' : '1'; ?>" name="<?php echo $f[0]; ?>" value="<?php echo e((string)$cur[$f[0]]); ?>" <?php echo $ro; ?>></label>
    <?php endforeach; ?>
  </div>
  <label class="rw-check" style="margin:.8rem 0 .2rem"><input type="checkbox" name="memberDiscountStacking" value="1" <?php echo !empty($cur['memberDiscountStacking']) ? 'checked' : ''; ?> <?php echo $ro; ?>> Allow the member discount together with coupon codes / the welcome offer (stacking). <small>Off = the customer gets the single best eligible discount.</small></label>
  <h3 style="margin:1.2rem 0 .3rem">Profit guard</h3>
  <p class="rw-note">A product gets the member discount only when, after the discount, its landed cost + packing cost + payment fee still leave the minimum contribution below. Enter each product's costs and maximum discount in <a href="products.php">Products &amp; Prices</a>. Products with missing cost data are not eligible, and the checkout tells the customer clearly.</p>
  <label class="rw-check" style="margin:.4rem 0"><input type="checkbox" name="profitGuardEnabled" value="1" <?php echo !empty($cur['profitGuardEnabled']) ? 'checked' : ''; ?> <?php echo $ro; ?>> Profit guard ON</label>
  <div class="rw-grid">
    <label class="rw-field">Payment gateway fee (%)<input class="adm-input" type="number" min="0" step="0.1" name="paymentFeePercent" value="<?php echo e((string)$cur['paymentFeePercent']); ?>" <?php echo $ro; ?>></label>
    <label class="rw-field">Minimum contribution left (% of price after discount)<input class="adm-input" type="number" min="0" step="0.5" name="minContributionPercent" value="<?php echo e((string)$cur['minContributionPercent']); ?>" <?php echo $ro; ?>></label>
  </div>
  <div class="rw-grid" style="margin-top:1rem">
    <?php foreach (['memberBenefits' => 'Shine benefits', 'silverBenefits' => 'Silver Shine benefits', 'goldBenefits' => 'Gold Shine benefits'] as $k => $l): ?>
      <label class="rw-field"><?php echo e($l); ?> <small>(one per line)</small><textarea class="adm-input" rows="5" name="<?php echo $k; ?>" <?php echo $ro; ?>><?php echo e($cur[$k]); ?></textarea></label>
    <?php endforeach; ?>
  </div>
  <div class="rw-grid" style="margin-top:1rem">
    <label class="rw-field">Effective from<input class="adm-input" type="datetime-local" name="effectiveFrom" value="<?php echo date('Y-m-d\TH:i'); ?>" <?php echo $ro; ?>></label>
    <label class="rw-field">Reason / note<input class="adm-input" name="note" maxlength="200" <?php echo $ro; ?>></label>
  </div>
  <?php if ($isOwner): ?><button class="adm-btn adm-btn--primary" style="margin-top:1rem">Preview changes</button><?php endif; ?>
  <p class="rw-note" style="margin-top:.8rem">Free shipping for Silver / Gold is set separately in <a href="free-shipping.php?tab=membership">Rewards → Membership Shipping Benefits</a> (OFF at launch).</p>
</form>
<?php endif; ?>

<?php
/* ================= CUSTOMERS ================= */
if ($tab === 'customers'):
    $q = trim($_GET['q'] ?? '');
    $cid = trim($_GET['cid'] ?? '');
?>
<div class="adm-card">
  <h2>Customers</h2>
  <form method="get" style="display:flex;gap:.5rem;flex-wrap:wrap;margin-bottom:1rem"><input type="hidden" name="tab" value="customers"><input class="adm-input" style="max-width:340px" name="q" value="<?php echo e($q); ?>" placeholder="Search customer ID, phone, name or email"><button class="adm-btn adm-btn--primary adm-btn--sm">Search</button></form>
  <div class="adm-table-wrap"><table class="adm-table"><thead><tr><th>Customer</th><th>Tier</th><th>Available</th><th>Pending</th><th>Redeemed</th><th>365-day spend</th><th>Next expiry</th><th></th></tr></thead><tbody>
  <?php foreach ($customers as $c):
      $hay = strtolower(($c['id'] ?? '') . ' ' . ($c['mobile'] ?? '') . ' ' . ($c['name'] ?? '') . ' ' . ($c['email'] ?? ''));
      if ($q !== '' && strpos($hay, strtolower($q)) === false) continue;
      $b = rewardsBalance($c['id'], $ledger); $m = rewardsMember($c['id'], $cur); ?>
    <tr><td><b><?php echo e($c['name'] ?: 'Customer'); ?></b><br><small><?php echo e($c['id']); ?> · <?php echo e($c['mobile'] ?? ''); ?></small></td><td><?php echo e($m['tier']); ?></td><td><b><?php echo $fmt($b['available']); ?></b><br><small><?php echo $money($b['available'] * $pv); ?></small><?php echo $b['negative'] ? '<br><small class="rw-neg">−' . $fmt($b['negative']) . ' owed</small>' : ''; ?></td><td><?php echo $fmt($b['pending']); ?></td><td><?php echo $fmt($b['redeemed']); ?></td><td><?php echo $money($m['eligibleSpend365']); ?></td><td><?php echo $b['nextExpiry'] ? $fmt($b['nextExpiry']['points']) . ' on ' . $dt($b['nextExpiry']['date']) : '—'; ?></td><td><a class="adm-btn adm-btn--ghost adm-btn--sm" href="rewards.php?tab=customers&cid=<?php echo urlencode($c['id']); ?>#ledger">Ledger</a></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
</div>
<?php if ($cid !== '' && isset($custMap[$cid])): $c = $custMap[$cid]; $b = rewardsBalance($cid, $ledger); ?>
<div class="adm-card" id="ledger">
  <h2>Ledger — <?php echo e($c['name'] ?: $cid); ?> <small style="font-weight:500">(<?php echo e($cid); ?>)</small></h2>
  <p class="rw-note">Available <b><?php echo $fmt($b['available']); ?></b> · Pending <?php echo $fmt($b['pending']); ?> · Reserved <?php echo $fmt($b['reserved']); ?> · Redeemed <?php echo $fmt($b['redeemed']); ?> · Expired <?php echo $fmt($b['expired']); ?> · Reversed <?php echo $fmt($b['reversed']); ?><?php echo $b['negative'] ? ' · <span class="rw-neg">Negative balance ' . $fmt($b['negative']) . '</span>' : ''; ?></p>
  <div class="adm-table-wrap"><table class="adm-table"><thead><tr><th>Date</th><th>Type</th><th>Order</th><th>Points</th><th>Remaining</th><th>Status</th><th>Expires</th><th>By</th><th>Note</th></tr></thead><tbody>
  <?php $rows = array_filter($ledger, function ($e) use ($cid) { return $e['customerId'] === $cid; }); usort($rows, function ($a, $b) { return strtotime($b['createdAt']) <=> strtotime($a['createdAt']); });
  foreach ($rows as $e): ?>
    <tr><td><?php echo e(date('d M Y H:i', strtotime($e['creditedAt'] ?? $e['createdAt']))); ?></td><td><?php echo e($e['type']); ?></td><td><?php echo e($e['orderId'] ?: '—'); ?></td><td class="<?php echo $e['points'] < 0 ? 'rw-neg' : 'rw-pos'; ?>"><?php echo ($e['points'] > 0 ? '+' : '') . $fmt($e['points']); ?></td><td><?php echo rewardsIsBatch($e) ? $fmt($e['remaining']) : '—'; ?></td><td><?php echo e($e['status']); ?></td><td><?php echo isset($e['expiresAt']) ? $dt($e['expiresAt']) : '—'; ?></td><td><small><?php echo e($e['actor'] ?? ''); ?></small></td><td><small><?php echo e($e['note'] ?? ''); ?></small><br><small style="color:#8a948f">Event <?php echo e($e['eventId'] ?? ($e['key'] ?? '')); ?> · rules v<?php echo e((string)($e['ruleVersion'] ?? '')); ?></small></td></tr>
  <?php endforeach; if (!$rows): ?><tr><td colspan="9">No entries yet.</td></tr><?php endif; ?>
  </tbody></table></div>
</div>
<form method="post" class="adm-card" onsubmit="return confirm('Save this points adjustment? It will be recorded permanently in the audit log.')">
  <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="act" value="adjust"><input type="hidden" name="customerId" value="<?php echo e($cid); ?>">
  <h2>Manual adjustment</h2>
  <p class="rw-note">Entries are never deleted. To correct a mistake, add an opposite adjustment. Added points get the normal validity period.</p>
  <?php if ($canAdjust): ?>
  <div class="rw-grid">
    <label class="rw-field">Action<select class="adm-input" name="direction"><option value="add">Add points</option><option value="deduct">Deduct points</option></select></label>
    <label class="rw-field">Points<input class="adm-input" type="number" min="1" step="1" name="points" required></label>
    <label class="rw-field">Order reference (optional)<input class="adm-input" name="orderRef" maxlength="40"></label>
    <label class="rw-field">Reason (required)<input class="adm-input" name="reason" maxlength="200" required></label>
  </div>
  <label class="rw-check" style="margin:.8rem 0"><input type="checkbox" name="confirm" value="1" required> I confirm this adjustment is correct</label>
  <button class="adm-btn adm-btn--primary">Save adjustment</button>
  <?php else: ?><p class="rw-note">You have view-only access.</p><?php endif; ?>
</form>
<?php $mm = $members[$cid] ?? []; ?>
<form method="post" class="adm-card" onsubmit="return confirm('Change this customer\'s membership tier? It will be recorded in the audit log.')">
  <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="act" value="tier"><input type="hidden" name="customerId" value="<?php echo e($cid); ?>">
  <h2>Manual tier upgrade / downgrade</h2>
  <p class="rw-note">Current tier: <b><?php echo e($mm['tier'] ?? 'Shine Member'); ?></b><?php if (!empty($mm['manual'])): ?> · set by hand until <?php echo $dt($mm['manual']['until']); ?> (<?php echo e($mm['manual']['reason']); ?>)<?php endif; ?>. A manual tier stays until the end date, then the normal spend-based tier applies again. New rate applies from the next order; no retroactive points. <?php echo empty($cur['tiersEnabled']) ? '<b>Tiers are currently OFF — the change takes effect when tiers are switched on.</b>' : ''; ?></p>
  <?php if ($isOwner): ?>
  <div class="rw-grid">
    <label class="rw-field">Tier<select class="adm-input" name="tier"><option>Shine Member</option><option>Shine Silver</option><option>Shine Gold</option><option value="auto">Remove manual tier (automatic)</option></select></label>
    <label class="rw-field">Valid for (days)<input class="adm-input" type="number" min="1" max="730" name="days" value="<?php echo (int)$cur['membershipValidityDays']; ?>"></label>
    <label class="rw-field">Reason (required)<input class="adm-input" name="reason" maxlength="200" required></label>
  </div>
  <label class="rw-check" style="margin:.8rem 0"><input type="checkbox" name="confirm" value="1" required> I confirm this tier change</label>
  <button class="adm-btn adm-btn--primary">Save tier change</button>
  <?php else: ?><p class="rw-note">Only the owner can change tiers.</p><?php endif; ?>
</form>
<?php endif; endif; ?>

<?php
/* ================= ORDERS & CLAIMS ================= */
if ($tab === 'orders'):
    $claims = getStorage('claims', []);
    $claimBy = []; foreach ($claims as $cl) $claimBy[$cl['orderId'] ?? ''][] = $cl;
    $rows = array_filter($ledger, function ($e) { return in_array($e['type'], ['earn', 'redeem', 'reversal', 'restore'], true); });
    usort($rows, function ($a, $b) { return strtotime($b['createdAt']) <=> strtotime($a['createdAt']); });
?>
<div class="adm-card">
  <h2>Pending credits</h2>
  <p class="rw-note">Earned points stay pending until the order is <b>Delivered</b> (set in Orders / Courier) and the <?php echo (int)$cur['returnWindowDays']; ?>-day return / claim period ends with no open claim. Cancelled, returned or refunded product value never earns points.</p>
  <div class="adm-table-wrap"><table class="adm-table"><thead><tr><th>Order</th><th>Customer</th><th>Order status</th><th>Delivered</th><th>Credit due</th><th>Claim</th><th>Points</th><th>Status</th></tr></thead><tbody>
  <?php $any = 0; foreach ($rows as $e): if ($e['type'] !== 'earn' || !in_array($e['status'], ['pending', 'on hold'], true)) continue; $any++; $o = $ordMap[$e['orderId']] ?? []; $del = $o['deliveredAt'] ?? null; ?>
    <tr><td><b><?php echo e($e['orderId']); ?></b></td><td><?php echo e($custMap[$e['customerId']]['name'] ?? $e['customerId']); ?></td><td><?php echo e($o['orderStatus'] ?? '—'); ?></td><td><?php echo $del ? $dt($del) : 'Not yet'; ?></td><td><?php echo $del ? $dt(date('c', strtotime($del) + (int)$cur['returnWindowDays'] * 86400)) : '—'; ?></td><td><?php echo e(implode(', ', array_map(function ($c) { return $c['status'] ?? ''; }, $claimBy[$e['orderId']] ?? [])) ?: '—'); ?></td><td><?php echo $fmt($e['points']); ?></td><td><span class="adm-pill adm-pill--<?php echo $e['status'] === 'on hold' ? 'cancelled' : 'new'; ?>"><?php echo e($e['status']); ?></span></td></tr>
  <?php endforeach; if (!$any): ?><tr><td colspan="8">No pending credits.</td></tr><?php endif; ?>
  </tbody></table></div>
</div>
<div class="adm-card">
  <h2>Redemptions, reversals &amp; restorations</h2>
  <div class="adm-table-wrap"><table class="adm-table"><thead><tr><th>Date</th><th>Order</th><th>Customer</th><th>Type</th><th>Points</th><th>Status</th><th>Note</th></tr></thead><tbody>
  <?php $any = 0; foreach ($rows as $e): if ($e['type'] === 'earn') continue; $any++; ?>
    <tr><td><?php echo e(date('d M Y H:i', strtotime($e['createdAt']))); ?></td><td><?php echo e($e['orderId']); ?></td><td><?php echo e($custMap[$e['customerId']]['name'] ?? $e['customerId']); ?></td><td><?php echo e($e['type']); ?></td><td class="<?php echo $e['points'] < 0 ? 'rw-neg' : 'rw-pos'; ?>"><?php echo $fmt($e['points']); ?></td><td><?php echo e($e['status']); ?></td><td><small><?php echo e($e['note'] ?? ''); ?></small></td></tr>
  <?php endforeach; if (!$any): ?><tr><td colspan="7">Nothing yet.</td></tr><?php endif; ?>
  </tbody></table></div>
  <p class="rw-note">Partial refunds: set the refunded product amount on the claim (Orders → Claims). Only that product's points are reversed. If the customer has already used them, a negative balance is recorded and settled from future earnings — cash refunds are never reduced automatically.</p>
</div>
<?php endif; ?>

<?php
/* ================= REPORTS ================= */
if ($tab === 'reports'):
    $from = $_GET['from'] ?? date('Y-m-01'); $to = $_GET['to'] ?? date('Y-m-d');
    $f = strtotime($from . ' 00:00:00'); $t = strtotime($to . ' 23:59:59');
    $r = ['welcome' => 0, 'earned' => 0, 'redeemed' => 0, 'expired' => 0, 'reversed' => 0, 'adjustIn' => 0, 'adjustOut' => 0];
    foreach ($ledger as $e) {
        $at = strtotime($e['creditedAt'] ?? $e['createdAt']); if ($at < $f || $at > $t) continue;
        if ($e['type'] === 'welcome' && $e['status'] === 'available') $r['welcome'] += $e['points'];
        if ($e['type'] === 'earn' && $e['status'] === 'available') $r['earned'] += $e['points'];
        if ($e['type'] === 'redeem' && $e['status'] === 'committed') $r['redeemed'] += abs($e['points']) - (int)($e['restoredPoints'] ?? 0);
        if ($e['type'] === 'expire') $r['expired'] += abs($e['points']);
        if ($e['type'] === 'reversal') $r['reversed'] += abs($e['points']);
        if ($e['type'] === 'adjust') { if ($e['points'] > 0) $r['adjustIn'] += $e['points']; else $r['adjustOut'] += abs($e['points']); }
    }
    $paidBy = [];
    foreach ($orders as $o) { $at = strtotime($o['createdAt'] ?? 'now'); if (($o['paymentStatus'] ?? '') === 'Paid' && $at >= $f && $at <= $t) $paidBy[$o['customerId'] ?? ''][] = $o; }
    $repeat = count(array_filter($paidBy, function ($l) { return count($l) >= 2; }));
    $withPoints = 0; foreach ($orders as $o) { $at = strtotime($o['createdAt'] ?? 'now'); if ($at >= $f && $at <= $t && !empty($o['rewards']['redeemPoints']) && ($o['paymentStatus'] ?? '') === 'Paid') $withPoints++; }
?>
<div class="adm-card">
  <form method="get" style="display:flex;gap:.6rem;flex-wrap:wrap;align-items:end"><input type="hidden" name="tab" value="reports">
    <label class="rw-field">From<input class="adm-input" type="date" name="from" value="<?php echo e($from); ?>"></label>
    <label class="rw-field">To<input class="adm-input" type="date" name="to" value="<?php echo e($to); ?>"></label>
    <button class="adm-btn adm-btn--primary adm-btn--sm">Apply</button>
    <a class="adm-btn adm-btn--ghost adm-btn--sm" href="rewards.php?export=csv&from=<?php echo urlencode($from); ?>&to=<?php echo urlencode($to); ?>">Export CSV</a>
  </form>
</div>
<div class="adm-stats">
  <?php foreach ([['Welcome points credited', $r['welcome']], ['Order points credited', $r['earned']], ['Points redeemed', $r['redeemed']], ['Points expired', $r['expired']], ['Points reversed', $r['reversed']], ['Manual + / −', $r['adjustIn'] . ' / ' . $r['adjustOut']]] as $s): ?>
  <div class="adm-stat"><div class="adm-stat__top"><span class="adm-stat__label"><?php echo e($s[0]); ?></span></div><div class="adm-stat__value"><?php echo e(is_numeric($s[1]) ? $fmt($s[1]) : $s[1]); ?></div><div class="adm-stat__sub"><?php echo is_numeric($s[1]) ? $money($s[1] * $pv) : ''; ?></div></div>
  <?php endforeach; ?>
  <div class="adm-stat"><div class="adm-stat__top"><span class="adm-stat__label">Reward cost (redeemed value)</span></div><div class="adm-stat__value"><?php echo $money($r['redeemed'] * $pv); ?></div><div class="adm-stat__sub"><?php echo $withPoints; ?> paid order(s) used points</div></div>
  <div class="adm-stat"><div class="adm-stat__top"><span class="adm-stat__label">Repeat customers</span></div><div class="adm-stat__value"><?php echo $fmt($repeat); ?></div><div class="adm-stat__sub">2+ paid orders in this period</div></div>
</div>
<?php endif; ?>

<?php
/* ================= CONTENT ================= */
if ($tab === 'content'): $c = $cur['content']; $ro = $isOwner ? '' : 'disabled'; ?>
<form method="post" class="adm-card">
  <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="act" value="content">
  <h2>Website content</h2>
  <label class="rw-check" style="margin:.4rem 0 1rem"><input type="checkbox" name="homepageVisible" value="1" <?php echo $c['homepageVisible'] ? 'checked' : ''; ?> <?php echo $ro; ?>> Show the Shine Rewards strip on the homepage</label>
  <div class="rw-grid">
    <label class="rw-field">Strip title<input class="adm-input" name="stripTitle" maxlength="40" value="<?php echo e($c['stripTitle']); ?>" <?php echo $ro; ?>></label>
    <label class="rw-field">Tagline<input class="adm-input" name="stripTagline" maxlength="60" value="<?php echo e($c['stripTagline']); ?>" <?php echo $ro; ?>></label>
    <label class="rw-field">CTA for guests<input class="adm-input" name="ctaText" maxlength="40" value="<?php echo e($c['ctaText']); ?>" <?php echo $ro; ?>></label>
    <label class="rw-field">CTA for logged-in customers<input class="adm-input" name="ctaTextLoggedIn" maxlength="40" value="<?php echo e($c['ctaTextLoggedIn']); ?>" <?php echo $ro; ?>></label>
  </div>
  <h3 style="margin:1.2rem 0 .5rem">FAQ <small style="font-weight:500">(leave both boxes empty to remove a row)</small></h3>
  <?php $faq = $c['faq']; for ($i = 0; $i < count($faq) + 3; $i++): $it = $faq[$i] ?? ['q' => '', 'a' => '']; ?>
    <div class="rw-faq-row"><input class="adm-input" name="faq_q[]" placeholder="Question" value="<?php echo e($it['q']); ?>" <?php echo $ro; ?>><textarea class="adm-input" name="faq_a[]" rows="2" placeholder="Answer" <?php echo $ro; ?>><?php echo e($it['a']); ?></textarea></div>
  <?php endfor; ?>
  <label class="rw-field" style="margin-top:1rem">Terms &amp; conditions <small>(one point per line)</small><textarea class="adm-input" name="terms" rows="10" <?php echo $ro; ?>><?php echo e($c['terms']); ?></textarea></label>
  <?php if ($isOwner): ?><button class="adm-btn adm-btn--primary" style="margin-top:1rem">Save content</button><?php endif; ?>
</form>
<?php endif; ?>

<?php
/* ================= NOTIFICATIONS ================= */
if ($tab === 'notifications'): $ro = $isOwner ? '' : 'disabled'; $labels = ['credit' => 'Points credited', 'redemption' => 'Points redeemed', 'expiry30' => 'Expiry reminder — 30 days', 'expiry7' => 'Expiry reminder — 7 days', 'tierUpgrade' => 'Tier upgrade']; ?>
<form method="post" class="adm-card">
  <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="act" value="notifications">
  <h2>Notification templates</h2>
  <p class="rw-note">Shown to the customer in My Account → Shine Rewards (each message is sent once — no duplicates). Placeholders: {points} {value} {date} {order} {tier}.</p>
  <?php foreach ($cur['notifications'] as $k => $n): ?>
    <div style="border:1px solid #e3e9e5;border-radius:12px;padding:.8rem;margin-bottom:.7rem">
      <label class="rw-check"><input type="checkbox" name="n_<?php echo $k; ?>_on" value="1" <?php echo $n['enabled'] ? 'checked' : ''; ?> <?php echo $ro; ?>> <?php echo e($labels[$k] ?? $k); ?></label>
      <textarea class="adm-input" style="margin-top:.4rem;width:100%" rows="2" name="n_<?php echo $k; ?>_text" <?php echo $ro; ?>><?php echo e($n['text']); ?></textarea>
    </div>
  <?php endforeach; ?>
  <?php if ($isOwner): ?><button class="adm-btn adm-btn--primary">Save templates</button><?php endif; ?>
</form>
<?php
    $nl = array_reverse(getStorage('rewards_notifications', []));
?>
<div class="adm-card"><h2>Recent notifications</h2><div class="adm-table-wrap"><table class="adm-table"><thead><tr><th>Date</th><th>Customer</th><th>Type</th><th>Message</th></tr></thead><tbody>
<?php foreach (array_slice($nl, 0, 50) as $n): ?><tr><td><?php echo e(date('d M Y H:i', strtotime($n['createdAt']))); ?></td><td><?php echo e($custMap[$n['customerId']]['name'] ?? $n['customerId']); ?></td><td><?php echo e($n['type']); ?></td><td><?php echo e($n['message']); ?></td></tr><?php endforeach; if (!$nl): ?><tr><td colspan="4">None yet.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php endif; ?>

<?php
/* ================= ACCESS ================= */
if ($tab === 'access'): ?>
<form method="post" class="adm-card">
  <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>"><input type="hidden" name="act" value="access">
  <h2>Who can manage Shine Rewards</h2>
  <p class="rw-note"><b>Owner</b>: all settings, content, access and adjustments. <b>Staff</b>: view everything and make manual adjustments (with reason). <b>View only</b>: read reports and ledgers.</p>
  <div class="adm-table-wrap"><table class="adm-table"><thead><tr><th>Admin</th><th>Email</th><th>Rewards access</th></tr></thead><tbody>
  <?php foreach ($admins as $a): if (($a['role'] ?? '') !== 'admin_main') continue; $r = rwRoleOf($a, $admins); ?>
    <tr><td><?php echo e($a['name'] ?? $a['id']); ?></td><td><?php echo e($a['email'] ?? ''); ?></td><td>
      <?php if (($a['id'] ?? '') === ($admin['id'] ?? '') || !$isOwner): ?><b><?php echo e($r); ?></b><?php else: ?>
      <select class="adm-input" name="role[<?php echo e($a['id']); ?>]"><?php foreach (['owner', 'staff', 'view'] as $o): ?><option value="<?php echo $o; ?>" <?php echo $r === $o ? 'selected' : ''; ?>><?php echo ucfirst($o === 'view' ? 'view only' : $o); ?></option><?php endforeach; ?></select><?php endif; ?>
    </td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?php if ($isOwner): ?><button class="adm-btn adm-btn--primary" style="margin-top:1rem">Save access</button><?php endif; ?>
</form>
<?php endif; ?>

<?php
/* ================= AUDIT ================= */
if ($tab === 'audit'): $al = array_reverse(getStorage('rewards_audit', [])); ?>
<div class="adm-card"><h2>Audit log</h2><p class="rw-note">Every settings change, adjustment and access change. Entries cannot be edited or deleted here.</p>
<div class="adm-table-wrap"><table class="adm-table"><thead><tr><th>Date</th><th>By</th><th>Action</th><th>Detail</th></tr></thead><tbody>
<?php foreach (array_slice($al, 0, 300) as $a): ?><tr><td><?php echo e(date('d M Y H:i', strtotime($a['at']))); ?></td><td><small><?php echo e($a['actor']); ?></small></td><td><?php echo e($a['action']); ?></td><td><?php echo e($a['detail']); ?></td></tr><?php endforeach; if (!$al): ?><tr><td colspan="4">No entries yet.</td></tr><?php endif; ?>
</tbody></table></div></div>
<?php endif; ?>

<?php renderMainAdminFooter(); ?>
