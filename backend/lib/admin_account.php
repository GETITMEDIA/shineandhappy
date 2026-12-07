<?php
/**
 * ============================================================================
 * SECURE ADMIN ACCOUNT MANAGEMENT (Main Admin & Courier Agent Admin)
 * Handles User ID, Email ID & Password changes (logged in) and Forgot-Password
 * reset (logged out) via 6-digit Email OTP with SMTP dispatch, 10-minute expiry,
 * single-use enforcement, 60s cooldown, 5 codes/hour, max 5 attempts, bcrypt
 * hashing, and email notifications.
 *
 * ALL admin / courier-agent OTPs and security notices are delivered ONLY to the
 * fixed owner mailbox (ADMIN_OTP_RECIPIENT_EMAIL) — never to the email stored on
 * the account and never to an email typed into a form.
 * ============================================================================
 */

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/mailer.php';

/** Fixed owner mailbox that receives every admin/courier credential OTP. */
if (!defined('ADMIN_OTP_RECIPIENT_EMAIL')) {
    define('ADMIN_OTP_RECIPIENT_EMAIL', 'ShineAndHappy05@gmail.com');
}

const ADMIN_OTP_EXPIRY_SECONDS   = 600;  // 10 minutes
const ADMIN_OTP_COOLDOWN_SECONDS = 60;   // between requests
const ADMIN_OTP_MAX_PER_HOUR     = 5;    // requests per account+purpose
const ADMIN_OTP_MAX_ATTEMPTS     = 5;    // wrong guesses per code
const ADMIN_OTP_TOKEN_TTL        = 900;  // 15 min to finish after verifying

/** Purposes available to a logged-in admin/agent from the profile page. */
const ADMIN_OTP_PROFILE_PURPOSES = ['change_userid', 'change_password', 'change_email', 'courier_login'];

function getAdminOtpRecipientEmail(): string {
    return ADMIN_OTP_RECIPIENT_EMAIL;
}

function maskEmailAddress(string $email): string {
    $parts = explode('@', $email);
    if (count($parts) !== 2) return $email;
    $name = $parts[0];
    $len = strlen($name);
    if ($len <= 2) {
        $maskedName = $name[0] . '*';
    } else {
        $maskedName = substr($name, 0, 2) . str_repeat('*', max(3, $len - 3)) . substr($name, -1);
    }
    return $maskedName . '@' . $parts[1];
}

function adminRoleLabel(string $role): string {
    return $role === 'admin_main' ? 'Main Website Administrator' : 'Courier Dispatch Agent';
}

function adminAccountStorageKey(string $role): ?string {
    if ($role === 'admin_main') return 'admins';
    if ($role === 'admin_courier') return 'agents';
    return null;
}

function findAdminAccountById(string $role, string $accountId): ?array {
    $key = adminAccountStorageKey($role);
    if ($key === null || $accountId === '') return null;
    foreach (getStorage($key, []) as $acc) {
        if (($acc['id'] ?? '') === $accountId) {
            return $acc;
        }
    }
    return null;
}

/** Same identifier matching as the panel login pages (User ID or account email). */
function findAdminAccountByIdentifier(string $role, string $identifier): ?array {
    $key = adminAccountStorageKey($role);
    $identifier = strtolower(trim($identifier));
    if ($key === null || $identifier === '') return null;
    foreach (getStorage($key, []) as $acc) {
        if ($role === 'admin_courier' && empty($acc['active'])) continue;
        if (strtolower($acc['email'] ?? '') === $identifier || strtolower($acc['username'] ?? '') === $identifier) {
            return $acc;
        }
    }
    return null;
}

function getActiveAdminAccount(string $role): ?array {
    startSecureSession();
    if ($role === 'admin_main') {
        $cur = currentMainAdmin();
    } elseif ($role === 'admin_courier') {
        $cur = currentCourierAgent();
    } else {
        return null;
    }
    if (!$cur) return null;
    return findAdminAccountById($role, (string)($cur['id'] ?? ''));
}

/** Update fields on one admin/agent record by id. */
function saveAdminAccountFields(string $role, string $accountId, array $fields): bool {
    $key = adminAccountStorageKey($role);
    if ($key === null) return false;
    $list = getStorage($key, []);
    $found = false;
    foreach ($list as &$acc) {
        if (($acc['id'] ?? '') === $accountId) {
            foreach ($fields as $k => $v) {
                $acc[$k] = $v;
            }
            $acc['updatedAt'] = date('c');
            $found = true;
            break;
        }
    }
    unset($acc);
    if ($found) {
        saveStorage($key, $list);
    }
    return $found;
}

