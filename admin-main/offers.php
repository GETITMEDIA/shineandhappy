<?php
/**
 * ============================================================================
 * OFFERS & COUPONS — Main Admin
 * Create site-wide % offers, selected-product offers, combo offers and
 * order-total offers. Each one is either Automatic or needs a Coupon Code.
 * All pricing is done by backend/lib/offers.php (same engine as checkout).
 * ============================================================================
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/../backend/lib/offers.php';
$admin = requireMainAdminPage();

$offers = loadOffers();
$products = getStorage('products', []);
$categories = getStorage('categories', []);

$productNames = [];
foreach ($products as $p) $productNames[$p['id'] ?? ''] = $p['name'] ?? '';
$categoryNames = [];
foreach ($categories as $c) $categoryNames[$c['id'] ?? ''] = $c['name'] ?? '';

function offersFlash(string $type, string $text): void {
    $_SESSION['offers_flash'] = ['type' => $type, 'text' => $text];
}

function offerIndexById(array $offers, string $id): int {
    foreach ($offers as $i => $o) {
        if ($o['id'] === $id) return $i;
    }
    return -1;
}

/** Build an offer array from the submitted form (unvalidated). */
function offerFromPost(array $in): array {
    $combo = [];
    $ids = (array)($in['combo_id'] ?? []);
    $qtys = (array)($in['combo_qty'] ?? []);
    foreach ($ids as $i => $pid) {
        $pid = trim((string)$pid);
        if ($pid !== '') $combo[] = ['id' => $pid, 'qty' => max(1, intval($qtys[$i] ?? 1))];
    }
    $type = (string)($in['type'] ?? 'sitewide');
    return [
        'id' => trim((string)($in['offer_id'] ?? '')),
        'name' => trim((string)($in['name'] ?? '')),
        'type' => $type,
        'activation' => ($in['activation'] ?? 'auto') === 'code' ? 'code' : 'auto',
        'code' => normalizeCouponCode((string)($in['code'] ?? '')),
        'discountType' => (string)($in['discountType'] ?? 'percent'),
        'value' => (string)($in['value'] ?? ''),
        'productIds' => $type === 'products' ? array_values((array)($in['productIds'] ?? [])) : [],
        'categoryIds' => $type === 'products' ? array_values((array)($in['categoryIds'] ?? [])) : [],
        'comboItems' => $type === 'combo' ? $combo : [],
        'minOrder' => (string)($in['minOrder'] ?? '0'),
        'maxDiscount' => (string)($in['maxDiscount'] ?? '0'),
        'usageLimit' => (string)($in['usageLimit'] ?? '0'),
        'startAt' => trim((string)($in['startAt'] ?? '')),
        'endAt' => !empty($in['noEnd']) ? '' : trim((string)($in['endAt'] ?? '')),
        'enabled' => !empty($in['enabled']),
        // Offers page group + display (final report §10A / §21)
        'campaign' => (string)($in['campaign'] ?? ''),
        'priority' => (string)($in['priority'] ?? '10'),
        'banner' => (string)($in['banner'] ?? ''),
        'terms' => (string)($in['terms'] ?? ''),
        // Part 2 §03: creatives, live code and placements
        'imageDesktop' => (string)($in['imageDesktop_current'] ?? ''),
        'imageMobile' => (string)($in['imageMobile_current'] ?? ''),
        'imageAlt' => (string)($in['imageAlt'] ?? ''),
        'showCode' => !empty($in['showCode']),
        'placements' => array_values((array)($in['placements'] ?? [])),
        'announceText' => (string)($in['announceText'] ?? ''),
        'announceTheme' => (string)($in['announceTheme'] ?? 'emerald'),
        'linkUrl' => (string)($in['linkUrl'] ?? ''),
    ];
}

/** Desktop / mobile offer creatives (JPG, PNG or WebP, max 5 MB). Returns an error message or ''. */
function offerApplyUploads(array &$o): string {
    foreach (['imageDesktop' => 'Desktop image', 'imageMobile' => 'Mobile image'] as $k => $label) {
        if (!empty($_POST[$k . '_remove'])) $o[$k] = '';
        $f = $_FILES[$k] ?? null;
        if (!$f || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) continue;
        $up = handleSecureImageUpload($f, 'offers', 'offer');
        if (!$up['ok']) return $label . ': ' . $up['error'];
        $o[$k] = $up['relativePath'];
    }
    return '';
}

/** @return string[] list of validation errors */
function validateOfferInput(array $o, array $offers, array $productNames): array {
    $errors = [];
    if (!in_array($o['type'], OFFER_TYPES, true)) $errors[] = 'Choose an offer type.';
    $value = is_numeric($o['value']) ? floatval($o['value']) : -1;
    if ($value <= 0) $errors[] = 'Enter a discount value greater than 0.';
    if ($o['discountType'] === 'percent' && $value > 100) $errors[] = 'A percentage discount cannot be more than 100%.';
    if ($o['discountType'] === 'fixed_price' && $o['type'] !== 'combo') $errors[] = 'A fixed combo price can only be used for combo offers.';
    if ($o['type'] === 'products' && !$o['productIds'] && !$o['categoryIds']) $errors[] = 'Select at least one product or category for this offer.';
    if ($o['type'] === 'combo') {
        $units = array_sum(array_column($o['comboItems'], 'qty'));
        if ($units < 2) $errors[] = 'A combo needs at least 2 items (two different products, or one product with quantity 2+).';
        foreach ($o['comboItems'] as $ci) {
            if (!isset($productNames[$ci['id']])) $errors[] = 'A combo product no longer exists. Please re-select it.';
        }
        if (count(array_unique(array_column($o['comboItems'], 'id'))) !== count($o['comboItems'])) $errors[] = 'The same product is added twice in the combo — use the quantity box instead.';
    }
    if ($o['type'] === 'cart' && (!is_numeric($o['minOrder']) || floatval($o['minOrder']) < 0)) $errors[] = 'Enter a valid minimum order amount.';
    if ($o['activation'] === 'code') {
        if (strlen($o['code']) < 3 || strlen($o['code']) > 30) {
            $errors[] = 'Coupon code must be 3–30 characters (letters, numbers, - or _).';
        } else {
            foreach ($offers as $other) {
                if ($other['id'] !== $o['id'] && $other['activation'] === 'code' && $other['code'] === $o['code']) {
                    $errors[] = "Coupon code {$o['code']} is already used by “{$other['name']}”. Choose a different code.";
                    break;
                }
            }
        }
    }
    $startTs = offerTs($o['startAt']);
    $endTs = offerTs($o['endAt']);
    if ($o['startAt'] !== '' && $startTs === null) $errors[] = 'Start date is not valid.';
    if ($o['endAt'] !== '' && $endTs === null) $errors[] = 'End date is not valid.';
    if ($startTs !== null && $endTs !== null && $endTs <= $startTs) $errors[] = 'The end date must be after the start date.';
    return $errors;
}

