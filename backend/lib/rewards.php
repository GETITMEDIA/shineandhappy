<?php
/**
 * SHINE REWARDS — server-side points engine
 * ------------------------------------------------------------------
 * Storage (backend/storage):
 *   rewards_settings.json      versioned program settings (effective dates, history)
 *   rewards_ledger.json        every points event (unique `key` → no double credit)
 *   rewards_members.json       membership tier per customer
 *   rewards_notifications.json customer notifications (deduplicated by key)
 *   rewards_audit.json         admin actions (never deleted)
 *
 * Rules (defaults, editable by the owner in Main Admin → Shine Rewards):
 *   Welcome 50 pts once per verified registration · ₹100 = 20 pts · 1 pt = ₹0.10
 *   Redeem: product subtotal ≥ ₹499, min 100 pts, max min(balance, 10% of subtotal)
 *   Earn on product amount after redemption (never on shipping)
 *   Pending → Delivered + return window, no open claim → Available (365 days, FIFO)
 *   Tiers (final report §05/§23): every member earns the same 2% (₹100 = 20 pts, 10 pts = ₹1).
 *   Silver Shine ₹7,000 annual eligible spend → 5% off, Gold Shine ₹15,000 → 10% off every
 *   eligible purchase (on the current selling price, never MRP) while the membership is active.
 *   12-month cycle from the registration anniversary; upgrade at once, renewal/downgrade at the anniversary.
 * All balance-changing work runs inside one exclusive file lock (atomic).
 */
require_once __DIR__ . '/storage.php';

const RW_DAY = 86400;

function rewardsDefaultSettings(): array {
    return [
        'programEnabled' => true,
        'earningEnabled' => true,
        'redemptionEnabled' => true,
        'welcomePoints' => 50,
        'welcomeExistingCustomers' => true,
        'pointValue' => 0.10,
        'earnPer100' => 20,
        'minOrder' => 499,
        'minRedeemPoints' => 100,
        'maxRedeemPercent' => 10,
        'validityDays' => 365,
        'returnWindowDays' => 3,
        'pendingPaymentReleaseMinutes' => 45,
        'tiersEnabled' => true,
        'silverThreshold' => 7000,
        'silverEarnPer100' => 20,          // common earning rate for every tier (2%)
        'silverDiscountPercent' => 5,      // Silver Shine: 5% off every eligible purchase
        'goldThreshold' => 15000,
        'goldEarnPer100' => 20,
        'goldDiscountPercent' => 10,       // Gold Shine: 10% off every eligible purchase
        'memberDiscountStacking' => false, // default: best eligible price discount only
        'profitGuardEnabled' => true,      // §19: a SKU gets a member discount only when its margin stays safe
        'paymentFeePercent' => 2,          // payment gateway fee used by the profit guard
        'minContributionPercent' => 10,    // minimum seller contribution left after discount, costs and fees
        'rewardsCycleAmount' => 50000,     // ₹50,000 rewards cycle (display counter only; wallet points are kept)
        'membershipValidityDays' => 365,
        'memberBenefits' => "Earn 2% in rewards (₹100 = 20 points = ₹2)\nWelcome points on registration\nRedeem points on your next order",
        'silverBenefits' => "5% off every eligible purchase\nEarn 2% in rewards\nAnnual eligible spending ₹7,000",
        'goldBenefits' => "10% off every eligible purchase\nEarn 2% in rewards\nAnnual eligible spending ₹15,000",
        'content' => [
            'homepageVisible' => true,
            'stripTitle' => 'Shine Rewards',
            'stripTagline' => 'Shop • Earn • Redeem • Repeat',
            'ctaText' => 'Join Shine Rewards',
            'ctaTextLoggedIn' => 'View My Rewards',
            'faq' => [
                ['q' => 'How do I join Shine Rewards?', 'a' => 'Create a free account with your mobile number. Your welcome points are added once your registration is verified.'],
                ['q' => 'How many points do I earn?', 'a' => 'Everyone earns 2% in rewards: 20 points for every ₹100 of eligible product value you pay after discounts and points (10 points = ₹1). Shipping charges do not earn points.'],
                ['q' => 'What are Silver Shine and Gold Shine?', 'a' => 'Spend ₹7,000 on eligible purchases in your membership year to become Silver Shine (5% off every eligible purchase). Spend ₹15,000 to become Gold Shine (10% off). Your membership year starts on your registration date. The discount applies from your next eligible order while your membership is active.'],
                ['q' => 'When can I use the points I earn?', 'a' => 'Points from an order stay Pending until the order is delivered and the return / claim period has closed. After that they become Available for your next order.'],
                ['q' => 'How do I redeem?', 'a' => 'At checkout, choose “Apply Shine Points”. Your product subtotal must be at least ₹499, you need at least 100 available points, and you can use up to 10% of the product subtotal.'],
                ['q' => 'Do points expire?', 'a' => 'Each credit is valid for 365 days from the date it is credited. Points that expire first are used first.'],
                ['q' => 'What happens if I cancel or return an order?', 'a' => 'Points are not given on cancelled, returned or refunded product value. Points you used on a cancelled or returned product are restored with their original expiry date.'],
            ],
            'terms' => "1. Shine Rewards is free to join for registered customers of Shine & Happy.\n2. 1 Shine Point = ₹0.10. Points have no cash value and cannot be transferred or exchanged for cash.\n3. Points are earned on the product amount paid after offers and points; shipping charges are excluded.\n4. Earned points are credited after delivery and after the return / claim period closes.\n5. Redemption needs a product subtotal of at least ₹499 and at least 100 available points; up to 10% of the product subtotal can be paid with points.\n6. Each credit is valid for 365 days. Expired points cannot be restored.\n7. Points are reversed for cancelled, returned or refunded products. If points were already used, a negative balance may be recorded and adjusted against future earnings.\n8. One welcome reward per verified customer. Duplicate or misused accounts may be excluded.\n9. Shine & Happy may update the program; changes apply from their effective date and do not silently change points already credited.
10. Silver Shine (₹7,000 annual eligible spending) gets 5% off and Gold Shine (₹15,000) gets 10% off the current selling price of every eligible purchase while the membership is active. The membership discount is not combined with coupon codes or the welcome offer; the better price is applied.",
        ],
        'notifications' => [
            'credit' => ['enabled' => true, 'text' => '{points} Shine Points (worth {value}) are now available in your account. Valid till {date}.'],
            'redemption' => ['enabled' => true, 'text' => 'You used {points} Shine Points (worth {value}) on order {order}.'],
            'expiry30' => ['enabled' => true, 'text' => '{points} Shine Points will expire on {date}. Use them on your next order.'],
            'expiry7' => ['enabled' => true, 'text' => 'Reminder: {points} Shine Points expire on {date}.'],
            'tierUpgrade' => ['enabled' => true, 'text' => 'Congratulations! You are now {tier}. Your member discount applies from your next eligible order.'],
            'tierRenew30' => ['enabled' => true, 'text' => 'Your {tier} membership renews on {date}. Spend {value} more on eligible purchases to keep it.'],
            'tierRenew7' => ['enabled' => true, 'text' => 'Reminder: spend {value} more before {date} to keep your {tier} membership.'],
            'tierDowngrade' => ['enabled' => true, 'text' => 'Your membership is now {tier} for the new membership year. Shop again to move up.'],
        ],
    ];
}