function adminOtpPurposeKey(string $role, string $purpose): string {
    return 'admin_' . $role . '_' . $purpose;
}

/** OTP rows are bound to the account id (the recipient mailbox is shared by all accounts). */
function adminOtpRowMatches(array $row, string $role, string $accountId, string $purpose): bool {
    return ($row['channel'] ?? '') === 'email'
        && ($row['purpose'] ?? '') === adminOtpPurposeKey($role, $purpose)
        && ($row['accountId'] ?? '') === $accountId;
}

function checkAdminOtpCooldown(string $role, string $accountId, string $purpose, int $cooldownSeconds = ADMIN_OTP_COOLDOWN_SECONDS): int {
    $otps = getStorage('otps', []);
    $now = time();
    for ($i = count($otps) - 1; $i >= 0; $i--) {
        if (adminOtpRowMatches($otps[$i], $role, $accountId, $purpose)) {
            $elapsed = $now - intval($otps[$i]['createdAt'] ?? 0);
            return $elapsed < $cooldownSeconds ? $cooldownSeconds - $elapsed : 0;
        }
    }
    return 0;
}

/** Shared HTML wrapper for admin security emails. */
function renderAdminSecurityEmail(string $role, string $subtitle, array $account, string $innerHtml): string {
    return '
    <div style="font-family:\'Segoe UI\',Helvetica,Arial,sans-serif;max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #e5e7eb;border-radius:14px;overflow:hidden;box-shadow:0 6px 20px rgba(0,0,0,0.06);">
      <div style="background:#162244;color:#ffffff;padding:24px;text-align:center;">
        <h2 style="margin:0;font-size:20px;letter-spacing:0.5px;color:#ff9c42;">Shine &amp; Happy</h2>
        <p style="margin:4px 0 0;font-size:13px;color:rgba(255,255,255,0.8);">' . e(adminRoleLabel($role)) . ' ' . e($subtitle) . '</p>
      </div>
      <div style="padding:28px 24px;color:#1f2937;line-height:1.6;">
        <p style="margin:0 0 16px;font-size:15px;">Hello <strong>' . e($account['name'] ?? 'Admin') . '</strong>,</p>
        <p style="margin:0 0 16px;font-size:12px;color:#6b7280;">Panel: <strong>' . e(adminRoleLabel($role)) . '</strong> &bull; User ID: <strong>' . e($account['username'] ?? '') . '</strong></p>
        ' . $innerHtml . '
        <div style="border-top:1px solid #f3f4f6;margin-top:20px;padding-top:16px;font-size:12px;color:#9ca3af;text-align:center;">
          Shine &amp; Happy &bull; Greenlake Naturals &bull; Admin Security System
        </div>
      </div>
    </div>';
}

function sendAdminSecurityEmail(string $role, string $subject, string $htmlBody, string $event): array {
    return sendEmailViaPhpMailerOrSmtp(getAdminOtpRecipientEmail(), $subject, $htmlBody, $role, '', $event);
}

/* --------------------------------------------------------------------------
   Core OTP issue / verify (account-bound, recipient fixed to owner mailbox)
   -------------------------------------------------------------------------- */
