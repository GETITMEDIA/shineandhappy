<?php
require_once __DIR__ . '/includes/layout.php';
$admin = requireMainAdminPage();

$defaultCampaign = [
    'campaignEnabled' => false,
    'introAnimationEnabled' => true,
    'promotionalPopupEnabled' => true,
    'fireworksEnabled' => true,
    'decorationsEnabled' => true,
    'backgroundEffectsEnabled' => true,
    'animationDuration' => 4,
    'popupDelay' => 2,
    'theme' => 'diwali',
    'heading' => 'Grand Diwali Festive Utsav',
    'subtitle' => 'Light Up Your Natural Glow with Herbal Pureness',
    'description' => 'Celebrate the Festival of Lights with handmade botanical skincare & haircare. Enjoy flat festive savings, complimentary herbal gifts, and express courier dispatch across India!',
    'discountDetails' => 'FLAT 35% OFF • CODE: DIWALI35',
    'ctaButtonText' => 'Shop Festive Specials',
    'productOrCategory' => 'all',
    'destinationLink' => 'index.html#bestsellers-section',
    'popupImage' => 'image/all_cat_banner/Serum_banner_01.webp',
    'backgroundImage' => '',
    'startDate' => date('Y-m-d\TH:i'),
    'endDate' => date('Y-m-d\TH:i', strtotime('+30 days')),
    'displayFrequency' => 'once_per_session',
    'priority' => 'high',
    'selectedProductId' => 'soap-herbal-veppalai'
];

$campaign = getStorage('festival_campaign', $defaultCampaign);
if (!is_array($campaign)) {
    $campaign = $defaultCampaign;
}

$products = getStorage('products', []);
$categories = getStorage('categories', []);