/* ------------------------------------------------------------------ settings */
function rewardsSettingsStore(): array {
    $store = getStorage('rewards_settings', []);
    if (empty($store['versions'])) {
        $store = ['versions' => [[
            'version' => 1,
            'effectiveFrom' => date('c'),
            'createdAt' => date('c'),
            'createdBy' => 'System (program launch)',
            'note' => 'Initial Shine Rewards settings from the approved recommendation.',
            'settings' => rewardsDefaultSettings(),
        ]]];
        saveStorage('rewards_settings', $store);
    }
    return $store;
}

/** Settings in force at a moment (default now). Missing keys fall back to defaults. */
function rewardsSettings(?int $at = null): array {
    $at = $at ?? time();
    $store = rewardsSettingsStore();
    $pick = $store['versions'][0];
    foreach ($store['versions'] as $v) {
        if (strtotime($v['effectiveFrom']) <= $at && strtotime($v['effectiveFrom']) >= strtotime($pick['effectiveFrom'])) $pick = $v;
    }
    $s = array_replace_recursive(rewardsDefaultSettings(), $pick['settings']);
    if (isset($pick['settings']['content']['faq'])) $s['content']['faq'] = $pick['settings']['content']['faq'];
    $s['_version'] = $pick['version'];
    $s['_launchedAt'] = $store['versions'][0]['effectiveFrom'];
    return $s;
}

function rewardsSaveSettingsVersion(array $new, string $effectiveFrom, string $actor, string $note): array {
    $store = rewardsSettingsStore();
    $max = 0;
    foreach ($store['versions'] as $v) $max = max($max, (int)$v['version']);
    unset($new['_version'], $new['_launchedAt']);
    $ver = ['version' => $max + 1, 'effectiveFrom' => $effectiveFrom, 'createdAt' => date('c'), 'createdBy' => $actor, 'note' => $note, 'settings' => $new];
    $store['versions'][] = $ver;
    saveStorage('rewards_settings', $store);
    rewardsAudit($actor, 'settings.version', 'Saved settings version ' . $ver['version'] . ' effective ' . $effectiveFrom . ($note ? ' — ' . $note : ''));
    return $ver;
}