function issueAdminAccountOtp(string $role, array $account, string $purpose): array {
    $accountId = (string)($account['id'] ?? '');
    if ($accountId === '' || adminAccountStorageKey($role) === null) {
        return ['success' => false, 'error' => 'Account not found.'];
    }

    $remainingCooldown = checkAdminOtpCooldown($role, $accountId, $purpose);
    if ($remainingCooldown > 0) {
        return [
            'success' => false,
            'cooldown' => $remainingCooldown,
            'error' => "Please wait {$remainingCooldown} seconds before requesting a new verification code."
        ];
    }

    $otps = getStorage('otps', []);
    $now = time();
    $hourlyCount = 0;
    foreach ($otps as $row) {
        if (adminOtpRowMatches($row, $role, $accountId, $purpose) && intval($row['createdAt'] ?? 0) > $now - 3600) {
            $hourlyCount++;
        }
    }
    if ($hourlyCount >= ADMIN_OTP_MAX_PER_HOUR) {
        return ['success' => false, 'error' => 'Hourly limit exceeded. Maximum ' . ADMIN_OTP_MAX_PER_HOUR . ' verification codes per hour allowed.'];
    }

    // Invalidate prior active codes for this account + purpose
    foreach ($otps as &$row) {
        if (adminOtpRowMatches($row, $role, $accountId, $purpose)) {
            $row['used'] = true;
        }
    }
    unset($row);

    $recipient = getAdminOtpRecipientEmail();
    $otpCode = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $otpId = bin2hex(random_bytes(8));

    $otps[] = [
        'id' => $otpId,
        'channel' => 'email',
        'target' => strtolower($recipient),
        'accountId' => $accountId,
        'purpose' => adminOtpPurposeKey($role, $purpose),
        'otpHash' => password_hash($otpCode, PASSWORD_DEFAULT),
        'attempts' => 0,
        'used' => false,
        'createdAt' => $now,
        'expiresAt' => $now + ADMIN_OTP_EXPIRY_SECONDS,
    ];
    saveStorage('otps', $otps);

    $labels = [
        'change_userid' => 'Change User ID',
        'change_password' => 'Change Password',
        'change_email' => 'Change Email ID',
        'reset_password' => 'Reset Password',
        'courier_login' => 'Change Courier Agent Login',
    ];
    $purposeLabel = $labels[$purpose] ?? 'Account Verification';
    $subject = "Verification Code: {$purposeLabel} — Shine & Happy Admin";

    $inner = '
        <p style="margin:0 0 16px;font-size:14px;color:#4b5563;">A security verification code was requested to <strong>' . e(strtolower($purposeLabel)) . '</strong> for this account.</p>
        <div style="background:#f9fafb;border:2px dashed #ff9c42;border-radius:12px;padding:18px;text-align:center;margin:20px 0;">
          <div style="font-size:12px;text-transform:uppercase;letter-spacing:1px;color:#6b7280;font-weight:700;margin-bottom:6px;">Your 6-Digit Verification Code</div>
          <div style="font-size:32px;font-weight:800;letter-spacing:8px;color:#162244;font-family:monospace;">' . e($otpCode) . '</div>
          <div style="font-size:12px;color:#9ca3af;margin-top:6px;">Valid for 10 minutes &bull; Single-use only</div>
        </div>
        <p style="margin:0 0 8px;font-size:13px;color:#4b5563;">&bull; Do not share this code with anyone.</p>
        <p style="margin:0 0 16px;font-size:13px;color:#4b5563;">&bull; If you did not make this request, your account may be compromised. Please review your account immediately.</p>';

    $sendRes = sendAdminSecurityEmail($role, $subject, renderAdminSecurityEmail($role, 'Security Verification', $account, $inner), 'admin_otp');

    if (empty($sendRes['sent'])) {
        // Drop the undeliverable code so the user can retry once email delivery works.
        $otps = array_values(array_filter(getStorage('otps', []), fn($r) => ($r['id'] ?? '') !== $otpId));
        saveStorage('otps', $otps);
        return ['success' => false, 'error' => 'The verification email could not be sent. Please check the SMTP email settings and try again.'];
    }

    $masked = maskEmailAddress($recipient);
    return [
        'success' => true,
        'message' => "Verification code sent to the owner email ({$masked}).",
        'maskedEmail' => $masked,
        'cooldown' => ADMIN_OTP_COOLDOWN_SECONDS,
        'expiresIn' => ADMIN_OTP_EXPIRY_SECONDS,
    ];
}

