<?php
/**
 * ============================================================================
 * FIRST ORDER OFFER — Main Admin (separate from Offers & Coupons)
 * Discount for a logged-in customer's FIRST paid order. Turn on/off, change %,
 * choose "each product" or "whole order", optional minimum and maximum.
 * ============================================================================
 */
require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/../backend/lib/first_order.php';
$admin = requireMainAdminPage();

$cfg = loadFirstOrderOffer();
$msg = '';
$err = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $err = 'Security check failed. Please reload the page and try again.';
    } else {
        if (($_POST['action'] ?? '') === 'toggle') {
            // One-click ON / OFF (keeps every other setting as it is)
            $cfg['enabled'] = ($_POST['to'] ?? '') === 'on';
            saveFirstOrderOffer($cfg);
            $cfg = loadFirstOrderOffer();
            $msg = 'The first-order offer is now ' . ($cfg['enabled'] ? 'ON — new customers get the discount.' : 'OFF — no customer gets the discount.');
        } else {
        $pct = (float)($_POST['percent'] ?? 10);
        if ($pct <= 0 || $pct > 90) {
            $err = 'Discount must be between 1% and 90%.';
        } else {
            $cfg = [
                'enabled' => !empty($_POST['enabled']),
                'name' => trim((string)($_POST['name'] ?? '')) ?: firstOrderDefaults()['name'],
                'percent' => round($pct, 2),
                'mode' => ($_POST['mode'] ?? '') === 'order_total' ? 'order_total' : 'per_product',
                'stackWithOffers' => !empty($_POST['stackWithOffers']),
                'minOrder' => max(0, round((float)($_POST['minOrder'] ?? 0), 2)),
                'maxDiscount' => max(0, round((float)($_POST['maxDiscount'] ?? 0), 2)),
                'message' => trim((string)($_POST['message'] ?? '')),
                // Part 2 appendix 2
                'code' => strtoupper(preg_replace('/[^A-Za-z0-9_-]/', '', (string)($_POST['code'] ?? ''))) ?: 'WELCOME10',
                'startAt' => trim((string)($_POST['startAt'] ?? '')),
                'endAt' => !empty($_POST['noExpiry']) ? '' : trim((string)($_POST['endAt'] ?? '')),
                'categoryIds' => array_values(array_filter(array_map('strval', (array)($_POST['categoryIds'] ?? [])))),
                'excludeProductIds' => array_values(array_filter(array_map('strval', (array)($_POST['excludeProductIds'] ?? [])))),
                'showBadge' => !empty($_POST['showBadge']),
            ];
            saveFirstOrderOffer($cfg);
            $cfg = loadFirstOrderOffer();
            $msg = 'Saved. The first-order offer is now ' . ($cfg['enabled'] ? 'ON' : 'OFF') . ' on the website.';
        }
        }
    }
}

$allCats = (array)getStorage('categories', []);
$allProducts = array_values(array_filter((array)getStorage('products', []), fn($p) => !isset($p['active']) || $p['active'] !== false));
/* Example for the help box */
$ex = 500.0;
$exAfter = round($ex - $ex * $cfg['percent'] / 100, 2);

renderMainAdminHeader('First Order Offer', 'first_order', $admin);
?>
<?php if ($msg): ?><div class="adm-alert adm-alert--ok" role="status"><?php echo e($msg); ?></div><?php endif; ?>
<?php if ($err): ?><div class="adm-alert adm-alert--err" role="alert"><?php echo e($err); ?></div><?php endif; ?>

<div class="adm-card" style="border-left:5px solid <?php echo $cfg['enabled'] ? '#16a34a' : '#9ca3af'; ?>">
  <div style="display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap">
  <h2 style="margin:0 0 6px">First Order Offer — <?php echo $cfg['enabled'] ? '<span style="color:#16a34a">ON</span>' : '<span style="color:#6b7280">OFF</span>'; ?></h2>
  <form method="post" style="margin:0">
    <input type="hidden" name="csrf_token" value="<?php echo e(getCsrfToken()); ?>" />
    <input type="hidden" name="action" value="toggle" />
    <input type="hidden" name="to" value="<?php echo $cfg['enabled'] ? 'off' : 'on'; ?>" />
    <?php if ($cfg['enabled']): ?>
      <button type="submit" class="adm-btn" style="background:#b42318;color:#fff;border:0;padding:10px 22px;font-weight:700" onclick="return confirm('Turn OFF the first-order offer? New customers will pay the normal price.');">Turn OFF offer</button>
    <?php else: ?>
      <button type="submit" class="adm-btn" style="background:#16a34a;color:#fff;border:0;padding:10px 22px;font-weight:700">Turn ON offer</button>
    <?php endif; ?>
  </form>
  </div>
  <p style="margin:0;color:#5b6b63;max-width:760px">A customer who logs in and has <b>never had a paid order</b> gets this discount on their first order — on any number of products.
    This offer is separate from <a href="offers.php">Offers &amp; Coupons</a>; it is applied after them and does not change them.</p>
</div>