$msg = '';
$err = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!verifyCsrfToken($_POST['csrf_token'] ?? '')) {
        $err = 'Invalid security CSRF token. Please refresh and try again.';
    } else {
        $allowedThemes = ['diwali', 'christmas', 'new_year', 'pongal', 'custom'];
        $theme = trim($_POST['theme'] ?? 'diwali');
        if (!in_array($theme, $allowedThemes, true)) {
            $theme = 'diwali';
        }

        $allowedFrequencies = ['always', 'once_per_session', 'once_per_day'];
        $freq = trim($_POST['displayFrequency'] ?? 'once_per_session');
        if (!in_array($freq, $allowedFrequencies, true)) {
            $freq = 'once_per_session';
        }

        $updated = [
            'campaignEnabled' => !empty($_POST['campaignEnabled']),
            'introAnimationEnabled' => !empty($_POST['introAnimationEnabled']),
            'promotionalPopupEnabled' => !empty($_POST['promotionalPopupEnabled']),
            'fireworksEnabled' => !empty($_POST['fireworksEnabled']),
            'decorationsEnabled' => !empty($_POST['decorationsEnabled']),
            'backgroundEffectsEnabled' => !empty($_POST['backgroundEffectsEnabled']),
            'animationDuration' => max(1, min(15, intval($_POST['animationDuration'] ?? 4))),
            'popupDelay' => max(0, min(10, intval($_POST['popupDelay'] ?? 2))),
            'theme' => $theme,
            'heading' => trim($_POST['heading'] ?? 'Grand Festive Celebration'),
            'subtitle' => trim($_POST['subtitle'] ?? ''),
            'description' => trim($_POST['description'] ?? ''),
            'discountDetails' => trim($_POST['discountDetails'] ?? ''),
            'ctaButtonText' => trim($_POST['ctaButtonText'] ?? 'Shop Festive Specials'),
            'productOrCategory' => trim($_POST['productOrCategory'] ?? 'all'),
            'destinationLink' => trim($_POST['destinationLink'] ?? 'index.html#bestsellers-section'),
            'popupImage' => trim($_POST['popupImage'] ?? 'image/all_cat_banner/Serum_banner_01.webp'),
            'backgroundImage' => trim($_POST['backgroundImage'] ?? ''),
            'startDate' => trim($_POST['startDate'] ?? date('Y-m-d\TH:i')),
            'endDate' => trim($_POST['endDate'] ?? date('Y-m-d\TH:i', strtotime('+30 days'))),
            'displayFrequency' => $freq,
            'priority' => trim($_POST['priority'] ?? 'high'),
            'selectedProductId' => trim($_POST['selectedProductId'] ?? '')
        ];

        saveStorage('festival_campaign', $updated);

        // Sync fallback JSON file for frontend static access
        $syncPath = APP_ROOT . '/data/festival_campaign.json';
        @file_put_contents($syncPath, json_encode($updated, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        $campaign = $updated;
        $msg = 'Festival Campaign settings saved successfully! Live website will immediately reflect changes.';
    }
}

renderMainAdminHeader('Festival Campaigns & Animated Promotional Popup', 'campaigns', $admin);
?>

<link rel="stylesheet" href="../css/festival-celebration.css" />

<?php if ($msg): ?><div class="adm-alert adm-alert--ok"><?php echo e($msg); ?></div><?php endif; ?>
<?php if ($err): ?><div class="adm-alert adm-alert--err"><?php echo e($err); ?></div><?php endif; ?>

<!-- Campaign Master Status Banner -->
<div class="adm-card" style="border-left: 5px solid <?php echo !empty($campaign['campaignEnabled']) ? '#16a34a' : '#9ca3af'; ?>; display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:1.2rem;">
  <div>
    <div style="display:flex; align-items:center; gap:0.6rem; margin-bottom:0.35rem;">
      <span style="font-size:1.5rem;"><?php 
        $th = $campaign['theme'] ?? 'diwali';
        if ($th === 'diwali') echo '🪔';
        elseif ($th === 'christmas') echo '🎄';
        elseif ($th === 'new_year') echo '🎆';
        elseif ($th === 'pongal') echo '🌾';
        else echo '✨';
      ?></span>
      <h2 style="margin:0; font-size:1.3rem;">
        Festival Campaign Status: 
        <span style="color: <?php echo !empty($campaign['campaignEnabled']) ? '#16a34a' : '#6b7280'; ?>;">
          <?php echo !empty($campaign['campaignEnabled']) ? '● LIVE / ACTIVE' : '○ DISABLED / OFF'; ?>
        </span>
      </h2>
    </div>
    <p style="margin:0; font-size:0.86rem; color:var(--adm-muted);">
      Theme: <strong><?php echo ucfirst($campaign['theme'] ?? 'Diwali'); ?></strong> &bull; 
      Frequency: <strong><?php echo e($campaign['displayFrequency'] ?? 'once_per_session'); ?></strong> &bull; 
      Intro Animation: <strong><?php echo !empty($campaign['introAnimationEnabled']) ? 'ON' : 'OFF'; ?></strong> &bull; 
      Center Popup: <strong><?php echo !empty($campaign['promotionalPopupEnabled']) ? 'ON' : 'OFF'; ?></strong>
    </p>
  </div>
  <div style="display:flex; gap:0.75rem; flex-wrap:wrap;">
    <button type="button" id="admBtnLivePreview" class="adm-btn adm-btn--green" style="font-weight:700; box-shadow:0 4px 12px rgba(22,163,74,0.3);">
      🎆 Launch Grand Live Preview
    </button>
    <a href="../index.html" target="_blank" class="adm-btn adm-btn--primary">
      Open Website Storefront &nearr;
    </a>
  </div>
</div>

<!-- Interactive Theme Quick Switchers -->
<div class="adm-card">
  <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:0.5rem; margin-bottom:0.85rem;">
    <h2 style="margin:0;">Festival Celebration Theme Presets</h2>
    <span style="font-size:0.82rem; color:var(--adm-muted);">Click any theme to instantly load pre-filled festival text, festive colors &amp; animation presets:</span>
  </div>
  <div class="adm-theme-preset-grid">
    <button type="button" class="adm-btn adm-btn--ghost adm-theme-preset-btn" data-preset="diwali" style="border:1.5px solid rgba(232,106,51,0.3); background:#fffaf5;">
      <div style="font-size:1.4rem; margin-bottom:0.25rem;">🪔 Diwali</div>
      <strong style="color:#c9521f; font-size:0.84rem;">Festival of Lights</strong>
      <div style="font-size:0.75rem; color:#655d69; margin-top:0.2rem;">Colorful fireworks, golden sparklers, floating glowing diyas &amp; rich amber glow.</div>
    </button>

    <button type="button" class="adm-btn adm-btn--ghost adm-theme-preset-btn" data-preset="christmas" style="border:1.5px solid rgba(22,101,52,0.3); background:#f0fdf4;">
      <div style="font-size:1.4rem; margin-bottom:0.25rem;">🎄 Christmas</div>
      <strong style="color:#166534; font-size:0.84rem;">Winter Holiday Joy</strong>
      <div style="font-size:0.75rem; color:#655d69; margin-top:0.2rem;">Gentle realistic 3D snowfall, twinkling header fairy lights &amp; glowing pine greens.</div>
    </button>

    <button type="button" class="adm-btn adm-btn--ghost adm-theme-preset-btn" data-preset="new_year" style="border:1.5px solid rgba(99,102,241,0.3); background:#f5f3ff;">
      <div style="font-size:1.4rem; margin-bottom:0.25rem;">🎆 New Year</div>
      <strong style="color:#4f46e5; font-size:0.84rem;">Midnight Grand Celebration</strong>
      <div style="font-size:0.75rem; color:#655d69; margin-top:0.2rem;">Midnight fireworks volleys, dual confetti cannon bursts &amp; champagne gold glitter.</div>
    </button>

    <button type="button" class="adm-btn adm-btn--ghost adm-theme-preset-btn" data-preset="pongal" style="border:1.5px solid rgba(217,119,6,0.3); background:#fffbeb;">
      <div style="font-size:1.4rem; margin-bottom:0.25rem;">🌾 Pongal</div>
      <strong style="color:#b45309; font-size:0.84rem;">Traditional Harvest Festival</strong>
      <div style="font-size:0.75rem; color:#655d69; margin-top:0.2rem;">Overflowing traditional brass pot, sugarcane stalks, harvest sun rays &amp; saffron sparkles.</div>
    </button>

    <button type="button" class="adm-btn adm-btn--ghost adm-theme-preset-btn" data-preset="custom" style="border:1.5px solid rgba(107,114,128,0.3); background:#f9fafb;">
      <div style="font-size:1.4rem; margin-bottom:0.25rem;">✨ Custom Offer</div>
      <strong style="color:#374151; font-size:0.84rem;">Any Promotion / Flash Sale</strong>
      <div style="font-size:0.75rem; color:#655d69; margin-top:0.2rem;">Custom promotional banners, custom discounts &amp; choose your preferred animation effects.</div>
    </button>
  </div>
</div>

<form method="post" action="festival-campaign.php" id="festCampaignForm">
  <input type="hidden" name="csrf_token" value="<?php echo e(getCsrfToken()); ?>" />

  <!-- 1. Master Switches & Independent Controls -->
  <div class="adm-card">
    <h2>1. Master Campaign Switches &amp; Independent Execution Controls</h2>
    <p style="font-size:0.84rem; color:var(--adm-muted); margin-top:-0.5rem; margin-bottom:1.25rem;">
      Toggle individual components independently. For instance: <strong>Intro ON + Popup ON</strong> = Full celebration experience &bull; <strong>Intro OFF + Popup ON</strong> = Direct center modal &bull; <strong>Both OFF</strong> = Normal website.
    </p>

    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(260px, 1fr)); gap:1rem;">
      <div style="padding:1rem; border-radius:12px; background:#fffaf5; border:1.5px solid rgba(232,106,51,0.25);">
        <label style="display:flex; align-items:flex-start; gap:0.75rem; cursor:pointer;">
          <input type="checkbox" name="campaignEnabled" value="1" <?php echo !empty($campaign['campaignEnabled']) ? 'checked' : ''; ?> style="width:20px; height:20px; margin-top:2px;" />
          <div>
            <strong style="font-size:0.95rem; color:#c9521f;">Master Campaign Switch</strong>
            <p style="margin:0.2rem 0 0; font-size:0.78rem; color:#655d69;">When OFF, completely disables all festival intros, animations, and popups on the live website.</p>
          </div>
        </label>
      </div>

      <div style="padding:1rem; border-radius:12px; background:#faf8f5; border:1px solid var(--adm-border);">
        <label style="display:flex; align-items:flex-start; gap:0.75rem; cursor:pointer;">
          <input type="checkbox" name="introAnimationEnabled" value="1" <?php echo !empty($campaign['introAnimationEnabled']) ? 'checked' : ''; ?> style="width:20px; height:20px; margin-top:2px;" />
          <div>
            <strong style="font-size:0.95rem;">Festival Intro Animation</strong>
            <p style="margin:0.2rem 0 0; font-size:0.78rem; color:#655d69;">Plays opening cinematic burst on page load before the center popup appears.</p>
          </div>
        </label>
      </div>

      <div style="padding:1rem; border-radius:12px; background:#faf8f5; border:1px solid var(--adm-border);">
        <label style="display:flex; align-items:flex-start; gap:0.75rem; cursor:pointer;">
          <input type="checkbox" name="promotionalPopupEnabled" value="1" <?php echo !empty($campaign['promotionalPopupEnabled']) ? 'checked' : ''; ?> style="width:20px; height:20px; margin-top:2px;" />
          <div>
            <strong style="font-size:0.95rem;">Center Promotional Popup</strong>
            <p style="margin:0.2rem 0 0; font-size:0.78rem; color:#655d69;">Displays luxury glassmorphic center modal with heading, discount, and Shop Now CTA.</p>
          </div>
        </label>
      </div>

      <div style="padding:1rem; border-radius:12px; background:#faf8f5; border:1px solid var(--adm-border);">
        <label style="display:flex; align-items:flex-start; gap:0.75rem; cursor:pointer;">
          <input type="checkbox" name="fireworksEnabled" value="1" <?php echo !empty($campaign['fireworksEnabled']) ? 'checked' : ''; ?> style="width:20px; height:20px; margin-top:2px;" />
          <div>
            <strong style="font-size:0.95rem;">Fireworks / Particle Effects</strong>
            <p style="margin:0.2rem 0 0; font-size:0.78rem; color:#655d69;">Realistic 60 FPS HTML5 Canvas fireworks, confetti bursts, or snow simulations.</p>
          </div>
        </label>
      </div>

      <div style="padding:1rem; border-radius:12px; background:#faf8f5; border:1px solid var(--adm-border);">
        <label style="display:flex; align-items:flex-start; gap:0.75rem; cursor:pointer;">
          <input type="checkbox" name="decorationsEnabled" value="1" <?php echo !empty($campaign['decorationsEnabled']) ? 'checked' : ''; ?> style="width:20px; height:20px; margin-top:2px;" />
          <div>
            <strong style="font-size:0.95rem;">Festival Theme Decorations</strong>
            <p style="margin:0.2rem 0 0; font-size:0.78rem; color:#655d69;">Renders theme-specific artwork (floating Diyas, Christmas fairy lights, Pongal pot, etc.).</p>
          </div>
        </label>
      </div>

      <div style="padding:1rem; border-radius:12px; background:#faf8f5; border:1px solid var(--adm-border);">
        <label style="display:flex; align-items:flex-start; gap:0.75rem; cursor:pointer;">
          <input type="checkbox" name="backgroundEffectsEnabled" value="1" <?php echo !empty($campaign['backgroundEffectsEnabled']) ? 'checked' : ''; ?> style="width:20px; height:20px; margin-top:2px;" />
          <div>
            <strong style="font-size:0.95rem;">Ambient Background Effects</strong>
            <p style="margin:0.2rem 0 0; font-size:0.78rem; color:#655d69;">Deep cinematic festival vignette with glowing warm highlights and particle haze.</p>
          </div>
        </label>
      </div>
    </div>
  </div>

  <!-- 2. Animation Timing & Frequency -->
  <div class="adm-card">
    <h2>2. Animation Timing, Delay &amp; Customer Display Frequency</h2>
    <div class="adm-form-grid">
      <div class="adm-field">
        <label>Selected Festival Theme</label>
        <select class="adm-input" name="theme" id="festThemeSelect">
          <option value="diwali" <?php echo ($campaign['theme'] ?? '') === 'diwali' ? 'selected' : ''; ?>>🪔 Diwali (Festival of Lights)</option>
          <option value="christmas" <?php echo ($campaign['theme'] ?? '') === 'christmas' ? 'selected' : ''; ?>>🎄 Christmas (Snowfall &amp; Fairy Lights)</option>
          <option value="new_year" <?php echo ($campaign['theme'] ?? '') === 'new_year' ? 'selected' : ''; ?>>🎆 New Year (Midnight Fireworks &amp; Confetti)</option>
          <option value="pongal" <?php echo ($campaign['theme'] ?? '') === 'pongal' ? 'selected' : ''; ?>>🌾 Pongal (Harvest Celebration &amp; Sweet Pot)</option>
          <option value="custom" <?php echo ($campaign['theme'] ?? '') === 'custom' ? 'selected' : ''; ?>>✨ Custom Special Offers</option>
        </select>
      </div>

      <div class="adm-field">
        <label>Intro Animation Duration (Seconds)</label>
        <input class="adm-input" type="number" min="1" max="15" step="0.5" name="animationDuration" id="festDuration" value="<?php echo e($campaign['animationDuration'] ?? 4); ?>" />
        <small style="color:var(--adm-muted);">Recommended: 3 to 5 seconds for fast, thrilling celebration.</small>
      </div>

      <div class="adm-field">
        <label>Popup Entrance Delay (Seconds)</label>
        <input class="adm-input" type="number" min="0" max="10" step="0.5" name="popupDelay" id="festDelay" value="<?php echo e($campaign['popupDelay'] ?? 2); ?>" />
        <small style="color:var(--adm-muted);">Seconds after intro starts before center modal glides in.</small>
      </div>

      <div class="adm-field">
        <label>Display Frequency for Visitors</label>
        <select class="adm-input" name="displayFrequency" id="festFrequency">
          <option value="once_per_session" <?php echo ($campaign['displayFrequency'] ?? '') === 'once_per_session' ? 'selected' : ''; ?>>Once Per Browser Session (Recommended)</option>
          <option value="once_per_day" <?php echo ($campaign['displayFrequency'] ?? '') === 'once_per_day' ? 'selected' : ''; ?>>Once Every 24 Hours</option>
          <option value="always" <?php echo ($campaign['displayFrequency'] ?? '') === 'always' ? 'selected' : ''; ?>>Always Show on Page Refresh (Testing Only)</option>
        </select>
        <small style="color:var(--adm-muted);">Prevents annoying customers when browsing between pages.</small>
      </div>

      <div class="adm-field">
        <label>Campaign Start Date &amp; Time</label>
        <input class="adm-input" type="datetime-local" name="startDate" value="<?php echo e($campaign['startDate'] ?? ''); ?>" />
      </div>

      <div class="adm-field">
        <label>Campaign End Date &amp; Time</label>
        <input class="adm-input" type="datetime-local" name="endDate" value="<?php echo e($campaign['endDate'] ?? ''); ?>" />
      </div>
    </div>
  </div>

  <!-- 3. Promotional Content & Offer Message -->
  <div class="adm-card">
    <h2>3. Center Popup Offer Content &amp; Visual Design</h2>
    <div class="adm-form-grid">
      <div class="adm-field" style="grid-column: 1 / -1;">
        <label>Main Animated Heading</label>
        <input class="adm-input" type="text" name="heading" id="festHeading" value="<?php echo e($campaign['heading'] ?? ''); ?>" required />
      </div>

      <div class="adm-field" style="grid-column: 1 / -1;">
        <label>Catchy Subtitle / Tagline</label>
        <input class="adm-input" type="text" name="subtitle" id="festSubtitle" value="<?php echo e($campaign['subtitle'] ?? ''); ?>" />
      </div>

      <div class="adm-field" style="grid-column: 1 / -1;">
        <label>Promotional Offer Description</label>
        <textarea class="adm-input" name="description" id="festDescription" rows="3"><?php echo e($campaign['description'] ?? ''); ?></textarea>
      </div>

      <div class="adm-field">
        <label>Discount Badge / Highlight</label>
        <input class="adm-input" type="text" name="discountDetails" id="festDiscount" value="<?php echo e($campaign['discountDetails'] ?? ''); ?>" placeholder="e.g. FLAT 35% OFF • CODE: DIWALI35" />
      </div>

      <div class="adm-field">
        <label>CTA Button Text</label>
        <input class="adm-input" type="text" name="ctaButtonText" id="festCtaText" value="<?php echo e($campaign['ctaButtonText'] ?? 'Shop Festive Specials'); ?>" />
      </div>

      <div class="adm-field">
        <label>Featured Product Highlight (Optional Mini Card)</label>
        <select class="adm-input" name="selectedProductId" id="festProductSelect">
          <option value="">-- No Product Card (Banner Only) --</option>
          <?php foreach ($products as $p): ?>
            <option value="<?php echo e($p['id']); ?>" <?php echo ($campaign['selectedProductId'] ?? '') === $p['id'] ? 'selected' : ''; ?>>
              <?php echo e($p['name']); ?> (₹<?php echo intval($p['salePrice'] ?? ($p['offerPrice'] ?? 149)); ?>)
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="adm-field">
        <label>Destination Target Link</label>
        <input class="adm-input" type="text" name="destinationLink" id="festDestination" value="<?php echo e($campaign['destinationLink'] ?? 'index.html#bestsellers-section'); ?>" placeholder="e.g. index.html#bestsellers-section or category/category-2.html" />
      </div>

      <div class="adm-field" style="grid-column: 1 / -1;">
        <label>Popup Artwork / Banner Image (URL or relative path)</label>
        <input class="adm-input" type="text" name="popupImage" id="festImage" value="<?php echo e($campaign['popupImage'] ?? 'image/all_cat_banner/Serum_banner_01.webp'); ?>" />
        <small style="color:var(--adm-muted);">Suggested images: <code>image/all_cat_banner/Serum_banner_01.webp</code>, <code>image/banner/Natural Manjistha Soap Skincare Ad.webp</code>, <code>image/banner/Green Herbal Serum Still Life_02.webp</code></small>
      </div>
    </div>

    <div style="margin-top:1.5rem; display:flex; gap:0.75rem; flex-wrap:wrap; align-items:center;">
      <button type="submit" class="adm-btn adm-btn--green" style="padding:0.75rem 2rem; font-size:1rem; font-weight:700;">
        💾 Save Festival Campaign Settings
      </button>
      <button type="button" id="admBtnSimulateNow" class="adm-btn adm-btn--ghost">
        👁 Test In-Page Simulation
      </button>
    </div>
  </div>
