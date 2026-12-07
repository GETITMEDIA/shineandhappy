<?php
require_once __DIR__ . '/includes/layout.php';
$admin = requireMainAdminPage();

$couriers = getStorage('couriers', []);
$msg = '';
$err = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $err = 'Invalid CSRF token.';
    } else {
        $idx = intval($_POST['courier_idx'] ?? -1);
        if (isset($couriers[$idx])) {
            $couriers[$idx]['name'] = trim($_POST['name'] ?? $couriers[$idx]['name']);
            $couriers[$idx]['trackingUrlTemplate'] = trim($_POST['trackingUrlTemplate'] ?? '');
            $couriers[$idx]['apiEndpoint'] = trim($_POST['apiEndpoint'] ?? '');
            $couriers[$idx]['apiKey'] = trim($_POST['apiKey'] ?? '');
            $couriers[$idx]['apiEnabled'] = !empty($_POST['apiEnabled']);
            $couriers[$idx]['active'] = !empty($_POST['active']);
            $couriers[$idx]['charges'] = [
                'tn' => max(0, intval($_POST['charge_tn'] ?? 60)),
                'south' => max(0, intval($_POST['charge_south'] ?? 90)),
                'roi' => max(0, intval($_POST['charge_roi'] ?? 150)),
                'baseWeightGrams' => 700,
                'incrementWeightGrams' => 700,
                'extraPer700gTn' => max(0, intval($_POST['charge_extra_tn'] ?? 30)),
                'extraPer700gSouth' => max(0, intval($_POST['charge_extra_south'] ?? 30)),
                'extraPer700gRoi' => max(0, intval($_POST['charge_extra_roi'] ?? 50)),
            ];
            saveStorage('couriers', $couriers);
            $msg = 'Updated courier: ' . $couriers[$idx]['name'];
        }
    }
}

renderMainAdminHeader('Five Courier Services Configuration', 'couriers', $admin);
?>
<?php if ($msg): ?><div class="adm-alert adm-alert--ok"><?php echo e($msg); ?></div><?php endif; ?>
<?php if ($err): ?><div class="adm-alert adm-alert--err"><?php echo e($err); ?></div><?php endif; ?>

<?php foreach ($couriers as $i => $c): ?>
<div class="adm-card">
  <h2>Courier <?php echo ($i + 1); ?>: <?php echo e($c['name'] ?? ''); ?> <small style="color:#655d69;">(ID: <?php echo e($c['id'] ?? ''); ?>)</small></h2>
  <form method="post" action="couriers.php">
    <input type="hidden" name="csrf_token" value="<?php echo e(getCsrfToken()); ?>" />
    <input type="hidden" name="courier_idx" value="<?php echo $i; ?>" />
    <div class="adm-form-grid">
      <div class="adm-field">
        <label>Courier Display Name</label>
        <input class="adm-input" type="text" name="name" value="<?php echo e($c['name'] ?? ''); ?>" required />
      </div>
      <div class="adm-field">
        <label>Tracking URL Template (use {TRACKING_ID})</label>
        <input class="adm-input" type="text" name="trackingUrlTemplate" value="<?php echo e($c['trackingUrlTemplate'] ?? ''); ?>" />
      </div>
      <div class="adm-field">
        <label>Tamil Nadu &amp; Pondicherry Base up to 0.7 kg (&#8377;)</label>
        <input class="adm-input" type="number" name="charge_tn" value="<?php echo intval($c['charges']['tn'] ?? 60); ?>" />
      </div>
      <div class="adm-field">
        <label>KL/KA/AP/TS Base up to 0.7 kg (&#8377;)</label>
        <input class="adm-input" type="number" name="charge_south" value="<?php echo intval($c['charges']['south'] ?? 90); ?>" />
      </div>
      <div class="adm-field">
        <label>Rest of India Base up to 0.7 kg (&#8377;)</label>
        <input class="adm-input" type="number" name="charge_roi" value="<?php echo intval($c['charges']['roi'] ?? 150); ?>" />
      </div>
      <div class="adm-field">
        <label>Addl. per extra 0.7 kg (TN &amp; Pondi / South / ROI &#8377;)</label>
        <div style="display:flex;gap:6px;">
          <input class="adm-input" type="number" name="charge_extra_tn" value="<?php echo intval($c['charges']['extraPer700gTn'] ?? 30); ?>" title="TN Extra per 700g" />
          <input class="adm-input" type="number" name="charge_extra_south" value="<?php echo intval($c['charges']['extraPer700gSouth'] ?? 30); ?>" title="South Extra per 700g" />
          <input class="adm-input" type="number" name="charge_extra_roi" value="<?php echo intval($c['charges']['extraPer700gRoi'] ?? 50); ?>" title="ROI Extra per 700g" />
        </div>
      </div>
      <div class="adm-field">
        <label>Optional API Endpoint</label>
        <input class="adm-input" type="text" name="apiEndpoint" value="<?php echo e($c['apiEndpoint'] ?? ''); ?>" placeholder="https://api.courier.com/track/{TRACKING_ID}" />
      </div>
      <div class="adm-field">
        <label>Optional API Key</label>
        <input class="adm-input" type="password" name="apiKey" value="<?php echo e($c['apiKey'] ?? ''); ?>" />
      </div>
    </div>
    <div style="margin-top:0.85rem;display:flex;gap:1.5rem;align-items:center;flex-wrap:wrap;">
      <label><input type="checkbox" name="active" value="1" <?php echo !empty($c['active']) ? 'checked' : ''; ?> /> Active</label>
      <label><input type="checkbox" name="apiEnabled" value="1" <?php echo !empty($c['apiEnabled']) ? 'checked' : ''; ?> /> Enable External API</label>
      <button type="submit" class="adm-btn adm-btn--primary">Save Courier <?php echo ($i + 1); ?></button>
    </div>
  </form>
</div>
<?php endforeach; ?>
<?php renderMainAdminFooter(); ?>