<div class="adm-card">
  <form method="post" class="adm-form">
    <input type="hidden" name="csrf_token" value="<?php echo e(getCsrfToken()); ?>" />
    <label style="display:flex;align-items:center;gap:10px;font-weight:700;margin-bottom:16px">
      <input type="checkbox" name="enabled" value="1" <?php echo $cfg['enabled'] ? 'checked' : ''; ?> style="width:20px;height:20px" />
      <?php echo $cfg['enabled'] ? 'Offer is ON — untick and Save to turn it OFF' : 'Offer is OFF — tick and Save to turn it ON'; ?>
    </label>

    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:14px">
      <label>Offer name (shown at checkout)<input class="adm-input" type="text" name="name" value="<?php echo e($cfg['name']); ?>" /></label>
      <label>Discount %<input class="adm-input" type="number" name="percent" min="1" max="90" step="0.5" value="<?php echo e((string)$cfg['percent']); ?>" required /></label>
      <label>Minimum order (₹, 0 = none)<input class="adm-input" type="number" name="minOrder" min="0" step="1" value="<?php echo e((string)$cfg['minOrder']); ?>" /></label>
      <label>Maximum discount (₹, 0 = no limit)<input class="adm-input" type="number" name="maxDiscount" min="0" step="1" value="<?php echo e((string)$cfg['maxDiscount']); ?>" /></label>
      <label>Welcome code (shown to the customer, applied automatically)<input class="adm-input" type="text" name="code" maxlength="20" value="<?php echo e($cfg['code']); ?>" style="text-transform:uppercase" /></label>
      <label>Starts (India time, empty = now)<input class="adm-input" type="datetime-local" name="startAt" value="<?php echo e($cfg['startAt']); ?>" /></label>
      <label>Ends (India time)<input class="adm-input" type="datetime-local" name="endAt" value="<?php echo e($cfg['endAt']); ?>" />
        <span style="display:flex;gap:8px;align-items:center;margin-top:6px;font-weight:500"><input type="checkbox" name="noExpiry" value="1" <?php echo $cfg['endAt'] === '' ? 'checked' : ''; ?> /> No end date (permanent first-order offer)</span></label>
    </div>

    <fieldset style="margin-top:18px;border:1px solid #e5e7eb;border-radius:12px;padding:12px 16px">
      <legend style="font-weight:700;padding:0 6px">Eligible products</legend>
      <p style="margin:0 0 8px;color:#5b6b63;font-size:13px">Tick categories to limit the offer to them. Leave all unticked for every product.</p>
      <div style="display:flex;flex-wrap:wrap;gap:8px 16px">
        <?php foreach ($allCats as $c): ?>
          <label style="display:flex;gap:6px;align-items:center;font-weight:500"><input type="checkbox" name="categoryIds[]" value="<?php echo e($c['id']); ?>" <?php echo in_array($c['id'], $cfg['categoryIds'], true) ? 'checked' : ''; ?> /> <?php echo e($c['name']); ?></label>
        <?php endforeach; ?>
      </div>
      <label style="display:block;margin-top:12px">Never give it on these products (optional)
        <select class="adm-input" name="excludeProductIds[]" multiple size="5" style="height:auto">
          <?php foreach ($allProducts as $p): ?>
            <option value="<?php echo e($p['id']); ?>" <?php echo in_array($p['id'], $cfg['excludeProductIds'], true) ? 'selected' : ''; ?>><?php echo e($p['name']); ?></option>
          <?php endforeach; ?>
        </select>
        <small style="color:#5b6b63">Hold Ctrl (Cmd on Mac) to select more than one.</small>
      </label>
    </fieldset>

    <label style="display:flex;gap:10px;align-items:center;margin-top:14px">
      <input type="checkbox" name="showBadge" value="1" <?php echo $cfg['showBadge'] ? 'checked' : ''; ?> />
      Show the rounded "Welcome offer" badge next to prices (only eligible, logged-in first-order customers see it)
    </label>

    <fieldset style="margin-top:18px;border:1px solid #e5e7eb;border-radius:12px;padding:12px 16px">
      <legend style="font-weight:700;padding:0 6px">How the discount is given</legend>
      <label style="display:flex;gap:10px;align-items:flex-start;margin:6px 0">
        <input type="radio" name="mode" value="per_product" <?php echo $cfg['mode'] === 'per_product' ? 'checked' : ''; ?> />
        <span><b>On each product</b> — every product's price is reduced by the %. Example: a ₹<?php echo number_format($ex); ?> product becomes ₹<?php echo number_format($exAfter, 2); ?>.</span>
      </label>
      <label style="display:flex;gap:10px;align-items:flex-start;margin:6px 0">
        <input type="radio" name="mode" value="order_total" <?php echo $cfg['mode'] === 'order_total' ? 'checked' : ''; ?> />
        <span><b>On the whole order</b> — the % is taken off the products total once at checkout.</span>
      </label>
    </fieldset>

    <label style="display:flex;gap:10px;align-items:center;margin-top:14px">
      <input type="checkbox" name="stackWithOffers" value="1" <?php echo $cfg['stackWithOffers'] ? 'checked' : ''; ?> />
      Also give it on products that already have another offer (if unticked, those products are skipped)
    </label>

    <label style="display:block;margin-top:14px">Message for the customer (optional)
      <input class="adm-input" type="text" name="message" value="<?php echo e($cfg['message']); ?>" />
    </label>

    <div style="margin-top:18px"><button type="submit" class="adm-btn adm-btn--primary">Save</button></div>
  </form>
</div>

<div class="adm-card">
  <h3 style="margin-top:0">How it works</h3>
  <ul style="margin:0;padding-left:20px;line-height:1.7">
    <li>Only for customers who are <b>logged in</b> and have <b>no paid order</b> yet (checked by account id and email).</li>
    <li>After their first order is paid, the offer no longer applies to that customer.</li>
    <li>The price is calculated on the server at checkout and payment, so it cannot be changed from the browser.</li>
    <li>A first visit is not proof of a first order: visitors who are not logged in never see the welcome badge.</li>
    <li>While one checkout with the welcome discount waits for payment, a second checkout cannot use it. A failed or cancelled payment releases it immediately; an unpaid checkout releases it after 20 minutes.</li>
    <li>The discount is shown as a separate line in the checkout summary and saved on the order (Orders → price breakdown).</li>
  </ul>
</div>
<?php renderMainAdminFooter(); ?>
