<?php
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/../backend/lib/admin_account.php';

$admin = requireMainAdminPage();
$account = getActiveAdminAccount('admin_main');
$csrf = getCsrfToken();

// Handle AJAX API requests
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        jsonResponse(['success' => false, 'error' => 'Invalid security token. Please refresh the page.'], 403);
    }
    $action = trim($_POST['action'] ?? '');
    if ($action === 'request_otp') {
        $purpose = trim($_POST['purpose'] ?? '');
        $res = requestAdminAccountOtp('admin_main', $purpose);
        jsonResponse($res);
    } elseif ($action === 'verify_otp') {
        $purpose = trim($_POST['purpose'] ?? '');
        $otp = trim($_POST['otp'] ?? '');
        $res = verifyAdminAccountOtp('admin_main', $purpose, $otp);
        jsonResponse($res);
    } elseif ($action === 'change_userid') {
        $newUserId = trim($_POST['new_user_id'] ?? '');
        $res = executeAdminChangeUserId('admin_main', $newUserId);
        jsonResponse($res);
    } elseif ($action === 'courier_login') {
        $res = executeCourierLoginChange(trim($_POST['agent_id'] ?? ''), (string)($_POST['cl_user_id'] ?? ''), (string)($_POST['cl_email'] ?? ''), (string)($_POST['cl_password'] ?? ''), (string)($_POST['cl_confirm'] ?? ''));
        jsonResponse($res);
    } elseif ($action === 'change_email') {
        $newEmail = trim($_POST['new_email'] ?? '');
        $res = executeAdminChangeEmail('admin_main', $newEmail);
        jsonResponse($res);
    } elseif ($action === 'change_password') {
        $newPass = (string)($_POST['new_password'] ?? '');
        $confirmPass = (string)($_POST['confirm_password'] ?? '');
        $res = executeAdminChangePassword('admin_main', $newPass, $confirmPass);
        jsonResponse($res);
    }
    jsonResponse(['success' => false, 'error' => 'Unknown action.'], 400);
}

renderMainAdminHeader('Account Settings & Security', 'profile', $admin);
?>
<div class="adm-card" style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1.25rem;">
  <div style="display:flex;align-items:center;gap:1rem;">
    <div style="width:58px;height:58px;border-radius:50%;background:linear-gradient(135deg, #162244 0%, #243668 100%);color:#ff9c42;display:flex;align-items:center;justify-content:center;font-size:1.6rem;font-weight:800;border:2px solid #ff9c42;">
      <?php echo strtoupper(substr($account['name'] ?? 'A', 0, 1)); ?>
    </div>
    <div>
      <h2 style="margin:0 0 4px;font-size:1.25rem;"><?php echo e($account['name'] ?? 'Main Administrator'); ?></h2>
      <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;">
        <span class="adm-pill" style="background:#e0f2fe;color:#0369a1;font-weight:700;">Role: Owner / Main Admin</span>
        <span class="adm-pill adm-pill--paid">&check; Security Verified</span>
      </div>
    </div>
  </div>
  <div style="display:flex;gap:1.5rem;flex-wrap:wrap;">
    <div>
      <div style="font-size:0.75rem;text-transform:uppercase;color:var(--adm-muted);font-weight:700;">Current User ID</div>
      <div id="dispUserId" style="font-size:1.15rem;font-weight:800;color:var(--adm-accent);font-family:monospace;"><?php echo e($account['username'] ?? 'admin'); ?></div>
    </div>
    <div>
      <div style="font-size:0.75rem;text-transform:uppercase;color:var(--adm-muted);font-weight:700;">Registered Email</div>
      <div id="dispEmail" style="font-size:0.95rem;font-weight:600;color:var(--adm-text);"><?php echo e($account['email'] ?? 'admin@shineandhappy.com'); ?></div>
    </div>
  </div>
</div>