$formErrors = [];
$formValues = null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        offersFlash('err', 'Security check failed. Please reload the page and try again.');
        header('Location: offers.php');
        exit;
    }
    $action = (string)($_POST['action'] ?? '');
    $id = trim((string)($_POST['offer_id'] ?? ''));
    $idx = $id !== '' ? offerIndexById($offers, $id) : -1;

    if ($action === 'save') {
        $o = offerFromPost($_POST);
        $formErrors = validateOfferInput($o, $offers, $productNames);
        $upErr = offerApplyUploads($o);
        if ($upErr !== '') $formErrors[] = $upErr;
        if (in_array('announcement', $o['placements'], true) && $o['activation'] === 'code' && empty($o['showCode'])) $formErrors[] = 'To show a coupon offer in the announcement bar, tick "Show this code to customers".';
        if ($formErrors) {
            $formValues = $o;
        } else {
            $o = normalizeOffer($o);
            if ($o['name'] === 'Offer' || trim((string)($_POST['name'] ?? '')) === '') {
                $o['name'] = offerStrCut(offerSummary($o, $productNames, $categoryNames), 0, 80);
            }
            if ($idx >= 0) {
                $o['id'] = $offers[$idx]['id'];
                $o['createdAt'] = $offers[$idx]['createdAt'];
                $o['usedCount'] = $offers[$idx]['usedCount'];
                $o['updatedAt'] = date('c');
                $offers[$idx] = $o;
                offersFlash('ok', "Offer “{$o['name']}” updated. The website now shows the new prices.");
            } else {
                $o['id'] = newOfferId();
                $o['createdAt'] = date('c');
                $o['updatedAt'] = date('c');
                $o['usedCount'] = 0;
                array_unshift($offers, $o);
                offersFlash('ok', "Offer “{$o['name']}” created" . ($o['enabled'] ? ' and switched on.' : ' (switched off — turn it on when ready).'));
            }
            saveOffers($offers);
            header('Location: offers.php#offer-' . rawurlencode($o['id']));
            exit;
        }
    } elseif ($action === 'toggle' && $idx >= 0) {
        $offers[$idx]['enabled'] = !$offers[$idx]['enabled'];
        $offers[$idx]['updatedAt'] = date('c');
        saveOffers($offers);
        offersFlash('ok', "“{$offers[$idx]['name']}” is now " . ($offers[$idx]['enabled'] ? 'ON.' : 'OFF.'));
        header('Location: offers.php#offer-' . rawurlencode($id));
        exit;
    } elseif ($action === 'duplicate' && $idx >= 0) {
        $copy = $offers[$idx];
        $copy['id'] = newOfferId();
        $copy['name'] = offerStrCut($copy['name'] . ' (copy)', 0, 90);
        $copy['enabled'] = false;
        $copy['usedCount'] = 0;
        if ($copy['activation'] === 'code') $copy['code'] = generateCouponCode();
        $copy['createdAt'] = date('c');
        $copy['updatedAt'] = date('c');
        array_unshift($offers, $copy);
        saveOffers($offers);
        offersFlash('ok', 'Copy created and switched OFF. Edit it, then turn it on.');
        header('Location: offers.php?edit=' . rawurlencode($copy['id']) . '#offer-form');
        exit;
    } elseif ($action === 'delete' && $idx >= 0) {
        $name = $offers[$idx]['name'];
        array_splice($offers, $idx, 1);
        saveOffers($offers);
        offersFlash('ok', "Offer “{$name}” deleted.");
        header('Location: offers.php');
        exit;
    } else {
        offersFlash('err', 'That offer was not found. It may have been deleted already.');
        header('Location: offers.php');
        exit;
    }
}

$flash = $_SESSION['offers_flash'] ?? null;
unset($_SESSION['offers_flash']);

// Which form to show
$editing = null;
if ($formValues !== null) {
    $editing = $formValues;
} elseif (isset($_GET['edit'])) {
    $ei = offerIndexById($offers, (string)$_GET['edit']);
    if ($ei >= 0) $editing = $offers[$ei];
} elseif (isset($_GET['new'])) {
    $preset = (string)$_GET['new'];
    $editing = normalizeOffer([
        'id' => '',
        'name' => '',
        'type' => in_array($preset, OFFER_TYPES, true) ? $preset : ($preset === 'coupon' ? 'cart' : 'sitewide'),
        'activation' => $preset === 'coupon' ? 'code' : 'auto',
        'code' => $preset === 'coupon' ? generateCouponCode() : '',
        'discountType' => $preset === 'coupon' ? 'flat' : ($preset === 'combo' ? 'fixed_price' : 'percent'),
        'value' => 0,
        'startAt' => offerNowLocal(),
        'endAt' => '',
        'enabled' => true,
    ]);
    $editing['id'] = '';
    $editing['value'] = '';
}
$isEdit = $editing !== null && ($editing['id'] ?? '') !== '' && offerIndexById($offers, $editing['id']) >= 0;
if ($editing !== null) {
    // A re-displayed form (after a validation error) does not carry the stored usage count
    $editing['usedCount'] = $isEdit ? $offers[offerIndexById($offers, $editing['id'])]['usedCount'] : 0;
}

// Stats + list
$now = time();
$statusRank = ['LIVE' => 0, 'SCHEDULED' => 1, 'PAUSED' => 2, 'USED_UP' => 3, 'EXPIRED' => 4];
$rows = [];
$stats = ['live' => 0, 'codes' => 0, 'scheduled' => 0, 'uses' => 0];
foreach ($offers as $o) {
    $st = offerStatus($o, $now);
    if ($st === 'LIVE') $stats['live']++;
    if ($st === 'LIVE' && $o['activation'] === 'code') $stats['codes']++;
    if ($st === 'SCHEDULED') $stats['scheduled']++;
    $stats['uses'] += $o['usedCount'];
    $rows[] = ['o' => $o, 'status' => $st];
}
usort($rows, function ($a, $b) use ($statusRank) {
    $r = $statusRank[$a['status']] <=> $statusRank[$b['status']];
    return $r !== 0 ? $r : strcmp($b['o']['updatedAt'], $a['o']['updatedAt']);
});
$counts = ['all' => count($rows), 'live' => 0, 'auto' => 0, 'code' => 0, 'scheduled' => 0, 'ended' => 0];
foreach ($rows as $r) {
    if ($r['status'] === 'LIVE') $counts['live']++;
    if ($r['o']['activation'] === 'auto') $counts['auto']++; else $counts['code']++;
    if ($r['status'] === 'SCHEDULED') $counts['scheduled']++;
    if (in_array($r['status'], ['EXPIRED', 'USED_UP', 'PAUSED'], true)) $counts['ended']++;
}

$typeLabels = ['sitewide' => 'All products', 'products' => 'Selected products', 'combo' => 'Combo', 'cart' => 'Order total'];
$statusLabels = ['LIVE' => 'Live', 'SCHEDULED' => 'Scheduled', 'PAUSED' => 'Off', 'EXPIRED' => 'Ended', 'USED_UP' => 'Limit reached'];

