<?php
require_once __DIR__ . '/includes/layout.php';
$admin = requireMainAdminPage();

$settings = getStorage('settings', []);
$msg = '';
$err = '';

if (isset($_GET['download_backup'])) {
    $backupPath = createJsonBackupZip();
    if ($backupPath && file_exists($backupPath)) {
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="' . basename($backupPath) . '"');
        readfile($backupPath);
        exit;
    }
    $err = 'Could not create backup.';
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $err = 'Invalid CSRF token.';
    } else {
        $settings['website'] = [
            'brandName' => trim($_POST['brandName'] ?? 'Shine & Happy (Greenlake Naturals)'),
            'supportPhone' => trim($_POST['supportPhone'] ?? '+91 94872 81913'),
            'supportEmail' => trim($_POST['supportEmail'] ?? 'shineandhappy05@gmail.com'),
            'instagram' => trim($_POST['instagram'] ?? '@happyshine2025'),
            'originLocation' => trim($_POST['originLocation'] ?? 'Tamil Nadu, India'),
            'supportHours' => trim($_POST['supportHours'] ?? '') !== '' ? trim($_POST['supportHours']) : 'Monday–Saturday, 10 AM–6 PM IST; Sunday closed',
            'facebookUrl' => trim($_POST['facebookUrl'] ?? ''),
            'youtubeUrl' => trim($_POST['youtubeUrl'] ?? ''),
            'currency' => 'INR',
        ];
        $settings['whatsapp'] = array_merge($settings['whatsapp'] ?? [], [
            'enabled' => !empty($_POST['wa_enabled']),
            'apiVersion' => trim($_POST['wa_version'] ?? 'v19.0'),
            'phoneNumberId' => trim($_POST['wa_phone_id'] ?? ''),
            'accessToken' => trim($_POST['wa_token'] ?? ''),
            'ownerNumber' => trim($_POST['wa_owner_number'] ?? '919487281913'),
            'ownerNumber2' => trim($_POST['wa_owner_number_2'] ?? ''),
            'agentNumber' => trim($_POST['wa_agent_number'] ?? '919487281913'),
            'dispatchNumber' => trim($_POST['wa_dispatch_number'] ?? '') !== '' ? trim($_POST['wa_dispatch_number']) : '918838339381',
        ]);
        // Webhook secrets: an empty box keeps the saved value (never echoed back to the page)
        $wh = trim((string)($_POST['wa_webhook_verify_token'] ?? ''));
        if ($wh !== '') $settings['whatsapp']['webhookVerifyToken'] = $wh;
        $as = trim((string)($_POST['wa_app_secret'] ?? ''));
        if ($as !== '') $settings['whatsapp']['appSecret'] = $as;
        // Razorpay: Key ID is public; secrets are never shown again — an empty box keeps the saved value
        $rk = trim((string)($_POST['rzp_key_id'] ?? ''));
        if ($rk !== '') {
            if (!preg_match('/^rzp_(live|test)_[A-Za-z0-9]+$/', $rk)) { $rzpErr = 'Razorpay Key ID must start with rzp_live_ or rzp_test_.'; }
            else { $settings['razorpay']['keyId'] = $rk; $settings['razorpay']['mode'] = strpos($rk, 'rzp_live_') === 0 ? 'LIVE' : 'TEST'; }
        }
        $rs = trim((string)($_POST['rzp_key_secret'] ?? ''));
        if ($rs !== '') $settings['razorpay']['keySecret'] = $rs;
        $rw = trim((string)($_POST['rzp_webhook_secret'] ?? ''));
        if ($rw !== '') $settings['razorpay']['webhookSecret'] = $rw;
        $settings['auth'] = array_merge($settings['auth'] ?? [], [
            'googleClientId' => trim($_POST['googleClientId'] ?? ''),
            'googleClientSecret' => trim($_POST['googleClientSecret'] ?? ''),
            'smsProvider' => trim($_POST['smsProvider'] ?? ''),
            'smsApiKey' => trim($_POST['smsApiKey'] ?? ''),
        ]);
        $settings['email'] = [
            'enabled' => !empty($_POST['email_enabled']),
            'ownerEmail' => trim($_POST['ownerEmail'] ?? 'shineandhappy05@gmail.com'),
            'fromEmail' => trim($_POST['fromEmail'] ?? 'no-reply@shineandhappy.com'),
            'fromName' => trim($_POST['fromName'] ?? 'Shine & Happy (Greenlake Naturals)'),
            'smtpHost' => trim($_POST['smtpHost'] ?? ''),
            'smtpPort' => intval($_POST['smtpPort'] ?? 587),
            'smtpUsername' => trim($_POST['smtpUsername'] ?? ''),
            'smtpPassword' => trim($_POST['smtpPassword'] ?? ''),
            'smtpEncryption' => 'tls',
        ];
        $settings['courierDefaults'] = [
            'tnBaseCharge' => intval($_POST['tnBaseCharge'] ?? 60),
            'southBaseCharge' => intval($_POST['southBaseCharge'] ?? 90),
            'roiBaseCharge' => intval($_POST['roiBaseCharge'] ?? 150),
            'extraPer100g' => intval($_POST['extraPer100g'] ?? 10),
        ];
        saveStorage('settings', $settings);
        $msg = !empty($rzpErr) ? 'Saved, but ' . $rzpErr : 'All Website, WhatsApp (3 channels), Email SMTP, Razorpay and Courier default settings saved.';
    }
}

