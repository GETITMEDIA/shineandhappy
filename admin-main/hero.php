<?php
/**
 * ============================================================================
 * HERO SLIDER — Main Admin
 * Controls the products shown in the home page Hero slider and the "Our Best
 * Sellers" carousel right below it: which products, their order, the label
 * line, the price / MRP shown, and the product image (cut-out PNG).
 * Saved changes appear on the website immediately (served by api/catalog.php).
 * ============================================================================
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/../backend/lib/offers.php';
$admin = requireMainAdminPage();

$products = getStorage('products', []);
$byId = [];
foreach ($products as $p) {
    if (!empty($p['id'])) $byId[$p['id']] = $p;
}

/* Default slides = what the website showed before this page existed */
function heroDefaultSlides(): array {
    return [
        ['productId' => 'soap-manjistha', 'name' => 'Manjistha Soap', 'label' => 'Artisanal Glow Soap • 100 g', 'price' => 79, 'mrp' => 99, 'cutout' => 'image/best-sellers/5-manjistha-soap.webp', 'cardBg' => 'image/redesign/bg-5-manjistha-soap.jpg', 'enabled' => true],
        ['productId' => 'cream-manjistha-day', 'name' => 'Manjistha Day Cream', 'label' => 'Day Cream • 50 g', 'price' => 199, 'mrp' => 299, 'cutout' => 'image/best-sellers/8-manjistha-cream.webp', 'cardBg' => 'image/redesign/bg-8-manjistha-cream.jpg', 'enabled' => true],
        ['productId' => 'soap-herbal-veppalai', 'name' => 'Herbal Soap – Vetpalai', 'label' => 'Sensitive Safe Soap • 120 g', 'price' => 150, 'mrp' => 249, 'cutout' => 'image/best-sellers/3-vepali-soap.webp', 'cardBg' => 'image/redesign/bg-3-vepali-soap.jpg', 'enabled' => true],
        ['productId' => 'cream-sunscreen-spf50', 'name' => 'Sunscreen (SPF 50+)', 'label' => 'Hyaluronic & Vitamin C Sunscreen • 50 g', 'price' => 399, 'mrp' => 599, 'cutout' => 'image/best-sellers/15-sunscreen.webp', 'cardBg' => 'image/Cream/Sunscreen in a Fresh Citrus Setting_01.webp', 'enabled' => true],
        ['productId' => 'serum-alpha-arbutin', 'name' => 'Alpha Arbutin Serum', 'label' => 'Face Serum • 15 ml', 'price' => 249, 'mrp' => 449, 'cutout' => 'image/best-sellers/1-alpha-serum.webp', 'cardBg' => 'image/redesign/bg-1-alpha-serum.jpg', 'enabled' => true],
        ['productId' => 'facegel-red-wine', 'name' => 'Red Wine Face Gel', 'label' => 'Face Gel • 100 g', 'price' => 249, 'mrp' => 449, 'cutout' => 'image/best-sellers/2-red-wine-gel.webp', 'cardBg' => 'image/redesign/bg-2-red-wine-gel.jpg', 'enabled' => true],
        ['productId' => 'soap-goat-milk-saffron', 'name' => 'Goat Milk Saffron Soap', 'label' => 'Luxury Saffron Soap • 100 g', 'price' => 150, 'mrp' => 199, 'cutout' => 'image/best-sellers/9-goat-milk-saffron-soap.webp', 'cardBg' => 'image/redesign/bg-9-goat-milk-saffron-soap.jpg', 'enabled' => true],
    ];
}

$slides = getStorage('hero_slides', null);
if (!is_array($slides) || !$slides) {
    $slides = heroDefaultSlides();
    saveStorage('hero_slides', $slides);
}