<div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(360px, 1fr));gap:1.5rem;">

  <!-- SECTION 1: CHANGE USER ID VIA EMAIL OTP -->
  <div class="adm-card" style="margin-bottom:0;">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:0.75rem;">
      <h2 style="margin:0;font-size:1.15rem;display:flex;align-items:center;gap:8px;">
        <span style="display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:7px;background:#fff0e5;color:#e86a33;font-size:0.85rem;font-weight:800;">1</span>
        Change User ID
      </h2>
      <span class="adm-pill" style="background:#fef3c7;color:#92400e;">Email OTP Required</span>
    </div>
    <p style="font-size:0.85rem;color:var(--adm-muted);margin:0 0 1rem;line-height:1.45;">
      Update the unique User ID you use to log into the Main Admin panel. A 6-digit verification code will be sent to the owner email (<code><?php echo e(maskEmailAddress(getAdminOtpRecipientEmail())); ?></code>).
    </p>

    <div id="uidAlert" style="display:none;" class="adm-alert"></div>

    <!-- Step 1: Request OTP -->
    <div id="uidStep1">
      <div style="background:#faf8f5;border:1px solid var(--adm-border);border-radius:10px;padding:1rem;margin-bottom:1rem;">
        <div style="font-size:0.82rem;font-weight:700;color:var(--adm-text);margin-bottom:4px;">Step 1: Request Email Verification Code</div>
        <div style="font-size:0.8rem;color:var(--adm-muted);">Click below to receive a single-use 6-digit code via secure SMTP. The code is valid for 10 minutes.</div>
      </div>
      <button type="button" class="adm-btn adm-btn--primary" id="uidReqOtpBtn" onclick="requestOtp('change_userid')">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
        Send OTP to Owner Email
      </button>
    </div>

    <!-- Step 2: Enter OTP -->
    <div id="uidStep2" style="display:none;margin-top:1rem;">
      <div class="adm-field" style="margin-bottom:0.85rem;">
        <label for="uidOtpInput">Enter 6-Digit Email OTP</label>
        <div style="display:flex;gap:8px;">
          <input type="text" id="uidOtpInput" class="adm-input" maxlength="6" placeholder="000000" style="font-size:1.25rem;letter-spacing:6px;font-family:monospace;font-weight:800;max-width:180px;text-align:center;" />
          <button type="button" class="adm-btn adm-btn--green" onclick="verifyOtp('change_userid')">Verify Code</button>
        </div>
      </div>
      <div style="display:flex;align-items:center;gap:12px;font-size:0.8rem;color:var(--adm-muted);">
        <span id="uidCooldownTxt"></span>
        <button type="button" id="uidResendBtn" class="adm-btn adm-btn--ghost" style="padding:0.25rem 0.6rem;font-size:0.75rem;display:none;" onclick="requestOtp('change_userid')">Resend Code</button>
      </div>
    </div>

    <!-- Step 3: Enter New User ID -->
    <div id="uidStep3" style="display:none;margin-top:1rem;">
      <div style="background:#e1f5ea;border:1px solid #bbf7d0;color:#166534;border-radius:10px;padding:0.75rem 1rem;font-size:0.82rem;font-weight:700;margin-bottom:1rem;">
        &check; Verification code verified! Enter your new User ID below.
      </div>
      <div class="adm-field" style="margin-bottom:0.85rem;">
        <label for="uidNewInput">New User ID / Username</label>
        <input type="text" id="uidNewInput" class="adm-input" placeholder="e.g. shine_superadmin" maxlength="30" />
        <small style="color:var(--adm-muted);font-size:0.75rem;">Allowed: 3–30 alphanumeric characters, hyphens, dots, or underscores.</small>
      </div>
      <button type="button" class="adm-btn adm-btn--primary" onclick="submitChangeUserId()">Save New User ID</button>
    </div>
  </div>

  <!-- SECTION 2: CHANGE PASSWORD VIA EMAIL OTP -->
  <div class="adm-card" style="margin-bottom:0;">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:0.75rem;">
      <h2 style="margin:0;font-size:1.15rem;display:flex;align-items:center;gap:8px;">
        <span style="display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:7px;background:#e0f2fe;color:#0369a1;font-size:0.85rem;font-weight:800;">2</span>
        Change Password
      </h2>
      <span class="adm-pill" style="background:#fef3c7;color:#92400e;">Email OTP Required</span>
    </div>
    <p style="font-size:0.85rem;color:var(--adm-muted);margin:0 0 1rem;line-height:1.45;">
      Update your Main Admin password securely. An Email OTP verification code is required before password modification. Passwords are saved with bcrypt encryption.
    </p>

    <div id="pwdAlert" style="display:none;" class="adm-alert"></div>

    <!-- Step 1: Request OTP -->
    <div id="pwdStep1">
      <div style="background:#faf8f5;border:1px solid var(--adm-border);border-radius:10px;padding:1rem;margin-bottom:1rem;">
        <div style="font-size:0.82rem;font-weight:700;color:var(--adm-text);margin-bottom:4px;">Step 1: Request Email Verification Code</div>
        <div style="font-size:0.8rem;color:var(--adm-muted);">Click below to receive a single-use 6-digit code via secure SMTP. The code is valid for 10 minutes.</div>
      </div>
      <button type="button" class="adm-btn adm-btn--primary" id="pwdReqOtpBtn" onclick="requestOtp('change_password')">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
        Send OTP to Owner Email
      </button>
    </div>

    <!-- Step 2: Enter OTP -->
    <div id="pwdStep2" style="display:none;margin-top:1rem;">
      <div class="adm-field" style="margin-bottom:0.85rem;">
        <label for="pwdOtpInput">Enter 6-Digit Email OTP</label>
        <div style="display:flex;gap:8px;">
          <input type="text" id="pwdOtpInput" class="adm-input" maxlength="6" placeholder="000000" style="font-size:1.25rem;letter-spacing:6px;font-family:monospace;font-weight:800;max-width:180px;text-align:center;" />
          <button type="button" class="adm-btn adm-btn--green" onclick="verifyOtp('change_password')">Verify Code</button>
        </div>
      </div>
      <div style="display:flex;align-items:center;gap:12px;font-size:0.8rem;color:var(--adm-muted);">
        <span id="pwdCooldownTxt"></span>
        <button type="button" id="pwdResendBtn" class="adm-btn adm-btn--ghost" style="padding:0.25rem 0.6rem;font-size:0.75rem;display:none;" onclick="requestOtp('change_password')">Resend Code</button>
      </div>
    </div>

    <!-- Step 3: Enter New Password -->
    <div id="pwdStep3" style="display:none;margin-top:1rem;">
      <div style="background:#e1f5ea;border:1px solid #bbf7d0;color:#166534;border-radius:10px;padding:0.75rem 1rem;font-size:0.82rem;font-weight:700;margin-bottom:1rem;">
        &check; Verification code verified! Enter your new password below.
      </div>
      <div class="adm-field" style="margin-bottom:0.85rem;">
        <label for="pwdNewInput">New Password</label>
        <input type="password" id="pwdNewInput" class="adm-input" placeholder="At least 8 characters" />
      </div>
      <div class="adm-field" style="margin-bottom:0.85rem;">
        <label for="pwdConfirmInput">Confirm New Password</label>
        <input type="password" id="pwdConfirmInput" class="adm-input" placeholder="Repeat new password" />
      </div>
      <button type="button" class="adm-btn adm-btn--primary" onclick="submitChangePassword()">Save New Password</button>
    </div>
  </div>

  <!-- SECTION 3: CHANGE EMAIL ID VIA EMAIL OTP -->
  <div class="adm-card" style="margin-bottom:0;">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:0.75rem;">
      <h2 style="margin:0;font-size:1.15rem;display:flex;align-items:center;gap:8px;">
        <span style="display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:7px;background:#e1f5ea;color:#166534;font-size:0.85rem;font-weight:800;">3</span>
        Change Email ID
      </h2>
      <span class="adm-pill" style="background:#fef3c7;color:#92400e;">Email OTP Required</span>
    </div>
    <p style="font-size:0.85rem;color:var(--adm-muted);margin:0 0 1rem;line-height:1.45;">
      Update the email ID linked to your Main Admin account. The verification code is always sent to the owner email (<code><?php echo e(maskEmailAddress(getAdminOtpRecipientEmail())); ?></code>), not to the new address.
    </p>

    <div id="emlAlert" style="display:none;" class="adm-alert"></div>

    <!-- Step 1: Request OTP -->
    <div id="emlStep1">
      <div style="background:#faf8f5;border:1px solid var(--adm-border);border-radius:10px;padding:1rem;margin-bottom:1rem;">
        <div style="font-size:0.82rem;font-weight:700;color:var(--adm-text);margin-bottom:4px;">Step 1: Request Email Verification Code</div>
        <div style="font-size:0.8rem;color:var(--adm-muted);">Click below to receive a single-use 6-digit code via secure SMTP. The code is valid for 10 minutes.</div>
      </div>
      <button type="button" class="adm-btn adm-btn--primary" id="emlReqOtpBtn" onclick="requestOtp('change_email')">
        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
        Send OTP to Owner Email
      </button>
    </div>

    <!-- Step 2: Enter OTP -->
    <div id="emlStep2" style="display:none;margin-top:1rem;">
      <div class="adm-field" style="margin-bottom:0.85rem;">
        <label for="emlOtpInput">Enter 6-Digit Email OTP</label>
        <div style="display:flex;gap:8px;">
          <input type="text" id="emlOtpInput" class="adm-input" maxlength="6" placeholder="000000" style="font-size:1.25rem;letter-spacing:6px;font-family:monospace;font-weight:800;max-width:180px;text-align:center;" />
          <button type="button" class="adm-btn adm-btn--green" onclick="verifyOtp('change_email')">Verify Code</button>
        </div>
      </div>
      <div style="display:flex;align-items:center;gap:12px;font-size:0.8rem;color:var(--adm-muted);">
        <span id="emlCooldownTxt"></span>
        <button type="button" id="emlResendBtn" class="adm-btn adm-btn--ghost" style="padding:0.25rem 0.6rem;font-size:0.75rem;display:none;" onclick="requestOtp('change_email')">Resend Code</button>
      </div>
    </div>

    <!-- Step 3: Enter New Email -->
    <div id="emlStep3" style="display:none;margin-top:1rem;">
      <div style="background:#e1f5ea;border:1px solid #bbf7d0;color:#166534;border-radius:10px;padding:0.75rem 1rem;font-size:0.82rem;font-weight:700;margin-bottom:1rem;">
        &check; Verification code verified! Enter your new email ID below.
      </div>
      <div class="adm-field" style="margin-bottom:0.85rem;">
        <label for="emlNewInput">New Email ID</label>
        <input type="email" id="emlNewInput" class="adm-input" placeholder="name@example.com" maxlength="120" />
      </div>
      <button type="button" class="adm-btn adm-btn--primary" onclick="submitChangeEmail()">Save New Email ID</button>
    </div>
  </div>


  <!-- SECTION 4: COURIER AGENT LOGIN (Main Admin only) -->
  <?php $courierAgents = getCourierAgentAccounts(); $ca0 = $courierAgents[0] ?? []; ?>
  <div class="adm-card" style="margin-bottom:0;">
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:0.75rem;">
      <h2 style="margin:0;font-size:1.15rem;display:flex;align-items:center;gap:8px;">
        <span style="display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:7px;background:#ede9fe;color:#6d28d9;font-size:0.85rem;font-weight:800;">4</span>
        Courier Agent Login
      </h2>
      <span class="adm-pill" style="background:#fef3c7;color:#92400e;">Email OTP Required</span>
    </div>
    <p style="font-size:0.85rem;color:var(--adm-muted);margin:0 0 1rem;line-height:1.45;">
      Only you (Main Admin) can change the courier agent&rsquo;s User ID, email or password. Current courier User ID: <code id="clCurrentUid"><?php echo e($ca0['username'] ?? '—'); ?></code>. The code goes to the owner email (<code><?php echo e(maskEmailAddress(getAdminOtpRecipientEmail())); ?></code>).
    </p>
    <div id="clAlert" style="display:none;" class="adm-alert"></div>
    <div id="clStep1">
      <button type="button" class="adm-btn adm-btn--primary" id="clReqOtpBtn" onclick="requestOtp('courier_login')">Send OTP to Owner Email</button>
    </div>
    <div id="clStep2" style="display:none;margin-top:1rem;">
      <div class="adm-field" style="margin-bottom:0.85rem;">
        <label for="clOtpInput">Enter 6-Digit Email OTP</label>
        <div style="display:flex;gap:8px;">
          <input type="text" id="clOtpInput" class="adm-input" maxlength="6" placeholder="000000" style="font-size:1.25rem;letter-spacing:6px;font-family:monospace;font-weight:800;max-width:180px;text-align:center;" />
          <button type="button" class="adm-btn adm-btn--green" onclick="verifyOtp('courier_login')">Verify Code</button>
        </div>
      </div>
      <div style="display:flex;align-items:center;gap:12px;font-size:0.8rem;color:var(--adm-muted);">
        <span id="clCooldownTxt"></span>
        <button type="button" id="clResendBtn" class="adm-btn adm-btn--ghost" style="padding:0.25rem 0.6rem;font-size:0.75rem;display:none;" onclick="requestOtp('courier_login')">Resend Code</button>
      </div>
    </div>
    <div id="clStep3" style="display:none;margin-top:1rem;">
      <?php if (count($courierAgents) > 1): ?>
        <div class="adm-field" style="margin-bottom:0.85rem;"><label for="clAgent">Courier account</label>
          <select id="clAgent" class="adm-input"><?php foreach ($courierAgents as $ag): ?><option value="<?php echo e($ag['id']); ?>"><?php echo e(($ag['name'] ?? '') . ' (' . ($ag['username'] ?? '') . ')'); ?></option><?php endforeach; ?></select>
        </div>
      <?php else: ?>
        <input type="hidden" id="clAgent" value="<?php echo e($ca0['id'] ?? ''); ?>" />
      <?php endif; ?>
      <p style="font-size:0.8rem;color:var(--adm-muted);margin:0 0 0.75rem;">Fill only what you want to change. Leave the rest empty.</p>
      <div class="adm-field" style="margin-bottom:0.75rem;"><label for="clUid">New User ID</label><input type="text" id="clUid" class="adm-input" maxlength="30" placeholder="<?php echo e($ca0['username'] ?? ''); ?>" /></div>
      <div class="adm-field" style="margin-bottom:0.75rem;"><label for="clEmail">New email</label><input type="email" id="clEmail" class="adm-input" placeholder="<?php echo e($ca0['email'] ?? ''); ?>" /></div>
      <div class="adm-field" style="margin-bottom:0.75rem;"><label for="clPwd">New password</label><input type="password" id="clPwd" class="adm-input" placeholder="At least 8 characters" autocomplete="new-password" /></div>
      <div class="adm-field" style="margin-bottom:0.85rem;"><label for="clPwd2">Confirm new password</label><input type="password" id="clPwd2" class="adm-input" autocomplete="new-password" /></div>
      <button type="button" class="adm-btn adm-btn--primary" onclick="submitCourierLogin()">Save Courier Login</button>
    </div>
  </div>