// Product data for the form's picker + preview
$pickerProducts = [];
foreach ($products as $p) {
    if (empty($p['id'])) continue;
    $pickerProducts[] = [
        'id' => $p['id'],
        'name' => $p['name'] ?? $p['id'],
        'cat' => $p['categoryId'] ?? '',
        'catName' => $categoryNames[$p['categoryId'] ?? ''] ?? ($p['categoryName'] ?? ''),
        'price' => productSellingPrice($p),
        'img' => $p['frontImage'] ?? ($p['image'] ?? ''),
        'active' => productIsActive($p),
    ];
}

renderMainAdminHeader('Offers & Coupons', 'offers', $admin);
?>
<?php if ($flash): ?>
  <div class="adm-alert <?php echo $flash['type'] === 'ok' ? 'adm-alert--ok' : 'adm-alert--err'; ?>" role="status"><?php echo e($flash['text']); ?></div>
<?php endif; ?>

<div class="ax-head">
  <div>
    <h1>Offers &amp; Coupons</h1>
    <p>Give a discount on everything, on selected products, on combos, or on the order total. Each offer is either <strong>Automatic</strong> (applies by itself) or needs a <strong>Coupon code</strong>. Changes show on the website immediately.</p>
  </div>
  <div class="ax-head__actions">
    <a href="offers.php?new=sitewide#offer-form" class="adm-btn adm-btn--primary">+ New offer</a>
    <a href="offers.php?new=coupon#offer-form" class="adm-btn adm-btn--ghost">+ New coupon code</a>
  </div>
</div>

<div class="ax-stats">
  <div class="ax-stat"><div class="ax-stat__label">Live now</div><div class="ax-stat__value"><?php echo $stats['live']; ?></div><div class="ax-stat__sub">offers running on the site</div></div>
  <div class="ax-stat"><div class="ax-stat__label">Live coupon codes</div><div class="ax-stat__value"><?php echo $stats['codes']; ?></div><div class="ax-stat__sub">customers can enter at checkout</div></div>
  <div class="ax-stat"><div class="ax-stat__label">Scheduled</div><div class="ax-stat__value"><?php echo $stats['scheduled']; ?></div><div class="ax-stat__sub">start automatically later</div></div>
  <div class="ax-stat"><div class="ax-stat__label">Times used</div><div class="ax-stat__value"><?php echo $stats['uses']; ?></div><div class="ax-stat__sub">in paid orders</div></div>
</div>

<?php if ($editing === null): ?>
<div class="ax-starters" aria-label="Start a new offer">
  <a class="ax-starter" href="offers.php?new=sitewide#offer-form"><span class="ax-starter__icon">%</span><strong>% off everything</strong><span>e.g. 45% off all products for a festival</span></a>
  <a class="ax-starter" href="offers.php?new=products#offer-form"><span class="ax-starter__icon">&#9733;</span><strong>Selected products</strong><span>Discount only the products or categories you pick</span></a>
  <a class="ax-starter" href="offers.php?new=combo#offer-form"><span class="ax-starter__icon">+</span><strong>Combo offer</strong><span>Buy products together for a special price</span></a>
  <a class="ax-starter" href="offers.php?new=cart#offer-form"><span class="ax-starter__icon">&#8377;</span><strong>Order total offer</strong><span>e.g. ₹100 off on orders above ₹999</span></a>
  <a class="ax-starter" href="offers.php?new=coupon#offer-form"><span class="ax-starter__icon">#</span><strong>Coupon code</strong><span>Discount only when the customer enters a code</span></a>
</div>
<?php endif; ?>

<?php if ($editing !== null):
    $f = $editing;
    $valueStr = is_numeric($f['value']) && floatval($f['value']) > 0 ? rtrim(rtrim(number_format(floatval($f['value']), 2, '.', ''), '0'), '.') : '';
    $numStr = fn($v) => (is_numeric($v) && floatval($v) > 0) ? rtrim(rtrim(number_format(floatval($v), 2, '.', ''), '0'), '.') : '';