function verifyAdminAccountOtpFor(string $role, array $account, string $purpose, string $otpInput): array {
    $accountId = (string)($account['id'] ?? '');
    $otpInput = trim($otpInput);
    if (!preg_match('/^\d{6}$/', $otpInput)) {
        return ['success' => false, 'error' => 'Please enter a valid 6-digit numeric verification code.'];
    }

    $otps = getStorage('otps', []);
    $now = time();
    $foundIdx = -1;
    for ($i = count($otps) - 1; $i >= 0; $i--) {
        if (adminOtpRowMatches($otps[$i], $role, $accountId, $purpose) && empty($otps[$i]['used'])) {
            $foundIdx = $i;
            break;
        }
    }
    if ($foundIdx < 0) {
        return ['success' => false, 'error' => 'No active verification code found. Please request a new code.'];
    }

    $rec = &$otps[$foundIdx];

    if (intval($rec['expiresAt'] ?? 0) < $now) {
        $rec['used'] = true;
        saveStorage('otps', $otps);
        return ['success' => false, 'error' => 'Verification code has expired (10-minute validity). Please request a new code.'];
    }

    if (intval($rec['attempts'] ?? 0) >= ADMIN_OTP_MAX_ATTEMPTS) {
        $rec['used'] = true;
        saveStorage('otps', $otps);
        return ['success' => false, 'error' => 'Too many failed attempts. This code has been invalidated for security. Please request a new code.'];
    }

    if (!password_verify($otpInput, $rec['otpHash'] ?? '')) {
        $rec['attempts'] = intval($rec['attempts'] ?? 0) + 1;
        $remainingAttempts = ADMIN_OTP_MAX_ATTEMPTS - $rec['attempts'];
        if ($remainingAttempts <= 0) {
            $rec['used'] = true;
        }
        saveStorage('otps', $otps);
        if ($remainingAttempts <= 0) {
            return ['success' => false, 'error' => 'Too many failed attempts. This code has been invalidated for security. Please request a new code.'];
        }
        return ['success' => false, 'error' => "Invalid verification code. {$remainingAttempts} attempt(s) remaining."];
    }

    // Success: single-use
    $rec['used'] = true;
    saveStorage('otps', $otps);
    unset($rec);

    startSecureSession();
    $_SESSION['admin_otp_verified_' . $role . '_' . $purpose] = [
        'timestamp' => $now,
        'accountId' => $accountId,
    ];

    return [
        'success' => true,
        'message' => 'Verification code confirmed successfully. You can now proceed with your credential update.',
    ];
}

/** Returns the verified token for $purpose if still valid (and bound to $accountId when given). */
function getAdminOtpToken(string $role, string $purpose, ?string $accountId = null): ?array {
    startSecureSession();
    $token = $_SESSION['admin_otp_verified_' . $role . '_' . $purpose] ?? null;
    if (!is_array($token) || empty($token['accountId'])) return null;
    if ((time() - intval($token['timestamp'] ?? 0)) > ADMIN_OTP_TOKEN_TTL) return null;
    if ($accountId !== null && $token['accountId'] !== $accountId) return null;
    return $token;
}

function validateNewAdminPassword(string $newPassword, string $confirmPassword): ?string {
    if (strlen($newPassword) < 8) {
        return 'Password must be at least 8 characters long.';
    }
    if ($newPassword !== $confirmPassword) {
        return 'New password and confirm password do not match.';
    }
    return null;
}

function sendAdminPasswordChangedNotice(string $role, array $account): void {
    $inner = '
        <p style="margin:0 0 16px;font-size:14px;color:#4b5563;">This is to notify you that the password for this Shine &amp; Happy admin account was successfully updated on <strong>' . date('d M Y, h:i A') . '</strong>.</p>
        <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:14px 18px;margin:18px 0;color:#166534;font-size:13px;font-weight:600;">
          &check; Password has been updated with secure bcrypt encryption.
        </div>
        <p style="margin:0 0 16px;font-size:13px;color:#dc2626;">If you did not authorize this change, please reset the password immediately or contact technical support.</p>';
    sendAdminSecurityEmail($role, 'Security Alert: Password Changed — Shine & Happy Admin', renderAdminSecurityEmail($role, 'Security Alert', $account, $inner), 'admin_password_updated');
}

/* --------------------------------------------------------------------------
   Logged-in profile flows (Change User ID / Email ID / Password)
   -------------------------------------------------------------------------- */
function requestAdminAccountOtp(string $role, string $purpose): array {
    if (!in_array($purpose, ADMIN_OTP_PROFILE_PURPOSES, true)) {
        return ['success' => false, 'error' => 'Invalid operation purpose.'];
    }
    $account = getActiveAdminAccount($role);
    if (!$account) {
        return ['success' => false, 'error' => 'Authentication required. Please log in first.'];
    }
    return issueAdminAccountOtp($role, $account, $purpose);
}

function verifyAdminAccountOtp(string $role, string $purpose, string $otpInput): array {
    if (!in_array($purpose, ADMIN_OTP_PROFILE_PURPOSES, true)) {
        return ['success' => false, 'error' => 'Invalid operation purpose.'];
    }
    $account = getActiveAdminAccount($role);
    if (!$account) {
        return ['success' => false, 'error' => 'Authentication required. Please log in first.'];
    }
    return verifyAdminAccountOtpFor($role, $account, $purpose, $otpInput);
}

