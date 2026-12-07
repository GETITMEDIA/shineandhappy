<?php
require_once __DIR__ . '/../backend/lib/admin_account.php';
startSecureSession();

$role = 'admin_main';

// AJAX endpoints for the reset flow
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && strtolower($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'xmlhttprequest') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        jsonResponse(['success' => false, 'error' => 'Invalid security token. Please refresh the page.'], 403);
    }
    $action = trim($_POST['action'] ?? '');
    if ($action === 'request_otp') {
        jsonResponse(requestAdminPasswordResetOtp($role, (string)($_POST['identifier'] ?? '')));
    } elseif ($action === 'verify_otp') {
        jsonResponse(verifyAdminPasswordResetOtp($role, (string)($_POST['otp'] ?? '')));
    } elseif ($action === 'reset_password') {
        jsonResponse(executeAdminPasswordReset($role, (string)($_POST['new_password'] ?? ''), (string)($_POST['confirm_password'] ?? '')));
    }
    jsonResponse(['success' => false, 'error' => 'Unknown action.'], 400);
}

$csrf = getCsrfToken();
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Reset Password | Main Admin | Shine &amp; Happy</title>
  <link rel="icon" type="image/png" href="../image/logo/favicon.png" />
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="assets/admin.css" />
  <link rel="stylesheet" href="assets/main-panel.css" />
</head>
<body>
  <div class="adm-login-wrap">
    <div class="adm-login-card">
      <div style="display:flex;align-items:center;gap:0.75rem;margin-bottom:1.25rem;">
        <img src="../image/logo/logo.jpeg" alt="Logo" style="width:44px;height:44px;border-radius:50%;object-fit:cover;" />
        <div>
          <strong style="display:block;font-size:1.1rem;">Reset Main Admin Password</strong>
          <small style="color:#655d69;">Shine &amp; Happy (Greenlake Naturals)</small>
        </div>
      </div>

      <div id="fpAlert" class="adm-alert" style="display:none;"></div>

      <!-- Step 1: Identify account -->
      <form id="fpStep1" onsubmit="fpRequestOtp(); return false;">
        <p style="font-size:0.85rem;color:#655d69;margin:0 0 1rem;line-height:1.45;">
          Enter your User ID or account email. A 6-digit verification code will be sent to the owner email (<code><?php echo e(maskEmailAddress(getAdminOtpRecipientEmail())); ?></code>).
        </p>
        <div class="adm-field" style="margin-bottom:1.25rem;">
          <label for="fpIdentifier">Admin Email or Username</label>
          <input class="adm-input" type="text" id="fpIdentifier" required autocomplete="username" placeholder="admin" />
        </div>
        <button type="submit" id="fpReqBtn" class="adm-btn adm-btn--primary" style="width:100%;">Send OTP to Owner Email</button>
      </form>

      <!-- Step 2: Verify OTP -->
      <form id="fpStep2" style="display:none;" onsubmit="fpVerifyOtp(); return false;">
        <div class="adm-field" style="margin-bottom:0.85rem;">
          <label for="fpOtp">Enter 6-Digit Email OTP</label>
          <input class="adm-input" type="text" id="fpOtp" maxlength="6" inputmode="numeric" autocomplete="one-time-code" placeholder="000000" style="font-size:1.25rem;letter-spacing:6px;font-family:monospace;font-weight:800;text-align:center;" />
        </div>
        <button type="submit" class="adm-btn adm-btn--green" style="width:100%;">Verify Code</button>
        <div style="display:flex;align-items:center;gap:12px;font-size:0.8rem;color:#655d69;margin-top:0.75rem;">
          <span id="fpCooldownTxt"></span>
          <button type="button" id="fpResendBtn" class="adm-btn adm-btn--ghost" style="padding:0.25rem 0.6rem;font-size:0.75rem;display:none;" onclick="fpRequestOtp()">Resend Code</button>
        </div>
      </form>

      <!-- Step 3: New password -->
      <form id="fpStep3" style="display:none;" onsubmit="fpResetPassword(); return false;">
        <div class="adm-field" style="margin-bottom:0.85rem;">
          <label for="fpNewPwd">New Password</label>
          <input class="adm-input" type="password" id="fpNewPwd" autocomplete="new-password" placeholder="At least 8 characters" />
        </div>
        <div class="adm-field" style="margin-bottom:1.25rem;">
          <label for="fpConfirmPwd">Confirm New Password</label>
          <input class="adm-input" type="password" id="fpConfirmPwd" autocomplete="new-password" placeholder="Repeat new password" />
        </div>
        <button type="submit" class="adm-btn adm-btn--primary" style="width:100%;">Save New Password</button>
      </form>

      <p style="font-size:0.8rem;margin:1rem 0 0;"><a href="login.php" style="color:inherit;">&larr; Back to Sign In</a></p>
    </div>
  </div>

