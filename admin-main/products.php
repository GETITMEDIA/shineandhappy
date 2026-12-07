<?php
/**
 * ============================================================================
 * PRODUCTS & PRICES — Main Admin
 * Everything the website shows for a product is edited here: name, category,
 * MRP + selling price, stock, visibility, 4 images + video, descriptions,
 * benefits, ingredients, usage, precautions and skin suitability.
 * Saved products appear on the website immediately (live catalog).
 * ============================================================================
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/../backend/lib/offers.php';
require_once __DIR__ . '/../backend/lib/stock_alerts.php';
require_once __DIR__ . '/../backend/courier/index.php'; // shared ml / g / kg weight conversion
$admin = requireMainAdminPage();

$products = getStorage('products', []);
$categories = getStorage('categories', []);
if (!$categories) {
    $categories = readJsonLocked(LEGACY_DATA_DIR . '/categories.json', []);
}
$catById = [];
foreach ($categories as $c) {
    if (!empty($c['id'])) $catById[$c['id']] = $c;
}

const SKIN_TYPES = ['Oily', 'Dry', 'Normal', 'Combination', 'Sensitive'];
const IMAGE_SLOTS = [
    'front' => ['label' => 'Front (main)', 'field' => 'frontImage'],
    'side1' => ['label' => 'Side 1', 'field' => 'sideImage1'],
    'side2' => ['label' => 'Side 2', 'field' => 'sideImage2'],
    'back' => ['label' => 'Back', 'field' => 'backImage'],
];

function productsFlash(string $type, string $text): void {
    $_SESSION['products_flash'] = ['type' => $type, 'text' => $text];
}

function productIndexById(array $products, string $id): int {
    foreach ($products as $i => $p) {
        if (($p['id'] ?? '') === $id) return $i;
    }
    return -1;
}

function linesToList(string $text): array {
    return array_values(array_filter(array_map('trim', preg_split('/\R/', $text)), fn($l) => $l !== ''));
}

function moneyStr($v): string {
    $v = floatval($v);
    return fmod($v, 1.0) == 0.0 ? number_format($v, 0, '.', '') : number_format($v, 2, '.', '');
}

$formErrors = [];
$formProduct = null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        productsFlash('err', 'Security check failed. Please reload the page and try again.');
        header('Location: products.php');
        exit;
    }
    $action = (string)($_POST['action'] ?? '');
    $pid = trim((string)($_POST['product_id'] ?? ''));
    $idx = $pid !== '' ? productIndexById($products, $pid) : -1;

    if ($action === 'toggle_active' && $idx >= 0) {
        $products[$idx]['active'] = !productIsActive($products[$idx]);
        $products[$idx]['updatedAt'] = date('c');
        saveStorage('products', $products);
        productsFlash('ok', '“' . ($products[$idx]['name'] ?? $pid) . '” is now ' . ($products[$idx]['active'] ? 'visible on the website.' : 'hidden from the website.'));
        header('Location: products.php#row-' . rawurlencode($pid));
        exit;
    }

    if ($action === 'delete' && $idx >= 0) {
        $name = $products[$idx]['name'] ?? $pid;
        array_splice($products, $idx, 1);
        saveStorage('products', $products);
        productsFlash('ok', "Product “{$name}” deleted.");
        header('Location: products.php');
        exit;
    }

    if ($action === 'save') {
        $p = $idx >= 0 ? $products[$idx] : [];
        $name = trim((string)($_POST['name'] ?? ''));
        $catId = trim((string)($_POST['categoryId'] ?? ''));
        $selling = is_numeric($_POST['salePrice'] ?? '') ? round(floatval($_POST['salePrice']), 2) : 0;
        $mrp = is_numeric($_POST['mrp'] ?? '') ? round(floatval($_POST['mrp']), 2) : 0;
        if ($mrp <= 0) $mrp = $selling;

        if ($name === '') $formErrors[] = 'Product name is required.';
        if (!isset($catById[$catId])) $formErrors[] = 'Please choose a category.';
        if ($selling <= 0) $formErrors[] = 'Selling price must be more than ₹0.';
        // Shipping weight: any unit (g, kg, mg, ml, L, oz, lb) -> saved as exact grams, used as kg for courier
        $shipWeightValue = trim(str_replace(',', '.', (string)($_POST['shipWeightValue'] ?? ($_POST['weightGrams'] ?? ''))));
        $shipWeightUnit = strtolower(trim((string)($_POST['shipWeightUnit'] ?? 'g')));
        if (weightUnitFactorToGrams($shipWeightUnit) <= 0) $shipWeightUnit = 'g';
        $shipWeightGrams = is_numeric($shipWeightValue) ? convertWeightToGrams($shipWeightValue, $shipWeightUnit) : 0.0;
        if ($shipWeightGrams <= 0) $formErrors[] = 'Shipping weight must be more than 0 (for example 100 g, 100 ml or 0.5 kg).';
        elseif ($shipWeightGrams > 50000) $formErrors[] = 'Shipping weight looks too high (over 50 kg). Please check the number and unit.';
        if ($mrp < $selling) $formErrors[] = 'MRP cannot be lower than the selling price (MRP is the crossed-out price).';

        // Images
        $images = [];
        foreach (IMAGE_SLOTS as $slot => $info) {
            $current = trim((string)($_POST['existing_' . $slot] ?? ($p[$info['field']] ?? '')));
            if ($slot !== 'front' && !empty($_POST['remove_' . $slot])) $current = '';
            $file = $_FILES['img_' . $slot] ?? null;
            if ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $up = handleSecureImageUpload($file, 'products', 'prod_' . $slot);
                if (!$up['ok']) {
                    $formErrors[] = $info['label'] . ' image: ' . $up['error'];
                } else {
                    $current = $up['relativePath'];
                }
            }
            $images[$slot] = $current;
        }
        if ($images['front'] === '') $formErrors[] = 'Please upload a front (main) image.';

        // Video
        $video = trim((string)($p['video'] ?? ''));
        if (!empty($_POST['remove_video'])) $video = '';
        if (!empty($_FILES['product_video']) && $_FILES['product_video']['error'] !== UPLOAD_ERR_NO_FILE) {
            $vUp = handleSecureVideoUpload($_FILES['product_video'], 'products', 'prod_vid');
            if (!$vUp['ok']) $formErrors[] = 'Video: ' . $vUp['error'];
            else $video = $vUp['relativePath'];
        }

        $cat = $catById[$catId] ?? null;
        $skinTypes = array_values(array_intersect(SKIN_TYPES, (array)($_POST['skinTypes'] ?? [])));
        $short = trim((string)($_POST['shortDescription'] ?? ''));

        $p = array_merge($p, [
            'name' => $name,
            'categoryId' => $catId,
            'categoryName' => $cat['name'] ?? '',
            'size' => trim((string)($_POST['size'] ?? '')),
            'weightGrams' => $shipWeightGrams,        // exact grams (decimals kept)
            'weightKg' => gramsToKg($shipWeightGrams),
            'shipWeightValue' => (float)$shipWeightValue, // what the admin typed
            'shipWeightUnit' => $shipWeightUnit,
            'active' => !empty($_POST['active']),
            'salePrice' => $selling,
            'cartPrice' => $selling,
            'offerPrice' => $selling,
            'regularPrice' => $mrp,
            'mrp' => $mrp,
            'priceDisplay' => '₹' . number_format($selling, 2),
            'mrpDisplay' => '₹' . number_format($mrp, 2),
            'stockStatus' => trim((string)($_POST['stockStatus'] ?? '')),
            'frontImage' => $images['front'],
            'image' => $images['front'],
            'sideImage1' => $images['side1'],
            'sideImage2' => $images['side2'],
            'backImage' => $images['back'],
            'leftImage' => $images['side1'],
            'rightImage' => $images['side2'],
            'video' => $video,
            'shortDescription' => $short,
            'description' => $short,
            'overview' => trim((string)($_POST['overview'] ?? '')),
            'fullDescription' => trim((string)($_POST['fullDescription'] ?? '')),
            'benefits' => linesToList((string)($_POST['benefits'] ?? '')),
            'keyFeatures' => linesToList((string)($_POST['keyFeatures'] ?? '')),
            'ingredients' => trim((string)($_POST['ingredients'] ?? '')),
            'howToUse' => trim((string)($_POST['howToUse'] ?? '')),
            'usageInstructions' => trim((string)($_POST['usageInstructions'] ?? '')),
            'precautions' => trim((string)($_POST['precautions'] ?? '')),
            'whoCanUse' => trim((string)($_POST['whoCanUse'] ?? '')),
            'skinTypes' => $skinTypes,
            'concerns' => linesToList((string)($_POST['concerns'] ?? '')),
            'sensitiveSafe' => !empty($_POST['sensitiveSafe']),
            'suitabilityNote' => trim((string)($_POST['suitabilityNote'] ?? '')),
            'seoTitle' => trim((string)($_POST['seoTitle'] ?? '')),
            'metaDescription' => mb_substr(trim((string)($_POST['metaDescription'] ?? '')), 0, 160),
            'keywords' => linesToList((string)($_POST['keywords'] ?? '')),
            'tags' => linesToList((string)($_POST['tags'] ?? '')),
            // Part 2 §04: New Launches (the product keeps its normal category and concerns the whole time)
            'launchEnabled' => !empty($_POST['launchEnabled']),
            'launchStart' => trim((string)($_POST['launchStart'] ?? '')),
            'launchDays' => max(0, min(365, intval($_POST['launchDays'] ?? 30))),
            'launchEnd' => ($ld = max(0, min(365, intval($_POST['launchDays'] ?? 30)))) > 0 && trim((string)($_POST['launchStart'] ?? '')) !== ''
                ? date('Y-m-d\TH:i', strtotime(trim((string)$_POST['launchStart']) . ' +' . $ld . ' days'))
                : trim((string)($_POST['launchEnd'] ?? '')),
            'launchOrder' => max(0, min(999, intval($_POST['launchOrder'] ?? 10))),
            'launchBadge' => mb_substr(trim((string)($_POST['launchBadge'] ?? '')), 0, 24) ?: 'NEW',
            // Part 2 §07: "You May Also Like" manual picks (in this order), optionally only these
            'relatedIds' => array_values(array_unique(array_filter(array_map('strval', (array)($_POST['relatedIds'] ?? []))))),
            'relatedManualOnly' => !empty($_POST['relatedManualOnly']),
            'updatedAt' => date('c'),
        ]);
        $stockIn = trim((string)($_POST['stock'] ?? ''));
        $oldStock = ($idx >= 0 && isset($products[$idx]['stock'])) ? intval($products[$idx]['stock']) : null;
        if ($stockIn === '') unset($p['stock']); else $p['stock'] = max(0, intval($stockIn));
        stockOnAdminSave($p, $oldStock); // restock => new full stock (700 / 500 / 300) for low-stock alerts
        // Final report §19 profit guard — cost data is kept in a private store (never in the public catalog files)
        $costs = getStorage('product_costs', []);
        $costIn = [];
        foreach (['landedCost', 'packingCost', 'maxDiscountPercent'] as $ck) {
            $cv = trim(str_replace(',', '.', (string)($_POST[$ck] ?? '')));
            if ($cv !== '' && is_numeric($cv)) $costIn[$ck] = round(max(0, (float)$cv), 2);
        }
        if (!empty($costIn['maxDiscountPercent'])) $costIn['maxDiscountPercent'] = min(90, $costIn['maxDiscountPercent']);
        if ($costIn) $costs[$p['id']] = $costIn + ['updatedAt' => date('c')]; else unset($costs[$p['id']]);
        saveStorage('product_costs', $costs);
        $gallery = array_values(array_filter([$images['front'], $images['side1'], $images['side2'], $images['back']]));
        $p['galleryImages'] = $gallery;
        $p['gallery'] = $gallery;
        // Keep the legacy "category" folder label unless the category changed
        if ($idx < 0 || ($products[$idx]['categoryId'] ?? '') !== $catId || empty($p['category'])) {
            $p['category'] = $cat['folderName'] ?? ($cat['name'] ?? '');
        }

        if ($formErrors) {
            $formProduct = $p;
            $formProduct['id'] = $idx >= 0 ? $pid : '';
        } else {
            if ($idx >= 0) {
                $products[$idx] = $p;
                productsFlash('ok', "“{$name}” saved. The website shows the change now.");
            } else {
                $slug = trim(strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $name)), '-');
                $newId = 'prod-' . ($slug !== '' ? substr($slug, 0, 40) : 'item') . '-' . bin2hex(random_bytes(2));
                $p['id'] = $newId;
                $p['slug'] = $newId;
                $p['createdAt'] = date('c');
                array_unshift($products, $p);
                $pid = $newId;
                productsFlash('ok', "“{$name}” added" . ($p['active'] ? ' and is live on the website.' : ' (hidden — switch “Show on website” on when ready).'));
            }
            saveStorage('products', $products);
            header('Location: products.php#row-' . rawurlencode($pid));
            exit;
        }
    } elseif ($action !== 'save') {
        productsFlash('err', 'That product was not found. It may have been deleted already.');
        header('Location: products.php');
        exit;
    }
}

$flash = $_SESSION['products_flash'] ?? null;
unset($_SESSION['products_flash']);

$editing = $formProduct;
if ($editing === null && isset($_GET['edit'])) {
    $ei = productIndexById($products, (string)$_GET['edit']);
    if ($ei >= 0) $editing = $products[$ei];
}
if ($editing === null && isset($_GET['new'])) {
    $editing = ['id' => '', 'name' => '', 'categoryId' => '', 'active' => true, 'weightGrams' => 100, 'skinTypes' => ['Oily', 'Dry', 'Normal'], 'stockStatus' => 'In Stock — Handmade Small Batch'];
}
$isEdit = $editing !== null && ($editing['id'] ?? '') !== '' && productIndexById($products, $editing['id']) >= 0;

// Live offer prices for the list
$autoLive = array_values(array_filter(liveOffers(), fn($o) => $o['activation'] === 'auto'));
$stats = ['total' => count($products), 'visible' => 0, 'hidden' => 0, 'onOffer' => 0];
$listRows = [];
foreach ($products as $p) {
    if (empty($p['id'])) continue;
    $active = productIsActive($p);
    $pr = productDisplayPricing($p, $autoLive);
    if ($active) $stats['visible']++; else $stats['hidden']++;
    if ($active && $pr['offer']) $stats['onOffer']++;
    $listRows[] = ['p' => $p, 'active' => $active, 'pr' => $pr];
}

$v = function (string $key, $default = '') use ($editing) {
    $val = $editing[$key] ?? $default;
    return is_array($val) ? implode("\n", $val) : (string)$val;
};

renderMainAdminHeader('Products & Prices', 'products', $admin);
?>
<?php if ($flash): ?>
  <div class="adm-alert <?php echo $flash['type'] === 'ok' ? 'adm-alert--ok' : 'adm-alert--err'; ?>" role="status"><?php echo e($flash['text']); ?></div>
<?php endif; ?>

<div class="ax-head">
  <div>
    <h1>Products &amp; Prices</h1>
    <p>Edit names, prices, stock, images and product details. Saved changes appear on the website straight away. To run a sale, use <a href="offers.php">Offers &amp; Coupons</a> — it changes prices without touching the product’s normal price.</p>
  </div>
  <div class="ax-head__actions">
    <a href="products.php?new=1#product-form" class="adm-btn adm-btn--primary">+ Add product</a>
    <a href="../index.html" target="_blank" rel="noopener" class="adm-btn adm-btn--ghost">View website ↗</a>
  </div>
</div>

<div class="ax-stats">
  <div class="ax-stat"><div class="ax-stat__label">Products</div><div class="ax-stat__value"><?php echo $stats['total']; ?></div><div class="ax-stat__sub">in the catalogue</div></div>
  <div class="ax-stat"><div class="ax-stat__label">On the website</div><div class="ax-stat__value"><?php echo $stats['visible']; ?></div><div class="ax-stat__sub">visible to customers</div></div>
  <div class="ax-stat"><div class="ax-stat__label">Hidden</div><div class="ax-stat__value"><?php echo $stats['hidden']; ?></div><div class="ax-stat__sub">not shown on the site</div></div>
  <div class="ax-stat"><div class="ax-stat__label">On offer now</div><div class="ax-stat__value"><?php echo $stats['onOffer']; ?></div><div class="ax-stat__sub">automatic offer applied</div></div>
</div>

<?php if ($editing !== null): ?>
<form method="post" enctype="multipart/form-data" action="products.php" class="ax-form-card" id="product-form">
  <input type="hidden" name="csrf_token" value="<?php echo e(getCsrfToken()); ?>" />
  <input type="hidden" name="action" value="save" />
  <input type="hidden" name="product_id" value="<?php echo e($isEdit ? $editing['id'] : ''); ?>" />
  <div class="ax-form-card__head">
    <h2><?php echo $isEdit ? 'Edit: ' . e($editing['name'] ?? '') : 'Add a new product'; ?></h2>
    <a href="products.php" class="adm-btn adm-btn--ghost adm-btn--sm">Close</a>
  </div>

  <?php if ($formErrors): ?>
    <div class="adm-alert adm-alert--err" style="margin:1rem 1.4rem 0;" role="alert">
      <strong>Please fix the following:</strong>
      <ul style="margin:0.4rem 0 0 1.1rem;padding:0;"><?php foreach ($formErrors as $fe): ?><li><?php echo e($fe); ?></li><?php endforeach; ?></ul>
    </div>
  <?php endif; ?>

  <div class="ax-form-main" style="padding-top:0.3rem;">
    <section class="ax-section">
      <h3 class="ax-section__title"><span class="ax-section__num">1</span>Basics</h3>
      <div class="ax-grid-2">
        <div class="ax-field"><label for="pName">Product name *</label><input class="adm-input" id="pName" type="text" name="name" required maxlength="120" value="<?php echo e($v('name')); ?>" /></div>
        <div class="ax-field"><label for="pCat">Category *</label>
          <select class="adm-input" id="pCat" name="categoryId" required>
            <option value="">— Choose category —</option>
            <?php foreach ($categories as $c): if (empty($c['id'])) continue; ?>
              <option value="<?php echo e($c['id']); ?>" <?php echo ($editing['categoryId'] ?? '') === $c['id'] ? 'selected' : ''; ?>><?php echo e($c['name'] ?? $c['id']); ?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="ax-grid-3" style="margin-top:0.9rem;">
        <div class="ax-field"><label for="pSize">Size / volume</label><input class="adm-input" id="pSize" type="text" name="size" maxlength="40" placeholder="e.g. 100 g or 15 ml" value="<?php echo e($v('size')); ?>" /></div>
        <?php
          $swUnit = strtolower((string)($editing['shipWeightUnit'] ?? 'g'));
          if (weightUnitFactorToGrams($swUnit) <= 0) $swUnit = 'g';
          $swVal = isset($editing['shipWeightValue']) && is_numeric($editing['shipWeightValue']) ? (float)$editing['shipWeightValue'] : null;
          if ($swVal === null) { $swUnit = 'g'; $swVal = parseProductWeightGrams($editing, 100.0); }
          if (isset($_POST['shipWeightValue'])) { $swVal = $_POST['shipWeightValue']; $swUnit = (string)($_POST['shipWeightUnit'] ?? $swUnit); }
          $swUnits = ['g' => 'g (grams)', 'kg' => 'kg', 'mg' => 'mg', 'ml' => 'ml', 'l' => 'L (litre)', 'oz' => 'oz', 'lb' => 'lb'];
        ?>
        <div class="ax-field"><label for="pWeight">Shipping weight</label>
          <div class="ax-input-group">
            <input class="adm-input" id="pWeight" type="number" step="any" min="0" name="shipWeightValue" required value="<?php echo e(is_numeric($swVal) ? rtrim(rtrim(number_format((float)$swVal, 4, '.', ''), '0'), '.') : (string)$swVal); ?>" />
            <select class="adm-input" id="pWeightUnit" name="shipWeightUnit" style="max-width:120px">
              <?php foreach ($swUnits as $uk => $ul): ?><option value="<?php echo e($uk); ?>" <?php echo $swUnit === $uk ? 'selected' : ''; ?>><?php echo e($ul); ?></option><?php endforeach; ?>
            </select>
          </div>
          <p class="ax-help" id="pWeightKg">Enter in any unit — it is converted to kg for the courier charge (1 ml = 1 g, 1000 g = 1 kg).</p></div>
        <div class="ax-field" style="display:flex;align-items:center;">
          <label class="ax-switch"><input type="checkbox" name="active" value="1" <?php echo productIsActive($editing) ? 'checked' : ''; ?> /><span class="ax-switch__track"></span><span class="ax-switch__text">Show on website</span></label>
        </div>
      </div>
    </section>

    <section class="ax-section">
      <h3 class="ax-section__title"><span class="ax-section__num">2</span>Price &amp; stock</h3>
      <div class="ax-grid-3">
        <div class="ax-field"><label for="pMrp">MRP (crossed-out price)</label><div class="ax-input-group"><input class="adm-input" id="pMrp" type="number" step="0.01" min="0" name="mrp" value="<?php echo e(isset($editing['regularPrice']) || isset($editing['mrp']) ? moneyStr(productMrp($editing)) : ''); ?>" /><span class="ax-addon">₹</span></div><p class="ax-help">Leave empty if there is no MRP.</p></div>
        <div class="ax-field"><label for="pPrice">Selling price *</label><div class="ax-input-group"><input class="adm-input" id="pPrice" type="number" step="0.01" min="0.01" name="salePrice" required value="<?php echo e(productSellingPrice($editing) > 0 ? moneyStr(productSellingPrice($editing)) : ''); ?>" /><span class="ax-addon">₹</span></div><p class="ax-help" id="pPriceHint">Offers are applied on top of this price.</p></div>
        <div class="ax-field"><label for="pStock">Stock quantity</label><input class="adm-input" id="pStock" type="number" min="0" name="stock" value="<?php echo e($v('stock')); ?>" placeholder="Not set" /></div>
      </div>
      <?php $pc = getStorage('product_costs', [])[$editing['id'] ?? ''] ?? []; ?>
      <div class="ax-grid-3" style="margin-top:0.9rem">
        <div class="ax-field"><label for="pLanded">Landed cost per unit</label><div class="ax-input-group"><input class="adm-input" id="pLanded" type="number" step="0.01" min="0" name="landedCost" value="<?php echo e(isset($pc['landedCost']) ? (string)$pc['landedCost'] : ''); ?>" placeholder="Not set" /><span class="ax-addon">₹</span></div><p class="ax-help">Private — never shown on the website. Needed for the member discount (profit guard).</p></div>
        <div class="ax-field"><label for="pPacking">Packing cost per unit</label><div class="ax-input-group"><input class="adm-input" id="pPacking" type="number" step="0.01" min="0" name="packingCost" value="<?php echo e(isset($pc['packingCost']) ? (string)$pc['packingCost'] : ''); ?>" placeholder="0" /><span class="ax-addon">₹</span></div></div>
        <div class="ax-field"><label for="pMaxDisc">Maximum discount allowed</label><div class="ax-input-group"><input class="adm-input" id="pMaxDisc" type="number" step="0.5" min="0" max="90" name="maxDiscountPercent" value="<?php echo e(isset($pc['maxDiscountPercent']) ? (string)$pc['maxDiscountPercent'] : ''); ?>" placeholder="No limit" /><span class="ax-addon">%</span></div></div>
      </div>
      <div class="ax-field" style="margin-top:0.9rem;max-width:520px;"><label for="pStockStatus">Stock message shown on the product page</label><input class="adm-input" id="pStockStatus" type="text" name="stockStatus" maxlength="80" value="<?php echo e($v('stockStatus')); ?>" placeholder="e.g. In Stock — Handmade Small Batch" /></div>
    </section>

    <section class="ax-section">
      <h3 class="ax-section__title"><span class="ax-section__num">3</span>Images &amp; video</h3>
      <div class="ax-img-slots">
        <?php foreach (IMAGE_SLOTS as $slot => $info): $cur = (string)($editing[$info['field']] ?? ($slot === 'front' ? ($editing['image'] ?? '') : '')); ?>
          <div class="ax-img-slot">
            <strong style="font-size:0.8rem;"><?php echo e($info['label']); ?><?php echo $slot === 'front' ? ' *' : ''; ?></strong>
            <?php if ($cur !== ''): ?><img src="../<?php echo e($cur); ?>" alt="<?php echo e($info['label']); ?> image" /><?php else: ?><div class="ax-img-slot__empty">No image</div><?php endif; ?>
            <input type="hidden" name="existing_<?php echo $slot; ?>" value="<?php echo e($cur); ?>" />
            <input type="file" name="img_<?php echo $slot; ?>" accept="image/jpeg,image/png,image/webp" aria-label="Upload <?php echo e($info['label']); ?> image" />
            <?php if ($slot !== 'front' && $cur !== ''): ?><label class="ax-checks" style="font-size:0.75rem;"><input type="checkbox" name="remove_<?php echo $slot; ?>" value="1" /> Remove</label><?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
      <p class="ax-help">JPG, PNG or WEBP, up to 5 MB each. Upload a new file only to replace an image.</p>
      <div class="ax-field" style="margin-top:0.9rem;max-width:520px;">
        <label for="pVideo">Product video (MP4 / WebM, up to 50 MB)</label>
        <input class="adm-input" id="pVideo" type="file" name="product_video" accept="video/mp4,video/webm" />
        <?php if (!empty($editing['video'])): ?>
          <div style="display:flex;gap:0.8rem;align-items:center;margin-top:0.5rem;flex-wrap:wrap;">
            <video src="../<?php echo e($editing['video']); ?>" style="max-width:200px;max-height:120px;border-radius:9px;background:#000;" controls muted preload="metadata"></video>
            <label class="ax-checks"><input type="checkbox" name="remove_video" value="1" /> Remove video</label>
          </div>
        <?php endif; ?>
      </div>
    </section>

    <section class="ax-section">
      <h3 class="ax-section__title"><span class="ax-section__num">4</span>Descriptions</h3>
      <div class="ax-field"><label for="pShort">Short description (product cards &amp; top of product page)</label><textarea class="adm-textarea" id="pShort" name="shortDescription" rows="2" maxlength="400"><?php echo e($v('shortDescription', $editing['description'] ?? '')); ?></textarea></div>
      <div class="ax-field" style="margin-top:0.9rem;"><label for="pFull">Full description</label><textarea class="adm-textarea" id="pFull" name="fullDescription" rows="4"><?php echo e($v('fullDescription')); ?></textarea></div>
      <div class="ax-field" style="margin-top:0.9rem;"><label for="pOverview">Overview</label><textarea class="adm-textarea" id="pOverview" name="overview" rows="3"><?php echo e($v('overview')); ?></textarea></div>
    </section>

    <section class="ax-section">
      <details class="ax-more" <?php echo $isEdit ? '' : 'open'; ?>>
        <summary>SEO — Google title, description, keywords &amp; tags</summary>
        <div class="ax-field" style="margin-top:0.9rem;"><label for="pSeoTitle">SEO title (Google heading, ~60 characters)</label><input class="adm-input" type="text" id="pSeoTitle" name="seoTitle" maxlength="90" value="<?php echo e($v('seoTitle')); ?>" /></div>
        <div class="ax-field" style="margin-top:0.9rem;"><label for="pMetaDesc">Meta description (Google text, max 160 characters)</label><textarea class="adm-textarea" id="pMetaDesc" name="metaDescription" rows="2" maxlength="160"><?php echo e($v('metaDescription')); ?></textarea></div>
        <div class="ax-grid-2" style="margin-top:0.9rem;">
          <div class="ax-field"><label for="pKeywords">Keywords (one per line)</label><textarea class="adm-textarea" id="pKeywords" name="keywords" rows="5"><?php echo e($v('keywords')); ?></textarea></div>
          <div class="ax-field"><label for="pTags">Tags (one per line)</label><textarea class="adm-textarea" id="pTags" name="tags" rows="5"><?php echo e($v('tags')); ?></textarea></div>
        </div>
      </details>
    </section>

    <section class="ax-section">
      <details class="ax-more" <?php echo $isEdit ? '' : 'open'; ?>>
        <summary>Benefits, ingredients &amp; how to use</summary>
        <div class="ax-grid-2" style="margin-top:0.9rem;">
          <div class="ax-field"><label for="pBenefits">Key benefits (one per line)</label><textarea class="adm-textarea" id="pBenefits" name="benefits" rows="4"><?php echo e($v('benefits')); ?></textarea></div>
          <div class="ax-field"><label for="pFeatures">Key features (one per line)</label><textarea class="adm-textarea" id="pFeatures" name="keyFeatures" rows="4"><?php echo e($v('keyFeatures')); ?></textarea></div>
          <div class="ax-field"><label for="pIngr">Ingredients</label><textarea class="adm-textarea" id="pIngr" name="ingredients" rows="3"><?php echo e($v('ingredients')); ?></textarea></div>
          <div class="ax-field"><label for="pHow">How to use</label><textarea class="adm-textarea" id="pHow" name="howToUse" rows="3"><?php echo e($v('howToUse')); ?></textarea></div>
          <div class="ax-field"><label for="pUsage">Usage instructions</label><textarea class="adm-textarea" id="pUsage" name="usageInstructions" rows="3"><?php echo e($v('usageInstructions')); ?></textarea></div>
          <div class="ax-field"><label for="pPrec">Precautions</label><textarea class="adm-textarea" id="pPrec" name="precautions" rows="3"><?php echo e($v('precautions')); ?></textarea></div>
        </div>
      </details>
    </section>

    <section class="ax-section">
      <details class="ax-more" <?php echo $isEdit ? '' : 'open'; ?>>
        <summary>Skin suitability</summary>
        <div style="margin-top:0.9rem;">
          <p class="ax-label">Suitable skin types</p>
          <div class="ax-checks">
            <?php foreach (SKIN_TYPES as $st): ?>
              <label><input type="checkbox" name="skinTypes[]" value="<?php echo e($st); ?>" <?php echo in_array($st, (array)($editing['skinTypes'] ?? []), true) ? 'checked' : ''; ?> /> <?php echo e($st); ?></label>
            <?php endforeach; ?>
            <label style="margin-left:1rem;"><input type="checkbox" name="sensitiveSafe" value="1" <?php echo !empty($editing['sensitiveSafe']) ? 'checked' : ''; ?> /> <strong>Approved for sensitive skin</strong></label>
          </div>
        </div>
        <div class="ax-grid-2" style="margin-top:0.9rem;">
          <div class="ax-field"><label for="pConcerns">Shop by Concern (one per line)</label><textarea class="adm-textarea" id="pConcerns" name="concerns" rows="3"><?php echo e($v('concerns')); ?></textarea><p class="ax-help">Write the concern name exactly as on the Shop by Concern page — Oil Control &amp; Acne Care · Pigmentation, Dark Spots &amp; Skin Brightening · Anti-Aging, Fine Lines &amp; Wrinkles · Dryness &amp; Deep Moisturization · Sensitive Skin Care · Tan Removal &amp; Sun Protection · Hair Fall, Hair Growth &amp; Scalp Care · Grey Coverage &amp; Natural Hair Color · Nourishing Lip Care. The product then appears under that concern automatically.</p></div>
          <div class="ax-field"><label for="pWho">Who can use it</label><textarea class="adm-textarea" id="pWho" name="whoCanUse" rows="3"><?php echo e($v('whoCanUse')); ?></textarea></div>
          <div class="ax-field"><label for="pSuit">Suitability note</label><input class="adm-input" id="pSuit" type="text" name="suitabilityNote" maxlength="160" value="<?php echo e($v('suitabilityNote')); ?>" placeholder="e.g. Not suitable for sensitive skin" /></div>
        </div>
      </details>
    </section>

    <?php
      $allProds = array_values(array_filter($products, fn($pp) => ($pp['id'] ?? '') !== ($editing['id'] ?? '')));
      $relSel = (array)($editing['relatedIds'] ?? []);
      $lStart = (string)($editing['launchStart'] ?? '');
      $lDays = (int)($editing['launchDays'] ?? 30);
    ?>
    <section class="ax-section">
      <h3 class="ax-section__title"><span class="ax-section__num">+</span>New Launch</h3>
      <p class="ax-help" style="margin-top:-.3rem">Shows the product in <b>New Launches</b> (menu, homepage and its own page) with a launch badge. When the launch period ends, only the badge and the New Launches listing are removed — the product, its link, stock, reviews, category and concerns stay exactly the same.</p>
      <label style="display:flex;gap:10px;align-items:center;font-weight:700;margin:.4rem 0 .8rem"><input type="checkbox" name="launchEnabled" value="1" <?php echo !empty($editing['launchEnabled']) ? 'checked' : ''; ?> /> This is a new launch (untick to remove it from New Launches now)</label>
      <div class="ax-grid-3">
        <div class="ax-field"><label for="pLaunchStart">Launch starts (India time)</label><input class="adm-input" type="datetime-local" id="pLaunchStart" name="launchStart" value="<?php echo e($lStart); ?>" /><p class="ax-help">Empty = shows immediately.</p></div>
        <div class="ax-field"><label for="pLaunchDays">Show as new for</label>
          <select class="adm-input" id="pLaunchDays" name="launchDays">
            <?php foreach ([7 => '7 days', 15 => '15 days', 30 => '30 days (suggested)', 60 => '60 days', 0 => 'Custom end date'] as $dk => $dl): ?><option value="<?php echo $dk; ?>" <?php echo $lDays === $dk ? 'selected' : ''; ?>><?php echo $dl; ?></option><?php endforeach; ?>
          </select></div>
        <div class="ax-field"><label for="pLaunchEnd">Custom end (India time)</label><input class="adm-input" type="datetime-local" id="pLaunchEnd" name="launchEnd" value="<?php echo e((string)($editing['launchEnd'] ?? '')); ?>" /><p class="ax-help">Used when "Custom end date" is chosen. Empty = until you untick it.</p></div>
        <div class="ax-field"><label for="pLaunchOrder">Display order</label><input class="adm-input" type="number" min="0" max="999" id="pLaunchOrder" name="launchOrder" value="<?php echo (int)($editing['launchOrder'] ?? 10); ?>" /><p class="ax-help">Higher shows first.</p></div>
        <div class="ax-field"><label for="pLaunchBadge">Badge text</label><input class="adm-input" id="pLaunchBadge" name="launchBadge" maxlength="24" value="<?php echo e((string)($editing['launchBadge'] ?? 'NEW')); ?>" /></div>
      </div>
      <?php if (!empty($editing['launchEnabled']) && !empty($editing['launchEnd'])): ?><p class="ax-help">Current launch period ends <b><?php echo e(date('d M Y, h:i A', strtotime($editing['launchEnd']))); ?></b> (India time).</p><?php endif; ?>
    </section>

    <section class="ax-section">
      <h3 class="ax-section__title"><span class="ax-section__num">+</span>You May Also Like</h3>
      <p class="ax-help" style="margin-top:-.3rem">Related products are picked automatically (same category, then shared concerns and tags; hidden or out-of-stock products are never shown). Choose products here to show them first, in this order.</p>
      <div class="ax-field"><label for="pRelated">Show these products first (optional)</label>
        <select class="adm-input" id="pRelated" name="relatedIds[]" multiple size="6" style="height:auto">
          <?php foreach ($relSel as $rid): foreach ($allProds as $pp) if ($pp['id'] === $rid): ?><option value="<?php echo e($pp['id']); ?>" selected><?php echo e($pp['name']); ?></option><?php endif; endforeach; ?>
          <?php foreach ($allProds as $pp): if (in_array($pp['id'], $relSel, true)) continue; ?><option value="<?php echo e($pp['id']); ?>"><?php echo e($pp['name']); ?> — <?php echo e($pp['categoryName'] ?? ''); ?></option><?php endforeach; ?>
        </select>
        <p class="ax-help">Hold Ctrl (Cmd on Mac) to pick more than one. To sell products together at a bundle price, create a <a href="offers.php?new=combo">Combo offer</a> — it appears as <b>Complete Your Routine</b> on the product page.</p></div>
      <label style="display:flex;gap:10px;align-items:center"><input type="checkbox" name="relatedManualOnly" value="1" <?php echo !empty($editing['relatedManualOnly']) ? 'checked' : ''; ?> /> Show only the products I picked (no automatic suggestions)</label>
    </section>
  </div>

  <div class="ax-form-actions">
    <button type="submit" class="adm-btn adm-btn--primary"><?php echo $isEdit ? 'Save product' : 'Add product'; ?></button>
    <a href="products.php" class="adm-btn adm-btn--ghost">Cancel</a>
    <?php if ($isEdit): ?><a href="../product/product-detail.html?id=<?php echo rawurlencode($editing['id']); ?>" target="_blank" rel="noopener" class="adm-btn adm-btn--ghost">View on website ↗</a><?php endif; ?>
  </div>
</form>
<?php endif; ?>

<div class="adm-card">
  <div class="ax-toolbar">
    <h2 style="margin:0;">All products</h2>
    <div style="display:flex;gap:0.5rem;flex-wrap:wrap;">
      <input type="search" class="adm-input" id="prodSearch" placeholder="Search name or ID…" aria-label="Search products" style="min-width:220px;" />
      <select class="adm-input" id="prodCatFilter" aria-label="Filter by category">
        <option value="">All categories</option>
        <?php foreach ($categories as $c): if (empty($c['id'])) continue; ?><option value="<?php echo e($c['id']); ?>"><?php echo e($c['name'] ?? $c['id']); ?></option><?php endforeach; ?>
      </select>
      <select class="adm-input" id="prodVisFilter" aria-label="Filter by visibility">
        <option value="">Visible &amp; hidden</option><option value="1">Visible only</option><option value="0">Hidden only</option><option value="offer">On offer now</option>
      </select>
    </div>
  </div>
  <div class="adm-table-wrap">
    <table class="adm-table">
      <thead><tr><th>Image</th><th>Product</th><th>Category</th><th>Price</th><th>Stock</th><th>Website</th><th>Actions</th></tr></thead>
      <tbody id="prodRows">
        <?php foreach ($listRows as $r): $p = $r['p']; $pr = $r['pr']; $img = $p['frontImage'] ?? ($p['image'] ?? ''); ?>
          <tr id="row-<?php echo e($p['id']); ?>" class="<?php echo $r['active'] ? '' : 'ax-row-hidden'; ?>"
              data-search="<?php echo e(strtolower(($p['name'] ?? '') . ' ' . $p['id'])); ?>" data-cat="<?php echo e($p['categoryId'] ?? ''); ?>" data-vis="<?php echo $r['active'] ? '1' : '0'; ?>" data-offer="<?php echo $pr['offer'] && $r['active'] ? '1' : '0'; ?>">
            <td><?php if ($img): ?><img src="../<?php echo e($img); ?>" alt="" class="adm-thumb" loading="lazy" /><?php endif; ?></td>
            <td><strong><?php echo e($p['name'] ?? ''); ?></strong><?php if (!empty($p['video'])): ?> <span class="ax-chip ax-chip--plain ax-chip--auto">Video</span><?php endif; ?><br /><small style="color:var(--adm-ink-muted);"><?php echo e($p['id']); ?><?php echo !empty($p['size']) ? ' • ' . e($p['size']) : ''; ?></small></td>
            <td><?php echo e($catById[$p['categoryId'] ?? '']['name'] ?? ($p['categoryName'] ?? '')); ?></td>
            <td>
              <div class="ax-price">
                <?php if ($pr['mrp'] > $pr['basePrice']): ?><del>₹<?php echo e(moneyStr($pr['mrp'])); ?></del><?php endif; ?>
                <strong>₹<?php echo e(moneyStr($pr['basePrice'])); ?></strong>
                <?php if ($pr['offer']): ?><span class="ax-live" title="<?php echo e($pr['offer']['name']); ?>">Now ₹<?php echo e(moneyStr($pr['price'])); ?> · <?php echo e($pr['offer']['badge']); ?></span><?php endif; ?>
              </div>
            </td>
            <td><?php echo isset($p['stock']) ? '<span class="stk-badge stk-badge--' . stockAlertLevel(intval($p['stock'])) . '" title="Full stock: ' . max(intval($p['stockBase'] ?? 0), intval($p['stock'])) . '">' . intval($p['stock']) . '</span>' : '<span style="color:var(--adm-ink-light);" title="Stock not set">—</span>'; ?></td>
            <td><span class="ax-chip <?php echo $r['active'] ? 'ax-chip--visible' : 'ax-chip--hidden'; ?>"><?php echo $r['active'] ? 'Visible' : 'Hidden'; ?></span></td>
            <td>
              <div class="ax-row-actions">
                <a href="products.php?edit=<?php echo rawurlencode($p['id']); ?>#product-form" class="adm-btn adm-btn--ghost adm-btn--sm">Edit</a>
                <form method="post" action="products.php">
                  <input type="hidden" name="csrf_token" value="<?php echo e(getCsrfToken()); ?>" />
                  <input type="hidden" name="action" value="toggle_active" />
                  <input type="hidden" name="product_id" value="<?php echo e($p['id']); ?>" />
                  <button type="submit" class="adm-btn adm-btn--ghost adm-btn--sm"><?php echo $r['active'] ? 'Hide' : 'Show'; ?></button>
                </form>
                <form method="post" action="products.php" onsubmit="return confirm('Delete this product permanently? Tip: use Hide to remove it from the website but keep it here.');">
                  <input type="hidden" name="csrf_token" value="<?php echo e(getCsrfToken()); ?>" />
                  <input type="hidden" name="action" value="delete" />
                  <input type="hidden" name="product_id" value="<?php echo e($p['id']); ?>" />
                  <button type="submit" class="adm-btn adm-btn--danger adm-btn--sm">Delete</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
    <p class="ax-empty" id="prodNoMatch" style="display:none;margin-top:1rem;">No products match your search.</p>
  </div>
</div>

<script>
(function () {
  var q = document.getElementById('prodSearch'), cat = document.getElementById('prodCatFilter'), vis = document.getElementById('prodVisFilter');
  function apply() {
    var term = q.value.trim().toLowerCase(), c = cat.value, vv = vis.value, shown = 0;
    document.querySelectorAll('#prodRows tr').forEach(function (tr) {
      var ok = (!term || tr.getAttribute('data-search').indexOf(term) >= 0)
        && (!c || tr.getAttribute('data-cat') === c)
        && (!vv || (vv === 'offer' ? tr.getAttribute('data-offer') === '1' : tr.getAttribute('data-vis') === vv));
      tr.style.display = ok ? '' : 'none';
      if (ok) shown++;
    });
    document.getElementById('prodNoMatch').style.display = shown ? 'none' : 'block';
  }
  [q, cat, vis].forEach(function (el) { el.addEventListener('input', apply); el.addEventListener('change', apply); });

  // Price sanity hint
  var mrp = document.getElementById('pMrp'), price = document.getElementById('pPrice'), hint = document.getElementById('pPriceHint');
  if (mrp && price && hint) {
    var upd = function () {
      var m = parseFloat(mrp.value), s = parseFloat(price.value);
      if (m > 0 && s > 0 && m < s) { hint.textContent = 'MRP is lower than the selling price — please check.'; hint.style.color = '#b91c1c'; }
      else if (m > s && s > 0) { hint.textContent = 'Customers see “Save ' + Math.round((m - s) / m * 100) + '%”. Offers are applied on top.'; hint.style.color = ''; }
      else { hint.textContent = 'Offers are applied on top of this price.'; hint.style.color = ''; }
    };
    mrp.addEventListener('input', upd); price.addEventListener('input', upd); upd();
  }

  // Shipping weight -> live kg preview (same factors as the server)
  var wv = document.getElementById('pWeight'), wu = document.getElementById('pWeightUnit'), wk = document.getElementById('pWeightKg');
  if (wv && wu && wk) {
    var F = { g: 1, kg: 1000, mg: 0.001, ml: 1, l: 1000, oz: 28.349523125, lb: 453.59237 };
    var fmt = function (n, d) { return String(Math.round(n * Math.pow(10, d)) / Math.pow(10, d)); };
    var showKg = function () {
      var n = parseFloat(String(wv.value).replace(',', '.')), g = n > 0 ? n * (F[wu.value] || 1) : 0;
      if (!g) { wk.textContent = 'Enter the weight of one pack in any unit — it is converted to kg for the courier charge.'; wk.style.color = '#b91c1c'; return; }
      wk.textContent = '= ' + fmt(g / 1000, 6) + ' kg (' + fmt(g, 4) + ' g) per pack — used for the courier charge. 1 ml = 1 g, 1000 g = 1 kg.';
      wk.style.color = '';
    };
    wv.addEventListener('input', showKg); wu.addEventListener('change', showKg); showKg();
  }
})();
</script>
<?php renderMainAdminFooter(); ?>
