<?php
/**
 * COURIER PANEL — My Account (read-only)
 * Courier login details (User ID / email / password) can only be changed by the
 * Main Admin (Main Admin → Account & Security → Courier Agent Login).
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/../backend/lib/admin_account.php';

$agent = requireCourierAgentPage();
// Courier agents only work on orders; account details are managed by the Main Admin.
header('Location: orders.php');
exit;
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    jsonResponse(['success' => false, 'error' => 'Login details can only be changed by the Main Admin.'], 403);
}
$account = getActiveAdminAccount('admin_courier') ?? [];

renderCourierHeader('My Account', 'profile', $agent);
?>
<div class="ax-head"><div><h1>My Account</h1><p>Your courier login details. Only the shop owner (Main Admin) can change them.</p></div></div>

<div class="adm-card" style="max-width:640px;">
  <dl class="ca-kv" style="grid-template-columns:160px 1fr;font-size:0.95rem;gap:0.6rem 1rem;">
    <dt>Name</dt><dd><strong><?php echo e($account['name'] ?? ($agent['name'] ?? 'Courier Agent')); ?></strong></dd>
    <dt>User ID</dt><dd style="font-family:'JetBrains Mono',monospace;"><?php echo e($account['username'] ?? '—'); ?></dd>
    <dt>Email</dt><dd><?php echo e($account['email'] ?? '—'); ?></dd>
    <dt>Role</dt><dd>Courier Agent</dd>
  </dl>
  <div class="adm-alert" style="margin-top:1.2rem;background:#eff6ff;border:1px solid #bfdbfe;color:#1e3a8a;">
    🔒 To change your User ID or password, please ask the shop owner. They can update it from the Main Admin panel.
  </div>
</div>
<?php renderCourierFooter(); ?>
