<?php
/**
 * Courier password reset is disabled: only the Main Admin can change courier login details.
 */
require_once __DIR__ . '/../backend/lib/security.php';
startSecureSession();
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    jsonResponse(['success' => false, 'error' => 'Please ask the Main Admin to reset your password.'], 403);
}
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Forgot Password | Courier Agent | Shine &amp; Happy</title>
  <link rel="icon" type="image/png" href="../image/logo/favicon.png" />
  <link rel="stylesheet" href="../admin-main/assets/admin.css" />
</head>
<body>
  <div class="adm-login-wrap">
    <div class="adm-login-card">
      <div style="display:flex;align-items:center;gap:0.75rem;margin-bottom:1.25rem;">
        <img src="../image/logo/logo.jpeg" alt="Logo" style="width:44px;height:44px;border-radius:50%;object-fit:cover;" />
        <div>
          <strong style="display:block;font-size:1.1rem;">Forgot your password?</strong>
          <small style="color:#655d69;">Shine &amp; Happy Courier Panel</small>
        </div>
      </div>
      <p style="font-size:0.92rem;line-height:1.55;color:#3f3a44;margin:0 0 1rem;">Courier passwords are managed by the shop owner. Please contact the owner — they can set a new User ID or password for you from the Main Admin panel.</p>
      <a href="login.php" class="adm-btn adm-btn--primary" style="width:100%;text-align:center;">&larr; Back to Sign In</a>
    </div>
  </div>
</body>
</html>