$msg = '';
$err = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $err = 'Invalid security token. Please refresh the page and try again.';
    } else {
        $action = $_POST['action'] ?? '';
        $i = isset($_POST['idx']) ? intval($_POST['idx']) : -1;
        $exists = $i >= 0 && $i < count($slides);

        if ($action === 'toggle' && $exists) {
            $slides[$i]['enabled'] = empty($slides[$i]['enabled']);
            $msg = '“' . $slides[$i]['name'] . '” is now ' . ($slides[$i]['enabled'] ? 'shown in the Hero slider.' : 'hidden from the Hero slider.');
        } elseif (($action === 'up' || $action === 'down') && $exists) {
            $j = $action === 'up' ? $i - 1 : $i + 1;
            if ($j >= 0 && $j < count($slides)) {
                [$slides[$i], $slides[$j]] = [$slides[$j], $slides[$i]];
                $msg = 'Order updated.';
            }
        } elseif ($action === 'delete' && $exists) {
            $name = $slides[$i]['name'];
            array_splice($slides, $i, 1);
            $msg = '“' . $name . '” removed from the Hero slider.';
        } elseif ($action === 'save') {
            $isNew = !$exists;
            $s = $isNew ? ['enabled' => true] : $slides[$i];
            $pid = trim((string)($_POST['productId'] ?? ''));
            if ($pid !== '' && !isset($byId[$pid])) $pid = '';
            $s['productId'] = $pid;
            $s['name'] = trim((string)($_POST['name'] ?? '')) ?: ($pid ? ($byId[$pid]['name'] ?? '') : '');
            $s['label'] = trim((string)($_POST['label'] ?? ''));
            $s['price'] = max(0, round((float)($_POST['price'] ?? 0), 2));
            $s['mrp'] = max(0, round((float)($_POST['mrp'] ?? 0), 2));
            if ($s['mrp'] && $s['mrp'] < $s['price']) $s['mrp'] = $s['price'];
            foreach (['cutout' => 'cutout_file', 'cardBg' => 'bg_file'] as $field => $fileKey) {
                $file = $_FILES[$fileKey] ?? null;
                if ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $up = handleSecureImageUpload($file, 'hero', 'hero_' . $field);
                    if ($up['ok']) {
                        $s[$field] = $up['relativePath'];
                    } else {
                        $err = ($field === 'cutout' ? 'Product image: ' : 'Card background: ') . $up['error'];
                    }
                }
            }
            if (empty($s['cutout']) && $pid) {
                $s['cutout'] = $byId[$pid]['frontImage'] ?? ($byId[$pid]['image'] ?? '');
            }
            if ($s['name'] === '') $err = 'Please enter a product name (or choose a product).';
            if (empty($s['cutout'])) $err = $err ?: 'Please upload a product image.';
            if (!$err) {
                if ($isNew) $slides[] = $s; else $slides[$i] = $s;
                $msg = '“' . $s['name'] . '” saved' . ($isNew ? ' and added to the Hero slider.' : '.');
            }
        } elseif ($action === 'reset') {
            $slides = heroDefaultSlides();
            $msg = 'Hero slider reset to the original 7 products.';
        }

        if (!$err) {
            saveStorage('hero_slides', array_values($slides));
        }
    }
}

$editIdx = isset($_GET['edit']) ? intval($_GET['edit']) : -2; // -1 = new
$editing = null;
if ($editIdx === -1) $editing = ['productId' => '', 'name' => '', 'label' => '', 'price' => '', 'mrp' => '', 'cutout' => '', 'cardBg' => ''];
elseif ($editIdx >= 0 && $editIdx < count($slides)) $editing = $slides[$editIdx];

$shown = count(array_filter($slides, fn($s) => !empty($s['enabled'])));
$csrf = getCsrfToken();

renderMainAdminHeader('Hero Slider (Home Page)', 'hero', $admin);
?>
<?php if ($msg): ?><div class="adm-alert adm-alert--ok" role="status"><?php echo e($msg); ?></div><?php endif; ?>
<?php if ($err): ?><div class="adm-alert adm-alert--err" role="alert"><?php echo e($err); ?></div><?php endif; ?>

