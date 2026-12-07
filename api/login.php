<?php
require_once __DIR__ . '/../backend/lib/security.php';
startSecureSession();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $action = $_GET['action'] ?? 'status';
    if ($action === 'logout') {
        $role = $_GET['role'] ?? 'all';
        if ($role === 'customer' || $role === 'all') unset($_SESSION['glowora_user']);
        if ($role === 'admin_main' || $role === 'all') unset($_SESSION['auth_admin_main']);
        if ($role === 'admin_courier' || $role === 'all') unset($_SESSION['auth_admin_courier']);
        jsonResponse(['success' => true, 'loggedOut' => true]);
    }
    jsonResponse([
        'csrfToken' => getCsrfToken(),
        'customer' => currentCustomer(),
        'adminMain' => currentMainAdmin(),
        'adminCourier' => currentCourierAgent(),
    ]);
}

$in = readJsonInput();
$action = trim($in['action'] ?? 'login');
$role = trim($in['role'] ?? 'customer');

if ($action === 'logout') {
    if ($role === 'customer') unset($_SESSION['glowora_user']);
    elseif ($role === 'admin_main') unset($_SESSION['auth_admin_main']);
    elseif ($role === 'admin_courier') unset($_SESSION['auth_admin_courier']);
    else session_unset();
    jsonResponse(['success' => true]);
}

if ($action === 'sync_session') {
    $cand = $in['user'] ?? ($in['customer'] ?? []);
    $cid = trim((string)($cand['id'] ?? ($in['customerId'] ?? '')));
    $email = strtolower(trim((string)($cand['email'] ?? ($in['email'] ?? ''))));
    $mobile = preg_replace('/\D+/', '', (string)($cand['mobile'] ?? ($in['mobile'] ?? '')));

    if ($cid !== '' || $email !== '' || $mobile !== '') {
        $customers = getStorage('customers', []);
        $usersFile = APP_ROOT . '/data/users.json';
        $users = file_exists($usersFile) ? json_decode(file_get_contents($usersFile), true) : [];
        if (!is_array($users)) $users = [];
        $all = array_merge($customers, $users);

        foreach ($all as $c) {
            $mId = $cid !== '' && ($c['id'] ?? '') === $cid;
            $mEmail = $email !== '' && strtolower($c['email'] ?? '') === $email;
            $mMobile = $mobile !== '' && preg_replace('/\D+/', '', $c['mobile'] ?? '') === $mobile;
            if ($mId || $mEmail || $mMobile) {
                $safe = [
                    'id' => $c['id'],
                    'name' => $c['name'] ?? ($cand['name'] ?? 'Customer'),
                    'email' => $c['email'] ?? '',
                    'mobile' => $c['mobile'] ?? '',
                ];
                $_SESSION['glowora_user'] = $safe;
                jsonResponse(['success' => true, 'authenticated' => true, 'customer' => $safe, 'csrfToken' => getCsrfToken()]);
            }
        }
    }
    if (!empty($cand['id']) && (!empty($cand['email']) || !empty($cand['mobile']))) {
        $safe = [
            'id' => $cand['id'],
            'name' => $cand['name'] ?? 'Customer',
            'email' => $cand['email'] ?? '',
            'mobile' => $cand['mobile'] ?? '',
        ];
        $_SESSION['glowora_user'] = $safe;
        jsonResponse(['success' => true, 'authenticated' => true, 'customer' => $safe, 'csrfToken' => getCsrfToken()]);
    }
    jsonResponse(['authenticated' => false, 'error' => 'No session restored.'], 401);
}

$identifier = strtolower(trim($in['identifier'] ?? ($in['email'] ?? ($in['username'] ?? ''))));
$password = (string)($in['password'] ?? '');

if ($identifier === '' || $password === '') {
    jsonResponse(['error' => 'Email/Username and Password are required.'], 400);
}

if ($role === 'admin_main') {
    $admins = getStorage('admins', []);
    foreach ($admins as $adm) {
        if (strtolower($adm['email'] ?? '') === $identifier || strtolower($adm['username'] ?? '') === $identifier) {
            if (password_verify($password, $adm['passwordHash'] ?? '')) {
                session_regenerate_id(true);
                $safe = ['id' => $adm['id'], 'name' => $adm['name'], 'email' => $adm['email'], 'role' => 'admin_main'];
                $_SESSION['auth_admin_main'] = $safe;
                jsonResponse(['success' => true, 'user' => $safe, 'csrfToken' => getCsrfToken()]);
            }
        }
    }
    jsonResponse(['error' => 'Invalid Main Admin credentials.'], 401);
}

if ($role === 'admin_courier') {
    $agents = getStorage('agents', []);
    foreach ($agents as $agt) {
        if (empty($agt['active'])) continue;
        if (strtolower($agt['email'] ?? '') === $identifier || strtolower($agt['username'] ?? '') === $identifier) {
            if (password_verify($password, $agt['passwordHash'] ?? '')) {
                session_regenerate_id(true);
                $safe = ['id' => $agt['id'], 'name' => $agt['name'], 'email' => $agt['email'], 'role' => 'admin_courier'];
                $_SESSION['auth_admin_courier'] = $safe;
                jsonResponse(['success' => true, 'user' => $safe, 'csrfToken' => getCsrfToken()]);
            }
        }
    }
    jsonResponse(['error' => 'Invalid Courier Agent credentials.'], 401);
}

// Customer login (supports email or 10-digit mobile + password)
$customers = getStorage('customers', []);
$digits = preg_replace('/\D+/', '', $identifier);
foreach ($customers as $cust) {
    $matchEmail = strtolower($cust['email'] ?? '') === $identifier;
    $matchPhone = ($digits !== '' && preg_replace('/\D+/', '', $cust['mobile'] ?? '') === $digits);
    if ($matchEmail || $matchPhone) {
        if (password_verify($password, $cust['passwordHash'] ?? '')) {
            session_regenerate_id(true);
            $safe = [
                'id' => $cust['id'],
                'name' => $cust['name'],
                'email' => $cust['email'],
                'mobile' => $cust['mobile'],
            ];
            $_SESSION['glowora_user'] = $safe;
            jsonResponse(['success' => true, 'user' => $safe, 'csrfToken' => getCsrfToken()]);
        }
    }
}
jsonResponse(['error' => 'Invalid customer email/mobile or password.'], 401);