function executeAdminChangeUserId(string $role, string $newUserId): array {
    $account = getActiveAdminAccount($role);
    if (!$account) {
        return ['success' => false, 'error' => 'Authentication required. Please log in first.'];
    }
    if (!getAdminOtpToken($role, 'change_userid', $account['id'])) {
        return ['success' => false, 'error' => 'Verification token missing or expired. Please verify with Email OTP first.'];
    }

    $newUserId = trim($newUserId);
    if (!preg_match('/^[A-Za-z0-9_.-]{3,30}$/', $newUserId)) {
        return ['success' => false, 'error' => 'User ID must be 3–30 characters long and contain only letters, numbers, hyphens, dots, or underscores.'];
    }
    if (strtolower($newUserId) === strtolower($account['username'] ?? '')) {
        return ['success' => false, 'error' => 'The new User ID is the same as your current User ID. Please enter a different one.'];
    }

    foreach (getStorage(adminAccountStorageKey($role), []) as $other) {
        if (($other['id'] ?? '') !== $account['id'] && (strtolower($other['username'] ?? '') === strtolower($newUserId) || strtolower($other['email'] ?? '') === strtolower($newUserId))) {
            return ['success' => false, 'error' => 'This User ID is already in use by another account. Please choose a different User ID.'];
        }
    }

    saveAdminAccountFields($role, $account['id'], ['username' => $newUserId]);
    $_SESSION['auth_' . $role]['username'] = $newUserId;
    unset($_SESSION['admin_otp_verified_' . $role . '_change_userid']);

    $inner = '
        <p style="margin:0 0 16px;font-size:14px;color:#4b5563;">This is a confirmation that the login User ID for this account has been successfully changed.</p>
        <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:14px 18px;margin:18px 0;">
          <div style="font-size:12px;color:#166534;font-weight:700;text-transform:uppercase;">New User ID / Login Identifier</div>
          <div style="font-size:18px;font-weight:700;color:#14532d;margin-top:4px;">' . e($newUserId) . '</div>
        </div>
        <p style="margin:0 0 8px;font-size:13px;color:#4b5563;">You can now log in using the new User ID or the registered account email.</p>
        <p style="margin:0 0 16px;font-size:13px;color:#dc2626;">If you did not perform this change, please contact support immediately.</p>';
    sendAdminSecurityEmail($role, 'Security Notice: User ID Updated — Shine & Happy Admin', renderAdminSecurityEmail($role, 'Account Updated', $account, $inner), 'admin_userid_updated');

    return [
        'success' => true,
        'newUserId' => $newUserId,
        'message' => "Your User ID has been successfully changed to '{$newUserId}'.",
    ];
}

function executeAdminChangeEmail(string $role, string $newEmail): array {
    $account = getActiveAdminAccount($role);
    if (!$account) {
        return ['success' => false, 'error' => 'Authentication required. Please log in first.'];
    }
    if (!getAdminOtpToken($role, 'change_email', $account['id'])) {
        return ['success' => false, 'error' => 'Verification token missing or expired. Please verify with Email OTP first.'];
    }

    $newEmail = strtolower(trim($newEmail));
    if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'error' => 'Please enter a valid email address.'];
    }
    $oldEmail = (string)($account['email'] ?? '');
    if ($newEmail === strtolower($oldEmail)) {
        return ['success' => false, 'error' => 'The new email is the same as your current email. Please enter a different one.'];
    }

    foreach (getStorage(adminAccountStorageKey($role), []) as $other) {
        if (($other['id'] ?? '') !== $account['id'] && (strtolower($other['email'] ?? '') === $newEmail || strtolower($other['username'] ?? '') === $newEmail)) {
            return ['success' => false, 'error' => 'This email address is already in use by another account. Please choose a different email.'];
        }
    }

    saveAdminAccountFields($role, $account['id'], ['email' => $newEmail]);
    $_SESSION['auth_' . $role]['email'] = $newEmail;
    unset($_SESSION['admin_otp_verified_' . $role . '_change_email']);

    $inner = '
        <p style="margin:0 0 16px;font-size:14px;color:#4b5563;">This is a confirmation that the email ID for this account has been successfully changed.</p>
        <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:14px 18px;margin:18px 0;">
          <div style="font-size:12px;color:#166534;font-weight:700;text-transform:uppercase;">Previous Email</div>
          <div style="font-size:14px;color:#14532d;margin:2px 0 8px;">' . e($oldEmail) . '</div>
          <div style="font-size:12px;color:#166534;font-weight:700;text-transform:uppercase;">New Email</div>
          <div style="font-size:18px;font-weight:700;color:#14532d;margin-top:2px;">' . e($newEmail) . '</div>
        </div>
        <p style="margin:0 0 16px;font-size:13px;color:#dc2626;">If you did not perform this change, please contact support immediately.</p>';
    sendAdminSecurityEmail($role, 'Security Notice: Email ID Updated — Shine & Happy Admin', renderAdminSecurityEmail($role, 'Account Updated', $account, $inner), 'admin_email_updated');

    return [
        'success' => true,
        'newEmail' => $newEmail,
        'message' => "Your email ID has been successfully changed to '{$newEmail}'.",
    ];
}

