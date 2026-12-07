<?php
/**
 * REVIEW MANAGEMENT — Main Admin
 * Pending / Approved / Hidden / Rejected / Delete with a moderation reason.
 * Rule: hide only spam, abuse, privacy violations or off-topic content — never genuine negative feedback.
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/../backend/lib/reviews.php';
$admin = requireMainAdminPage();

$flash = $_SESSION['reviews_flash'] ?? null;
unset($_SESSION['reviews_flash']);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $_SESSION['reviews_flash'] = ['err', 'Invalid security token. Please try again.'];
    } else {
        $id = (string)($_POST['id'] ?? '');
        $act = (string)($_POST['act'] ?? '');
        $reason = trim((string)($_POST['reason'] ?? ''));
        $list = reviewsLoad();
        $map = ['approve' => 'approved', 'hide' => 'hidden', 'reject' => 'rejected', 'pending' => 'pending'];
        $pids = array_column((array)getStorage('products', []), 'name', 'id');
        foreach ($list as $i => $r) {
            if (($r['id'] ?? '') !== $id) continue;
            // Part 2 review system: photos, homepage feature, reply and product link are saved with every action
            if ($act !== 'delete') {
                $by = $admin['email'] ?? 'admin';
                $okPhotos = array_map('intval', (array)($_POST['photoOk'] ?? []));
                foreach ((array)($list[$i]['photos'] ?? []) as $pi => $ph) {
                    $new = in_array($pi, $okPhotos, true) ? 'approved' : ($act === 'approve' || ($ph['status'] ?? '') === 'approved' ? 'rejected' : ($ph['status'] ?? 'pending'));
                    if (($ph['status'] ?? 'pending') !== $new) {
                        $list[$i]['photos'][$pi]['status'] = $new;
                        $list[$i]['history'][] = ['at' => date('c'), 'by' => $by, 'action' => 'photo ' . ($pi + 1) . ' ' . $new];
                    }
                }
                $feat = !empty($_POST['featured']);
                if ($feat !== !empty($list[$i]['featured'])) { $list[$i]['featured'] = $feat; $list[$i]['history'][] = ['at' => date('c'), 'by' => $by, 'action' => $feat ? 'featured on homepage' : 'removed from homepage']; }
                $reply = mb_substr(trim(strip_tags((string)($_POST['reply'] ?? ''))), 0, 600);
                if ($reply !== (string)($list[$i]['reply'] ?? '')) { $list[$i]['reply'] = $reply; $list[$i]['history'][] = ['at' => date('c'), 'by' => $by, 'action' => $reply === '' ? 'reply removed' : 'replied']; }
                $lp = preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($_POST['productId'] ?? ''));
                if (isset($_POST['productId']) && $lp !== (string)($list[$i]['productId'] ?? '') && ($lp === '' || isset($pids[$lp]))) {
                    $list[$i]['productId'] = $lp;
                    if ($lp !== '') $list[$i]['product'] = $pids[$lp];
                    $list[$i]['history'][] = ['at' => date('c'), 'by' => $by, 'action' => 'linked to product ' . ($lp ?: '(none)')];
                }
                if ($act === 'save') { $_SESSION['reviews_flash'] = ['ok', 'Changes saved.']; reviewsSave($list); break; }
            }
            if ($act === 'delete') {
                if ($reason === '') { $_SESSION['reviews_flash'] = ['err', 'Please enter a reason before deleting a review.']; break; }
                $log = getStorage('reviews_deleted', []);
                $log[] = ['review' => $r, 'reason' => $reason, 'by' => $admin['email'] ?? 'admin', 'at' => date('c')];
                saveStorage('reviews_deleted', $log);
                array_splice($list, $i, 1);
                $_SESSION['reviews_flash'] = ['ok', 'Review deleted (kept in the deletion log with your reason).'];
            } elseif (isset($map[$act])) {
                if (in_array($act, ['hide', 'reject'], true) && $reason === '') { $_SESSION['reviews_flash'] = ['err', 'Please choose or enter a moderation reason.']; break; }
                $list[$i]['status'] = $map[$act];
                $list[$i]['moderationReason'] = $reason;
                $list[$i]['history'][] = ['at' => date('c'), 'by' => $admin['email'] ?? 'admin', 'action' => $map[$act], 'reason' => $reason];
                $_SESSION['reviews_flash'] = ['ok', 'Review marked as ' . $map[$act] . '.'];
            }
            reviewsSave($list);
            break;
        }
    }
    header('Location: reviews.php?status=' . urlencode((string)($_GET['status'] ?? 'all')));
    exit;
}

$list = reviewsLoad();
usort($list, fn($a, $b) => strcmp((string)($b['createdAt'] ?? ''), (string)($a['createdAt'] ?? '')));
$counts = ['all' => count($list), 'pending' => 0, 'approved' => 0, 'hidden' => 0, 'rejected' => 0];
foreach ($list as $r) { $s = $r['status'] ?? 'pending'; if (isset($counts[$s])) $counts[$s]++; }
$filter = (string)($_GET['status'] ?? 'all');
if (!isset($counts[$filter])) $filter = 'all';
$fProduct = (string)($_GET['product'] ?? '');
$fRating = (string)($_GET['rating'] ?? '');
$productsAll = (array)getStorage('products', []);
$sum = reviewsSummary();

renderMainAdminHeader('Customer Reviews', 'reviews', $admin);
?>
<?php if ($flash): ?><div class="adm-alert adm-alert--<?php echo $flash[0] === 'ok' ? 'ok' : 'err'; ?>"><?php echo e($flash[1]); ?></div><?php endif; ?>
<div class="adm-card">
  <h2>Customer Reviews</h2>
  <p style="color:#655d69;margin-top:-.3rem">Only <b>Approved</b> reviews appear on the website. Hide or reject only spam, abuse, privacy violations or off-topic content — never a genuine review just because the rating is low. “Verified Purchase” is set automatically when the product is in the customer’s delivered order.</p>
  <div style="display:flex;flex-wrap:wrap;gap:.5rem;margin:.8rem 0 1rem">
    <?php foreach ($counts as $k => $n): ?>
      <a href="reviews.php?status=<?php echo e($k); ?>" class="adm-btn <?php echo $filter === $k ? 'adm-btn--primary' : 'adm-btn--ghost'; ?> adm-btn--sm"><?php echo e(ucfirst($k)); ?> (<?php echo $n; ?>)</a>
    <?php endforeach; ?>
  </div>
  <div style="display:flex;flex-wrap:wrap;gap:.6rem;align-items:center;margin-bottom:.8rem">
    <input class="adm-input" type="search" placeholder="Search name, product or text…" data-adm-table-search=".adm-table" style="max-width:300px" />
    <form method="get" action="reviews.php" style="display:flex;gap:.5rem;flex-wrap:wrap;margin:0">
      <input type="hidden" name="status" value="<?php echo e($filter); ?>" />
      <select class="adm-input" name="product" onchange="this.form.submit()" style="max-width:240px"><option value="">All products</option><option value="_none" <?php echo $fProduct === '_none' ? 'selected' : ''; ?>>Not linked to a product</option><?php foreach ($productsAll as $pp): ?><option value="<?php echo e($pp['id']); ?>" <?php echo $fProduct === $pp['id'] ? 'selected' : ''; ?>><?php echo e($pp['name']); ?></option><?php endforeach; ?></select>
      <select class="adm-input" name="rating" onchange="this.form.submit()"><option value="">Any rating</option><?php foreach (['5', '4', '3', '2', '1', 'none'] as $rv): ?><option value="<?php echo $rv; ?>" <?php echo $fRating === $rv ? 'selected' : ''; ?>><?php echo $rv === 'none' ? 'No stars' : $rv . ' ★'; ?></option><?php endforeach; ?></select>
    </form>
    <span style="color:#5b6b63;font-size:13px">Website rating: <b><?php echo $sum['overall']['avg'] !== null ? number_format($sum['overall']['avg'], 1) . ' / 5' : 'no star ratings yet'; ?></b> from <?php echo (int)$sum['overall']['rated']; ?> rated · <?php echo (int)$sum['overall']['approved']; ?> approved reviews</span>
  </div>
  <div class="adm-table-wrap">
    <table class="adm-table">
      <thead><tr><th>Date</th><th>Customer</th><th>Product</th><th>Rating</th><th>Review</th><th>Status</th><th>Moderation</th></tr></thead>
      <tbody>
      <?php $shown = 0; foreach ($list as $r): if ($filter !== 'all' && ($r['status'] ?? '') !== $filter) continue;
        if ($fProduct === '_none' && ($r['productId'] ?? '') !== '') continue;
        if ($fProduct !== '' && $fProduct !== '_none' && ($r['productId'] ?? '') !== $fProduct) continue;
        if ($fRating === 'none' && ($r['rating'] ?? null) !== null) continue;
        if ($fRating !== '' && $fRating !== 'none' && (int)($r['rating'] ?? 0) !== (int)$fRating) continue;
        $shown++; ?>
        <tr>
          <td><small><?php echo e(substr((string)($r['createdAt'] ?? ''), 0, 10)); ?></small></td>
          <td><strong><?php echo e($r['name'] ?? ''); ?></strong><br><small><?php echo e($r['customerId'] ?: ($r['source'] ?? '')); ?></small><?php if (!empty($r['verified'])): ?><br><span class="adm-pill adm-pill--delivered">Verified Purchase</span><?php endif; ?></td>
          <td><?php echo e($r['product'] ?? ''); ?><?php if (($r['productId'] ?? '') === ''): ?><br><small style="color:#8a5a12">Not linked — choose the product below so it shows on that product's page</small><?php endif; ?></td>
          <td><?php echo $r['rating'] === null ? '—' : str_repeat('★', intval($r['rating'])) . str_repeat('☆', 5 - intval($r['rating'])); ?></td>
          <td style="max-width:360px"><?php if (!empty($r['title'])): ?><b><?php echo e($r['title']); ?></b><br><?php endif; ?><?php echo nl2br(e($r['text'] ?? '')); ?><?php if (!empty($r['photo']) && empty($r['photos'])): ?><br><a href="../api/review-photo.php?id=<?php echo rawurlencode($r['id']); ?>&amp;n=-1" target="_blank" rel="noopener">View photo</a><?php endif; ?>
            <?php if (!empty($r['orderRef'])): ?><br><small>Purchase proof: delivered order <a href="orders.php?q=<?php echo rawurlencode($r['orderRef']); ?>"><?php echo e($r['orderRef']); ?></a></small><?php elseif (($r['source'] ?? '') === 'Website'): ?><br><small style="color:#8a5a12">No delivered order found for this product — not marked Verified Buyer</small><?php endif; ?>
            <?php if (!empty($r['history'])): ?><details style="margin-top:.4rem"><summary style="cursor:pointer;font-size:12px;color:#5b6b63">Moderation log (<?php echo count($r['history']); ?>)</summary><ul style="margin:.3rem 0 0;padding-left:1rem;font-size:12px;color:#5b6b63"><?php foreach ($r['history'] as $h): ?><li><?php echo e(substr((string)($h['at'] ?? ''), 0, 16)); ?> · <?php echo e($h['by'] ?? ''); ?> · <?php echo e($h['action'] ?? ''); ?><?php echo !empty($h['reason']) ? ' — ' . e($h['reason']) : ''; ?></li><?php endforeach; ?></ul></details><?php endif; ?></td>
          <td><span class="adm-pill <?php echo ($r['status'] ?? '') === 'approved' ? 'adm-pill--delivered' : (($r['status'] ?? '') === 'pending' ? 'adm-pill--pending' : 'adm-pill--cancelled'); ?>"><?php echo e(ucfirst($r['status'] ?? 'pending')); ?></span><?php if (!empty($r['moderationReason'])): ?><br><small><?php echo e($r['moderationReason']); ?></small><?php endif; ?></td>
          <td>
            <form method="post" action="reviews.php?status=<?php echo e($filter); ?>" style="display:grid;gap:.35rem;min-width:200px">
              <input type="hidden" name="csrf_token" value="<?php echo e(getCsrfToken()); ?>" />
              <input type="hidden" name="id" value="<?php echo e($r['id']); ?>" />
              <?php if (!empty($r['photos'])): ?>
                <div class="rv-photos"><?php foreach ($r['photos'] as $pi => $ph): ?>
                  <label class="rv-photo"><a href="../api/review-photo.php?id=<?php echo rawurlencode($r['id']); ?>&amp;n=<?php echo $pi; ?>" target="_blank" rel="noopener"><img src="../api/review-photo.php?id=<?php echo rawurlencode($r['id']); ?>&amp;n=<?php echo $pi; ?>" alt="Photo <?php echo $pi + 1; ?>" loading="lazy" /></a>
                    <span><input type="checkbox" name="photoOk[]" value="<?php echo $pi; ?>" <?php echo ($ph['status'] ?? '') === 'approved' ? 'checked' : ''; ?> /> Approve photo <?php echo $pi + 1; ?> <small>(<?php echo e($ph['status'] ?? 'pending'); ?>)</small></span></label>
                <?php endforeach; ?></div>
              <?php endif; ?>
              <select class="adm-input" name="productId" title="Product this review belongs to"><option value="">Product: not linked</option><?php foreach ($productsAll as $pp): ?><option value="<?php echo e($pp['id']); ?>" <?php echo ($r['productId'] ?? '') === $pp['id'] ? 'selected' : ''; ?>><?php echo e($pp['name']); ?></option><?php endforeach; ?></select>
              <label style="display:flex;gap:.4rem;align-items:center;font-size:13px"><input type="checkbox" name="featured" value="1" <?php echo !empty($r['featured']) ? 'checked' : ''; ?> /> Feature on homepage</label>
              <textarea class="adm-input" name="reply" rows="2" maxlength="600" placeholder="Public reply from Shine &amp; Happy (optional)"><?php echo e($r['reply'] ?? ''); ?></textarea>
              <select class="adm-input" name="reason">
                <option value="">Reason (needed to hide / reject / delete)</option>
                <option>Spam or advertising</option>
                <option>Abusive or offensive language</option>
                <option>Privacy violation (personal details)</option>
                <option>Not about a Shine &amp; Happy product</option>
                <option>Duplicate review</option>
              </select>
              <div style="display:flex;flex-wrap:wrap;gap:.3rem">
                <button class="adm-btn adm-btn--primary adm-btn--sm" name="act" value="approve">Approve &amp; publish</button>
                <button class="adm-btn adm-btn--ghost adm-btn--sm" name="act" value="save">Save</button>
                <button class="adm-btn adm-btn--ghost adm-btn--sm" name="act" value="hide">Hide</button>
                <button class="adm-btn adm-btn--ghost adm-btn--sm" name="act" value="reject">Reject</button>
                <button class="adm-btn adm-btn--danger adm-btn--sm" name="act" value="delete" onclick="return confirm('Delete this review permanently? It will be kept in the deletion log.');">Delete</button>
              </div>
            </form>
          </td>
        </tr>
      <?php endforeach; if (!$shown): ?>
        <tr><td colspan="7" style="color:#655d69">No reviews in this list.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>
</div>
<style>
.rv-photos{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:.4rem}
.rv-photo{display:grid;gap:.25rem;font-size:12px}
.rv-photo img{width:100%;aspect-ratio:1;object-fit:cover;border-radius:8px;border:1px solid #e5e7eb}
</style>
<?php renderMainAdminFooter(); ?>