?>
<form method="post" action="offers.php" class="ax-form-card" id="offer-form" autocomplete="off" enctype="multipart/form-data">
  <input type="hidden" name="csrf_token" value="<?php echo e(getCsrfToken()); ?>" />
  <input type="hidden" name="action" value="save" />
  <input type="hidden" name="offer_id" value="<?php echo e($isEdit ? $f['id'] : ''); ?>" />

  <div class="ax-form-card__head">
    <h2><?php echo $isEdit ? 'Edit offer' : 'Create a new offer'; ?></h2>
    <a href="offers.php" class="adm-btn adm-btn--ghost adm-btn--sm">Close</a>
  </div>

  <?php if ($formErrors): ?>
    <div class="adm-alert adm-alert--err" style="margin:1rem 1.4rem 0;" role="alert">
      <strong>Please fix the following:</strong>
      <ul style="margin:0.4rem 0 0 1.1rem;padding:0;"><?php foreach ($formErrors as $fe): ?><li><?php echo e($fe); ?></li><?php endforeach; ?></ul>
    </div>
  <?php endif; ?>

  <div class="ax-form-layout">
    <div class="ax-form-main">

      <section class="ax-section">
        <h3 class="ax-section__title"><span class="ax-section__num">1</span>What kind of offer?</h3>
        <div class="ax-choices">
          <?php foreach ([
              'sitewide' => ['All products', 'Same discount on every product'],
              'products' => ['Selected products', 'Pick products and/or categories'],
              'combo' => ['Combo', 'Buy items together, pay less'],
              'cart' => ['Order total', 'Discount when the order is above an amount'],
          ] as $k => [$t, $d]): ?>
            <label class="ax-choice"><input type="radio" name="type" value="<?php echo $k; ?>" <?php echo $f['type'] === $k ? 'checked' : ''; ?> /><span class="ax-choice__body"><strong><?php echo $t; ?></strong><span><?php echo $d; ?></span></span></label>
          <?php endforeach; ?>
        </div>
      </section>

      <section class="ax-section">
        <h3 class="ax-section__title"><span class="ax-section__num">2</span>How do customers get it?</h3>
        <div class="ax-choices">
          <label class="ax-choice"><input type="radio" name="activation" value="auto" <?php echo $f['activation'] === 'auto' ? 'checked' : ''; ?> /><span class="ax-choice__body"><strong>Automatic</strong><span>Applies to everyone by itself — prices on the site change</span></span></label>
          <label class="ax-choice"><input type="radio" name="activation" value="code" <?php echo $f['activation'] === 'code' ? 'checked' : ''; ?> /><span class="ax-choice__body"><strong>Coupon code</strong><span>Applies only when the customer types the code at checkout</span></span></label>
        </div>
        <div id="codeBox" class="ax-field" style="margin-top:0.9rem;max-width:360px;" <?php echo $f['activation'] === 'code' ? '' : 'hidden'; ?>>
          <label for="offerCode">Coupon code</label>
          <div class="ax-input-group">
            <input class="adm-input" type="text" id="offerCode" name="code" maxlength="30" value="<?php echo e($f['code']); ?>" placeholder="e.g. DIWALI45" style="text-transform:uppercase;font-family:'JetBrains Mono',monospace;font-weight:700;letter-spacing:0.05em;" />
            <button type="button" class="ax-addon ax-addon--btn" id="genCodeBtn">Generate</button>
          </div>
          <p class="ax-help">Letters, numbers, - and _ only. Codes are not case-sensitive for customers.</p>
        </div>
      </section>

      <section class="ax-section">
        <h3 class="ax-section__title"><span class="ax-section__num">3</span>Discount</h3>
        <div class="ax-grid-3">
          <div class="ax-field">
            <label for="discountType">Discount type</label>
            <select class="adm-input" name="discountType" id="discountType">
              <option value="percent" <?php echo $f['discountType'] === 'percent' ? 'selected' : ''; ?>>Percentage (%)</option>
              <option value="flat" <?php echo $f['discountType'] === 'flat' ? 'selected' : ''; ?>>Fixed amount (₹ off)</option>
              <option value="fixed_price" <?php echo $f['discountType'] === 'fixed_price' ? 'selected' : ''; ?>>Combo price (pay ₹ for the set)</option>
            </select>
          </div>
          <div class="ax-field">
            <label for="discountValue" id="valueLabel">Discount</label>
            <div class="ax-input-group">
              <input class="adm-input" type="number" step="0.01" min="0" name="value" id="discountValue" value="<?php echo e($valueStr); ?>" required />
              <span class="ax-addon" id="valueAddon">%</span>
            </div>
          </div>
          <div class="ax-field" id="maxDiscountBox">
            <label for="maxDiscount">Maximum discount (optional)</label>
            <div class="ax-input-group">
              <input class="adm-input" type="number" step="0.01" min="0" name="maxDiscount" id="maxDiscount" value="<?php echo e($numStr($f['maxDiscount'])); ?>" placeholder="No limit" />
              <span class="ax-addon">₹</span>
            </div>
          </div>
        </div>
        <div class="ax-grid-3" style="margin-top:0.9rem;">
          <div class="ax-field" id="minOrderBox">
            <label for="minOrder" id="minOrderLabel">Minimum order amount</label>
            <div class="ax-input-group">
              <input class="adm-input" type="number" step="0.01" min="0" name="minOrder" id="minOrder" value="<?php echo e($numStr($f['minOrder'])); ?>" placeholder="0" />
              <span class="ax-addon">₹</span>
            </div>
          </div>
        </div>
      </section>

      <section class="ax-section">
        <h3 class="ax-section__title"><span class="ax-section__num">+</span>Offers page display</h3>
        <div class="ax-grid-3">
          <div class="ax-field"><label for="ofCampaign">Show under</label>
            <select class="adm-input" name="campaign" id="ofCampaign">
              <?php foreach (['product' => 'Product Offers', 'combo' => 'Combo Offers', 'weekly' => 'Weekly Specials', 'festival' => 'Festival Offers'] as $ck => $cl): ?><option value="<?php echo $ck; ?>" <?php echo ($f['campaign'] ?? '') === $ck ? 'selected' : ''; ?>><?php echo $cl; ?></option><?php endforeach; ?>
            </select><p class="ax-help">Automatic offers appear on the Offers page in this group while they are live; expired or paused offers disappear.</p></div>
          <div class="ax-field"><label for="ofBanner">Banner title (optional)</label><input class="adm-input" id="ofBanner" name="banner" maxlength="120" value="<?php echo e($f['banner'] ?? ''); ?>" placeholder="Uses the offer name when empty" /></div>
          <div class="ax-field"><label for="ofPriority">Priority</label><input class="adm-input" type="number" min="0" max="999" id="ofPriority" name="priority" value="<?php echo (int)($f['priority'] ?? 10); ?>" /><p class="ax-help">Higher shows first.</p></div>
        </div>
        <div class="ax-field" style="margin-top:.8rem"><label for="ofTerms">Terms shown to customers (optional)</label><textarea class="adm-input" id="ofTerms" name="terms" rows="2" maxlength="600"><?php echo e($f['terms'] ?? ''); ?></textarea></div>
      </section>

      <?php $pl = (array)($f['placements'] ?? []); ?>
      <section class="ax-section" id="ofCreativeSection">
        <h3 class="ax-section__title"><span class="ax-section__num">+</span>Offer image, code &amp; where it shows</h3>
        <p class="ax-help" style="margin-top:-.3rem">One offer, every place: the same image, code and terms appear wherever you tick below. Expired or paused offers disappear everywhere automatically.</p>
        <div class="ax-grid-2 of-creative">
          <?php foreach (['imageDesktop' => ['Desktop image', '1920 × 600 px suggested (wide banner)'], 'imageMobile' => ['Mobile image', '1080 × 1350 px suggested (portrait)']] as $ik => [$il, $ih]): $cur = (string)($f[$ik] ?? ''); ?>
          <div class="ax-field">
            <label for="of_<?php echo $ik; ?>"><?php echo $il; ?> <span class="ax-help" style="display:inline;font-weight:500">— <?php echo $ih; ?></span></label>
            <input type="hidden" name="<?php echo $ik; ?>_current" value="<?php echo e($cur); ?>" />
            <?php if ($cur !== ''): ?>
              <div class="of-creative__prev"><img src="../<?php echo e($cur); ?>" alt="" /><label class="of-creative__rm"><input type="checkbox" name="<?php echo $ik; ?>_remove" value="1" /> Remove</label></div>
            <?php endif; ?>
            <input class="adm-input" type="file" id="of_<?php echo $ik; ?>" name="<?php echo $ik; ?>" accept="image/jpeg,image/png,image/webp" data-of-preview />
            <img class="of-creative__new" alt="" hidden />
          </div>
          <?php endforeach; ?>
        </div>
        <p class="ax-help">JPG, PNG or WebP, up to 5 MB. Any design works (percentage, rupee, free shipping, combo, festival) — not only the green template. The code and terms stay as real text next to the image, so keep important text away from the edges.</p>
        <div class="ax-grid-2" style="margin-top:.6rem">
          <div class="ax-field"><label for="ofImageAlt">Image description (for screen readers)</label><input class="adm-input" id="ofImageAlt" name="imageAlt" maxlength="160" value="<?php echo e($f['imageAlt'] ?? ''); ?>" placeholder="e.g. Buy any 2 selected soaps and save ₹50" /></div>
          <div class="ax-field"><label for="ofLinkUrl">"Shop this offer" link (optional)</label><input class="adm-input" id="ofLinkUrl" name="linkUrl" maxlength="300" value="<?php echo e($f['linkUrl'] ?? ''); ?>" placeholder="Empty = the offer's products on the Offers page" /></div>
        </div>
        <label class="ax-check" style="display:flex;gap:10px;align-items:center;margin:.8rem 0 .4rem"><input type="checkbox" name="showCode" value="1" <?php echo !empty($f['showCode']) ? 'checked' : ''; ?> /> <span><b>Show this code to customers</b> (with a Copy button). Leave unticked for private codes you share yourself.</span></label>
        <fieldset class="of-placements">
          <legend>Show this offer in</legend>
          <?php foreach (['announcement' => 'Announcement bar (top of every page)', 'home' => 'Homepage offers', 'offers' => 'Offers page', 'product' => 'Product pages of its products', 'cart' => 'Cart & checkout'] as $pk => $plab): ?>
            <label><input type="checkbox" name="placements[]" value="<?php echo $pk; ?>" <?php echo in_array($pk, $pl, true) ? 'checked' : ''; ?> /> <?php echo $plab; ?></label>
          <?php endforeach; ?>
        </fieldset>
        <div class="ax-grid-2" style="margin-top:.6rem">
          <div class="ax-field"><label for="ofAnnounce">Announcement text (optional)</label><input class="adm-input" id="ofAnnounce" name="announceText" maxlength="140" value="<?php echo e($f['announceText'] ?? ''); ?>" placeholder="e.g. Buy any 2 selected soaps • Save ₹50" /><p class="ax-help">Empty = the banner title. The code and Copy button are added automatically.</p></div>
          <div class="ax-field"><label for="ofTheme">Announcement colours</label>
            <select class="adm-input" id="ofTheme" name="announceTheme">
              <?php foreach (['emerald' => 'Cream & gold on emerald', 'gold' => 'Emerald on gold', 'cream' => 'Emerald on cream'] as $tk => $tl): ?><option value="<?php echo $tk; ?>" <?php echo ($f['announceTheme'] ?? 'emerald') === $tk ? 'selected' : ''; ?>><?php echo $tl; ?></option><?php endforeach; ?>
            </select></div>
        </div>
      </section>

      <section class="ax-section" id="productsSection" <?php echo $f['type'] === 'products' ? '' : 'hidden'; ?>>
        <h3 class="ax-section__title"><span class="ax-section__num">4</span>Which products?</h3>
        <p class="ax-label">Whole categories</p>
        <div class="ax-cat-picks" style="margin-bottom:1rem;">
          <?php foreach ($categories as $c): if (empty($c['id'])) continue; ?>
            <label class="ax-cat-pick"><input type="checkbox" name="categoryIds[]" value="<?php echo e($c['id']); ?>" <?php echo in_array($c['id'], $f['categoryIds'], true) ? 'checked' : ''; ?> /> <?php echo e($c['name'] ?? $c['id']); ?></label>
          <?php endforeach; ?>
        </div>
        <p class="ax-label">Individual products</p>
        <div class="ax-picker">
          <div class="ax-picker__bar">
            <input type="search" class="adm-input" id="pickSearch" placeholder="Search products…" aria-label="Search products" />
            <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" id="pickAll">Select shown</button>
            <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" id="pickNone">Clear</button>
            <span class="ax-picker__count" id="pickCount"></span>
          </div>
          <div class="ax-picker__list" id="pickList">
            <?php foreach ($pickerProducts as $pp): ?>
              <label class="ax-pick" data-search="<?php echo e(strtolower($pp['name'] . ' ' . $pp['catName'] . ' ' . $pp['id'])); ?>">
                <input type="checkbox" name="productIds[]" value="<?php echo e($pp['id']); ?>" <?php echo in_array($pp['id'], $f['productIds'], true) ? 'checked' : ''; ?> />
                <img src="../<?php echo e($pp['img']); ?>" alt="" loading="lazy" />
                <span class="ax-pick__name"><?php echo e($pp['name']); ?><small><?php echo e($pp['catName']); ?><?php echo $pp['active'] ? '' : ' • hidden'; ?></small></span>
                <span class="ax-pick__price">₹<?php echo e(rtrim(rtrim(number_format($pp['price'], 2), '0'), '.')); ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>
      </section>

      <section class="ax-section" id="comboSection" <?php echo $f['type'] === 'combo' ? '' : 'hidden'; ?>>
        <h3 class="ax-section__title"><span class="ax-section__num">4</span>Products in the combo</h3>
        <p class="ax-help" style="margin:-0.4rem 0 0.8rem;">The combo applies each time the customer has all of these in the cart (2 full sets = applied twice).</p>
        <div class="ax-combo-rows" id="comboRows">
          <?php
          $comboRows = $f['comboItems'] ?: [['id' => '', 'qty' => 1], ['id' => '', 'qty' => 1]];
          foreach ($comboRows as $ci): ?>
            <div class="ax-combo-row">
              <select class="adm-input" name="combo_id[]" aria-label="Combo product">
                <option value="">— Select product —</option>
                <?php foreach ($pickerProducts as $pp): ?>
                  <option value="<?php echo e($pp['id']); ?>" <?php echo $ci['id'] === $pp['id'] ? 'selected' : ''; ?>><?php echo e($pp['name']); ?> — ₹<?php echo e(rtrim(rtrim(number_format($pp['price'], 2), '0'), '.')); ?></option>
                <?php endforeach; ?>
              </select>
              <input class="adm-input" type="number" name="combo_qty[]" min="1" max="20" value="<?php echo intval($ci['qty']); ?>" aria-label="Quantity" />
              <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" data-remove-combo aria-label="Remove product">✕</button>
            </div>
          <?php endforeach; ?>
        </div>
        <button type="button" class="adm-btn adm-btn--ghost adm-btn--sm" id="addComboRow">+ Add another product</button>
      </section>

      <section class="ax-section">
        <h3 class="ax-section__title"><span class="ax-section__num" id="scheduleNum">5</span>When does it run? <span style="font-weight:500;color:var(--adm-ink-muted);font-size:0.8rem;">(India time)</span></h3>
        <div class="ax-grid-2">
          <div class="ax-field">
            <label for="startAt">Start</label>
            <input class="adm-input" type="datetime-local" name="startAt" id="startAt" value="<?php echo e($f['startAt']); ?>" />
            <div class="ax-quick"><button type="button" data-start-now>Start now</button></div>
          </div>
          <div class="ax-field">
            <label for="endAt">End</label>
            <input class="adm-input" type="datetime-local" name="endAt" id="endAt" value="<?php echo e($f['endAt']); ?>" <?php echo $f['endAt'] === '' ? 'disabled' : ''; ?> />
            <div class="ax-quick">
              <button type="button" data-end-days="1">+1 day</button><button type="button" data-end-days="3">+3 days</button><button type="button" data-end-days="7">+1 week</button><button type="button" data-end-days="30">+1 month</button>
            </div>
            <label class="ax-checks" style="margin-top:0.5rem;"><input type="checkbox" name="noEnd" id="noEnd" value="1" <?php echo $f['endAt'] === '' ? 'checked' : ''; ?> /> No end date (runs until I switch it off)</label>
          </div>
        </div>
      </section>

      <section class="ax-section">
        <h3 class="ax-section__title"><span class="ax-section__num" id="detailsNum">6</span>Name &amp; limits</h3>
        <div class="ax-grid-2">
          <div class="ax-field">
            <label for="offerName">Offer name (shown to customers)</label>
            <input class="adm-input" type="text" name="name" id="offerName" maxlength="90" value="<?php echo e($f['name'] === 'Offer' ? '' : $f['name']); ?>" placeholder="e.g. Diwali Mega Sale" />
            <p class="ax-help">Leave empty to name it automatically.</p>
          </div>
          <div class="ax-field">
            <label for="usageLimit">Total uses allowed</label>
            <input class="adm-input" type="number" min="0" name="usageLimit" id="usageLimit" value="<?php echo intval($f['usageLimit']) ?: ''; ?>" placeholder="Unlimited" />
            <p class="ax-help">Counts paid orders. Leave empty for unlimited.<?php if ($isEdit): ?> Used so far: <strong><?php echo intval($f['usedCount']); ?></strong>.<?php endif; ?></p>
          </div>
        </div>
        <div style="margin-top:1rem;">
          <label class="ax-switch"><input type="checkbox" name="enabled" value="1" <?php echo $f['enabled'] ? 'checked' : ''; ?> /><span class="ax-switch__track"></span><span class="ax-switch__text">Offer is ON</span></label>
        </div>
      </section>
    </div>

    <aside class="ax-form-side">
      <div class="ax-preview" id="offerPreview" aria-live="polite">
        <h3>Live preview</h3>
        <div class="ax-preview__badge" id="pvBadge">—</div>
        <p class="ax-preview__summary" id="pvSummary">Fill in the discount to see a preview.</p>
        <div class="ax-preview__rows" id="pvRows"></div>
        <div id="pvWarn"></div>
        <p class="ax-preview__note">If several offers apply to the same product, the customer gets the <strong>best one</strong>. Combo and order-total offers are added on top at checkout.</p>
      </div>
    </aside>
  </div>

  <div class="ax-form-actions">
    <button type="submit" class="adm-btn adm-btn--primary"><?php echo $isEdit ? 'Save changes' : 'Create offer'; ?></button>
    <a href="offers.php" class="adm-btn adm-btn--ghost">Cancel</a>
  </div>