function executeAdminChangePassword(string $role, string $newPassword, string $confirmPassword): array {
    $account = getActiveAdminAccount($role);
    if (!$account) {
        return ['success' => false, 'error' => 'Authentication required. Please log in first.'];
    }
    if (!getAdminOtpToken($role, 'change_password', $account['id'])) {
        return ['success' => false, 'error' => 'Verification token missing or expired. Please verify with Email OTP first.'];
    }
    if ($err = validateNewAdminPassword($newPassword, $confirmPassword)) {
        return ['success' => false, 'error' => $err];
    }

    saveAdminAccountFields($role, $account['id'], ['passwordHash' => password_hash($newPassword, PASSWORD_BCRYPT)]);

    unset($_SESSION['admin_otp_verified_' . $role . '_change_password']);
    if (!headers_sent() && session_status() === PHP_SESSION_ACTIVE) {
        @session_regenerate_id(true);
    }

    sendAdminPasswordChangedNotice($role, $account);

    return [
        'success' => true,
        'message' => 'Password updated successfully! Your new password is now active.',
    ];
}

/* --------------------------------------------------------------------------
   Logged-out Forgot Password flow (login page → forgot-password.php)
   The account is pinned in the session at request time, so the OTP verified
   and the password saved always belong to the same account.
   -------------------------------------------------------------------------- */
function requestAdminPasswordResetOtp(string $role, string $identifier): array {
    if (adminAccountStorageKey($role) === null) {
        return ['success' => false, 'error' => 'Invalid panel.'];
    }
    if (trim($identifier) === '') {
        return ['success' => false, 'error' => 'Please enter your User ID or registered account email.'];
    }
    $account = findAdminAccountByIdentifier($role, $identifier);
    if (!$account) {
        return ['success' => false, 'error' => 'No active account found with that User ID or email.'];
    }

    startSecureSession();
    unset($_SESSION['admin_otp_verified_' . $role . '_reset_password']);

    $res = issueAdminAccountOtp($role, $account, 'reset_password');
    if (!empty($res['success'])) {
        $_SESSION['admin_pwreset_' . $role] = ['accountId' => $account['id'], 'requestedAt' => time()];
    }
    return $res;
}

function getAdminPasswordResetAccount(string $role): ?array {
    startSecureSession();
    $state = $_SESSION['admin_pwreset_' . $role] ?? null;
    if (!is_array($state) || empty($state['accountId']) || (time() - intval($state['requestedAt'] ?? 0)) > ADMIN_OTP_TOKEN_TTL) {
        return null;
    }
    return findAdminAccountById($role, $state['accountId']);
}

function verifyAdminPasswordResetOtp(string $role, string $otpInput): array {
    $account = getAdminPasswordResetAccount($role);
    if (!$account) {
        return ['success' => false, 'error' => 'Your reset session has expired. Please request a new verification code.'];
    }
    return verifyAdminAccountOtpFor($role, $account, 'reset_password', $otpInput);
}

function executeAdminPasswordReset(string $role, string $newPassword, string $confirmPassword): array {
    $account = getAdminPasswordResetAccount($role);
    if (!$account || !getAdminOtpToken($role, 'reset_password', $account['id'])) {
        return ['success' => false, 'error' => 'Verification token missing or expired. Please verify with Email OTP first.'];
    }
    if ($err = validateNewAdminPassword($newPassword, $confirmPassword)) {
        return ['success' => false, 'error' => $err];
    }

    saveAdminAccountFields($role, $account['id'], ['passwordHash' => password_hash($newPassword, PASSWORD_BCRYPT)]);

    unset($_SESSION['admin_otp_verified_' . $role . '_reset_password'], $_SESSION['admin_pwreset_' . $role]);
    if (!headers_sent() && session_status() === PHP_SESSION_ACTIVE) {
        @session_regenerate_id(true);
    }

    sendAdminPasswordChangedNotice($role, $account);

    return [
        'success' => true,
        'message' => 'Password reset successfully! Please sign in with your new password.',
    ];
}