</div>

<script>
var csrfToken = "<?php echo e($csrf); ?>";
var otpPrefixes = { change_userid: 'uid', change_password: 'pwd', change_email: 'eml', courier_login: 'cl' };

function showAlert(prefix, msg, isOk) {
  var el = document.getElementById(prefix + 'Alert');
  if (!el) return;
  el.className = 'adm-alert ' + (isOk ? 'adm-alert--ok' : 'adm-alert--err');
  el.innerHTML = msg;
  el.style.display = 'block';
}

function startCooldownTimer(prefix, seconds) {
  var txt = document.getElementById(prefix + 'CooldownTxt');
  var btn = document.getElementById(prefix + 'ResendBtn');
  var rem = seconds;
  btn.style.display = 'none';
  txt.style.display = 'inline';
  txt.innerText = 'Resend available in ' + rem + 's';
  var timer = setInterval(function() {
    rem--;
    if (rem <= 0) {
      clearInterval(timer);
      txt.style.display = 'none';
      btn.style.display = 'inline-block';
    } else {
      txt.innerText = 'Resend available in ' + rem + 's';
    }
  }, 1000);
}

function requestOtp(purpose) {
  var pfx = otpPrefixes[purpose];
  var btn = document.getElementById(pfx + 'ReqOtpBtn');
  if (btn) btn.disabled = true;

  var fd = new FormData();
  fd.append('action', 'request_otp');
  fd.append('purpose', purpose);
  fd.append('csrf_token', csrfToken);

  fetch('profile.php', {
    method: 'POST',
    body: fd,
    headers: { 'X-Requested-With': 'XMLHttpRequest' }
  })
  .then(function(r) { return r.json(); })
  .then(function(res) {
    if (btn) btn.disabled = false;
    if (res.success) {
      showAlert(pfx, res.message, true);
      document.getElementById(pfx + 'Step1').style.display = 'none';
      document.getElementById(pfx + 'Step2').style.display = 'block';
      startCooldownTimer(pfx, res.cooldown || 60);
    } else {
      showAlert(pfx, res.error || 'Failed to send OTP code.', false);
    }
  })
  .catch(function(err) {
    if (btn) btn.disabled = false;
    showAlert(pfx, 'Network or server error while requesting OTP.', false);
  });
}