renderMainAdminHeader('Website, WhatsApp, Email & Backup Settings', 'settings', $admin);
?>
<?php if ($msg): ?><div class="adm-alert adm-alert--ok"><?php echo e($msg); ?></div><?php endif; ?>
<?php if ($err): ?><div class="adm-alert adm-alert--err"><?php echo e($err); ?></div><?php endif; ?>

<div class="adm-card" style="display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:0.75rem;">
  <div>
    <h2 style="margin-bottom:0.2rem;">JSON Data Backup</h2>
    <small style="color:#655d69;">Download a complete snapshot of all JSON storage files (orders, products, customers, couriers, tracking, settings).</small>
  </div>
  <a href="settings.php?download_backup=1" class="adm-btn adm-btn--green">Download Full JSON Backup</a>
</div>

<form method="post" action="settings.php">
  <input type="hidden" name="csrf_token" value="<?php echo e(getCsrfToken()); ?>" />

  <div class="adm-card">
    <h2>Website Settings</h2>
    <div class="adm-form-grid">
      <div class="adm-field"><label>Brand Name</label><input class="adm-input" type="text" name="brandName" value="<?php echo e($settings['website']['brandName'] ?? ''); ?>" /></div>
      <div class="adm-field"><label>Support Phone</label><input class="adm-input" type="text" name="supportPhone" value="<?php echo e($settings['website']['supportPhone'] ?? ''); ?>" /></div>
      <div class="adm-field"><label>Support Email</label><input class="adm-input" type="email" name="supportEmail" value="<?php echo e($settings['website']['supportEmail'] ?? ''); ?>" /></div>
      <div class="adm-field"><label>Origin Location</label><input class="adm-input" type="text" name="originLocation" value="<?php echo e($settings['website']['originLocation'] ?? ''); ?>" /></div>
      <div class="adm-field"><label>Customer Support Hours (shown on website)</label><input class="adm-input" type="text" name="supportHours" value="<?php echo e($settings['website']['supportHours'] ?? 'Monday–Saturday, 10 AM–6 PM IST; Sunday closed'); ?>" /></div>
      <div class="adm-field"><label>Official Facebook Page URL</label><input class="adm-input" type="url" name="facebookUrl" placeholder="https://www.facebook.com/..." value="<?php echo e($settings['website']['facebookUrl'] ?? ''); ?>" /><small style="color:#7a8781">Paste the exact official page link. While empty, Facebook links are hidden on the website.</small></div>
      <div class="adm-field"><label>Official YouTube Channel URL (leave empty if none — icon stays hidden)</label><input class="adm-input" type="url" name="youtubeUrl" value="<?php echo e($settings['website']['youtubeUrl'] ?? ''); ?>" /></div>
    </div>
  </div>

  <div class="adm-card">
    <h2>WhatsApp Business Cloud API (3 Separate Channels)</h2>
    <div class="adm-form-grid">
      <div class="adm-field"><label>Phone Number ID</label><input class="adm-input" type="text" name="wa_phone_id" value="<?php echo e($settings['whatsapp']['phoneNumberId'] ?? ''); ?>" /></div>
      <div class="adm-field"><label>Access Token</label><input class="adm-input" type="password" name="wa_token" value="<?php echo e($settings['whatsapp']['accessToken'] ?? ''); ?>" /></div>
      <div class="adm-field"><label>Company Owner WhatsApp #1 (91...)</label><input class="adm-input" type="text" name="wa_owner_number" value="<?php echo e($settings['whatsapp']['ownerNumber'] ?? ''); ?>" /></div>
      <div class="adm-field"><label>Company Owner WhatsApp #2 (91...)</label><input class="adm-input" type="text" name="wa_owner_number_2" value="<?php echo e($settings['whatsapp']['ownerNumber2'] ?? ''); ?>" /></div>
      <div class="adm-field"><label>Courier Agent WhatsApp (91...)</label><input class="adm-input" type="text" name="wa_agent_number" value="<?php echo e($settings['whatsapp']['agentNumber'] ?? ''); ?>" /></div>
      <div class="adm-field"><label>Dispatch WhatsApp — Option 3 (91...)</label><input class="adm-input" type="text" name="wa_dispatch_number" value="<?php echo e($settings['whatsapp']['dispatchNumber'] ?? '918838339381'); ?>" /></div>
      <div class="adm-field"><label>Webhook Verify Token</label><input class="adm-input" type="password" name="wa_webhook_verify_token" value="" autocomplete="off" placeholder="<?php echo !empty($settings['whatsapp']['webhookVerifyToken']) ? 'Saved — type a new one to change' : 'Type any long secret, then paste the same in Meta'; ?>" /></div>
      <div class="adm-field"><label>Meta App Secret (webhook signature)</label><input class="adm-input" type="password" name="wa_app_secret" value="" autocomplete="off" placeholder="<?php echo !empty($settings['whatsapp']['appSecret']) ? 'Saved — type a new one to change' : 'Meta App → App settings → Basic → App secret'; ?>" /></div>
      <div class="adm-field"><label>API Version</label><input class="adm-input" type="text" name="wa_version" value="<?php echo e($settings['whatsapp']['apiVersion'] ?? 'v19.0'); ?>" /></div>
    </div>
    <label style="display:inline-block;margin-top:0.75rem;"><input type="checkbox" name="wa_enabled" value="1" <?php echo !empty($settings['whatsapp']['enabled']) ? 'checked' : ''; ?> /> Enable WhatsApp Notifications</label>
  </div>

  <div class="adm-card">
    <h2>Razorpay Payments</h2>
    <?php $rz = $settings['razorpay'] ?? []; ?>
    <p style="margin:0 0 0.6rem;color:#5d6a63;">Mode: <b><?php echo e($rz['mode'] ?? 'not set'); ?></b> &middot; Key secret: <b><?php echo !empty($rz['keySecret']) ? 'saved' : 'not saved'; ?></b> &middot; Webhook secret: <b><?php echo !empty($rz['webhookSecret']) ? 'saved' : 'not saved'; ?></b>. Secrets are never shown again; leave a box empty to keep the saved value.</p>
    <div class="adm-form-grid">
      <div class="adm-field"><label>Key ID (rzp_live_… / rzp_test_…)</label><input class="adm-input" type="text" name="rzp_key_id" value="<?php echo e($rz['keyId'] ?? ''); ?>" autocomplete="off" /></div>
      <div class="adm-field"><label>Key Secret</label><input class="adm-input" type="password" name="rzp_key_secret" value="" autocomplete="new-password" placeholder="<?php echo !empty($rz['keySecret']) ? 'Saved — type a new one to change' : 'Razorpay Dashboard → Account &amp; Settings → API Keys'; ?>" /></div>
      <div class="adm-field"><label>Webhook Secret (same as in Razorpay → Webhooks)</label><input class="adm-input" type="password" name="rzp_webhook_secret" value="" autocomplete="new-password" placeholder="<?php echo !empty($rz['webhookSecret']) ? 'Saved — type a new one to change' : 'The secret you typed when adding the webhook'; ?>" /></div>
    </div>
  </div>

  <div class="adm-card">
    <h2>PHPMailer / SMTP Email Settings</h2>
    <div class="adm-form-grid">
      <div class="adm-field"><label>Company Owner Email</label><input class="adm-input" type="email" name="ownerEmail" value="<?php echo e($settings['email']['ownerEmail'] ?? ''); ?>" /></div>
      <div class="adm-field"><label>From Email</label><input class="adm-input" type="email" name="fromEmail" value="<?php echo e($settings['email']['fromEmail'] ?? ''); ?>" /></div>
      <div class="adm-field"><label>From Name</label><input class="adm-input" type="text" name="fromName" value="<?php echo e($settings['email']['fromName'] ?? ''); ?>" /></div>
      <div class="adm-field"><label>SMTP Host</label><input class="adm-input" type="text" name="smtpHost" value="<?php echo e($settings['email']['smtpHost'] ?? ''); ?>" /></div>
      <div class="adm-field"><label>SMTP Port</label><input class="adm-input" type="number" name="smtpPort" value="<?php echo intval($settings['email']['smtpPort'] ?? 587); ?>" /></div>
      <div class="adm-field"><label>SMTP Username</label><input class="adm-input" type="text" name="smtpUsername" value="<?php echo e($settings['email']['smtpUsername'] ?? ''); ?>" /></div>
      <div class="adm-field"><label>SMTP Password</label><input class="adm-input" type="password" name="smtpPassword" value="<?php echo e($settings['email']['smtpPassword'] ?? ''); ?>" /></div>
    </div>
    <label style="display:inline-block;margin-top:0.75rem;"><input type="checkbox" name="email_enabled" value="1" <?php echo !empty($settings['email']['enabled']) ? 'checked' : ''; ?> /> Enable Email Notifications</label>
  </div>

  <div class="adm-card">
    <h2>Google OAuth &amp; Phone OTP Settings</h2>
    <div class="adm-form-grid">
      <div class="adm-field"><label>Google OAuth Client ID</label><input class="adm-input" type="text" name="googleClientId" placeholder="xxxx.apps.googleusercontent.com" value="<?php echo e($settings['auth']['googleClientId'] ?? ''); ?>" /></div>
      <div class="adm-field"><label>Google OAuth Client Secret</label><input class="adm-input" type="password" name="googleClientSecret" value="<?php echo e($settings['auth']['googleClientSecret'] ?? ''); ?>" /></div>
      <div class="adm-field"><label>SMS Provider (optional)</label><input class="adm-input" type="text" name="smsProvider" placeholder="msg91 / fast2sms" value="<?php echo e($settings['auth']['smsProvider'] ?? ''); ?>" /></div>
      <div class="adm-field"><label>SMS API Key</label><input class="adm-input" type="password" name="smsApiKey" value="<?php echo e($settings['auth']['smsApiKey'] ?? ''); ?>" /></div>
    </div>
  </div>

  <div class="adm-card">
    <h2>Default Courier Charges</h2>
    <div class="adm-form-grid">
      <div class="adm-field"><label>Tamil Nadu Base (&#8377;)</label><input class="adm-input" type="number" name="tnBaseCharge" value="<?php echo intval($settings['courierDefaults']['tnBaseCharge'] ?? 60); ?>" /></div>
      <div class="adm-field"><label>KL/KA/AP/TS Base (&#8377;)</label><input class="adm-input" type="number" name="southBaseCharge" value="<?php echo intval($settings['courierDefaults']['southBaseCharge'] ?? 90); ?>" /></div>
      <div class="adm-field"><label>Rest of India Base (&#8377;)</label><input class="adm-input" type="number" name="roiBaseCharge" value="<?php echo intval($settings['courierDefaults']['roiBaseCharge'] ?? 150); ?>" /></div>
      <div class="adm-field"><label>Extra per 100g (&#8377;)</label><input class="adm-input" type="number" name="extraPer100g" value="<?php echo intval($settings['courierDefaults']['extraPer100g'] ?? 10); ?>" /></div>
    </div>
  </div>

  <button type="submit" class="adm-btn adm-btn--primary">Save All Settings</button>
</form>
<?php renderMainAdminFooter(); ?>