</form>
<?php endif; ?>

<div class="ax-toolbar">
  <div class="ax-tabs" role="tablist" aria-label="Filter offers">
    <?php foreach (['all' => 'All', 'live' => 'Live', 'auto' => 'Automatic', 'code' => 'Coupon codes', 'scheduled' => 'Scheduled', 'ended' => 'Off / ended'] as $k => $label): ?>
      <button type="button" class="ax-tab <?php echo $k === 'all' ? 'is-active' : ''; ?>" data-filter="<?php echo $k; ?>" role="tab" aria-selected="<?php echo $k === 'all' ? 'true' : 'false'; ?>"><?php echo $label; ?><span class="ax-tab__count"><?php echo $counts[$k]; ?></span></button>
    <?php endforeach; ?>
  </div>
</div>

<?php if (!$rows): ?>
  <div class="ax-empty">No offers yet. Use the buttons above to create your first offer or coupon code.</div>
<?php else: ?>
<?php
// Part 2 appendix 3: sales and discount totals per offer (paid orders only)
$offerReport = [];
foreach ((array)getStorage('orders', []) as $ord) {
    if (!is_array($ord) || ($ord['paymentStatus'] ?? '') !== 'Paid') continue;
    foreach ((array)($ord['appliedOffers'] ?? []) as $ao) {
        $k = (string)($ao['id'] ?? '');
        if ($k === '') continue;
        $offerReport[$k]['sales'] = ($offerReport[$k]['sales'] ?? 0) + (float)($ord['finalAmount'] ?? 0);
        $offerReport[$k]['discount'] = ($offerReport[$k]['discount'] ?? 0) + (float)($ao['amount'] ?? 0);
    }
}
?>
<div class="ax-offer-grid" id="offerGrid">
  <?php foreach ($rows as $r): $o = $r['o']; $st = $r['status'];
      $filters = ['all', $o['activation']];
      if ($st === 'LIVE') $filters[] = 'live';
      if ($st === 'SCHEDULED') $filters[] = 'scheduled';
      if (in_array($st, ['EXPIRED', 'USED_UP', 'PAUSED'], true)) $filters[] = 'ended';
  ?>
    <article class="ax-offer <?php echo $st === 'LIVE' ? 'is-live' : ''; ?>" id="offer-<?php echo e($o['id']); ?>" data-filters="<?php echo e(implode(' ', $filters)); ?>">
      <div class="ax-offer__top">
        <div>
          <div class="ax-offer__badge"><?php echo e(offerBadge($o)); ?></div>
          <h3 class="ax-offer__name"><?php echo e($o['name']); ?></h3>
        </div>
        <span class="ax-chip ax-chip--<?php echo strtolower($st); ?>"><?php echo e($statusLabels[$st]); ?></span>
      </div>
      <p class="ax-offer__summary"><?php echo e(offerSummary($o, $productNames, $categoryNames)); ?></p>
      <?php if (!empty($o['imageDesktop']) || !empty($o['imageMobile'])): ?><img class="of-thumb" src="../<?php echo e($o['imageDesktop'] ?: $o['imageMobile']); ?>" alt="" loading="lazy" /><?php endif; ?>
      <?php $plNames = ['announcement' => 'Announcement bar', 'home' => 'Homepage', 'offers' => 'Offers page', 'product' => 'Product pages', 'cart' => 'Cart & checkout']; ?>
      <div class="of-pill-row">
        <?php if ($o['activation'] === 'code'): ?><span class="of-pill"><?php echo !empty($o['showCode']) ? 'Code shown: ' . e($o['code']) : 'Private code'; ?></span><?php endif; ?>
        <?php foreach ((array)$o['placements'] as $pk): ?><span class="of-pill"><?php echo e($plNames[$pk] ?? $pk); ?></span><?php endforeach; ?>
        <?php if (!$o['placements']): ?><span class="of-pill" style="background:#fff4e5;color:#8a5a12">Not shown on the website</span><?php endif; ?>
      </div>
      <div class="ax-offer__meta">
        <span class="ax-chip ax-chip--plain ax-chip--paused"><?php echo e($typeLabels[$o['type']]); ?></span>
        <?php if ($o['activation'] === 'code'): ?>
          <span class="ax-code"><?php echo e($o['code']); ?><button type="button" data-copy="<?php echo e($o['code']); ?>">Copy</button></span>
        <?php else: ?>
          <span class="ax-chip ax-chip--plain ax-chip--auto">Automatic</span>
        <?php endif; ?>
      </div>
      <div class="ax-offer__facts">
        <div>Starts<b><?php echo $o['startAt'] !== '' ? e(offerFormatLocal($o['startAt'])) : 'Immediately'; ?></b></div>
        <div>Ends<b><?php echo $o['endAt'] !== '' ? e(offerFormatLocal($o['endAt'])) : 'No end date'; ?></b></div>
        <div>Used<b><?php echo intval($o['usedCount']); ?><?php echo $o['usageLimit'] > 0 ? ' / ' . intval($o['usageLimit']) : ''; ?> orders</b></div>
        <div>Min. order<b><?php echo $o['minOrder'] > 0 ? '₹' . e(rtrim(rtrim(number_format($o['minOrder'], 2), '0'), '.')) : 'None'; ?></b></div>
        <div>Sales with offer<b>₹<?php echo e(number_format((float)($offerReport[$o['id']]['sales'] ?? 0), 2)); ?></b></div>
        <div>Discount given<b>₹<?php echo e(number_format((float)($offerReport[$o['id']]['discount'] ?? 0), 2)); ?></b></div>
      </div>
      <div class="ax-offer__actions">
        <a href="offers.php?edit=<?php echo rawurlencode($o['id']); ?>#offer-form" class="adm-btn adm-btn--ghost adm-btn--sm">Edit</a>
        <form method="post" action="offers.php">
          <input type="hidden" name="csrf_token" value="<?php echo e(getCsrfToken()); ?>" />
          <input type="hidden" name="action" value="toggle" />
          <input type="hidden" name="offer_id" value="<?php echo e($o['id']); ?>" />
          <button type="submit" class="adm-btn adm-btn--sm <?php echo $o['enabled'] ? 'adm-btn--ghost' : 'adm-btn--green'; ?>"><?php echo $o['enabled'] ? 'Turn off' : 'Turn on'; ?></button>
        </form>
        <form method="post" action="offers.php">
          <input type="hidden" name="csrf_token" value="<?php echo e(getCsrfToken()); ?>" />
          <input type="hidden" name="action" value="duplicate" />
          <input type="hidden" name="offer_id" value="<?php echo e($o['id']); ?>" />
          <button type="submit" class="adm-btn adm-btn--ghost adm-btn--sm">Duplicate</button>
        </form>
        <form method="post" action="offers.php" onsubmit="return confirm('Delete this offer permanently?');">
          <input type="hidden" name="csrf_token" value="<?php echo e(getCsrfToken()); ?>" />
          <input type="hidden" name="action" value="delete" />
          <input type="hidden" name="offer_id" value="<?php echo e($o['id']); ?>" />
          <button type="submit" class="adm-btn adm-btn--danger adm-btn--sm">Delete</button>
        </form>
      </div>
    </article>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<script>
