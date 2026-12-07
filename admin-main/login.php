<?php
require_once __DIR__ . '/../backend/lib/security.php';
startSecureSession();

if (isset($_GET['logout'])) {
    unset($_SESSION['auth_admin_main']);
    header('Location: login.php');
    exit;
}

if (currentMainAdmin()) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $error = 'Invalid security token. Please refresh and try again.';
    } else {
        $identifier = strtolower(trim($_POST['identifier'] ?? ''));
        $password = (string)($_POST['password'] ?? '');
        $admins = getStorage('admins', []);
        foreach ($admins as $adm) {
            if (strtolower($adm['email'] ?? '') === $identifier || strtolower($adm['username'] ?? '') === $identifier) {
                if (password_verify($password, $adm['passwordHash'] ?? '')) {
                    session_regenerate_id(true);
                    $_SESSION['auth_admin_main'] = [
                        'id' => $adm['id'],
                        'name' => $adm['name'],
                        'email' => $adm['email'],
                        'role' => 'admin_main',
                    ];
                    header('Location: dashboard.php');
                    exit;
                }
            }
        }
        $error = 'Invalid Main Admin email/username or password.';
    }
}
$csrf = getCsrfToken();
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Main Admin Login | Shine &amp; Happy</title>
  <link rel="icon" type="image/png" href="../image/logo/favicon.png" />
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="assets/admin.css" />
  <link rel="stylesheet" href="assets/main-panel.css" />
</head>
<body>
  <div class="adm-login-wrap">
    <form class="adm-login-card" method="post" action="login.php">
      <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>" />
      <div style="display:flex;align-items:center;gap:0.75rem;margin-bottom:1.25rem;">
        <img src="../image/logo/logo.jpeg" alt="Logo" style="width:44px;height:44px;border-radius:50%;object-fit:cover;" />
        <div>
          <strong style="display:block;font-size:1.1rem;">Main Website Admin</strong>
          <small style="color:#655d69;">Shine &amp; Happy (Greenlake Naturals)</small>
        </div>
      </div>
      <?php if ($error === '' && isset($_GET['reset'])): ?>
        <div class="adm-alert adm-alert--ok">Password reset successfully. Please sign in with your new password.</div>
      <?php endif; ?>
      <?php if ($error !== ''): ?>
        <div class="adm-alert adm-alert--err"><?php echo e($error); ?></div>
      <?php endif; ?>
      <div class="adm-field" style="margin-bottom:0.9rem;">
        <label for="identifier">Admin Email or Username</label>
        <input class="adm-input" type="text" id="identifier" name="identifier" required placeholder="admin@shineandhappy.com" />
      </div>
      <div class="adm-field" style="margin-bottom:1.25rem;">
        <label for="password">Password</label>
        <input class="adm-input" type="password" id="password" name="password" required placeholder="••••••••" />
      </div>
      <button type="submit" class="adm-btn adm-btn--primary" style="width:100%;">Sign In to Main Admin</button>
      <p style="font-size:0.8rem;margin:0.75rem 0 0;text-align:right;"><a href="forgot-password.php" style="color:inherit;">Forgot password?</a></p>
      <p style="font-size:0.75rem;color:#655d69;margin-top:1rem;margin-bottom:0;">
        Default credentials: <code>admin@shineandhappy.com</code> / <code>ShineAdmin@2026</code>
      </p>
    </form>
  </div>
</body>
</html>
