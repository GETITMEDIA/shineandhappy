<?php
require_once __DIR__ . '/../../backend/lib/security.php';
require_once __DIR__ . '/../../backend/lib/order_flow.php';
require_once __DIR__ . '/../../backend/lib/stock_alerts.php';

function renderMainAdminHeader(string $pageTitle, string $activeNav, array $admin): void {
    $csrf = getCsrfToken();
    $allOrders = getStorage('orders', []);
    $ordersCount = count($allOrders);
    $flow = orderFlowCounts($allOrders);
    $pendingCourierOrders = array_values(array_filter($allOrders, 'orderCourierPending'));
    $stockUnread = stockAlertsUnread();
    $stockUnreadCount = count($stockUnread);
    
    // Grouped Navigation definition
    $navSections = [
        'OVERVIEW' => [
            'order_list' => [
                'title' => 'Product Order List',
                'url' => 'order-list.php',
                'badge' => $flow['new'] > 0 ? (string)$flow['new'] : null,
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="M9 12h6M9 16h4"/></svg>'
            ],
            'courier_pending' => [
                'title' => 'Courier Sending Pending',
                'url' => 'courier-pending.php',
                'badge' => count($pendingCourierOrders) > 0 ? (string)count($pendingCourierOrders) : null,
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>'
            ],
            'dashboard' => [
                'title' => 'Dashboard',
                'url' => 'dashboard.php',
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>'
            ]
        ],
        'COMMERCE' => [
            'orders' => [
                'title' => 'Orders & Payments',
                'url' => 'orders.php',
                'badge' => $ordersCount > 0 ? (string)$ordersCount : null,
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"></path><line x1="3" y1="6" x2="21" y2="6"></line><path d="M16 10a4 4 0 0 1-8 0"></path></svg>'
            ],
            'shipments' => [
                'title' => 'Manual Courier Tracking',
                'url' => 'shipments.php',
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>'
            ],
            'claims' => [
                'title' => 'Returns & Claims',
                'url' => 'claims.php',
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="1 4 1 10 7 10"></polyline><path d="M3.5 15a9 9 0 1 0 2.1-9.4L1 10"></path></svg>'
            ],
            'products' => [
                'title' => 'Products & Prices',
                'url' => 'products.php',
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="16.5" y1="9.4" x2="7.5" y2="4.21"></line><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>'
            ],
            'stock_alerts' => [
                'title' => 'Stock Alerts',
                'url' => 'stock-alerts.php',
                'badge' => $stockUnreadCount > 0 ? (string)$stockUnreadCount : null,
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>'
            ],
            'categories' => [
                'title' => 'Categories',
                'url' => 'categories.php',
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path><line x1="7" y1="7" x2="7.01" y2="7"></line></svg>'
            ],
            'reviews' => [
                'title' => 'Customer Reviews',
                'url' => 'reviews.php',
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2l3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21l1.2-6.8-5-4.9 6.9-1z"></path></svg>'
            ],
            'rewards' => [
                'title' => 'Shine Rewards',
                'url' => 'rewards.php',
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="8" width="18" height="4" rx="1"></rect><path d="M12 8v13M5 12v9h14v-9"></path><path d="M7.5 8a2.5 2.5 0 0 1 0-5C11 3 12 8 12 8s1-5 4.5-5a2.5 2.5 0 0 1 0 5"></path></svg>'
            ],
            'customers' => [
                'title' => 'Customers',
                'url' => 'customers.php',
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="9" cy="7" r="4"></circle><path d="M23 21v-2a4 4 0 0 0-3-3.87"></path><path d="M16 3.13a4 4 0 0 1 0 7.75"></path></svg>'
            ]
        ],
        'LOGISTICS & PROMOS' => [
            'courier_dashboard' => [
                'title' => 'Courier Agent Dashboard',
                'url' => 'courier-dashboard.php',
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3h18v18H3z"></path><path d="M3 9h18"></path><path d="M9 21V9"></path></svg>'
            ],
            'couriers' => [
                'title' => '5 Courier Services',
                'url' => 'couriers.php',
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>'
            ],
            'offers' => [
                'title' => 'Offers & Coupons',
                'url' => 'offers.php',
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="5" x2="5" y2="19"></line><circle cx="6.5" cy="6.5" r="2.5"></circle><circle cx="17.5" cy="17.5" r="2.5"></circle></svg>'
            ],
            'first_order' => [
                'title' => 'First Order Offer',
                'url' => 'first-order-offer.php',
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 12v10H4V12"/><path d="M2 7h20v5H2z"/><path d="M12 22V7"/><path d="M12 7H7.5a2.5 2.5 0 0 1 0-5C11 2 12 7 12 7z"/><path d="M12 7h4.5a2.5 2.5 0 0 0 0-5C13 2 12 7 12 7z"/></svg>'
            ],
            'free_shipping' => [
                'title' => 'Free Shipping',
                'url' => 'free-shipping.php',
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle><path d="M5 9.5h6"></path></svg>'
            ],
            'hero' => [
                'title' => 'Hero Slider',
                'url' => 'hero.php',
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="11" r="2"/><path d="M21 17l-5-5-8 8"/></svg>'
            ],
            'campaigns' => [
                'title' => 'Festival Popup',
                'url' => 'festival-campaign.php',
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2l2.1 6.2L20 10l-5.9 1.8L12 18l-2.1-6.2L4 10l5.9-1.8L12 2z"></path></svg>'
            ]
        ],
        'SYSTEM' => [
            'settings' => [
                'title' => 'Settings & Backup',
                'url' => 'settings.php',
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"></circle><path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1 0 2.83 2 2 0 0 1-2.83 0l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-2 2 2 2 0 0 1-2-2v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83 0 2 2 0 0 1 0-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1-2-2 2 2 0 0 1 2-2h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 0-2.83 2 2 0 0 1 2.83 0l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 2-2 2 2 0 0 1 2 2v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 0 2 2 0 0 1 0 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 2 2 2 2 0 0 1-2 2h-.09a1.65 1.65 0 0 0-1.51 1z"></path></svg>'
            ],
            'profile' => [
                'title' => 'Account & Security',
                'url' => 'profile.php',
                'icon' => '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>'
            ]
        ]
    ];
    ?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title><?php echo e($pageTitle); ?> | Main Admin — Shine &amp; Happy</title>
  <link rel="icon" type="image/png" href="../image/logo/favicon.png" />
  <link rel="preconnect" href="https://fonts.googleapis.com" />
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin />
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet" />
  <link rel="stylesheet" href="assets/admin.css" />
  <link rel="stylesheet" href="assets/main-panel.css" />
  <link rel="stylesheet" href="assets/admin-ui.css" />
  <link rel="stylesheet" href="../css/brand-font.css?v=1" />
  <link rel="stylesheet" href="assets/order-flow.css?v=4" />
  <link rel="stylesheet" href="assets/stock-alerts.css?v=1" />
  <link rel="stylesheet" href="assets/theme.css?v=3" />
</head>
<body class="adm-body">
<div class="adm-sidebar-backdrop" id="admSidebarBackdrop"></div>

<div class="adm-shell">
  <!-- SIDEBAR -->
  <aside class="adm-sidebar" id="admSidebar">
    <a href="dashboard.php" class="adm-brand" aria-label="Shine &amp; Happy Main Admin Home">
      <div class="adm-brand__logo-wrap">
        <img src="../image/logo/logo.jpeg" alt="Shine &amp; Happy" class="adm-brand__logo" />
      </div>
      <div class="adm-brand__info">
        <span class="adm-brand__title">
          Shine &amp; Happy
          <span class="adm-brand__badge">PRO</span>
        </span>
        <span class="adm-brand__sub">Main Admin Console</span>
      </div>
    </a>

    <nav class="adm-nav" aria-label="Main Admin Navigation">
      <?php foreach ($navSections as $secName => $items): ?>
        <span class="adm-nav-section-title"><?php echo e($secName); ?></span>
        <?php foreach ($items as $key => $info): ?>
          <a href="<?php echo e($info['url']); ?>" class="adm-nav-item <?php echo $activeNav === $key ? 'is-active' : ''; ?>">
            <span class="adm-nav-icon"><?php echo $info['icon']; ?></span>
            <span class="adm-nav-label"><?php echo e($info['title']); ?></span>
            <?php if (!empty($info['badge'])): ?>
              <span class="adm-nav-badge"><?php echo e($info['badge']); ?></span>
            <?php endif; ?>
          </a>
        <?php endforeach; ?>
      <?php endforeach; ?>

      <span class="adm-nav-section-title">EXTERNAL BRIDGES</span>
      <a href="../index.html" target="_blank" rel="noopener noreferrer" class="adm-nav-item">
        <span class="adm-nav-icon">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"></path><polyline points="15 3 21 3 21 9"></polyline><line x1="10" y1="14" x2="21" y2="3"></line></svg>
        </span>
        <span class="adm-nav-label">View Storefront &nearr;</span>
      </a>
      <a href="../admin-courier/login.php" class="adm-nav-item">
        <span class="adm-nav-icon">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><polyline points="12 16 16 12 12 8"></polyline><line x1="8" y1="12" x2="16" y2="12"></line></svg>
        </span>
        <span class="adm-nav-label">Courier Panel &rarr;</span>
      </a>
    </nav>

    <!-- Administrator Profile Footer -->
    <div class="adm-sidebar-footer">
      <div class="adm-user-card">
        <div class="adm-user-avatar">
          <?php echo strtoupper(substr($admin['name'] ?? 'A', 0, 1)); ?>
        </div>
        <div class="adm-user-info">
          <span class="adm-user-name"><?php echo e($admin['name'] ?? 'Administrator'); ?></span>
          <span class="adm-user-role">
            <span class="adm-status-dot" aria-hidden="true"></span>
            Super Admin
          </span>
        </div>
        <a href="login.php?logout=1" class="adm-user-logout-btn" title="Sign out of Admin Console">
          <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
        </a>
      </div>
    </div>
  </aside>

  <!-- MAIN VIEWPORT -->
  <main class="adm-main">
    <!-- Elevated Topbar Header -->
    <header class="adm-topbar">
      <div class="adm-topbar-left">
        <button type="button" class="adm-mobile-toggle" id="admMobileToggleBtn" aria-label="Toggle navigation drawer">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="3" y1="12" x2="21" y2="12"></line><line x1="3" y1="6" x2="21" y2="6"></line><line x1="3" y1="18" x2="21" y2="18"></line></svg>
        </button>
        <div>
          <nav class="adm-breadcrumbs" aria-label="Breadcrumb navigation">
            <a href="dashboard.php">Main Admin</a>
            <span class="adm-breadcrumbs-sep">/</span>
            <span class="adm-breadcrumbs-current"><?php echo e($pageTitle); ?></span>
          </nav>
          <h1><?php echo e($pageTitle); ?></h1>
        </div>
      </div>

      <div class="adm-topbar__meta">
        <a href="stock-alerts.php" class="stk-bell <?php echo $stockUnreadCount ? 'has-new' : ''; ?>" title="<?php echo $stockUnreadCount ? $stockUnreadCount . ' new stock message' . ($stockUnreadCount > 1 ? 's' : '') : 'Stock alerts'; ?>" aria-label="Stock alerts<?php echo $stockUnreadCount ? ': ' . $stockUnreadCount . ' new' : ''; ?>">
          <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>
          <?php if ($stockUnreadCount): ?><span class="stk-bell__n"><?php echo $stockUnreadCount > 99 ? '99+' : $stockUnreadCount; ?></span><?php endif; ?>
        </a>
        <span class="adm-live-badge" title="Live storefront database synchronized">
          <span class="adm-status-dot" aria-hidden="true"></span>
          Store Live (Tamil Nadu Hub)
        </span>
        <a href="profile.php" class="adm-btn adm-btn--ghost adm-btn--sm" title="Manage Administrator Credentials &amp; OTP">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path></svg>
          Account &amp; Security
        </a>
        <a href="login.php?logout=1" class="adm-btn adm-btn--ghost adm-btn--sm" title="Log out">
          <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path><polyline points="16 17 21 12 16 7"></polyline><line x1="21" y1="12" x2="9" y2="12"></line></svg>
          Logout
        </a>
      </div>
    </header>

    <!-- The two main order buttons (always at the top of every Main Admin page) -->
    <div class="ofl-mainbtns">
      <a href="order-list.php?tab=new" class="ofl-mainbtn ofl-mainbtn--orders <?php echo $activeNav === 'order_list' ? 'is-active' : ''; ?>">
        <span class="ofl-mainbtn__icon" aria-hidden="true">&#128230;</span>
        <span class="ofl-mainbtn__text"><b>Product Order List</b><small><?php echo $flow['new'] ? intval($flow['new']) . ' new order' . ($flow['new'] > 1 ? 's' : '') . ' waiting for your acceptance' : 'No new orders waiting'; ?></small></span>
        <?php if ($flow['new']): ?><span class="ofl-mainbtn__badge"><?php echo intval($flow['new']); ?></span><?php endif; ?>
      </a>
      <a href="courier-pending.php" class="ofl-mainbtn ofl-mainbtn--courier <?php echo $activeNav === 'courier_pending' ? 'is-active' : ''; ?> <?php echo $pendingCourierOrders ? 'has-pending' : ''; ?>">
        <span class="ofl-mainbtn__icon" aria-hidden="true">&#128666;</span>
        <span class="ofl-mainbtn__text"><b>Courier Sending Pending</b><small><?php echo $pendingCourierOrders ? count($pendingCourierOrders) . ' accepted order' . (count($pendingCourierOrders) > 1 ? 's' : '') . ' not sent to courier' : 'Nothing pending'; ?></small></span>
        <?php if ($pendingCourierOrders): ?><span class="ofl-mainbtn__badge"><?php echo count($pendingCourierOrders); ?></span><?php endif; ?>
      </a>
    </div>

    <?php if ($pendingCourierOrders && $activeNav !== 'courier_pending' && !($activeNav === 'order_list' && $flow['new'] > 0)): ?>
    <!-- Reminder notification (bottom-left, does not block the page) until accepted orders are sent to the courier -->
    <?php $pc = count($pendingCourierOrders); ?>
    <div class="ofl-toast" id="oflPendingModal" role="status" aria-live="polite">
      <span class="ofl-toast__icon" aria-hidden="true">&#128666;</span>
      <div class="ofl-toast__body">
        <b><?php echo $pc; ?> accepted order<?php echo $pc > 1 ? 's' : ''; ?> not sent to courier</b>
        <span><?php echo e(implode(', ', array_map(fn($po) => $po['orderId'] ?? '', array_slice($pendingCourierOrders, 0, 2)))); ?><?php echo $pc > 2 ? ' +' . ($pc - 2) . ' more' : ''; ?></span>
        <a href="courier-pending.php">Send now &rarr;</a>
      </div>
      <button type="button" class="ofl-toast__close" aria-label="Close" onclick="document.getElementById('oflPendingModal').remove()">&times;</button>
    </div>
    <script>
    (function () {
      var t = document.getElementById('oflPendingModal'), sb = document.querySelector('.adm-sidebar');
      function place() { if (!t) return; var r = sb ? sb.getBoundingClientRect() : null; t.style.left = (r && r.right > 0 && innerWidth > 1024 ? r.right + 16 : 12) + 'px'; }
      place(); addEventListener('resize', place);
    })();
    </script>
    <?php endif; ?>

    <?php if ($stockUnreadCount && $activeNav !== 'stock_alerts'):
      $stkTop = array_slice($stockUnread, 0, 3);
      $stkWorst = in_array('out', array_column($stockUnread, 'level'), true) ? 'out' : (in_array('critical', array_column($stockUnread, 'level'), true) ? 'critical' : 'low'); ?>
    <!-- Stock message (bottom-right): products whose stock went down — until the admin reads them -->
    <div class="stk-toast stk-toast--<?php echo e($stkWorst); ?>" id="stkToast" role="status" aria-live="polite" data-key="<?php echo e($stockUnread[0]['id'] ?? ''); ?>">
      <span class="stk-toast__icon" aria-hidden="true">&#128230;</span>
      <div class="stk-toast__body">
        <b><?php echo $stockUnreadCount; ?> stock message<?php echo $stockUnreadCount > 1 ? 's' : ''; ?> — products are going down</b>
        <?php foreach ($stkTop as $sa): ?><span class="stk-toast__row stk-toast__row--<?php echo e($sa['level'] ?? 'info'); ?>"><?php echo e($sa['title'] ?? ''); ?></span><?php endforeach; ?>
        <?php if ($stockUnreadCount > 3): ?><span class="stk-toast__more">+<?php echo $stockUnreadCount - 3; ?> more</span><?php endif; ?>
        <a href="stock-alerts.php">View stock &amp; restock &rarr;</a>
      </div>
      <button type="button" class="stk-toast__close" aria-label="Close">&times;</button>
    </div>
    <script>
    (function () {
      var t = document.getElementById('stkToast'); if (!t) return;
      var k = 'stkToastHidden', key = t.getAttribute('data-key');
      try { if (sessionStorage.getItem(k) === key) { t.remove(); return; } } catch (e) {}
      t.querySelector('.stk-toast__close').addEventListener('click', function () { try { sessionStorage.setItem(k, key); } catch (e) {} t.remove(); });
    })();
    </script>
    <?php endif; ?>

    <div class="adm-content-container">
      <input type="hidden" id="admCsrfToken" value="<?php echo e($csrf); ?>" />
<?php
}