/* --------------------------------------------------------------------------
   Main Admin only: change the Courier Agent's login (User ID / email / password).
   Courier agents cannot change their own login.
   -------------------------------------------------------------------------- */
function getCourierAgentAccounts(): array {
    return array_values(array_filter(getStorage('agents', []), fn($a) => !empty($a['id'])));
}

function executeCourierLoginChange(string $agentId, string $newUserId, string $newEmail, string $newPassword, string $confirmPassword): array {
    $mainAccount = getActiveAdminAccount('admin_main');
    if (!$mainAccount) {
        return ['success' => false, 'error' => 'Only the Main Admin can change courier login details.'];
    }
    if (!getAdminOtpToken('admin_main', 'courier_login', $mainAccount['id'])) {
        return ['success' => false, 'error' => 'Verification token missing or expired. Please verify with Email OTP first.'];
    }
    $agent = findAdminAccountById('admin_courier', $agentId);
    if (!$agent) {
        return ['success' => false, 'error' => 'Courier agent account not found.'];
    }

    $fields = [];
    $newUserId = trim($newUserId);
    $newEmail = strtolower(trim($newEmail));
    if ($newUserId !== '' && $newUserId !== ($agent['username'] ?? '')) {
        if (!preg_match('/^[A-Za-z0-9_.-]{3,30}$/', $newUserId)) {
            return ['success' => false, 'error' => 'User ID must be 3–30 characters (letters, numbers, - . _).'];
        }
        $fields['username'] = $newUserId;
    }
    if ($newEmail !== '' && $newEmail !== strtolower($agent['email'] ?? '')) {
        if (!filter_var($newEmail, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'error' => 'Please enter a valid email address.'];
        }
        $fields['email'] = $newEmail;
    }
    foreach (['username', 'email'] as $k) {
        if (!isset($fields[$k])) continue;
        foreach (getStorage('agents', []) as $other) {
            if (($other['id'] ?? '') !== $agentId && (strtolower($other['username'] ?? '') === strtolower($fields[$k]) || strtolower($other['email'] ?? '') === strtolower($fields[$k]))) {
                return ['success' => false, 'error' => 'That User ID / email is already used by another courier account.'];
            }
        }
    }
    if ($newPassword !== '' || $confirmPassword !== '') {
        if ($err = validateNewAdminPassword($newPassword, $confirmPassword)) {
            return ['success' => false, 'error' => $err];
        }
        $fields['passwordHash'] = password_hash($newPassword, PASSWORD_BCRYPT);
    }
    if (!$fields) {
        return ['success' => false, 'error' => 'Nothing to change — enter a new User ID, email or password.'];
    }

    saveAdminAccountFields('admin_courier', $agentId, $fields);
    unset($_SESSION['admin_otp_verified_admin_main_courier_login']);

    $changed = [];
    if (isset($fields['username'])) $changed[] = 'User ID → ' . $fields['username'];
    if (isset($fields['email'])) $changed[] = 'Email → ' . $fields['email'];
    if (isset($fields['passwordHash'])) $changed[] = 'Password changed';
    $inner = '<p style="margin:0 0 16px;font-size:14px;color:#4b5563;">The Main Admin updated the courier agent login for <strong>' . e($agent['name'] ?? 'Courier Agent') . '</strong>:</p>'
        . '<ul style="font-size:14px;color:#14532d;">' . implode('', array_map(fn($c) => '<li>' . e($c) . '</li>', $changed)) . '</ul>';
    sendAdminSecurityEmail('admin_courier', 'Security Notice: Courier Login Updated — Shine & Happy Admin', renderAdminSecurityEmail('admin_courier', 'Login Updated', $agent, $inner), 'admin_courier_login_updated');

    return ['success' => true, 'message' => 'Courier login updated: ' . implode(', ', $changed) . '.', 'username' => $fields['username'] ?? ($agent['username'] ?? ''), 'email' => $fields['email'] ?? ($agent['email'] ?? '')];
}