<script>
var csrfToken = "<?php echo e($csrf); ?>";

function fpAlert(msg, isOk) {
  var el = document.getElementById('fpAlert');
  el.className = 'adm-alert ' + (isOk ? 'adm-alert--ok' : 'adm-alert--err');
  el.textContent = msg;
  el.style.display = 'block';
}

function fpShow(step) {
  [1, 2, 3].forEach(function(n) {
    document.getElementById('fpStep' + n).style.display = (n === step) ? 'block' : 'none';
  });
}

function fpPost(data) {
  var fd = new FormData();
  Object.keys(data).forEach(function(k) { fd.append(k, data[k]); });
  fd.append('csrf_token', csrfToken);
  return fetch('forgot-password.php', {
    method: 'POST',
    body: fd,
    credentials: 'same-origin',
    headers: { 'X-Requested-With': 'XMLHttpRequest' }
  }).then(function(r) { return r.json(); });
}

function fpCooldown(seconds) {
  var txt = document.getElementById('fpCooldownTxt');
  var btn = document.getElementById('fpResendBtn');
  var rem = seconds;
  btn.style.display = 'none';
  txt.style.display = 'inline';
  txt.textContent = 'Resend available in ' + rem + 's';
  var timer = setInterval(function() {
    rem--;
    if (rem <= 0) {
      clearInterval(timer);
      txt.style.display = 'none';
      btn.style.display = 'inline-block';
    } else {
      txt.textContent = 'Resend available in ' + rem + 's';
    }
  }, 1000);
}

function fpRequestOtp() {
  var id = document.getElementById('fpIdentifier').value.trim();
  if (!id) { fpAlert('Please enter your User ID or account email.', false); return; }
  var btn = document.getElementById('fpReqBtn');
  btn.disabled = true;
  fpPost({ action: 'request_otp', identifier: id })
    .then(function(res) {
      btn.disabled = false;
      if (res.success) {
        fpAlert(res.message, true);
        fpShow(2);
        fpCooldown(res.cooldown || 60);
      } else {
        fpAlert(res.error || 'Failed to send OTP code.', false);
      }
    })
    .catch(function() { btn.disabled = false; fpAlert('Network or server error while requesting OTP.', false); });
}

function fpVerifyOtp() {
  var code = document.getElementById('fpOtp').value.trim();
  if (!/^\d{6}$/.test(code)) { fpAlert('Please enter a complete 6-digit numeric verification code.', false); return; }
  fpPost({ action: 'verify_otp', otp: code })
    .then(function(res) {
      if (res.success) {
        fpAlert(res.message, true);
        fpShow(3);
      } else {
        fpAlert(res.error || 'Invalid verification code.', false);
      }
    })
    .catch(function() { fpAlert('Network or server error while verifying code.', false); });
}

function fpResetPassword() {
  var p1 = document.getElementById('fpNewPwd').value;
  var p2 = document.getElementById('fpConfirmPwd').value;
  if (!p1 || p1.length < 8) { fpAlert('Password must be at least 8 characters long.', false); return; }
  if (p1 !== p2) { fpAlert('Passwords do not match.', false); return; }
  fpPost({ action: 'reset_password', new_password: p1, confirm_password: p2 })
    .then(function(res) {
      if (res.success) {
        window.location.href = 'login.php?reset=1';
      } else {
        fpAlert(res.error || 'Failed to reset password.', false);
      }
    })
    .catch(function() { fpAlert('Network error while saving new password.', false); });
}
</script>
</body>
</html>