<div class="adm-card">
  <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:16px;flex-wrap:wrap">
    <div>
      <h2 style="margin:0 0 6px">Hero slider &amp; Best Sellers carousel</h2>
      <p style="margin:0;color:#5b6b63;max-width:720px">These products rotate on the home page Hero section and in “Our Best Sellers” right below it.
        <b><?php echo $shown; ?></b> of <?php echo count($slides); ?> are shown. A slide is also hidden automatically when its product is hidden in <a href="products.php">Products &amp; Prices</a>.</p>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap">
      <a href="hero.php?edit=-1#hero-form" class="adm-btn adm-btn--primary">+ Add product to Hero</a>
      <a href="../index.html" target="_blank" rel="noopener" class="adm-btn adm-btn--ghost">View website</a>
    </div>
  </div>
</div>

<?php if ($editing !== null): ?>
<div class="adm-card" id="hero-form">
  <h3 style="margin-top:0"><?php echo $editIdx === -1 ? 'Add a product to the Hero slider' : 'Edit “' . e($editing['name']) . '”'; ?></h3>
  <form method="post" enctype="multipart/form-data" class="adm-form">
    <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>" />
    <input type="hidden" name="action" value="save" />
    <input type="hidden" name="idx" value="<?php echo $editIdx; ?>" />
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px">
      <label>Link to product (opens when clicked)
        <select name="productId" id="heroProduct">
          <option value="">— No link —</option>
          <?php foreach ($products as $p): if (empty($p['id'])) continue; ?>
            <option value="<?php echo e($p['id']); ?>" data-name="<?php echo e($p['name'] ?? ''); ?>" data-price="<?php echo e($p['offerPrice'] ?? ($p['salePrice'] ?? '')); ?>" data-mrp="<?php echo e($p['mrp'] ?? ''); ?>" data-size="<?php echo e($p['size'] ?? ''); ?>"
              <?php echo ($editing['productId'] ?? '') === $p['id'] ? 'selected' : ''; ?>><?php echo e($p['name'] ?? $p['id']); ?><?php echo productIsActive($p) ? '' : ' (hidden)'; ?></option>
          <?php endforeach; ?>
        </select>
        <small>Choosing a product fills in its name and prices.</small>
      </label>
      <label>Name shown<input type="text" name="name" id="heroName" value="<?php echo e($editing['name']); ?>" required /></label>
      <label>Small label above the name<input type="text" name="label" id="heroLabel" value="<?php echo e($editing['label']); ?>" placeholder="e.g. Face Serum • 15 ml" /></label>
      <label>Price shown (₹)<input type="number" step="0.01" min="0" name="price" id="heroPrice" value="<?php echo e($editing['price']); ?>" required /></label>
      <label>MRP / crossed-out price (₹)<input type="number" step="0.01" min="0" name="mrp" id="heroMrp" value="<?php echo e($editing['mrp']); ?>" /></label>
    </div>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px;margin-top:14px">
      <label>Product image (PNG with transparent background works best)
        <input type="file" name="cutout_file" accept="image/png,image/webp,image/jpeg" />
        <?php if (!empty($editing['cutout'])): ?><img src="../<?php echo e($editing['cutout']); ?>" alt="" style="height:90px;margin-top:8px;object-fit:contain;background:#f6efe2;border-radius:10px" /><?php endif; ?>
      </label>
      <label>Card background image (optional)
        <input type="file" name="bg_file" accept="image/png,image/webp,image/jpeg" />
        <?php if (!empty($editing['cardBg'])): ?><img src="../<?php echo e($editing['cardBg']); ?>" alt="" style="height:90px;margin-top:8px;object-fit:cover;border-radius:10px" /><?php endif; ?>
      </label>
    </div>
    <div style="display:flex;gap:10px;margin-top:16px">
      <button type="submit" class="adm-btn adm-btn--primary">Save</button>
      <a href="hero.php" class="adm-btn adm-btn--ghost">Cancel</a>
    </div>
  </form>