/* ------------------------------------------------------------------ helpers */
function rewardsLock(callable $fn) {
    $fh = fopen(STORAGE_DIR . '/rewards.lock', 'c');
    if ($fh) flock($fh, LOCK_EX);
    try { return $fn(); }
    finally { if ($fh) { flock($fh, LOCK_UN); fclose($fh); } }
}
function rewardsId(string $p = 'RW'): string { return $p . '-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(4))); }
function rewardsMoney(float $v): string { return '₹' . (fmod($v, 1.0) == 0.0 ? number_format($v, 0) : number_format($v, 2)); }
function rewardsEndOfDay(int $ts): int { return strtotime(date('Y-m-d 23:59:59', $ts)); }
function rewardsAudit(string $actor, string $action, string $detail, array $extra = []): void {
    $a = getStorage('rewards_audit', []);
    $a[] = array_merge(['id' => rewardsId('AUD'), 'at' => date('c'), 'actor' => $actor, 'action' => $action, 'detail' => $detail], $extra);
    saveStorage('rewards_audit', $a);
}
function rewardsTierRate(string $tier, array $s): int {
    // Final report §23: one common earning rate for Shine, Silver Shine and Gold Shine (2%)
    return (int)$s['earnPer100'];
}
/** Customer-facing tier names (internal keys stay the same). */
function rewardsTierLabel(string $tier): string {
    return ['Shine Member' => 'Shine', 'Shine Silver' => 'Silver Shine', 'Shine Gold' => 'Gold Shine'][$tier] ?? $tier;
}
/** Membership discount % for a tier (0 for Shine or when tiers are off). */
function rewardsTierDiscount(string $tier, array $s): float {
    if (empty($s['tiersEnabled'])) return 0.0;
    if ($tier === 'Shine Gold') return max(0, min(90, (float)($s['goldDiscountPercent'] ?? 10)));
    if ($tier === 'Shine Silver') return max(0, min(90, (float)($s['silverDiscountPercent'] ?? 5)));
    return 0.0;
}
/** Start of the current 12-month membership cycle (registration anniversary) and its end. */
function rewardsCycle(?string $registeredAt, int $now): array {
    $reg = $registeredAt ? strtotime($registeredAt) : false;
    if (!$reg || $reg > $now) $reg = $now;
    $years = (int)date('Y', $now) - (int)date('Y', $reg);
    $start = strtotime('+' . $years . ' years', $reg);
    if ($start > $now) { $years--; $start = strtotime('+' . $years . ' years', $reg); }
    return ['start' => $start, 'end' => strtotime('+1 year', $start), 'prevStart' => strtotime('-1 year', $start), 'year' => $years + 1];
}
function rewardsQualify(float $spend, array $s): string {
    if (empty($s['tiersEnabled'])) return 'Shine Member';
    if ($spend >= (float)$s['goldThreshold']) return 'Shine Gold';
    if ($spend >= (float)$s['silverThreshold']) return 'Shine Silver';
    return 'Shine Member';
}
function rewardsTierRank(string $t): int { return ['Shine Member' => 0, 'Shine Silver' => 1, 'Shine Gold' => 2][$t] ?? 0; }
function rewardsPointsFor(float $amount, int $per100): int { return (int)floor(max(0, $amount) * $per100 / 100 + 1e-9); }

/* ------------------------------------------------------------------ ledger primitives (call inside lock) */
function &rewardsFind(array &$ledger, string $key) {
    $null = null;
    foreach ($ledger as $i => &$e) if (($e['key'] ?? '') === $key) return $e;
    return $null;
}
function rewardsIsBatch(array $e): bool { return in_array($e['type'], ['welcome', 'earn', 'adjust'], true) && ($e['status'] ?? '') === 'available' && (int)$e['points'] > 0; }

/** Consume points FIFO (earliest expiry first). Returns [allocations, shortfall]. */
function rewardsConsume(array &$ledger, string $cid, int $points, int $now, ?string $onlyBatch = null): array {
    $idx = [];
    foreach ($ledger as $i => $e) {
        if (($e['customerId'] ?? '') !== $cid || !rewardsIsBatch($e)) continue;
        if ((int)($e['remaining'] ?? 0) <= 0 || strtotime($e['expiresAt']) <= $now) continue;
        if ($onlyBatch && $e['id'] !== $onlyBatch) continue;
        $idx[] = $i;
    }
    usort($idx, function ($a, $b) use ($ledger) { return strtotime($ledger[$a]['expiresAt']) <=> strtotime($ledger[$b]['expiresAt']); });
    $alloc = [];
    foreach ($idx as $i) {
        if ($points <= 0) break;
        $take = min($points, (int)$ledger[$i]['remaining']);
        $ledger[$i]['remaining'] = (int)$ledger[$i]['remaining'] - $take;
        $alloc[] = ['batch' => $ledger[$i]['id'], 'points' => $take];
        $points -= $take;
    }
    return [$alloc, max(0, $points)];
}

/** Give points back to the batches they came from (original expiry). Returns [restored, lostToExpiry]. */
function rewardsGiveBack(array &$ledger, array $alloc, int $points, int $now): array {
    $restored = 0; $expired = 0;
    foreach ($alloc as $k => $a) {
        if ($points <= 0) break;
        $give = min($points, (int)$a['points'] - (int)($a['returned'] ?? 0));
        if ($give <= 0) continue;
        foreach ($ledger as $i => $e) {
            if ($e['id'] !== $a['batch']) continue;
            if (strtotime($e['expiresAt']) > $now) { $ledger[$i]['remaining'] = (int)$e['remaining'] + $give; $restored += $give; }
            else $expired += $give;
        }
        $alloc[$k]['returned'] = (int)($a['returned'] ?? 0) + $give;
        $points -= $give;
    }
    return [$restored, $expired, $alloc];
}

/** Save the ledger; every entry carries its unique event ID and the settings (rule) version in force when it was created. */
function rewardsStoreLedger(array $ledger): void {
    $versions = rewardsSettingsStore()['versions'] ?? [];
    foreach ($ledger as &$e) {
        if (!isset($e['eventId'])) $e['eventId'] = $e['key'] ?? $e['id'];
        if (!isset($e['ruleVersion'])) {
            $at = strtotime($e['createdAt'] ?? 'now'); $ver = $versions[0]['version'] ?? 1; $best = null;
            foreach ($versions as $v) { $t = strtotime($v['effectiveFrom']); if ($t <= $at && ($best === null || $t >= $best)) { $best = $t; $ver = $v['version']; } }
            $e['ruleVersion'] = $ver;
        }
    }
    unset($e);
    saveStorage('rewards_ledger', $ledger);
}

function rewardsAddEntry(array &$ledger, array $e): array {
    $e = array_merge(['id' => rewardsId(), 'createdAt' => date('c'), 'actor' => 'System', 'orderId' => '', 'note' => ''], $e);
    $ledger[] = $e;
    return $e;
}

function rewardsNotify(string $key, string $cid, string $type, array $vars, array $s): void {
    if (isset($vars['tier'])) $vars['tier'] = rewardsTierLabel((string)$vars['tier']);
    $tpl = $s['notifications'][$type] ?? null;
    if (!$tpl || empty($tpl['enabled'])) return;
    $list = getStorage('rewards_notifications', []);
    foreach ($list as $n) if (($n['key'] ?? '') === $key) return; // deduplicated
    $msg = strtr($tpl['text'], ['{points}' => number_format((int)($vars['points'] ?? 0)), '{value}' => $vars['value'] ?? '', '{date}' => $vars['date'] ?? '', '{order}' => $vars['order'] ?? '', '{tier}' => $vars['tier'] ?? '']);
    $list[] = ['id' => rewardsId('NTF'), 'key' => $key, 'customerId' => $cid, 'type' => $type, 'message' => $msg, 'createdAt' => date('c'), 'read' => false];
    saveStorage('rewards_notifications', $list);
}

/* ------------------------------------------------------------------ order facts */
function rewardsOrderFacts(array $o, array $tracking, int $now, array $s): array {
    $pay = $o['paymentStatus'] ?? '';
    $st = $o['orderStatus'] ?? '';
    $paid = in_array($pay, ['Paid', 'Refunded', 'Partially Refunded'], true);
    $cancelled = (bool)preg_match('/^(cancelled|order cancelled|returned|return completed|refunded|rto|returned to origin|rto delivered)$/i', trim($st)) || $pay === 'Refunded';
    $failed = in_array($pay, ['Failed', 'Cancelled', 'Signature Verification Failed'], true)
        || ($pay === 'Pending' && $now - strtotime($o['createdAt'] ?? 'now') > 60 * (int)$s['pendingPaymentReleaseMinutes']);
    $deliveredAt = null;
    if ($st === 'Delivered' || !empty($o['deliveredAt'])) {
        $deliveredAt = !empty($o['deliveredAt']) ? strtotime($o['deliveredAt']) : null;
        if (!$deliveredAt) foreach (($tracking[$o['orderId']] ?? []) as $t) if (($t['status'] ?? '') === 'Delivered') $deliveredAt = strtotime($t['timestamp'] ?? 'now');
        if (!$deliveredAt) $deliveredAt = strtotime($o['updatedAt'] ?? 'now');
    }
    $subtotal = (float)($o['productSubtotal'] ?? 0);
    $redeemValue = (float)($o['rewards']['redeemValue'] ?? 0);
    $refund = min($subtotal, (float)($o['refundedProductAmount'] ?? 0));
    return compact('paid', 'cancelled', 'failed', 'deliveredAt', 'subtotal', 'redeemValue', 'refund');
}

function rewardsOpenClaim(string $orderId, array $claims): bool {
    foreach ($claims as $c) {
        if (($c['orderId'] ?? '') === $orderId && in_array($c['status'] ?? '', ['Submitted', 'Open', 'Under Review', 'Approved – Refund Pending', 'Refund Pending'], true)) return true;
    }
    return false;
}

/* ------------------------------------------------------------------ SYNC (idempotent) */
function rewardsSync(?int $now = null): array {
    return rewardsLock(function () use ($now) { return rewardsSyncUnlocked($now ?? time()); });
}

function rewardsSyncUnlocked(int $now): array {
    $s = rewardsSettings($now);
    $launch = strtotime($s['_launchedAt']);
    $ledger = getStorage('rewards_ledger', []);
    $orders = getStorage('orders', []);
    $tracking = getStorage('tracking', []);
    $claims = getStorage('claims', []);
    $customers = getStorage('customers', []);
    $changes = 0;
    $notes = [];

    // 1) Welcome points — one per verified customer, de-duplicated by mobile / email / Google identity
    if (!empty($s['programEnabled']) && (int)$s['welcomePoints'] > 0) {
        $seen = [];
        foreach ($ledger as $e) if ($e['type'] === 'welcome') foreach (($e['identity'] ?? []) as $idk) $seen[$idk] = true;
        foreach ($customers as $c) {
            $cid = $c['id'] ?? '';
            if ($cid === '' || rewardsFind($ledger, 'welcome:' . $cid) !== null) continue;
            if (empty($s['welcomeExistingCustomers']) && strtotime($c['createdAt'] ?? 'now') < $launch) continue;
            $mobile = preg_replace('/\D+/', '', (string)($c['mobile'] ?? ''));
            $ids = [];
            if (preg_match('/^[6-9]\d{9}$/', substr($mobile, -10))) $ids[] = 'm:' . substr($mobile, -10);
            if (!empty($c['email'])) $ids[] = 'e:' . strtolower(trim($c['email']));
            if (!empty($c['googleSub'])) $ids[] = 'g:' . $c['googleSub'];
            if (!$ids) continue; // not verified
            $dup = false; foreach ($ids as $k) if (isset($seen[$k])) $dup = true;
            if ($dup) { $ledger[] = ['id' => rewardsId(), 'key' => 'welcome:' . $cid, 'customerId' => $cid, 'type' => 'welcome', 'status' => 'blocked', 'points' => 0, 'remaining' => 0, 'createdAt' => date('c', $now), 'actor' => 'System', 'orderId' => '', 'note' => 'Welcome points not given: mobile / email already received welcome points on another account.', 'identity' => []]; $changes++; continue; }
            $pts = (int)$s['welcomePoints'];
            $ledger[] = ['id' => rewardsId(), 'key' => 'welcome:' . $cid, 'customerId' => $cid, 'type' => 'welcome', 'status' => 'available', 'points' => $pts, 'remaining' => $pts, 'pointValue' => (float)$s['pointValue'], 'createdAt' => date('c', $now), 'creditedAt' => date('c', $now), 'expiresAt' => date('c', rewardsEndOfDay($now + (int)$s['validityDays'] * RW_DAY)), 'actor' => 'System', 'orderId' => '', 'note' => 'Welcome reward for registration', 'identity' => $ids];
            foreach ($ids as $k) $seen[$k] = true;
            rewardsNotify('credit:welcome:' . $cid, $cid, 'credit', ['points' => $pts, 'value' => rewardsMoney($pts * $s['pointValue']), 'date' => date('d M Y', $now + (int)$s['validityDays'] * RW_DAY)], $s);
            $changes++;
        }
    }

    // 2) Orders — redemption lifecycle + earned points lifecycle
    $orderChanged = false;
    foreach ($orders as $oi => $o) {
        $oid = $o['orderId'] ?? '';
        $cid = $o['customerId'] ?? '';
        if ($oid === '' || $cid === '') continue;
        $f = rewardsOrderFacts($o, $tracking, $now, $s);

        // 2a) Redemption: reserved → committed / released; committed → restored on cancel / refund
        $r = &rewardsFind($ledger, 'redeem:' . $oid);
        if ($r !== null) {
            if ($r['status'] === 'reserved' && $f['paid']) {
                $r['status'] = 'committed'; $r['committedAt'] = date('c', $now); $changes++;
                rewardsNotify('redeem:' . $oid, $cid, 'redemption', ['points' => abs($r['points']), 'value' => rewardsMoney(abs($r['points']) * $r['pointValue']), 'order' => $oid], $s);
            } elseif ($r['status'] === 'reserved' && $f['failed']) {
                [$back, $lost, $r['allocations']] = rewardsGiveBack($ledger, $r['allocations'], abs($r['points']), $now);
                $r['status'] = 'released'; $r['releasedAt'] = date('c', $now); $r['note'] = 'Payment not completed — points released' . ($lost ? " ($lost pts had expired)" : '');
                $changes++;
            }
            if ($r['status'] === 'committed' && ($f['cancelled'] || $f['refund'] > 0)) {
                $total = abs((int)$r['points']);
                $target = $f['cancelled'] ? $total : (int)floor($total * ($f['refund'] / max(0.01, $f['subtotal'])));
                $done = (int)($r['restoredPoints'] ?? 0);
                if ($target > $done) {
                    [$back, $lost, $r['allocations']] = rewardsGiveBack($ledger, $r['allocations'], $target - $done, $now);
                    $r['restoredPoints'] = $target;
                    rewardsAddEntry($ledger, ['key' => 'restore:' . $oid . ':' . $target, 'customerId' => $cid, 'type' => 'restore', 'status' => 'done', 'points' => $back, 'orderId' => $oid, 'note' => 'Redeemed points restored with original expiry (' . ($f['cancelled'] ? 'order cancelled' : 'product refunded') . ')' . ($lost ? ". $lost pts had already expired — restoration needs owner approval" : ''), 'expiredNotRestored' => $lost]);
                    $changes++;
                }
            }
        }
        unset($r);

        // 2b) Earned points
        $earnKey = 'earn:' . $oid;
        $e = &rewardsFind($ledger, $earnKey);
        $createdTs = strtotime($o['createdAt'] ?? 'now');
        if ($e === null && $f['paid'] && $createdTs >= $launch && !$f['cancelled']) {
            $os = rewardsSettings($createdTs);
            if (!empty($os['programEnabled']) && !empty($os['earningEnabled'])) {
                $rate = (int)($o['rewards']['earnRate'] ?? rewardsTierRate('Shine Member', $os));
                $base = max(0, $f['subtotal'] - $f['redeemValue']);
                // integer points on cumulative eligible paise: the fraction left over is carried to the next order
                $prevPaise = 0; $prevPts = 0;
                foreach ($ledger as $pe) {
                    if (($pe['customerId'] ?? '') !== $cid || ($pe['type'] ?? '') !== 'earn' || ($pe['status'] ?? '') === 'cancelled') continue;
                    $prevPaise += (int)round((float)($pe['baseAmount'] ?? 0) * 100); $prevPts += (int)($pe['originalPoints'] ?? $pe['points'] ?? 0);
                }
                $paise = (int)round($base * 100);
                $pts = max(0, intdiv(($prevPaise + $paise) * $rate, 10000) - $prevPts);
                $pts = min($pts, rewardsPointsFor($base, $rate) + 1);
                if ($pts > 0) {
                    $ledger[] = ['id' => rewardsId(), 'key' => $earnKey, 'customerId' => $cid, 'type' => 'earn', 'status' => 'pending', 'points' => $pts, 'originalPoints' => $pts, 'remaining' => 0, 'baseAmount' => round($base, 2), 'rate' => $rate, 'tier' => $o['rewards']['tier'] ?? 'Shine Member', 'pointValue' => (float)$os['pointValue'], 'orderId' => $oid, 'createdAt' => date('c', $now), 'actor' => 'System', 'note' => 'Points for order ' . $oid . ' (pending until delivery & return window)'];
                    $changes++;
                }
            }
            $e = &rewardsFind($ledger, $earnKey);
        }
        if ($e !== null && in_array($e['status'], ['pending', 'available', 'on hold'], true)) {
            $eligibleBase = max(0, (float)$e['baseAmount'] - ($f['cancelled'] ? (float)$e['baseAmount'] : min((float)$e['baseAmount'], $f['refund'] * (($f['subtotal'] - $f['redeemValue']) / max(0.01, $f['subtotal'])))));
            $target = $f['cancelled'] ? 0 : rewardsPointsFor($eligibleBase, (int)$e['rate']);
            if ($e['status'] !== 'available') {
                if ($target < (int)$e['points']) { $e['points'] = $target; $e['note'] = $target ? 'Reduced for refunded product value' : 'Order cancelled / refunded — no points'; $changes++; }
                if ($target === 0) { $e['status'] = 'cancelled'; $e['cancelledAt'] = date('c', $now); $changes++; }
                elseif (rewardsOpenClaim($oid, $claims)) { if ($e['status'] !== 'on hold') { $e['status'] = 'on hold'; $e['note'] = 'On hold while a claim / refund is open'; $changes++; } }
                elseif ($f['deliveredAt'] && $now >= $f['deliveredAt'] + (int)$s['returnWindowDays'] * RW_DAY) {
                    $e['status'] = 'available'; $e['creditedAt'] = date('c', $now); $e['remaining'] = (int)$e['points'];
                    $e['expiresAt'] = date('c', rewardsEndOfDay($now + (int)$s['validityDays'] * RW_DAY));
                    $e['note'] = 'Credited after delivery and return window';
                    rewardsNotify('credit:' . $oid, $cid, 'credit', ['points' => $e['points'], 'value' => rewardsMoney($e['points'] * $e['pointValue']), 'date' => date('d M Y', strtotime($e['expiresAt'])), 'order' => $oid], $s);
                    $changes++;
                } elseif ($e['status'] === 'on hold') { $e['status'] = 'pending'; $changes++; }
            } else {
                $reversed = (int)($e['reversedPoints'] ?? 0);
                $need = (int)$e['points'] - $target - $reversed;
                if ($need > 0) {
                    $eid = $e['id'];
                    $e['reversedPoints'] = $reversed + $need;
                    unset($e);
                    [$alloc, $short] = rewardsConsume($ledger, $cid, $need, $now, $eid);
                    if ($short > 0) { [$a2, $short] = rewardsConsume($ledger, $cid, $short, $now); $alloc = array_merge($alloc, $a2); }
                    rewardsAddEntry($ledger, ['key' => 'reverse:' . $oid . ':' . ((int)$target), 'customerId' => $cid, 'type' => 'reversal', 'status' => 'done', 'points' => -$need, 'allocations' => $alloc, 'debtOutstanding' => $short, 'orderId' => $oid, 'note' => ($f['cancelled'] ? 'Order cancelled / returned' : 'Partial refund') . ' — credited points reversed' . ($short ? " ($short pts recorded as negative balance, adjusted from future earnings)" : '')]);
                    $changes++;
                }
            }
        }
        unset($e);

        // keep a small rewards summary on the order for My Orders / admin
        $sum = rewardsOrderSummaryFrom($ledger, $oid);
        if (($orders[$oi]['rewards']['earnStatus'] ?? null) !== $sum['earnStatus'] || ($orders[$oi]['rewards']['earnPoints'] ?? null) !== $sum['earnPoints']) {
            $orders[$oi]['rewards'] = array_merge($orders[$oi]['rewards'] ?? [], $sum);
            $orderChanged = true;
        }
    }

    // 3) Settle negative balances from new credits, then expire old batches (FIFO by batch)
    foreach ($ledger as $i => $d) {
        if ((int)($d['debtOutstanding'] ?? 0) <= 0) continue;
        [$alloc, $short] = rewardsConsume($ledger, $d['customerId'], (int)$d['debtOutstanding'], $now);
        if ($short < (int)$d['debtOutstanding']) { $ledger[$i]['allocations'] = array_merge($ledger[$i]['allocations'] ?? [], $alloc); $ledger[$i]['debtOutstanding'] = $short; $changes++; }
    }
    foreach ($ledger as $i => $b) {
        if (!rewardsIsBatch($b) || (int)($b['remaining'] ?? 0) <= 0) continue;
        $exp = strtotime($b['expiresAt']);
        $left = (int)$b['remaining'];
        if ($exp <= $now) {
            $ledger[$i]['remaining'] = 0;
            $ledger[] = ['id' => rewardsId(), 'key' => 'expire:' . $b['id'], 'customerId' => $b['customerId'], 'type' => 'expire', 'status' => 'done', 'points' => -$left, 'allocations' => [['batch' => $b['id'], 'points' => $left]], 'orderId' => $b['orderId'] ?? '', 'createdAt' => date('c', $now), 'actor' => 'System (daily expiry)', 'note' => 'Expired — credit of ' . date('d M Y', strtotime($b['creditedAt'])) . ' reached 365 days'];
            $changes++;
        } else {
            foreach ([30 => 'expiry30', 7 => 'expiry7'] as $days => $type) {
                if ($exp - $now <= $days * RW_DAY) rewardsNotify($type . ':' . $b['id'], $b['customerId'], $type, ['points' => $left, 'date' => date('d M Y', $exp)], $s);
            }
        }
    }

    // 4) Membership tiers — final report §05: 12-month cycle from the registration anniversary.
    //    Crossing ₹7,000 / ₹15,000 in the current cycle upgrades at once; at the next anniversary the
    //    tier continues only if the last 12 months' eligible spending qualifies (new counter starts).
    $members = getStorage('rewards_members', []);
    $memChanged = false;
    $spendByCustomer = rewardsEligibleSpend($ledger, $orders, $tracking, $now, $s);
    foreach ($customers as $c) {
        $cid = $c['id'] ?? ''; if ($cid === '') continue;
        $m = $members[$cid] ?? ['tier' => 'Shine Member', 'since' => null, 'validUntil' => null, 'history' => []];
        $before = $m['tier'];
        $spend = function ($from, $to) use ($spendByCustomer, $cid) { $t = 0; foreach ($spendByCustomer[$cid] ?? [] as $x) if ($x['at'] >= $from && $x['at'] < $to) $t += $x['amount']; return $t; };
        $cy = rewardsCycle($c['createdAt'] ?? null, $now);
        $cycleSpend = $spend($cy['start'], $now + 1);
        $prevSpend = $spend($cy['prevStart'], $cy['start']);
        $m['cycleStart'] = date('c', $cy['start']);
        $m['cycleEnd'] = date('c', $cy['end']);
        if (empty($s['tiersEnabled'])) {
            if ($m['tier'] !== 'Shine Member') { $m['history'][] = ['at' => date('c', $now), 'from' => $m['tier'], 'to' => 'Shine Member', 'reason' => 'Membership tiers paused by owner']; $m['tier'] = 'Shine Member'; $m['since'] = $m['validUntil'] = null; }
        } elseif (!empty($m['manual']) && strtotime($m['manual']['until']) > $now) {
            // Owner set this tier by hand — keep it until the chosen end date
            if (empty($m['manual']['applied'])) { $m['manual']['applied'] = true; $memChanged = true; $m['history'][] = ['at' => date('c', $now), 'from' => $m['tier'], 'to' => $m['manual']['tier'], 'reason' => 'Manual tier change by ' . $m['manual']['by'] . ': ' . $m['manual']['reason']]; $m['tier'] = $m['manual']['tier']; $m['since'] = $m['manual']['at']; $m['validUntil'] = $m['manual']['until']; if ($m['tier'] !== 'Shine Member') rewardsNotify('tier:' . $cid . ':' . $m['tier'] . ':manual:' . date('Ymd', $now), $cid, 'tierUpgrade', ['tier' => $m['tier']], $s); }
        } else {
            if (!empty($m['manual'])) { $m['history'][] = ['at' => date('c', $now), 'from' => $m['tier'], 'to' => 'automatic', 'reason' => 'Manual tier period ended — back to spend-based tier']; unset($m['manual']); $memChanged = true; }
            $carried = rewardsQualify($prevSpend, $s);   // earned in the last membership year → kept for this year
            $earned = rewardsQualify($cycleSpend, $s);   // reached in this membership year → active now
            $target = rewardsTierRank($earned) >= rewardsTierRank($carried) ? $earned : $carried;
            if (rewardsTierRank($target) > rewardsTierRank($m['tier'])) {
                $m['history'][] = ['at' => date('c', $now), 'from' => $m['tier'], 'to' => $target, 'reason' => 'Eligible spending ' . rewardsMoney($cycleSpend) . ' this membership year reached the threshold'];
                $m['tier'] = $target; $m['since'] = date('c', $now);
                rewardsNotify('tier:' . $cid . ':' . $target . ':' . date('Ymd', $cy['start']), $cid, 'tierUpgrade', ['tier' => $target], $s);
            } elseif (rewardsTierRank($target) < rewardsTierRank($m['tier'])) {
                $atAnniversary = !empty($m['validUntil']) && strtotime($m['validUntil']) <= $now;
                $m['history'][] = ['at' => date('c', $now), 'from' => $m['tier'], 'to' => $target, 'reason' => $atAnniversary ? 'Membership year ended — renewed on the last 12 months of eligible spending' : 'Tier recalculated after refund / adjustment'];
                $m['tier'] = $target; $m['since'] = $target === 'Shine Member' ? null : date('c', $now);
                rewardsNotify('tierdown:' . $cid . ':' . $target . ':' . date('Ymd', $now), $cid, 'tierDowngrade', ['tier' => $target], $s);
            }
            $m['validUntil'] = $m['tier'] === 'Shine Member' ? null : date('c', rewardsTierRank($earned) >= rewardsTierRank($m['tier']) ? strtotime('+1 year', $cy['end']) : $cy['end']);
            // 30 / 7-day reminders before the anniversary when this year's spending does not yet keep the tier
            if ($m['tier'] !== 'Shine Member' && rewardsTierRank($earned) < rewardsTierRank($m['tier'])) {
                $need = max(0, (float)($m['tier'] === 'Shine Gold' ? $s['goldThreshold'] : $s['silverThreshold']) - $cycleSpend);
                foreach ([30 => 'tierRenew30', 7 => 'tierRenew7'] as $days => $type) {
                    if ($cy['end'] - $now <= $days * RW_DAY) rewardsNotify($type . ':' . $cid . ':' . date('Ymd', $cy['end']), $cid, $type, ['tier' => $m['tier'], 'date' => date('d M Y', $cy['end']), 'value' => rewardsMoney($need)], $s);
                }
            }
        }
        $m['cycleSpend'] = round($cycleSpend, 2);
        $m['eligibleSpend365'] = round($cycleSpend, 2);
        if ($m['tier'] !== $before || !isset($members[$cid]) || ($members[$cid]['cycleSpend'] ?? null) !== $m['cycleSpend'] || ($members[$cid]['cycleStart'] ?? null) !== $m['cycleStart'] || ($members[$cid]['validUntil'] ?? null) !== $m['validUntil'] || ($members[$cid]['manual'] ?? null) !== ($m['manual'] ?? null)) { $members[$cid] = $m; $memChanged = true; }
    }

    if ($changes) rewardsStoreLedger($ledger);
    if ($memChanged) saveStorage('rewards_members', $members);
    if ($orderChanged) saveStorage('orders', $orders);
    @file_put_contents(STORAGE_DIR . '/rewards_last_sync.txt', date('c', $now));
    return ['changes' => $changes, 'at' => date('c', $now)];
}

/** Completed eligible spend events per customer: delivered, not cancelled, product value after points minus refunds. */
function rewardsEligibleSpend(array $ledger, array $orders, array $tracking, int $now, array $s): array {
    $out = [];
    foreach ($orders as $o) {
        $f = rewardsOrderFacts($o, $tracking, $now, $s);
        if (!$f['paid'] || $f['cancelled'] || !$f['deliveredAt']) continue;
        $amt = max(0, $f['subtotal'] - $f['redeemValue'] - $f['refund']);
        if ($amt > 0) $out[$o['customerId'] ?? ''][] = ['at' => $f['deliveredAt'], 'amount' => $amt, 'orderId' => $o['orderId']];
    }
    return $out;
}

function rewardsOrderSummaryFrom(array $ledger, string $oid): array {
    $out = ['earnPoints' => 0, 'earnStatus' => null, 'redeemPoints' => 0, 'redeemStatus' => null];
    foreach ($ledger as $e) {
        if (($e['orderId'] ?? '') !== $oid) continue;
        if ($e['type'] === 'earn') { $out['earnPoints'] = (int)$e['points'] - (int)($e['reversedPoints'] ?? 0); $out['earnStatus'] = $e['status']; }
        if ($e['type'] === 'redeem') { $out['redeemPoints'] = abs((int)$e['points']); $out['redeemStatus'] = $e['status']; }
    }
    return $out;
}

/* ------------------------------------------------------------------ balances & wallet */
function rewardsBalance(string $cid, ?array $ledger = null, ?int $now = null): array {
    $now = $now ?? time();
    $ledger = $ledger ?? getStorage('rewards_ledger', []);
    $b = ['available' => 0, 'pending' => 0, 'reserved' => 0, 'redeemed' => 0, 'expired' => 0, 'reversed' => 0, 'negative' => 0, 'earnedTotal' => 0, 'nextExpiry' => null];
    $batches = [];
    foreach ($ledger as $e) {
        if (($e['customerId'] ?? '') !== $cid) continue;
        if (rewardsIsBatch($e)) {
            $b['earnedTotal'] += (int)$e['points'];
            if ((int)$e['remaining'] > 0 && strtotime($e['expiresAt']) > $now) { $b['available'] += (int)$e['remaining']; $batches[] = $e; }
        }
        if ($e['type'] === 'earn' && in_array($e['status'], ['pending', 'on hold'], true)) $b['pending'] += (int)$e['points'];
        if ($e['type'] === 'redeem' && $e['status'] === 'reserved') $b['reserved'] += abs((int)$e['points']);
        if ($e['type'] === 'redeem' && $e['status'] === 'committed') $b['redeemed'] += abs((int)$e['points']) - (int)($e['restoredPoints'] ?? 0);
        if ($e['type'] === 'expire') $b['expired'] += abs((int)$e['points']);
        if ($e['type'] === 'reversal' || ($e['type'] === 'adjust' && (int)$e['points'] < 0)) $b['reversed'] += abs((int)$e['points']);
        if ($e['type'] === 'earn' && $e['status'] === 'cancelled') $b['reversed'] += (int)($e['originalPoints'] ?? 0);
        $b['negative'] += (int)($e['debtOutstanding'] ?? 0);
    }
    $b['available'] = max(0, $b['available'] - $b['negative']);
    usort($batches, function ($x, $y) { return strtotime($x['expiresAt']) <=> strtotime($y['expiresAt']); });
    if ($batches) {
        $d = date('Y-m-d', strtotime($batches[0]['expiresAt'])); $p = 0;
        foreach ($batches as $x) if (date('Y-m-d', strtotime($x['expiresAt'])) === $d) $p += (int)$x['remaining'];
        $b['nextExpiry'] = ['date' => $batches[0]['expiresAt'], 'points' => $p];
    }
    return $b;
}

function rewardsMember(string $cid, array $s): array {
    $members = getStorage('rewards_members', []);
    $m = $members[$cid] ?? ['tier' => 'Shine Member', 'since' => null, 'validUntil' => null, 'eligibleSpend365' => 0];
    if (empty($s['tiersEnabled'])) $m['tier'] = 'Shine Member';
    $spend = (float)($m['cycleSpend'] ?? ($m['eligibleSpend365'] ?? 0));
    $next = null;
    if (!empty($s['tiersEnabled'])) {
        if ($m['tier'] === 'Shine Member') $next = ['tier' => 'Shine Silver', 'label' => rewardsTierLabel('Shine Silver'), 'threshold' => (float)$s['silverThreshold'], 'more' => max(0, (float)$s['silverThreshold'] - $spend), 'discountPercent' => rewardsTierDiscount('Shine Silver', $s)];
        elseif ($m['tier'] === 'Shine Silver') $next = ['tier' => 'Shine Gold', 'label' => rewardsTierLabel('Shine Gold'), 'threshold' => (float)$s['goldThreshold'], 'more' => max(0, (float)$s['goldThreshold'] - $spend), 'discountPercent' => rewardsTierDiscount('Shine Gold', $s)];
    }
    // the membership is active only until its end date
    $tier = $m['tier'];
    if ($tier !== 'Shine Member' && !empty($m['validUntil']) && strtotime($m['validUntil']) <= time()) $tier = 'Shine Member';
    return [
        'tier' => $tier,
        'tierLabel' => rewardsTierLabel($tier),
        'discountPercent' => rewardsTierDiscount($tier, $s),
        'since' => $m['since'] ?? null,
        'validUntil' => $m['validUntil'] ?? null,
        'cycleStart' => $m['cycleStart'] ?? null,
        'cycleEnd' => $m['cycleEnd'] ?? null,
        'eligibleSpend365' => $spend,
        'cycleSpend' => $spend,
        'earnPer100' => rewardsTierRate($tier, $s),
        'next' => $next,
    ];
}

function rewardsHistory(string $cid, ?array $ledger = null): array {
    $ledger = $ledger ?? getStorage('rewards_ledger', []);
    $labels = ['welcome' => 'Welcome reward', 'earn' => 'Order reward', 'redeem' => 'Redeemed at checkout', 'restore' => 'Points restored', 'reversal' => 'Points reversed', 'adjust' => 'Adjustment', 'expire' => 'Expired'];
    $out = [];
    foreach ($ledger as $e) {
        if (($e['customerId'] ?? '') !== $cid || ($e['status'] ?? '') === 'blocked') continue;
        $pts = (int)$e['points'];
        if ($e['type'] === 'restore' && $pts === 0) continue;
        $status = ['available' => 'Available', 'pending' => 'Pending', 'on hold' => 'On hold (claim open)', 'cancelled' => 'Cancelled', 'reserved' => 'Reserved', 'committed' => 'Redeemed', 'released' => 'Released', 'done' => ucfirst($e['type'] === 'expire' ? 'Expired' : ($e['type'] === 'reversal' ? 'Reversed' : 'Completed'))][$e['status']] ?? ucfirst($e['status']);
        $out[] = [
            'date' => $e['creditedAt'] ?? $e['createdAt'],
            'type' => $labels[$e['type']] ?? ucfirst($e['type']),
            'orderId' => $e['orderId'] ?? '',
            'points' => $pts,
            'value' => round(abs($pts) * (float)($e['pointValue'] ?? 0.10), 2),
            'status' => $status,
            'expiresAt' => rewardsIsBatch($e) ? $e['expiresAt'] : null,
            'note' => $e['note'] ?? '',
        ];
    }
    usort($out, function ($a, $b) { return strtotime($b['date']) <=> strtotime($a['date']); });
    return $out;
}

/* ------------------------------------------------------------------ checkout */
/** Pure calculator: what can be redeemed on this product subtotal. */
function rewardsCalc(float $subtotal, int $available, int $requested, array $s): array {
    $value = (float)$s['pointValue'];
    $max = (int)min($available, floor(($subtotal * (float)$s['maxRedeemPercent'] / 100) / $value + 1e-9));
    $reason = '';
    if (empty($s['programEnabled']) || empty($s['redemptionEnabled'])) $reason = 'Redemption is paused right now.';
    elseif ($subtotal < (float)$s['minOrder']) $reason = 'Add ' . rewardsMoney((float)$s['minOrder'] - $subtotal) . ' more (product subtotal ' . rewardsMoney((float)$s['minOrder']) . '+) to use Shine Points.';
    elseif ($available < (int)$s['minRedeemPoints']) $reason = 'You need at least ' . (int)$s['minRedeemPoints'] . ' available points to redeem.';
    elseif ($max < (int)$s['minRedeemPoints']) $reason = 'Minimum redemption is ' . (int)$s['minRedeemPoints'] . ' points; this order allows ' . $max . '.';
    $eligible = $reason === '';
    $apply = $eligible ? max(0, min($requested > 0 ? $requested : $max, $max)) : 0;
    if ($apply > 0 && $apply < (int)$s['minRedeemPoints']) $apply = 0;
    $discount = round($apply * $value, 2);
    return ['eligible' => $eligible, 'reason' => $reason, 'available' => $available, 'maxUsable' => $eligible ? $max : 0, 'minPoints' => (int)$s['minRedeemPoints'], 'minOrder' => (float)$s['minOrder'], 'pointValue' => $value, 'applied' => $apply, 'discount' => $discount, 'productAfter' => round($subtotal - $discount, 2)];
}

/** Reserve points for a new order atomically. Releases this customer's older unpaid reservations first. */
function rewardsReserveForOrder(string $cid, string $orderId, float $subtotal, int $requested): array {
    return rewardsLock(function () use ($cid, $orderId, $subtotal, $requested) {
        $now = time();
        rewardsSyncUnlocked($now);
        $s = rewardsSettings($now);
        $ledger = getStorage('rewards_ledger', []);
        foreach ($ledger as $i => $e) {
            if ($e['type'] === 'redeem' && $e['status'] === 'reserved' && $e['customerId'] === $cid && $e['orderId'] !== $orderId) {
                [$back, $lost, $ledger[$i]['allocations']] = rewardsGiveBack($ledger, $e['allocations'], abs($e['points']), $now);
                $ledger[$i]['status'] = 'released'; $ledger[$i]['releasedAt'] = date('c', $now); $ledger[$i]['note'] = 'Released — a newer checkout was started';
            }
        }
        $calc = rewardsCalc($subtotal, rewardsBalance($cid, $ledger, $now)['available'], $requested, $s);
        if ($requested > 0 && (!$calc['eligible'] || $requested > $calc['maxUsable'])) {
            rewardsStoreLedger($ledger);
            return ['ok' => false, 'error' => $calc['reason'] ?: ('You can use up to ' . $calc['maxUsable'] . ' points on this order.'), 'calc' => $calc];
        }
        if ($requested <= 0) { rewardsStoreLedger($ledger); return ['ok' => true, 'points' => 0, 'discount' => 0.0, 'calc' => $calc]; }
        $pts = $calc['applied'];
        [$alloc, $short] = rewardsConsume($ledger, $cid, $pts, $now);
        if ($short > 0) { // should not happen (balance checked under lock) — roll back
            rewardsGiveBack($ledger, $alloc, $pts - $short, $now);
            return ['ok' => false, 'error' => 'Your points balance changed. Please refresh and try again.'];
        }
        $existing = &rewardsFind($ledger, 'redeem:' . $orderId);
        $entry = ['id' => rewardsId(), 'key' => 'redeem:' . $orderId, 'customerId' => $cid, 'type' => 'redeem', 'status' => 'reserved', 'points' => -$pts, 'allocations' => $alloc, 'pointValue' => (float)$s['pointValue'], 'orderId' => $orderId, 'createdAt' => date('c', $now), 'actor' => 'Customer checkout', 'note' => 'Reserved for order ' . $orderId];
        if ($existing !== null) { $existing = $entry; } else { $ledger[] = $entry; }
        unset($existing);
        rewardsStoreLedger($ledger);
        return ['ok' => true, 'points' => $pts, 'discount' => $calc['discount'], 'calc' => $calc];
    });
}

/** Release a reservation (gateway error / payment failed). */
function rewardsReleaseOrder(string $orderId, string $why): void {
    rewardsLock(function () use ($orderId, $why) {
        $now = time();
        $ledger = getStorage('rewards_ledger', []);
        $r = &rewardsFind($ledger, 'redeem:' . $orderId);
        if ($r !== null && $r['status'] === 'reserved') {
            [$b, $l, $r['allocations']] = rewardsGiveBack($ledger, $r['allocations'], abs($r['points']), $now);
            $r['status'] = 'released'; $r['releasedAt'] = date('c', $now); $r['note'] = $why;
        }
        unset($r);
        rewardsStoreLedger($ledger);
    });
}

/** Payment verified: commit. If the reservation had been released meanwhile, re-reserve (or record negative balance). */
function rewardsCommitOrder(array $order): void {
    $pts = (int)($order['rewards']['redeemPoints'] ?? 0);
    if ($pts <= 0) { rewardsSync(); return; }
    rewardsLock(function () use ($order, $pts) {
        $now = time();
        $ledger = getStorage('rewards_ledger', []);
        $r = &rewardsFind($ledger, 'redeem:' . $order['orderId']);
        if ($r !== null && $r['status'] === 'released') {
            [$alloc, $short] = rewardsConsume($ledger, $order['customerId'], $pts, $now);
            $r['allocations'] = $alloc; $r['debtOutstanding'] = $short; $r['status'] = 'reserved';
            $r['note'] = 'Re-reserved at payment' . ($short ? " ($short pts recorded as negative balance)" : '');
        }
        unset($r);
        rewardsStoreLedger($ledger);
        rewardsSyncUnlocked($now);
    });
}

/** Earn estimate for cart / checkout (pending only). */
function rewardsEstimate(?string $cid, float $productAfterRedeem): array {
    $s = rewardsSettings();
    $tier = $cid ? rewardsMember($cid, $s)['tier'] : 'Shine Member';
    $rate = rewardsTierRate($tier, $s);
    $on = !empty($s['programEnabled']) && !empty($s['earningEnabled']);
    return ['points' => $on ? rewardsPointsFor($productAfterRedeem, $rate) : 0, 'rate' => $rate, 'tier' => $tier, 'value' => $on ? round(rewardsPointsFor($productAfterRedeem, $rate) * (float)$s['pointValue'], 2) : 0];
}

/* ------------------------------------------------------------------ manual tier change (owner) */
function rewardsSetTier(string $cid, string $tier, int $days, string $reason, string $actor): array {
    $allowed = ['auto', 'Shine Member', 'Shine Silver', 'Shine Gold'];
    if (!in_array($tier, $allowed, true) || trim($reason) === '') return ['ok' => false, 'error' => 'Choose a tier and enter a reason.'];
    $res = rewardsLock(function () use ($cid, $tier, $days, $reason, $actor) {
        $members = getStorage('rewards_members', []);
        $m = $members[$cid] ?? ['tier' => 'Shine Member', 'since' => null, 'validUntil' => null, 'history' => [], 'eligibleSpend365' => 0];
        $now = time();
        if ($tier === 'auto') {
            if (empty($m['manual'])) return ['ok' => false, 'error' => 'This customer has no manual tier.'];
            $m['manual']['until'] = date('c', $now - 1);
        } else {
            $days = max(1, min(730, $days ?: (int)rewardsSettings()['membershipValidityDays']));
            $m['manual'] = ['tier' => $tier, 'at' => date('c', $now), 'until' => date('c', rewardsEndOfDay($now + $days * RW_DAY)), 'by' => $actor, 'reason' => trim($reason)];
        }
        $members[$cid] = $m; saveStorage('rewards_members', $members);
        rewardsAudit($actor, 'tier', ($tier === 'auto' ? 'Manual tier removed' : 'Tier set to ' . $tier . ' for ' . $days . ' days') . ' — ' . trim($reason), ['customerId' => $cid]);
        return ['ok' => true];
    });
    if ($res['ok']) rewardsSync();
    return $res;
}

/* ------------------------------------------------------------------ manual adjustment */
function rewardsManualAdjust(string $cid, int $points, string $reason, string $orderRef, string $actor): array {
    if ($points === 0 || trim($reason) === '') return ['ok' => false, 'error' => 'Points (not zero) and a reason are required.'];
    return rewardsLock(function () use ($cid, $points, $reason, $orderRef, $actor) {
        $now = time();
        $s = rewardsSettings($now);
        $ledger = getStorage('rewards_ledger', []);
        $e = ['id' => rewardsId('ADJ'), 'key' => 'adjust:' . bin2hex(random_bytes(6)), 'customerId' => $cid, 'type' => 'adjust', 'points' => $points, 'orderId' => $orderRef, 'createdAt' => date('c', $now), 'actor' => $actor, 'note' => $reason, 'pointValue' => (float)$s['pointValue']];
        if ($points > 0) {
            $e += ['status' => 'available', 'remaining' => $points, 'creditedAt' => date('c', $now), 'expiresAt' => date('c', rewardsEndOfDay($now + (int)$s['validityDays'] * RW_DAY))];
        } else {
            [$alloc, $short] = rewardsConsume($ledger, $cid, abs($points), $now);
            $e += ['status' => 'done', 'remaining' => 0, 'allocations' => $alloc, 'debtOutstanding' => $short];
        }
        $ledger[] = $e;
        rewardsStoreLedger($ledger);
        rewardsAudit($actor, 'points.adjust', ($points > 0 ? 'Added ' : 'Deducted ') . abs($points) . " pts for $cid" . ($orderRef ? " (order $orderRef)" : '') . ' — ' . $reason, ['customerId' => $cid, 'points' => $points, 'entryId' => $e['id']]);
        return ['ok' => true, 'entry' => $e];
    });
}
