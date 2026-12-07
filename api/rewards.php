<?php
/**
 * SHINE REWARDS API (/api/rewards.php)
 *   GET  ?action=public              program rules + admin-managed content (no personal data)
 *   GET  ?action=me                  logged-in customer's wallet, tier, history, notifications
 *   GET  ?action=quote&subtotal=&points=   checkout calculator for the logged-in customer
 *   GET  ?action=calc&subtotal=&available=&points=   public calculator (landing page)
 *   POST action=notifications-read   mark own notifications as read
 * Points are always calculated and stored on the server; this API never accepts balances from the browser.
 */
require_once __DIR__ . '/../backend/lib/security.php';
require_once __DIR__ . '/../backend/lib/rewards.php';
startSecureSession();
header('Cache-Control: no-store');

$action = $_GET['action'] ?? ($_POST['action'] ?? 'public');
$s = rewardsSettings();

function rwPublicRules(array $s): array {
    return [
        'welcomePoints' => (int)$s['welcomePoints'],
        'pointValue' => (float)$s['pointValue'],
        'earnPer100' => (int)$s['earnPer100'],
        'minOrder' => (float)$s['minOrder'],
        'minRedeemPoints' => (int)$s['minRedeemPoints'],
        'maxRedeemPercent' => (float)$s['maxRedeemPercent'],
        'validityDays' => (int)$s['validityDays'],
        'returnWindowDays' => (int)$s['returnWindowDays'],
        'earningEnabled' => !empty($s['earningEnabled']),
        'redemptionEnabled' => !empty($s['redemptionEnabled']),
        'tiersEnabled' => !empty($s['tiersEnabled']),
        'tiers' => [
            ['name' => 'Shine Member', 'label' => rewardsTierLabel('Shine Member'), 'threshold' => 0, 'discountPercent' => 0, 'earnPer100' => (int)$s['earnPer100'], 'benefits' => array_values(array_filter(array_map('trim', explode("\n", $s['memberBenefits']))))],
            ['name' => 'Shine Silver', 'label' => rewardsTierLabel('Shine Silver'), 'threshold' => (float)$s['silverThreshold'], 'discountPercent' => rewardsTierDiscount('Shine Silver', $s), 'earnPer100' => (int)$s['earnPer100'], 'benefits' => array_values(array_filter(array_map('trim', explode("\n", $s['silverBenefits']))))],
            ['name' => 'Shine Gold', 'label' => rewardsTierLabel('Shine Gold'), 'threshold' => (float)$s['goldThreshold'], 'discountPercent' => rewardsTierDiscount('Shine Gold', $s), 'earnPer100' => (int)$s['earnPer100'], 'benefits' => array_values(array_filter(array_map('trim', explode("\n", $s['goldBenefits']))))],
        ],
    ];
}

if ($action === 'public') {
    $c = $s['content'];
    jsonResponse([
        'programEnabled' => !empty($s['programEnabled']),
        'loggedIn' => (bool)currentCustomer(),
        'rules' => rwPublicRules($s),
        'content' => [
            'homepageVisible' => !empty($c['homepageVisible']),
            'stripTitle' => $c['stripTitle'], 'stripTagline' => $c['stripTagline'],
            'ctaText' => $c['ctaText'], 'ctaTextLoggedIn' => $c['ctaTextLoggedIn'],
            'faq' => $c['faq'], 'terms' => $c['terms'],
        ],
    ]);
}

if ($action === 'calc') {
    $sub = max(0, (float)($_GET['subtotal'] ?? 0));
    $avail = max(0, (int)($_GET['available'] ?? 0));
    $req = max(0, (int)($_GET['points'] ?? 0));
    $calc = rewardsCalc($sub, $avail, $req, $s);
    $calc['estimatedEarn'] = rewardsPointsFor($calc['productAfter'], (int)$s['earnPer100']);
    jsonResponse(['calc' => $calc]);
}

$customer = currentCustomer();
if (!$customer) jsonResponse(['error' => 'Please log in to see your Shine Rewards.', 'loggedIn' => false], 401);
$cid = $customer['id'];

if ($action === 'me') {
    rewardsSync();
    $ledger = getStorage('rewards_ledger', []);
    $bal = rewardsBalance($cid, $ledger);
    $member = rewardsMember($cid, $s);
    $notes = array_values(array_filter(getStorage('rewards_notifications', []), function ($n) use ($cid) { return ($n['customerId'] ?? '') === $cid; }));
    usort($notes, function ($a, $b) { return strtotime($b['createdAt']) <=> strtotime($a['createdAt']); });
    jsonResponse([
        'programEnabled' => !empty($s['programEnabled']),
        'pointValue' => (float)$s['pointValue'],
        'balance' => $bal,
        'values' => ['available' => round($bal['available'] * $s['pointValue'], 2), 'pending' => round($bal['pending'] * $s['pointValue'], 2)],
        'member' => $member,
        'history' => rewardsHistory($cid, $ledger),
        'notifications' => array_slice(array_map(function ($n) { return ['id' => $n['id'], 'type' => $n['type'], 'message' => $n['message'], 'createdAt' => $n['createdAt'], 'read' => !empty($n['read'])]; }, $notes), 0, 30),
        'rules' => rwPublicRules($s),
    ]);
}

if ($action === 'quote') {
    $sub = max(0, (float)($_GET['subtotal'] ?? 0));
    $req = max(0, (int)($_GET['points'] ?? 0));
    rewardsSync();
    $bal = rewardsBalance($cid);
    $calc = rewardsCalc($sub, $bal['available'], $req, $s);
    $est = rewardsEstimate($cid, $req > 0 ? $calc['productAfter'] : $sub);
    jsonResponse(['calc' => $calc, 'estimate' => $est, 'balance' => ['available' => $bal['available'], 'pending' => $bal['pending']]]);
}

if ($action === 'notifications-read' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) jsonResponse(['error' => 'Forbidden'], 403);
    $list = getStorage('rewards_notifications', []);
    foreach ($list as &$n) if (($n['customerId'] ?? '') === $cid) $n['read'] = true;
    unset($n);
    saveStorage('rewards_notifications', $list);
    jsonResponse(['success' => true]);
}

jsonResponse(['error' => 'Unknown action.'], 400);