</div>
<script>
(function () {
  var sel = document.getElementById('heroProduct'); if (!sel) return;
  sel.addEventListener('change', function () {
    var o = sel.options[sel.selectedIndex]; if (!o || !o.value) return;
    var set = function (id, v) { var el = document.getElementById(id); if (el && v !== undefined && v !== '') el.value = v; };
    set('heroName', o.dataset.name); set('heroPrice', o.dataset.price); set('heroMrp', o.dataset.mrp);
    var lab = document.getElementById('heroLabel'); if (lab && !lab.value && o.dataset.size) lab.value = o.dataset.size;
  });
})();
</script>
<?php endif; ?>

<div class="adm-card">
  <div style="overflow-x:auto">
  <table class="adm-table" style="width:100%">
    <thead><tr><th>#</th><th>Image</th><th>Product</th><th>Price</th><th>Status</th><th style="text-align:right">Actions</th></tr></thead>
    <tbody>
    <?php foreach ($slides as $k => $s):
        $pHidden = !empty($s['productId']) && isset($byId[$s['productId']]) && !productIsActive($byId[$s['productId']]);
        $live = !empty($s['enabled']) && !$pHidden; ?>
      <tr style="<?php echo $live ? '' : 'opacity:.55'; ?>">
        <td><?php echo $k + 1; ?></td>
        <td><img src="../<?php echo e($s['cutout'] ?? ''); ?>" alt="" style="width:54px;height:54px;object-fit:contain;background:#f6efe2;border-radius:10px" /></td>
        <td><b><?php echo e($s['name']); ?></b><br /><small style="color:#6b746f"><?php echo e($s['label'] ?? ''); ?></small></td>
        <td>₹<?php echo e(number_format((float)$s['price'], 2)); ?><?php if (!empty($s['mrp']) && $s['mrp'] > $s['price']): ?> <del style="color:#9aa19d">₹<?php echo e(number_format((float)$s['mrp'], 2)); ?></del><?php endif; ?></td>
        <td><?php if ($pHidden): ?><span class="ax-chip ax-chip--hidden">Product hidden</span><?php else: ?><span class="ax-chip <?php echo !empty($s['enabled']) ? 'ax-chip--visible' : 'ax-chip--hidden'; ?>"><?php echo !empty($s['enabled']) ? 'Shown' : 'Hidden'; ?></span><?php endif; ?></td>
        <td style="text-align:right;white-space:nowrap">
          <?php foreach ([['up', '↑'], ['down', '↓'], ['toggle', !empty($s['enabled']) ? 'Hide' : 'Show']] as [$act, $lbl]): ?>
            <form method="post" style="display:inline"><input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>" /><input type="hidden" name="action" value="<?php echo $act; ?>" /><input type="hidden" name="idx" value="<?php echo $k; ?>" /><button type="submit" class="adm-btn adm-btn--ghost adm-btn--sm"><?php echo $lbl; ?></button></form>
          <?php endforeach; ?>
          <a href="hero.php?edit=<?php echo $k; ?>#hero-form" class="adm-btn adm-btn--ghost adm-btn--sm">Edit</a>
          <form method="post" style="display:inline" onsubmit="return confirm('Remove this product from the Hero slider?');"><input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>" /><input type="hidden" name="action" value="delete" /><input type="hidden" name="idx" value="<?php echo $k; ?>" /><button type="submit" class="adm-btn adm-btn--ghost adm-btn--sm" style="color:#b42318">Remove</button></form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <form method="post" style="margin-top:14px" onsubmit="return confirm('Reset the Hero slider to the original 7 products?');">
    <input type="hidden" name="csrf_token" value="<?php echo e($csrf); ?>" /><input type="hidden" name="action" value="reset" />
    <button type="submit" class="adm-btn adm-btn--ghost adm-btn--sm">Reset to original 7 products</button>
  </form>
</div>
<?php renderMainAdminFooter(); ?>