function verifyOtp(purpose) {
  var pfx = otpPrefixes[purpose];
  var code = document.getElementById(pfx + 'OtpInput').value.trim();
  if (code.length !== 6) {
    showAlert(pfx, 'Please enter a complete 6-digit numeric verification code.', false);
    return;
  }

  var fd = new FormData();
  fd.append('action', 'verify_otp');
  fd.append('purpose', purpose);
  fd.append('otp', code);
  fd.append('csrf_token', csrfToken);

  fetch('profile.php', {
    method: 'POST',
    body: fd,
    headers: { 'X-Requested-With': 'XMLHttpRequest' }
  })
  .then(function(r) { return r.json(); })
  .then(function(res) {
    if (res.success) {
      showAlert(pfx, res.message, true);
      document.getElementById(pfx + 'Step2').style.display = 'none';
      document.getElementById(pfx + 'Step3').style.display = 'block';
    } else {
      showAlert(pfx, res.error || 'Invalid verification code.', false);
    }
  })
  .catch(function(err) {
    showAlert(pfx, 'Network or server error while verifying code.', false);
  });
}

function submitChangeUserId() {
  var newId = document.getElementById('uidNewInput').value.trim();
  if (!newId) {
    showAlert('uid', 'Please enter a valid new User ID.', false);
    return;
  }

  var fd = new FormData();
  fd.append('action', 'change_userid');
  fd.append('new_user_id', newId);
  fd.append('csrf_token', csrfToken);

  fetch('profile.php', {
    method: 'POST',
    body: fd,
    headers: { 'X-Requested-With': 'XMLHttpRequest' }
  })
  .then(function(r) { return r.json(); })
  .then(function(res) {
    if (res.success) {
      showAlert('uid', res.message, true);
      document.getElementById('uidStep3').style.display = 'none';
      document.getElementById('dispUserId').innerText = res.newUserId;
    } else {
      showAlert('uid', res.error || 'Failed to update User ID.', false);
    }
  })
  .catch(function(err) {
    showAlert('uid', 'Network error while saving new User ID.', false);
  });
}

