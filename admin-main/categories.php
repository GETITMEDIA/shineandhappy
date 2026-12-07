<?php
require_once __DIR__ . '/includes/layout.php';
$admin = requireMainAdminPage();

$categories = getStorage('categories', []);
if (empty($categories)) {
    $categories = readJsonLocked(LEGACY_DATA_DIR . '/categories.json', []);
}
$products = getStorage('products', []);

// Compute live product counts per category
$prodCountByCat = [];
foreach ($products as $p) {
    $cName = strtolower(trim($p['categoryName'] ?? ($p['category'] ?? '')));
    $cId = strtolower(trim($p['categoryId'] ?? ''));
    if ($cName !== '') {
        $prodCountByCat[$cName] = ($prodCountByCat[$cName] ?? 0) + 1;
    }
    if ($cId !== '') {
        $prodCountByCat[$cId] = ($prodCountByCat[$cId] ?? 0) + 1;
    }
}

$msg = '';
$err = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $err = 'Invalid CSRF token.';
    } else {
        $action = $_POST['action'] ?? '';
        if ($action === 'delete') {
            $delId = trim($_POST['category_id'] ?? '');
            $categories = array_values(array_filter($categories, fn($c) => ($c['id'] ?? '') !== $delId));
            saveStorage('categories', $categories);
            $msg = "Category {$delId} deleted.";
        } elseif ($action === 'save') {
            $catId = trim($_POST['category_id'] ?? '');
            $name = trim($_POST['name'] ?? '');
            $shortName = trim($_POST['shortName'] ?? $name);
            $description = trim($_POST['description'] ?? '');
            $bannerImage = trim($_POST['existing_banner'] ?? '');
            $thumbnail = trim($_POST['existing_thumbnail'] ?? '');

            if (!empty($_FILES['banner_file']) && $_FILES['banner_file']['error'] !== UPLOAD_ERR_NO_FILE) {
                $up = handleSecureImageUpload($_FILES['banner_file'], 'banner', 'cat_banner');
                if ($up['ok']) {
                    $bannerImage = $up['relativePath'];
                } else {
                    $err = $up['error'];
                }
            }
            if (!empty($_FILES['thumb_file']) && $_FILES['thumb_file']['error'] !== UPLOAD_ERR_NO_FILE) {
                $up = handleSecureImageUpload($_FILES['thumb_file'], 'products', 'cat_thumb');
                if ($up['ok']) {
                    $thumbnail = $up['relativePath'];
                } else {
                    $err = $up['error'];
                }
            }

            if ($err === '' && $name !== '') {
                $found = false;
                foreach ($categories as &$c) {
                    if ($catId !== '' && ($c['id'] ?? '') === $catId) {
                        $c['name'] = $name;
                        $c['shortName'] = $shortName;
                        $c['description'] = $description;
                        if ($bannerImage !== '') $c['bannerImage'] = $bannerImage;
                        if ($thumbnail !== '') $c['thumbnail'] = $thumbnail;
                        $found = true;
                        break;
                    }
                }
                unset($c);

                if (!$found) {
                    $num = count($categories) + 1;
                    $slug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $name));
                    $newId = 'cat-' . $num;
                    $categories[] = [
                        'id' => $newId,
                        'number' => $num,
                        'slug' => $slug,
                        'folderName' => $name,
                        'name' => $name,
                        'shortName' => $shortName,
                        'bannerImage' => $bannerImage ?: 'image/banner/Minimalist Sunscreen Flat Lay_04.webp',
                        'thumbnail' => $thumbnail ?: 'image/Soap/6.webp',
                        'description' => $description,
                        'htmlPage' => "category/category-{$num}.html",
                        'phpPage' => "category/category-{$num}.php",
                        'productCount' => 0,
                    ];
                    $msg = "Category '{$name}' created successfully.";
                } else {
                    $msg = "Category '{$name}' updated successfully.";
                }
                saveStorage('categories', $categories);
            } elseif ($err === '') {
                $err = 'Category name is required.';
            }
        }
    }
}

$editCategory = null;
if (isset($_GET['edit'])) {
    foreach ($categories as $c) {
        if (($c['id'] ?? '') === $_GET['edit']) {
            $editCategory = $c;
            break;
        }
    }
}

renderMainAdminHeader('Category Management', 'categories', $admin);
?>
<?php if ($msg): ?><div class="adm-alert adm-alert--ok"><?php echo e($msg); ?></div><?php endif; ?>
<?php if ($err): ?><div class="adm-alert adm-alert--err"><?php echo e($err); ?></div><?php endif; ?>