function renderMainAdminFooter(): void {
    ?>    </div><!-- /.adm-content-container -->
  </main>
</div><!-- /.adm-shell -->

<!-- Mobile Navigation & Interactive Dashboard Script -->
<script>
document.addEventListener('DOMContentLoaded', function() {
  var toggleBtn = document.getElementById('admMobileToggleBtn');
  var sidebar = document.getElementById('admSidebar');
  var backdrop = document.getElementById('admSidebarBackdrop');

  function openSidebar() {
    if (sidebar) sidebar.classList.add('is-open');
    if (backdrop) backdrop.classList.add('is-open');
    document.body.style.overflow = 'hidden';
  }

  function closeSidebar() {
    if (sidebar) sidebar.classList.remove('is-open');
    if (backdrop) backdrop.classList.remove('is-open');
    document.body.style.overflow = '';
  }

  if (toggleBtn) {
    toggleBtn.addEventListener('click', function(e) {
      e.stopPropagation();
      if (sidebar && sidebar.classList.contains('is-open')) {
        closeSidebar();
      } else {
        openSidebar();
      }
    });
  }

  if (backdrop) {
    backdrop.addEventListener('click', closeSidebar);
  }

  // Instant client-side live search for tables with class .adm-table
  var searchInputs = document.querySelectorAll('[data-adm-table-search]');
  searchInputs.forEach(function(input) {
    var targetSelector = input.getAttribute('data-adm-table-search') || '.adm-table';
    var table = document.querySelector(targetSelector);
    if (!table) return;

    input.addEventListener('input', function() {
      var query = input.value.trim().toLowerCase();
      var rows = table.querySelectorAll('tbody tr');
      rows.forEach(function(row) {
        var text = row.innerText.toLowerCase();
        if (!query || text.indexOf(query) !== -1) {
          row.style.display = '';
        } else {
          row.style.display = 'none';
        }
      });
    });
  });
});
</script>
</body>
</html>
<?php
}