</form>

<!-- Dedicated Live Interactive Simulation Modal -->
<div id="admLivePreviewModal" class="gw-fest-preview-modal" style="display:none;">
  <div class="gw-fest-preview-backdrop"></div>
  <div class="gw-fest-preview-window">
    <div class="gw-fest-preview-bar">
      <div style="display:flex; align-items:center; gap:0.6rem;">
        <span class="gw-fest-preview-dot" style="background:#ef4444;"></span>
        <span class="gw-fest-preview-dot" style="background:#eab308;"></span>
        <span class="gw-fest-preview-dot" style="background:#22c55e;"></span>
        <strong style="margin-left:0.5rem; font-size:0.88rem; color:#fff;">Live Festival Simulation Chamber</strong>
      </div>
      <div style="display:flex; align-items:center; gap:0.5rem;">
        <button type="button" id="admPreviewModeDesktop" class="adm-btn adm-btn--ghost is-active" style="padding:0.25rem 0.65rem; font-size:0.75rem; color:#fff;">🖥 Desktop</button>
        <button type="button" id="admPreviewModeMobile" class="adm-btn adm-btn--ghost" style="padding:0.25rem 0.65rem; font-size:0.75rem; color:#fff;">📱 Mobile</button>
        <button type="button" id="admPreviewCloseBtn" class="adm-btn adm-btn--ghost" style="padding:0.25rem 0.65rem; font-size:0.85rem; color:#fff;">✕ Close</button>
      </div>
    </div>
    <div id="admPreviewViewport" class="gw-fest-preview-viewport">
      <!-- Live store mockup backdrop -->
      <div class="gw-fest-preview-stage" id="admPreviewStage">
        <div style="padding:2rem; color:#4a5568; text-align:center;">
          <h3 style="margin-bottom:0.25rem;">Shine &amp; Happy Storefront Simulation</h3>
          <p style="margin:0; font-size:0.85rem;">The festival celebration intro and center promotional popup will render below:</p>
        </div>
      </div>
    </div>
  </div>