<div class="adm-card">
  <h2><?php echo $editCategory ? 'Edit Category: ' . e($editCategory['name']) : 'Add New Category'; ?></h2>
  <form method="post" enctype="multipart/form-data" action="categories.php">
    <input type="hidden" name="csrf_token" value="<?php echo e(getCsrfToken()); ?>" />
    <input type="hidden" name="action" value="save" />
    <input type="hidden" name="category_id" value="<?php echo e($editCategory['id'] ?? ''); ?>" />
    <input type="hidden" name="existing_banner" value="<?php echo e($editCategory['bannerImage'] ?? ''); ?>" />
    <input type="hidden" name="existing_thumbnail" value="<?php echo e($editCategory['thumbnail'] ?? ''); ?>" />
    <div class="adm-form-grid">
      <div class="adm-field">
        <label>Category Name *</label>
        <input class="adm-input" type="text" name="name" required value="<?php echo e($editCategory['name'] ?? ''); ?>" placeholder="e.g. Body Butter Collection" />
      </div>
      <div class="adm-field">
        <label>Short Name / Display Tag</label>
        <input class="adm-input" type="text" name="shortName" value="<?php echo e($editCategory['shortName'] ?? ''); ?>" placeholder="e.g. Body Butter" />
      </div>
      <div class="adm-field">
        <label>Upload Banner Image (Optional)</label>
        <input class="adm-input" type="file" name="banner_file" accept="image/jpeg,image/png,image/webp" />
      </div>
      <div class="adm-field">
        <label>Upload Thumbnail Image (Optional)</label>
        <input class="adm-input" type="file" name="thumb_file" accept="image/jpeg,image/png,image/webp" />
      </div>
    </div>
    <div class="adm-field" style="margin-top:1rem;">
      <label>Category Description</label>
      <textarea class="adm-textarea" name="description" rows="3"><?php echo e($editCategory['description'] ?? ''); ?></textarea>
    </div>
    <div style="margin-top:1rem;display:flex;gap:0.65rem;">
      <button type="submit" class="adm-btn adm-btn--primary"><?php echo $editCategory ? 'Update Category' : 'Add Category'; ?></button>
      <?php if ($editCategory): ?><a href="categories.php" class="adm-btn adm-btn--ghost">Cancel Edit</a><?php endif; ?>
    </div>
  </form>
</div>

<div class="adm-card">
  <h2>All Categories (<?php echo count($categories); ?>)</h2>
  <div class="adm-table-wrap">
    <table class="adm-table">
      <thead>
        <tr>
          <th>Thumbnail</th>
          <th>ID</th>
          <th>Category Name</th>
          <th>Short Name</th>
          <th>Products</th>
          <th>Description</th>
          <th>Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php if (empty($categories)): ?>
          <tr><td colspan="7" style="color:#655d69;">No categories found.</td></tr>
        <?php else: foreach ($categories as $cat):
          $cid = $cat['id'] ?? '';
          $cnameLower = strtolower(trim($cat['name'] ?? ''));
          $pCount = $prodCountByCat[$cnameLower] ?? ($prodCountByCat[strtolower($cid)] ?? 0);
        ?>
          <tr>
            <td>
              <?php if (!empty($cat['thumbnail'])): ?>
                <img src="../<?php echo e($cat['thumbnail']); ?>" alt="" class="adm-thumb" />
              <?php endif; ?>
            </td>
            <td><code><?php echo e($cid); ?></code></td>
            <td><strong><?php echo e($cat['name'] ?? ''); ?></strong></td>
            <td><?php echo e($cat['shortName'] ?? ''); ?></td>
            <td><span class="adm-pill"><?php echo $pCount; ?> products</span></td>
            <td><small style="color:#655d69;display:block;max-width:320px;"><?php echo e(substr($cat['description'] ?? '', 0, 90) . (strlen($cat['description'] ?? '') > 90 ? '…' : '')); ?></small></td>
            <td>
              <div style="display:flex;gap:0.4rem;align-items:center;">
                <a href="categories.php?edit=<?php echo urlencode($cid); ?>" class="adm-btn adm-btn--ghost" style="padding:0.35rem 0.65rem;">Edit</a>
                <form method="post" action="categories.php" onsubmit="return confirm('Are you sure you want to delete category <?php echo e($cat['name']); ?>?');" style="display:inline;">
                  <input type="hidden" name="csrf_token" value="<?php echo e(getCsrfToken()); ?>" />
                  <input type="hidden" name="action" value="delete" />
                  <input type="hidden" name="category_id" value="<?php echo e($cid); ?>" />
                  <button type="submit" class="adm-btn adm-btn--danger" style="padding:0.35rem 0.65rem;">Delete</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php renderMainAdminFooter(); ?>