// preview the chosen offer image before saving
document.querySelectorAll('[data-of-preview]').forEach(function (inp) {
  inp.addEventListener('change', function () {
    var img = inp.parentNode.querySelector('.of-creative__new');
    var f = inp.files && inp.files[0];
    if (!img) return;
    if (!f) { img.hidden = true; return; }
    if (f.size > 5 * 1024 * 1024) { alert('This image is larger than 5 MB. Please choose a smaller file.'); inp.value = ''; img.hidden = true; return; }
    img.src = URL.createObjectURL(f); img.hidden = false;
  });
});
</script>
<script>
(function () {
  // Filter tabs
  document.querySelectorAll('.ax-tab').forEach(function (tab) {
    tab.addEventListener('click', function () {
      var key = tab.getAttribute('data-filter');
      document.querySelectorAll('.ax-tab').forEach(function (t) {
        t.classList.toggle('is-active', t === tab);
        t.setAttribute('aria-selected', t === tab ? 'true' : 'false');
      });
      document.querySelectorAll('#offerGrid .ax-offer').forEach(function (card) {
        card.style.display = (' ' + card.getAttribute('data-filters') + ' ').indexOf(' ' + key + ' ') >= 0 ? '' : 'none';
      });
    });
  });
  // Copy coupon code
  document.querySelectorAll('[data-copy]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var code = btn.getAttribute('data-copy');
      var done = function () { btn.textContent = 'Copied'; setTimeout(function () { btn.textContent = 'Copy'; }, 1400); };
      if (navigator.clipboard) navigator.clipboard.writeText(code).then(done, done); else done();
    });
  });

  var form = document.getElementById('offer-form');
  if (!form) return;
  var PRODUCTS = <?php echo json_encode($pickerProducts, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
  var CATEGORIES = <?php echo json_encode($categoryNames, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
  var byId = {};
  PRODUCTS.forEach(function (p) { byId[p.id] = p; });

  var $ = function (sel) { return form.querySelector(sel); };
  var val = function (name) { var el = form.querySelector('[name="' + name + '"]:checked') || form.querySelector('[name="' + name + '"]'); return el ? el.value : ''; };
  var money = function (n) { n = Math.round(n * 100) / 100; return '₹' + (n % 1 === 0 ? n.toFixed(0) : n.toFixed(2)); };
  var esc = function (t) { return String(t).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };

  function syncSections() {
    var type = val('type');
    var act = val('activation');
    var dt = $('#discountType');
    $('#codeBox').hidden = act !== 'code';
    $('#productsSection').hidden = type !== 'products';
    $('#comboSection').hidden = type !== 'combo';
    var fixedOpt = dt.querySelector('option[value="fixed_price"]');
    fixedOpt.hidden = fixedOpt.disabled = type !== 'combo';
    if (type !== 'combo' && dt.value === 'fixed_price') dt.value = 'percent';
    var d = dt.value;
    $('#valueAddon').textContent = d === 'percent' ? '%' : '₹';
    $('#valueLabel').textContent = d === 'percent' ? 'Discount (%)' : (d === 'flat' ? (type === 'cart' ? 'Amount off the order (₹)' : 'Amount off each item (₹)') : 'Combo price (₹)');
    if (type === 'combo' && d === 'flat') $('#valueLabel').textContent = 'Amount off each combo (₹)';
    $('#discountValue').max = d === 'percent' ? 100 : '';
    $('#maxDiscountBox').style.display = (type === 'cart' && d === 'percent') ? '' : 'none';
    $('#minOrderBox').style.display = (type === 'cart' || act === 'code') ? '' : 'none';
    $('#minOrderLabel').textContent = type === 'cart' ? 'Order must be at least' : 'Minimum order to use the code (optional)';
    var hasStep4 = type === 'products' || type === 'combo';
    $('#scheduleNum').textContent = hasStep4 ? '5' : '4';
    $('#detailsNum').textContent = hasStep4 ? '6' : '5';
    updatePreview();
  }

  // Coupon code generator
  $('#genCodeBtn').addEventListener('click', function () {
    var chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789', out = '';
    var rnd = new Uint32Array(8);
    (window.crypto || window.msCrypto).getRandomValues(rnd);
    for (var i = 0; i < 8; i++) out += chars[rnd[i] % chars.length];
    $('#offerCode').value = out;
    updatePreview();
  });
  $('#offerCode').addEventListener('input', function (e) { e.target.value = e.target.value.toUpperCase().replace(/[^A-Z0-9_-]/g, ''); });

  // Product picker
  var list = $('#pickList');
  function pickCount() {
    var n = list.querySelectorAll('input:checked').length;
    $('#pickCount').textContent = n ? n + ' selected' : '';
  }
  $('#pickSearch').addEventListener('input', function (e) {
    var q = e.target.value.trim().toLowerCase();
    list.querySelectorAll('.ax-pick').forEach(function (row) {
      row.style.display = !q || row.getAttribute('data-search').indexOf(q) >= 0 ? '' : 'none';
    });
  });
  $('#pickAll').addEventListener('click', function () {
    list.querySelectorAll('.ax-pick').forEach(function (row) { if (row.style.display !== 'none') row.querySelector('input').checked = true; });
    pickCount(); updatePreview();
  });
  $('#pickNone').addEventListener('click', function () {
    list.querySelectorAll('input').forEach(function (i) { i.checked = false; });
    pickCount(); updatePreview();
  });

  // Combo rows
  var comboRows = $('#comboRows');
  $('#addComboRow').addEventListener('click', function () {
    var first = comboRows.querySelector('.ax-combo-row');
    var row = first.cloneNode(true);
    row.querySelector('select').value = '';
    row.querySelector('input').value = 1;
    comboRows.appendChild(row);
    updatePreview();
  });
  comboRows.addEventListener('click', function (e) {
    var btn = e.target.closest('[data-remove-combo]');
    if (!btn) return;
    if (comboRows.querySelectorAll('.ax-combo-row').length > 1) btn.closest('.ax-combo-row').remove();
    else { btn.closest('.ax-combo-row').querySelector('select').value = ''; }
    updatePreview();
  });

  // Schedule helpers (India time)
  function istNow() {
    var d = new Date(Date.now() + (330 + new Date().getTimezoneOffset()) * 60000);
    return d;
  }
  function fmtLocal(d) {
    var p = function (n) { return (n < 10 ? '0' : '') + n; };
    return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + 'T' + p(d.getHours()) + ':' + p(d.getMinutes());
  }
  form.querySelector('[data-start-now]').addEventListener('click', function () { $('#startAt').value = fmtLocal(istNow()); });
  form.querySelectorAll('[data-end-days]').forEach(function (b) {
    b.addEventListener('click', function () {
      var base = $('#startAt').value ? new Date($('#startAt').value) : istNow();
      if (isNaN(base.getTime())) base = istNow();
      base.setDate(base.getDate() + parseInt(b.getAttribute('data-end-days'), 10));
      $('#noEnd').checked = false;
      $('#endAt').disabled = false;
      $('#endAt').value = fmtLocal(base);
    });
  });
  $('#noEnd').addEventListener('change', function (e) { $('#endAt').disabled = e.target.checked; });

  // Live preview (same rules as the server engine)
  function updatePreview() {
    var type = val('type'), d = $('#discountType').value, v = parseFloat($('#discountValue').value) || 0;
    var badge = '—', summary = 'Enter a discount value to see a preview.', rows = [], warn = '';
    var badgeTxt = d === 'percent' ? (v + '% OFF') : (d === 'flat' ? money(v) + ' OFF' : 'Combo ' + money(v));
    var unitOff = function (price) { return d === 'percent' ? price * Math.min(v, 100) / 100 : Math.min(v, price); };
    if (v > 0) {
      badge = badgeTxt;
      if (type === 'sitewide' || type === 'products') {
        var items = [];
        if (type === 'sitewide') items = PRODUCTS.filter(function (p) { return p.active; });
        else {
          var cats = Array.prototype.map.call(form.querySelectorAll('[name="categoryIds[]"]:checked'), function (i) { return i.value; });
          var ids = Array.prototype.map.call(form.querySelectorAll('[name="productIds[]"]:checked'), function (i) { return i.value; });
          items = PRODUCTS.filter(function (p) { return ids.indexOf(p.id) >= 0 || cats.indexOf(p.cat) >= 0; });
        }
        summary = type === 'sitewide' ? badgeTxt + ' on all ' + items.length + ' products' : (items.length ? badgeTxt + ' on ' + items.length + ' product' + (items.length > 1 ? 's' : '') : 'Select products or categories.');
        rows = items.slice(0, 6).map(function (p) {
          var nw = Math.max(0, p.price - unitOff(p.price));
          return '<div class="ax-preview__row"><span>' + esc(p.name) + '</span><span><del>' + money(p.price) + '</del><b>' + money(nw) + '</b></span></div>';
        });
        if (items.length > 6) rows.push('<div class="ax-help">+ ' + (items.length - 6) + ' more products</div>');
      } else if (type === 'combo') {
        var set = [], total = 0;
        comboRows.querySelectorAll('.ax-combo-row').forEach(function (r) {
          var p = byId[r.querySelector('select').value]; var q = parseInt(r.querySelector('input').value, 10) || 1;
          if (p) { set.push((q > 1 ? q + '× ' : '') + p.name); total += p.price * q; }
        });
        if (set.length) {
          var off = d === 'fixed_price' ? total - v : (d === 'percent' ? total * Math.min(v, 100) / 100 : Math.min(v, total));
          summary = 'Buy ' + set.join(' + ');
          rows = ['<div class="ax-preview__row"><span>Normal price</span><span>' + money(total) + '</span></div>',
                  '<div class="ax-preview__row"><span>Combo price</span><span><b>' + money(Math.max(0, total - off)) + '</b></span></div>',
                  '<div class="ax-preview__row"><span>Customer saves</span><span><b>' + money(Math.max(0, off)) + '</b></span></div>'];
          if (off <= 0) warn = 'The combo price is not lower than the normal price, so customers will not save anything.';
        } else summary = 'Pick the products in the combo.';
      } else if (type === 'cart') {
        var min = parseFloat($('#minOrder').value) || 0, cap = parseFloat($('#maxDiscount').value) || 0;
        summary = badgeTxt + ' on orders above ' + money(min) + (d === 'percent' && cap ? ' (max ' + money(cap) + ')' : '');
        [Math.max(min, 500), Math.max(min, 1000) * 2].forEach(function (amt) {
          var off = d === 'percent' ? amt * Math.min(v, 100) / 100 : Math.min(v, amt);
          if (d === 'percent' && cap) off = Math.min(off, cap);
          rows.push('<div class="ax-preview__row"><span>Order of ' + money(amt) + '</span><span><b>−' + money(off) + '</b></span></div>');
        });
      }
      if (val('activation') === 'code') {
        var code = $('#offerCode').value || '(no code yet)';
        summary += ' — only with code ' + code;
      }
      if (d === 'percent' && v >= 70) warn = (warn ? warn + ' ' : '') + 'This is a very large discount (' + v + '%). Please double-check.';
    }
    $('#pvBadge').textContent = badge;
    $('#pvSummary').textContent = summary;
    $('#pvRows').innerHTML = rows.join('');
    $('#pvWarn').innerHTML = warn ? '<div class="ax-warn">' + esc(warn) + '</div>' : '';
    pickCount();
  }

  form.addEventListener('change', syncSections);
  form.addEventListener('input', function (e) { if (e.target.id !== 'pickSearch') updatePreview(); });
  syncSections();
})();
</script>
<?php renderMainAdminFooter(); ?>