</div>

<script src="../js/festival-celebration.js"></script>
<script>
document.addEventListener('DOMContentLoaded', () => {
  // Theme Presets Data
  const presets = {
    diwali: {
      theme: 'diwali',
      heading: 'Grand Diwali Festive Utsav 🪔',
      subtitle: 'Light Up Your Natural Glow with Botanical Goodness',
      description: 'Celebrate the Festival of Lights with handmade herbal care. Enjoy flat festive savings, complimentary surprise gifts & free courier dispatch across India!',
      discountDetails: 'FLAT 35% OFF • CODE: DIWALI35',
      ctaButtonText: 'Shop Diwali Specials',
      destinationLink: 'index.html#bestsellers-section',
      popupImage: 'image/all_cat_banner/Serum_banner_01.webp',
      animationDuration: 4,
      popupDelay: 2
    },
    christmas: {
      theme: 'christmas',
      heading: 'Merry Herbal Christmas 🎄',
      subtitle: 'Pure Botanical Care for Radiant Winter Skin',
      description: 'Unwrap the magic of pure cold-pressed botanicals this holiday season. Hydrate and protect your winter skin with nourishing herbal butters and artisan cold-process soaps.',
      discountDetails: 'FLAT 30% OFF • CODE: XMAS30',
      ctaButtonText: 'Explore Holiday Gift Sets',
      destinationLink: 'category/category-2.html',
      popupImage: 'image/banner/Natural Manjistha Soap Skincare Ad.webp',
      animationDuration: 4.5,
      popupDelay: 2.2
    },
    new_year: {
      theme: 'new_year',
      heading: 'Happy New Year Celebration 🎆',
      subtitle: 'Step Into the New Year with Naturally Flawless Skin',
      description: 'Kickstart your 2026 clean skincare resolution! Enjoy flat celebration discounts on handcrafted botanical soaps, nourishing serums, and traditional herbal shampoos.',
      discountDetails: 'BUY 2 GET 1 FREE • CODE: NY2026',
      ctaButtonText: 'Claim New Year Offer',
      destinationLink: 'category/category-1.html',
      popupImage: 'image/banner/Green Herbal Serum Still Life_02.webp',
      animationDuration: 4,
      popupDelay: 1.8
    },
    pongal: {
      theme: 'pongal',
      heading: 'Iniya Pongal Nalvazhthukkal 🌾',
      subtitle: 'Traditional Harvest Goodness for Healthy Glow',
      description: 'Celebrate the auspicious harvest festival with authentic Tamil Nadu herbs, cold-pressed oils, and pure handmade soap collections crafted with ancient botanical traditions.',
      discountDetails: 'SPECIAL PONGAL BUNDLE • ₹199 OFF',
      ctaButtonText: 'Shop Harvest Collection',
      destinationLink: 'index.html#bestsellers-section',
      popupImage: 'image/banner/Potato Soap Glow in Nature_01.webp',
      animationDuration: 4,
      popupDelay: 2
    },
    custom: {
      theme: 'custom',
      heading: 'Mega Botanical Flash Sale ✨',
      subtitle: 'Handmade Small-Batch Formulations at Special Prices',
      description: 'Limited-time offer on our most loved handmade herbal skincare and haircare. Order now before small-batch stocks run out!',
      discountDetails: 'SPECIAL 25% OFF • LIMITED TIME',
      ctaButtonText: 'Shop Special Offers',
      destinationLink: 'index.html#bestsellers-section',
      popupImage: 'image/all_cat_banner/Serum_banner_01.webp',
      animationDuration: 3.5,
      popupDelay: 1.5
    }
  };

  // Wire preset buttons
  document.querySelectorAll('.adm-theme-preset-btn').forEach(btn => {
    btn.addEventListener('click', () => {
      const pKey = btn.getAttribute('data-preset');
      const data = presets[pKey];
      if (!data) return;

      document.querySelector('#festThemeSelect').value = data.theme;
      document.querySelector('#festHeading').value = data.heading;
      document.querySelector('#festSubtitle').value = data.subtitle;
      document.querySelector('#festDescription').value = data.description;
      document.querySelector('#festDiscount').value = data.discountDetails;
      document.querySelector('#festCtaText').value = data.ctaButtonText;
      document.querySelector('#festDestination').value = data.destinationLink;
      document.querySelector('#festImage').value = data.popupImage;
      document.querySelector('#festDuration').value = data.animationDuration;
      document.querySelector('#festDelay').value = data.popupDelay;

      // Trigger instant simulation
      launchSimulation();
    });
  });

  // Collect form values for simulation
  function getSimulationConfig() {
    return {
      campaignEnabled: true,
      introAnimationEnabled: document.querySelector('input[name="introAnimationEnabled"]').checked,
      promotionalPopupEnabled: document.querySelector('input[name="promotionalPopupEnabled"]').checked,
      fireworksEnabled: document.querySelector('input[name="fireworksEnabled"]').checked,
      decorationsEnabled: document.querySelector('input[name="decorationsEnabled"]').checked,
      backgroundEffectsEnabled: document.querySelector('input[name="backgroundEffectsEnabled"]').checked,
      animationDuration: parseFloat(document.querySelector('#festDuration').value) || 4,
      popupDelay: parseFloat(document.querySelector('#festDelay').value) || 2,
      theme: document.querySelector('#festThemeSelect').value,
      heading: document.querySelector('#festHeading').value,
      subtitle: document.querySelector('#festSubtitle').value,
      description: document.querySelector('#festDescription').value,
      discountDetails: document.querySelector('#festDiscount').value,
      ctaButtonText: document.querySelector('#festCtaText').value,
      destinationLink: document.querySelector('#festDestination').value,
      popupImage: document.querySelector('#festImage').value,
      displayFrequency: 'always',
      selectedProductId: document.querySelector('#festProductSelect').value,
      basePrefix: '../'
    };
  }

  function launchSimulation() {
    const config = getSimulationConfig();
    const modal = document.querySelector('#admLivePreviewModal');
    if (modal) modal.style.display = 'flex';

    if (window.FestivalCelebration) {
      window.FestivalCelebration.runSimulation(config, document.querySelector('#admPreviewStage'));
    }
  }

  document.querySelector('#admBtnLivePreview')?.addEventListener('click', launchSimulation);
  document.querySelector('#admBtnSimulateNow')?.addEventListener('click', launchSimulation);

  document.querySelector('#admPreviewCloseBtn')?.addEventListener('click', () => {
    document.querySelector('#admLivePreviewModal').style.display = 'none';
    if (window.FestivalCelebration) {
      window.FestivalCelebration.destroy();
    }
  });

  document.querySelector('#admPreviewModeDesktop')?.addEventListener('click', function() {
    this.classList.add('is-active');
    document.querySelector('#admPreviewModeMobile').classList.remove('is-active');
    document.querySelector('#admPreviewViewport').style.maxWidth = '100%';
  });

  document.querySelector('#admPreviewModeMobile')?.addEventListener('click', function() {
    this.classList.add('is-active');
    document.querySelector('#admPreviewModeDesktop').classList.remove('is-active');
    document.querySelector('#admPreviewViewport').style.maxWidth = '390px';
  });
});
</script>

<?php renderMainAdminFooter(); ?>