function submitChangeEmail() {
  var newEmail = document.getElementById('emlNewInput').value.trim();
  if (!newEmail || newEmail.indexOf('@') < 1) {
    showAlert('eml', 'Please enter a valid new email ID.', false);
    return;
  }

  var fd = new FormData();
  fd.append('action', 'change_email');
  fd.append('new_email', newEmail);
  fd.append('csrf_token', csrfToken);

  fetch('profile.php', {
    method: 'POST',
    body: fd,
    headers: { 'X-Requested-With': 'XMLHttpRequest' }
  })
  .then(function(r) { return r.json(); })
  .then(function(res) {
    if (res.success) {
      showAlert('eml', res.message, true);
      document.getElementById('emlStep3').style.display = 'none';
      document.getElementById('dispEmail').innerText = res.newEmail;
    } else {
      showAlert('eml', res.error || 'Failed to update email ID.', false);
    }
  })
  .catch(function(err) {
    showAlert('eml', 'Network error while saving new email ID.', false);
  });
}

function submitCourierLogin() {
  var fd = new FormData();
  fd.append('action', 'courier_login');
  fd.append('agent_id', document.getElementById('clAgent').value);
  fd.append('cl_user_id', document.getElementById('clUid').value.trim());
  fd.append('cl_email', document.getElementById('clEmail').value.trim());
  fd.append('cl_password', document.getElementById('clPwd').value);
  fd.append('cl_confirm', document.getElementById('clPwd2').value);
  fd.append('csrf_token', csrfToken);
  fetch('profile.php', { method: 'POST', body: fd, headers: { 'X-Requested-With': 'XMLHttpRequest' } })
    .then(function (r) { return r.json(); })
    .then(function (res) {
      if (res.success) {
        showAlert('cl', res.message, true);
        document.getElementById('clStep3').style.display = 'none';
        if (res.username) document.getElementById('clCurrentUid').innerText = res.username;
      } else {
        showAlert('cl', res.error || 'Failed to update courier login.', false);
      }
    })
    .catch(function () { showAlert('cl', 'Network error while saving courier login.', false); });
}

function submitChangePassword() {
  var p1 = document.getElementById('pwdNewInput').value;
  var p2 = document.getElementById('pwdConfirmInput').value;
  if (!p1 || p1.length < 8) {
    showAlert('pwd', 'Password must be at least 8 characters long.', false);
    return;
  }
  if (p1 !== p2) {
    showAlert('pwd', 'Passwords do not match.', false);
    return;
  }

  var fd = new FormData();
  fd.append('action', 'change_password');
  fd.append('new_password', p1);
  fd.append('confirm_password', p2);
  fd.append('csrf_token', csrfToken);

  fetch('profile.php', {
    method: 'POST',
    body: fd,
    headers: { 'X-Requested-With': 'XMLHttpRequest' }
  })
  .then(function(r) { return r.json(); })
  .then(function(res) {
    if (res.success) {
      showAlert('pwd', res.message, true);
      document.getElementById('pwdStep3').style.display = 'none';
    } else {
      showAlert('pwd', res.error || 'Failed to update password.', false);
    }
  })
  .catch(function(err) {
    showAlert('pwd', 'Network error while saving new password.', false);
  });
}
</script>
<?php renderMainAdminFooter(); ?>
