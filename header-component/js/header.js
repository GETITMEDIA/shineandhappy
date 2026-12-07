/**
 * ============================================================================
 * SHINE AND HAPPY (GREENLAKE NATURALS) — GLOWORA HEADER & MEGA MENU CONTROLLER
 * Preserves Existing Header Design | 7-Item Navigation | Hover + Click Support
 * ============================================================================
 */

(function ensureGlobalCursorLoaded() {
  if (window.__SH_GLOBAL_CURSOR_INIT__ || document.getElementById('shGlobalCursorScript')) return;
  let prefix = '';
  const cur = document.currentScript && document.currentScript.getAttribute('src');
  if (cur && cur.includes('header-component/')) {
    prefix = cur.split('header-component/')[0];
  } else {
    const hdr = document.querySelector('#shHeaderRoot');
    prefix = (hdr && hdr.getAttribute('data-asset-prefix')) || (document.body && document.body.getAttribute('data-base-prefix')) || '';
  }
  const s = document.createElement('script');
  s.id = 'shGlobalCursorScript';
  s.src = `${prefix}js/global-cursor.js`;
  s.async = false;
  (document.head || document.documentElement).appendChild(s);
})();

class ShineHeaderController {
  constructor(rootSelector = '#shHeaderRoot') {
    this.root = document.querySelector(rootSelector);
    if (!this.root) return;

    this.basePrefix =
      this.root.getAttribute('data-asset-prefix') ||
      document.body.getAttribute('data-base-prefix') ||
      '';

    // Synchronize canonical 7-item navigation, mega menus, mobile drawer & Add to Cart button
    this.syncHeaderNavigationMarkup();

    // Elements
    this.navList = this.root.querySelector('.sh-nav__list');
    this.navItems = Array.from(this.root.querySelectorAll('.sh-nav__item[data-dropdown]'));
    this.navLinks = Array.from(this.root.querySelectorAll('.sh-nav__link'));
    this.indicator = this.root.querySelector('.sh-nav__indicator');

    this.tickerMessages = Array.from(this.root.querySelectorAll('.sh-topbar__message'));
    this.hamburgerBtn = this.root.querySelector('#shHamburgerBtn');
    this.mobileDrawer = document.querySelector('#shMobileDrawer');
    this.mobileBackdrop = document.querySelector('#shMobileBackdrop');
    this.mobileCloseBtn = document.querySelector('#shMobileCloseBtn');
    this.mobileAccordions = Array.from(document.querySelectorAll('.sh-mobile-accordion'));

    this.searchOpenBtns = Array.from(document.querySelectorAll('[data-sh-open-search]'));
    this.searchModal = document.querySelector('#shSearchModal');
    this.searchInput = document.querySelector('#shSearchInput');
    this.searchCloseBtn = document.querySelector('#shSearchCloseBtn');
    this.searchResultsContainer = document.querySelector('#shSearchResults');
    this.searchChips = Array.from(document.querySelectorAll('[data-sh-search-chip]'));

    // State
    this.activeDropdownItem = null;
    this.hoverTimeout = null;
    this.closeTimeout = null;
    this.isMobileMenuOpen = false;
    this.isSearchOpen = false;
    this.tickerIndex = 0;
    this.tickerTimer = null;
    this.scrollTicking = false;
    this.scrollThreshold = 120;
    this.scrollExitThreshold = 15;
    this.isScrolled = false;
    this.lastScrollToggleAt = 0;

    this.init();
  }

  /* ==========================================================================
     0. CANONICAL 7-ITEM NAVIGATION & MEGA MENU MARKUP SYNCHRONIZER
     Order: Home | Best Sellers | New Launches | Face Care | Body Care | Hair Care | Lip Care | Shop by Concern | Offers
     ========================================================================== */
  syncHeaderNavigationMarkup() {
    const p = this.basePrefix;
    const path = (window.location.pathname || '').toLowerCase();

    const isBestSale = path.includes('best-sale');
    const isNewLaunch = path.includes('new-launches');
    const isHairCare =
      path.includes('hair-care') ||
      path.includes('hair-serum') ||
      path.includes('hair-oil') ||
      path.includes('category-7') ||
      path.includes('shampoo-collection') ||
      path.includes('category-12') ||
      path.includes('oil-collection') ||
      path.includes('hair-bathing-care');
    const isSkinCare =
      path.includes('skin-care') ||
      path.includes('body-care') ||
      path.includes('kuliyal-podi') ||
      path.includes('category-2') ||
      path.includes('soap-collection') ||
      path.includes('category-11') ||
      path.includes('body-lotion-collection');
    const isFaceCare =
      path.includes('face-care') ||
      path.includes('face-serum') ||
      path.includes('category-1.') ||
      path.includes('serum-collection') ||
      path.includes('serum-oil-collection') ||
      path.includes('category-3') ||
      path.includes('face-cream-collection') ||
      path.includes('category-4') ||
      path.includes('face-wash-collection') ||
      path.includes('category-5') ||
      path.includes('face-gel-collection') ||
      path.includes('category-8') ||
      path.includes('face-toner-collection') ||
      path.includes('category-9') ||
      path.includes('moisturizer-collection') ||
      path.includes('category-10') ||
      path.includes('face-pack-collection');
    const isSensitivitySkin = path.includes('sensitivity-skin');
    const isLipCare = path.includes('lip-care') || path.includes('category-6');
    const isAbout = path.includes('about.html');
    const isContact = path.includes('contact.html');
    const isOrderTracking = path.includes('my-order-tracking.html');
    const isHome =
      !isBestSale &&
      !isHairCare &&
      !isSkinCare &&
      !isSensitivitySkin &&
      !isFaceCare &&
      !isLipCare &&
      !isAbout &&
      !isContact &&
      !isOrderTracking &&
      !path.includes('/product/') &&
      !path.includes('checkout');

    const chevronSvg = `
      <svg class="sh-nav__chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
        <polyline points="6 9 12 15 18 9"></polyline>
      </svg>
    `;

    // Synchronize Brand Logo size & Logo Text Image (image/logo/logo_text.png) across all pages
    const headerBrandTexts = this.root.querySelectorAll('.sh-brand__text');
    headerBrandTexts.forEach((bt) => {
      if (!bt.querySelector('.sh-brand__text-img')) {
        bt.innerHTML = `<img src="${p}image/logo/logo_text_trim.png" alt="Shine &amp; Happy — உங்கள் அழகின் அடையாளம்" class="sh-brand__text-img" width="240" height="92" />`;
      }
    });

    const mobileDrawerBrandText = document.querySelectorAll('#shMobileDrawer .sh-brand__text');
    mobileDrawerBrandText.forEach((bt) => {
      if (!bt.querySelector('.sh-brand__text-img')) {
        bt.innerHTML = `<img src="${p}image/logo/logo_text_trim.png" alt="Shine &amp; Happy — உங்கள் அழகின் அடையாளம்" class="sh-brand__text-img" width="180" height="70" />`;
      }
    });

    this.root.querySelectorAll('.sh-brand__logo').forEach((img) => {
      img.setAttribute('width', '74');
      img.setAttribute('height', '74');
    });

    /* ---- Shine & Happy approved header (Final Homepage Instructions, section 01) ---- */
    const isConcern = path.includes('shop-by-concern');
    const isOffers = path.includes('offers.html');
    const ic = {
      truck: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 4h13v11H1z"/><path d="M14 8h4l4 4v3h-8z"/><circle cx="5.5" cy="17.5" r="2"/><circle cx="17.5" cy="17.5" r="2"/></svg>',
      gift: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="8" width="18" height="4" rx="1"/><path d="M12 8v13M5 12v9h14v-9"/><path d="M7.5 8a2.5 2.5 0 0 1 0-5C11 3 12 8 12 8s1-5 4.5-5a2.5 2.5 0 0 1 0 5"/></svg>',
      box: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/></svg>',
      shield: '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="m9 12 2 2 4-4"/></svg>',
      wa: '<svg viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413Z"/></svg>'
    };
    const topInner = this.root.querySelector('.sh-topbar__inner');
    if (topInner) {
      topInner.classList.add('shx-topbar');
      topInner.innerHTML = `
        <span class="shx-topbar__item">${ic.truck}<span>Pan India Delivery Available</span></span>
        <span class="shx-topbar__sep" aria-hidden="true"></span>
        <a class="shx-topbar__item" href="${p}rewards.html">${ic.gift}<span>Shine Rewards &ndash; Shop &bull; Earn &bull; Redeem</span></a>
        <span class="shx-topbar__sep" aria-hidden="true"></span>
        <a class="shx-topbar__item" href="${p}my-order-tracking.html">${ic.box}<span>Track Order</span></a>
        <span class="shx-topbar__sep" aria-hidden="true"></span>
        <a class="shx-topbar__item" href="https://wa.me/919487281913" target="_blank" rel="noopener noreferrer">${ic.wa}<span>WhatsApp Support</span></a>`;
    }

    const sub = (href, img, name, meta) => `
                <a href="${p}${href}" class="sh-subcat-card">
                  <img src="${p}${img}" alt="${name}" class="sh-subcat-card__thumb" loading="lazy" />
                  <div class="sh-subcat-card__info">
                    <span class="sh-subcat-card__name">${name}</span>
                    <span class="sh-subcat-card__meta">${meta} &rarr;</span>
                  </div>
                </a>`;
    const mega = (key, id, href, label, active, eyebrow, title, viewAll, cards, extraCls = '') => `
        <li class="sh-nav__item" data-dropdown="${key}" role="none">
          <a href="${p}${href}" class="sh-nav__link ${active ? 'is-active' : ''}" aria-expanded="false" aria-haspopup="true" aria-controls="${id}" role="menuitem">
            <span>${label}</span>
            ${chevronSvg}
          </a>
          <div id="${id}" class="sh-mega" role="region" aria-label="${title}" aria-hidden="true">
            <div class="sh-mega__panel">
              <div class="sh-mega__header">
                <div>
                  <span class="sh-mega__eyebrow">${eyebrow}</span>
                  <h2 class="sh-mega__title">${title}</h2>
                </div>
                <a href="${p}${href}" class="sh-mega__view-all">${viewAll} &rarr;</a>
              </div>
              <div class="sh-mega__subcat-grid ${extraCls}">${cards}
              </div>
            </div>
          </div>
        </li>`;
    const concernLink = (slug, emoji, name) => `<a href="${p}shop-by-concern.html?concern=${slug}" class="shx-concern-link"><span aria-hidden="true">${emoji}</span><b>${name}</b><i aria-hidden="true">&rarr;</i></a>`;

    const navListEl = this.root.querySelector('.sh-nav__list');
    if (navListEl) {
      navListEl.innerHTML = `
        <li class="sh-nav__item" role="none">
          <a href="${p}index.html" class="sh-nav__link ${isHome ? 'is-active' : ''}" role="menuitem">Home</a>
        </li>
        <li class="sh-nav__item" role="none">
          <a href="${p}category/best-sale.html" class="sh-nav__link ${isBestSale ? 'is-active' : ''}" role="menuitem">Best Sellers</a>
        </li>
        <li class="sh-nav__item" role="none">
          <a href="${p}new-launches.html" class="sh-nav__link shx-nav-new ${isNewLaunch ? 'is-active' : ''}" role="menuitem">New Launches</a>
        </li>
        ${mega('facecare', 'shMegaFaceCare', 'category/face-care.html', 'Face Care', isFaceCare, 'Creams, Serums &amp; Gels', 'Face Care', 'View all Face Care',
          sub('category/face-serum.html', 'image/Serum Collection/2.webp', 'Face Serums', 'Arbutin, Niacinamide &amp; Kumkumadi') +
          sub('category/category-3.html', 'image/Cream/Manjistha Cream Herbal Skincare Display_03.webp', 'Face Creams', 'Day, Night &amp; Sunscreen') +
          sub('category/category-4.html', 'image/all_cat_banner/Aloe Vera Freshness Skincare Ad_10.webp', 'Face Wash Gel', 'Manjistha, Red Wine &amp; Aloe') +
          sub('category/category-5.html', 'image/Face Gel Collection/Saffron Fresh Face Gel Botanical Still Life_01.webp', 'Face Gels', 'Saffron, Red Wine &amp; Aloe') +
          sub('category/category-8.html', 'image/Face Toner Collection/Rose Toner in a Blooming Garden_02.webp', 'Face Toner', 'Rose &amp; Lavender') +
          sub('category/category-9.html', 'image/Moisturizer Collection/Greenlake Ceramide Moisturizer Botanical Still Life_01.webp', 'Moisturizer', 'Ceramide Moisturizer') +
          sub('category/category-10.html', 'image/Face Pack Collection/Organic Detan Pack Spa Display_01.webp', 'Face Pack', 'Detan &amp; Brightening'), 'sh-mega__subcat-grid--face')}
        ${mega('skincare', 'shMegaSkinCare', 'category/body-care.html', 'Body Care', isSkinCare || isSensitivitySkin, 'Soaps &amp; Body Care', 'Body Care', 'View all Body Care',
          sub('category/category-2.html', 'image/Soap/6.webp', 'Soaps', 'Herbal &amp; Goat Milk Soaps') +
          sub('category/category-11.html', 'image/Body Lotion/Papaya Body Lotion Botanical Glow_01.webp', 'Body Lotion', 'Papaya Body Lotion') +
          sub('category/kuliyal-podi.html', 'image/new_product/Greenlake Naturals Herbal Bath Powder Ad.webp', 'Herbal Bath Powder', 'Kuliyal Podi'))}
        ${mega('haircare', 'shMegaHairCare', 'category/hair-care.html', 'Hair Care', isHairCare, 'Oils, Shampoos &amp; Serums', 'Hair Care', 'View all Hair Care',
          sub('category/hair-oil.html', 'image/Hari Oil/Greenlake Herbal Hair Oil Botanical Showcase_01.webp', 'Hair Oil', 'Herbal &amp; Vetpalai Oil') +
          sub('category/category-7.html', 'image/Shampoo Collection/Hibiscus Shampoo Botanical Display_04.webp', 'Shampoos', 'Bhringraj, Hibiscus &amp; Aloe') +
          sub('category/hair-serum.html', 'image/Serum Collection/1.webp', 'Hair Serum', 'Rosemary &amp; Anti-Frizz') +
          sub('category/category-13.html', 'image/hairdye/Greenhido Herbal Hair Dye Pouch.webp', 'Hair Dye', 'Herbal Hair Dye'))}
        ${mega('lipcare', 'shMegaLipCare', 'category/lip-care.html', 'Lip Care', isLipCare, 'Lip Balms', 'Lip Care', 'View all Lip Care',
          sub('category/category-6.html', 'image/Lip Balm/1.webp', 'Lip Balms', 'Jars &amp; Sticks'))}
        <li class="sh-nav__item" data-dropdown="concern" role="none">
          <a href="${p}shop-by-concern.html" class="sh-nav__link ${isConcern ? 'is-active' : ''}" aria-expanded="false" aria-haspopup="true" aria-controls="shMegaConcern" role="menuitem">
            <span>Shop by Concern</span>
            ${chevronSvg}
          </a>
          <div id="shMegaConcern" class="sh-mega shx-mega--concern" role="region" aria-label="Shop by Concern" aria-hidden="true">
            <div class="sh-mega__panel">
              <div class="sh-mega__header">
                <div>
                  <span class="sh-mega__eyebrow">Find what suits you</span>
                  <h2 class="sh-mega__title">Shop by Concern</h2>
                </div>
                <a href="${p}shop-by-concern.html" class="sh-mega__view-all">View all concerns &rarr;</a>
              </div>
              <div class="shx-concern-grid">
                ${concernLink('oil-control-acne', '💧', 'Oil &amp; Acne Care')}
                ${concernLink('pigmentation-dark-spots', '🌗', 'Pigmentation &amp; Dark Spots')}
                ${concernLink('anti-aging-wrinkles', '✨', 'Anti-Aging &amp; Fine Lines')}
                ${concernLink('dryness-deep-moisturization', '💦', 'Dryness &amp; Hydration')}
                ${concernLink('skin-allergies-sensitive-care', '🛡️', 'Sensitive Skin Care')}
                ${concernLink('tan-removal-sun-protection', '☀️', 'Tan &amp; Sun Care')}
                ${concernLink('hair-fall-growth-scalp', '🌿', 'Hair Fall &amp; Scalp Care')}
                ${concernLink('grey-coverage-natural-color', '🖤', 'Grey Hair Coverage')}
                ${concernLink('lip-care', '💋', 'Lip Care')}
              </div>
            </div>
          </div>
        </li>
        <li class="sh-nav__item" role="none">
          <a href="${p}offers.html" class="sh-nav__link shx-offers-pill ${isOffers ? 'is-active' : ''}" role="menuitem"><b aria-hidden="true">%</b> Offers</a>
        </li>
      `;
    }

    // Two-row layout: logo | search | My Account, Wishlist, Bag  —  navigation row below
    const navbar = this.root.querySelector('.sh-navbar');
    const container = this.root.querySelector('.sh-navbar__container');
    const navEl = this.root.querySelector('.sh-nav');
    const actions = this.root.querySelector('.sh-actions');
    if (navbar && container && navEl && !navbar.querySelector('.shx-navrow')) {
      navbar.classList.add('shx-navbar');
      const row = document.createElement('div');
      row.className = 'shx-navrow';
      row.appendChild(navEl);
      navbar.appendChild(row);
      if (!container.querySelector('.shx-search')) {
        const form = document.createElement('form');
        form.className = 'shx-search';
        form.setAttribute('role', 'search');
        form.setAttribute('action', `${p}category/all-products.html`);
        form.innerHTML = `
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
          <input type="search" name="q" class="shx-search__input" placeholder="Search for soaps, serums, hair care, skincare..." aria-label="Search products, categories or concerns" autocomplete="off" />
          <div class="shx-search__results" role="listbox" hidden></div>`;
        if (actions) container.insertBefore(form, actions); else container.appendChild(form);
      }
      if (actions && !actions.querySelector('.shx-wish-btn')) {
        const wish = document.createElement('a');
        wish.className = 'shx-wish-btn';
        wish.href = `${p}wishlist.html`;
        wish.setAttribute('aria-label', 'Wishlist');
        wish.innerHTML = `<span class="shx-hico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8l1 1.1L12 21l7.8-7.6 1-1.1a5.5 5.5 0 0 0 0-7.7z"/></svg><i class="shx-count" data-shx-wish-count hidden>0</i></span><span class="shx-hlabel">Wishlist</span>`;
        const cartBtnEl = actions.querySelector('[data-sh-open-cart]');
        actions.insertBefore(wish, cartBtnEl || null);
      }
    }

    // Bag button label
    const cartBtn = this.root.querySelector('[data-sh-open-cart]');
    if (cartBtn) {
      const labelEl = cartBtn.querySelector('.sh-action-btn__label');
      if (labelEl) labelEl.textContent = 'Bag';
      cartBtn.setAttribute('aria-label', 'Open shopping bag');
    }

    // Search lives in the header bar now — remove the round search icon and the duplicate tracking icon
    this.root.querySelectorAll('.sh-actions [data-sh-open-search], .sh-actions [data-sh-open-tracking]').forEach((b) => b.remove());

    // Mobile drawer: same navigation order
    const drawerBody = document.querySelector('#shMobileDrawer .sh-mobile-drawer__body');
    if (drawerBody) {
      const dl = (href, label, cls = '') => `
        <div class="sh-mobile-accordion">
          <a href="${p}${href}" class="sh-mobile-accordion__trigger ${cls}" style="text-decoration:none;"><span>${label}</span><span>&rarr;</span></a>
        </div>`;
      drawerBody.innerHTML =
        dl('index.html', 'Home') +
        dl('category/best-sale.html', 'Best Sellers') +
        dl('new-launches.html', 'New Launches') +
        dl('category/face-care.html', 'Face Care') +
        dl('category/body-care.html', 'Body Care') +
        dl('category/hair-care.html', 'Hair Care') +
        dl('category/lip-care.html', 'Lip Care') +
        dl('shop-by-concern.html', 'Shop by Concern') +
        dl('offers.html', '% Offers', 'shx-drawer-offers') +
        `<div class="shx-drawer-sep">My Account</div>` +
        dl('my-account.html', 'My Account') +
        dl('wishlist.html', 'Wishlist') +
        dl('rewards.html', 'Shine Rewards') +
        dl('my-order-tracking.html', 'Track Order') +
        dl('contact.html', 'Contact Us');
    }
  }

  init() {
    this.bindScrollListener();
    this.bindDesktopNavigation();
    this.bindMobileDrawer();
    this.bindSearchModal();
    this.bindActionLinks();
    this.startAnnouncementTicker();

    // Initial indicator placement
    window.requestAnimationFrame(() => {
      const activeLink = this.root.querySelector('.sh-nav__link.is-active') || this.navLinks[0];
      if (activeLink) this.moveIndicatorTo(activeLink);
    });
  }

  /* ==========================================================================
     1. SCROLL-AWARE STICKY HEADER (rAF + Passive Listener)
     ========================================================================== */
  bindScrollListener() {
    const updateScrollState = () => {
      const scrollY = window.scrollY || window.pageYOffset || 0;
      const now = performance.now();

      // Hysteresis dead-zone (enter > 120px, exit < 15px) prevents sticky header height-shift flicker
      if (!this.isScrolled && scrollY > this.scrollThreshold) {
        if (now - this.lastScrollToggleAt >= 180) {
          this.isScrolled = true;
          this.lastScrollToggleAt = now;
          this.root.classList.add('is-scrolled');
        }
      } else if (this.isScrolled && scrollY < this.scrollExitThreshold) {
        if (now - this.lastScrollToggleAt >= 180) {
          this.isScrolled = false;
          this.lastScrollToggleAt = now;
          this.root.classList.remove('is-scrolled');
        }
      }
      this.scrollTicking = false;
    };

    window.addEventListener(
      'scroll',
      () => {
        if (!this.scrollTicking) {
          window.requestAnimationFrame(updateScrollState);
          this.scrollTicking = true;
        }
      },
      { passive: true }
    );

    updateScrollState();
  }

  /* ==========================================================================
     2. DESKTOP NAVIGATION, MEGA MENUS & ACTIVE INDICATOR
     ========================================================================== */
  moveIndicatorTo(linkEl) {
    if (!this.indicator || !this.navList || !linkEl) return;
    const navRect = this.navList.getBoundingClientRect();
    const linkRect = linkEl.getBoundingClientRect();
    if (linkRect.width === 0) return;

    const offsetLeft = linkRect.left - navRect.left;
    this.indicator.style.width = `${linkRect.width}px`;
    this.indicator.style.transform = `translateX(${offsetLeft}px)`;
    this.indicator.style.opacity = '1';
  }

  resetIndicator() {
    const currentActive = this.root.querySelector('.sh-nav__link.is-active');
    if (currentActive) {
      this.moveIndicatorTo(currentActive);
    } else if (this.indicator) {
      this.indicator.style.opacity = '0';
    }
  }

  bindDesktopNavigation() {
    // Move active indicator on link hover/focus
    this.navLinks.forEach((link) => {
      link.addEventListener('mouseenter', () => this.moveIndicatorTo(link));
      link.addEventListener('focus', () => this.moveIndicatorTo(link));
    });

    if (this.navList) {
      this.navList.addEventListener('mouseleave', () => {
        if (!this.activeDropdownItem) this.resetIndicator();
      });
    }

    // Mega menu & dropdown items
    this.navItems.forEach((item) => {
      const trigger = item.querySelector('.sh-nav__link');
      const panel = item.querySelector('.sh-mega, .sh-dropdown');
      if (!trigger || !panel) return;

      // Pointer hover with intent delay to prevent flicker
      item.addEventListener('mouseenter', () => {
        if (window.innerWidth <= 1024) return;
        clearTimeout(this.closeTimeout);
        this.hoverTimeout = setTimeout(() => {
          this.openDropdown(item);
        }, 65);
      });

      item.addEventListener('mouseleave', () => {
        if (window.innerWidth <= 1024) return;
        clearTimeout(this.hoverTimeout);
        this.closeTimeout = setTimeout(() => {
          if (this.activeDropdownItem === item) {
            this.closeAllDropdowns();
          }
        }, 160);
      });

      // Click / Touch toggle support: clicking the dropdown item opens/toggles the dropdown menu
      trigger.addEventListener('click', (e) => {
        e.preventDefault();
        const isExpanded = trigger.getAttribute('aria-expanded') === 'true';
        if (isExpanded && this.activeDropdownItem === item) {
          this.closeAllDropdowns();
        } else {
          this.openDropdown(item);
        }
      });

      // Keyboard navigation on trigger
      trigger.addEventListener('keydown', (e) => {
        if (e.key === 'ArrowDown') {
          e.preventDefault();
          this.openDropdown(item);
          const firstFocusable = panel.querySelector('a, button');
          if (firstFocusable) firstFocusable.focus();
        } else if (e.key === 'Escape') {
          this.closeAllDropdowns();
          trigger.focus();
        }
      });

      // Keyboard Escape inside panel
      panel.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
          e.preventDefault();
          this.closeAllDropdowns();
          trigger.focus();
        }
      });
    });

    // Outside click detection
    document.addEventListener('click', (e) => {
      if (this.activeDropdownItem && !this.root.contains(e.target)) {
        this.closeAllDropdowns();
      }
    });

    // Window resize cleanup
    window.addEventListener(
      'resize',
      () => {
        if (window.innerWidth <= 1024 && this.activeDropdownItem) {
          this.closeAllDropdowns();
        } else {
          this.resetIndicator();
        }
      },
      { passive: true }
    );
  }

  openDropdown(targetItem) {
    this.navItems.forEach((item) => {
      const trigger = item.querySelector('.sh-nav__link');
      const panel = item.querySelector('.sh-mega, .sh-dropdown');
      const isMatch = item === targetItem;

      if (trigger) trigger.setAttribute('aria-expanded', isMatch ? 'true' : 'false');
      if (panel) {
        panel.classList.toggle('is-open', isMatch);
        panel.setAttribute('aria-hidden', isMatch ? 'false' : 'true');
      }
    });

    this.activeDropdownItem = targetItem;
    const activeTrigger = targetItem.querySelector('.sh-nav__link');
    if (activeTrigger) this.moveIndicatorTo(activeTrigger);
  }

  closeAllDropdowns() {
    clearTimeout(this.hoverTimeout);
    clearTimeout(this.closeTimeout);
    this.navItems.forEach((item) => {
      const trigger = item.querySelector('.sh-nav__link');
      const panel = item.querySelector('.sh-mega, .sh-dropdown');
      if (trigger) trigger.setAttribute('aria-expanded', 'false');
      if (panel) {
        panel.classList.remove('is-open');
        panel.setAttribute('aria-hidden', 'true');
      }
    });
    this.activeDropdownItem = null;
    this.resetIndicator();
  }

  /* ==========================================================================
     3. MOBILE DRAWER & ACCORDIONS
     ========================================================================== */
  bindMobileDrawer() {
    if (this.hamburgerBtn) {
      this.hamburgerBtn.addEventListener('click', () => {
        if (this.isMobileMenuOpen) {
          this.closeMobileDrawer();
        } else {
          this.openMobileDrawer();
        }
      });
    }

    if (this.mobileCloseBtn) {
      this.mobileCloseBtn.addEventListener('click', () => this.closeMobileDrawer());
    }

    if (this.mobileBackdrop) {
      this.mobileBackdrop.addEventListener('click', () => this.closeMobileDrawer());
    }

    // Accordions inside mobile drawer
    this.mobileAccordions.forEach((acc) => {
      const btn = acc.querySelector('button.sh-mobile-accordion__trigger');
      if (!btn) return;

      btn.addEventListener('click', () => {
        const isOpen = acc.classList.contains('is-open');
        this.mobileAccordions.forEach((other) => {
          other.classList.remove('is-open');
          const otherBtn = other.querySelector('button.sh-mobile-accordion__trigger');
          if (otherBtn) otherBtn.setAttribute('aria-expanded', 'false');
        });

        if (!isOpen) {
          acc.classList.add('is-open');
          btn.setAttribute('aria-expanded', 'true');
        }
      });
    });

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && this.isMobileMenuOpen) {
        this.closeMobileDrawer();
      }
    });
  }

  openMobileDrawer() {
    this.closeAllDropdowns();
    this.isMobileMenuOpen = true;
    if (this.hamburgerBtn) this.hamburgerBtn.setAttribute('aria-expanded', 'true');
    if (this.mobileDrawer) {
      this.mobileDrawer.classList.add('is-open');
      this.mobileDrawer.setAttribute('aria-hidden', 'false');
    }
    if (this.mobileBackdrop) this.mobileBackdrop.classList.add('is-open');
    document.body.classList.add('sh-scroll-locked');
    // Let the drawer scroll by itself: keep the smooth-scroll engine (Lenis) out
    // of it and pause the page behind it while the menu is open.
    if (this.mobileDrawer) this.mobileDrawer.setAttribute('data-lenis-prevent', '');
    const lenis = window.greenlakeApp && window.greenlakeApp.lenis;
    if (lenis && lenis.stop) lenis.stop();

    if (this.mobileCloseBtn) {
      setTimeout(() => this.mobileCloseBtn.focus(), 100);
    }
  }

  closeMobileDrawer() {
    this.isMobileMenuOpen = false;
    if (this.hamburgerBtn) {
      this.hamburgerBtn.setAttribute('aria-expanded', 'false');
      this.hamburgerBtn.focus();
    }
    if (this.mobileDrawer) {
      this.mobileDrawer.classList.remove('is-open');
      this.mobileDrawer.setAttribute('aria-hidden', 'true');
    }
    if (this.mobileBackdrop) this.mobileBackdrop.classList.remove('is-open');
    if (!this.isSearchOpen) {
      document.body.classList.remove('sh-scroll-locked');
    }
    const lenis = window.greenlakeApp && window.greenlakeApp.lenis;
    if (lenis && lenis.start) lenis.start();
  }

  /* ==========================================================================
     4. INSTANT SEARCH OVERLAY
     ========================================================================== */
  bindSearchModal() {
    this.searchOpenBtns.forEach((btn) => {
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        this.openSearchModal();
      });
    });

    if (this.searchCloseBtn) {
      this.searchCloseBtn.addEventListener('click', () => this.closeSearchModal());
    }

    if (this.searchModal) {
      this.searchModal.addEventListener('click', (e) => {
        if (e.target === this.searchModal) this.closeSearchModal();
      });
    }

    // Keyboard shortcut Ctrl+K or Cmd+K
    document.addEventListener('keydown', (e) => {
      if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 'k') {
        e.preventDefault();
        if (this.isSearchOpen) {
          this.closeSearchModal();
        } else {
          this.openSearchModal();
        }
      } else if (e.key === 'Escape' && this.isSearchOpen) {
        this.closeSearchModal();
      }
    });

    if (this.searchInput) {
      this.searchInput.addEventListener('input', () => {
        const query = this.searchInput.value.trim();
        this.performInstantSearch(query);
      });
    }

    this.searchChips.forEach((chip) => {
      chip.addEventListener('click', () => {
        const term = chip.getAttribute('data-sh-search-chip') || chip.textContent.trim();
        if (this.searchInput) {
          this.searchInput.value = term;
          this.performInstantSearch(term);
          this.searchInput.focus();
        }
      });
    });
  }

  openSearchModal() {
    this.closeAllDropdowns();
    if (this.isMobileMenuOpen) this.closeMobileDrawer();

    this.isSearchOpen = true;
    if (this.searchModal) {
      this.searchModal.classList.add('is-open');
      this.searchModal.setAttribute('aria-hidden', 'false');
    }
    document.body.classList.add('sh-scroll-locked');

    this.performInstantSearch(this.searchInput ? this.searchInput.value.trim() : '');
    if (this.searchInput) {
      setTimeout(() => this.searchInput.focus(), 80);
    }
  }

  closeSearchModal() {
    this.isSearchOpen = false;
    if (this.searchModal) {
      this.searchModal.classList.remove('is-open');
      this.searchModal.setAttribute('aria-hidden', 'true');
    }
    if (!this.isMobileMenuOpen) {
      document.body.classList.remove('sh-scroll-locked');
    }
  }

  performInstantSearch(query) {
    window.dispatchEvent(new CustomEvent('shine:search', { detail: { query } }));

    if (!this.searchResultsContainer) return;
    const catalog = window.GLOWORA_PRODUCTS || window.SHINE_PRODUCTS || [];
    if (!catalog.length) return;

    const normalized = query.toLowerCase();
    const matches = normalized
      ? catalog.filter(
          (p) =>
            p.name.toLowerCase().includes(normalized) ||
            (p.category && p.category.toLowerCase().includes(normalized)) ||
            (p.categoryName && p.categoryName.toLowerCase().includes(normalized)) ||
            (p.description && p.description.toLowerCase().includes(normalized)) ||
            (p.skinTypes && p.skinTypes.some((s) => s.toLowerCase().includes(normalized))) ||
            (p.concerns && p.concerns.some((c) => c.toLowerCase().includes(normalized)))
        )
      : catalog.slice(0, 8);

    if (matches.length === 0) {
      this.searchResultsContainer.innerHTML = `
        <div class="sh-search-empty">
          No products found matching "<strong>${this.escapeHtml(query)}</strong>". Try searching for Manjistha, Goat Milk, Serum, or Shampoo.
        </div>
      `;
      return;
    }

    const basePrefix = this.basePrefix;
    this.searchResultsContainer.innerHTML = matches
      .slice(0, 9)
      .map((item) => {
        const livePricing = window.gloworaStore && typeof window.gloworaStore.calculatePricing === 'function'
          ? window.gloworaStore.calculatePricing(item) : null;
        const unitPrice = livePricing ? livePricing.effectivePrice : (item.salePrice || item.offerPrice || item.cartPrice || item.regularPrice);
        const priceLabel = unitPrice ? `₹${unitPrice}` : 'Enquire';
        const imgSrc = basePrefix + (item.frontImage || item.image);
        const detailHref = `${basePrefix}product/product-detail.html?id=${encodeURIComponent(item.id)}`;
        // final report §09: same wishlist heart in search results
        return `
          <div class="sh-search-result-wrap">
          <a href="${detailHref}" class="sh-search-result-item" data-sh-product-id="${item.id}">
            <img src="${imgSrc}" alt="${this.escapeHtml(item.name)}" class="sh-search-result-item__img" loading="lazy" />
            <div>
              <span class="sh-search-result-item__title">${this.escapeHtml(item.name)}</span>
              <span class="sh-search-result-item__meta">${this.escapeHtml(item.categoryName || item.category)} • ${priceLabel}</span>
            </div>
          </a>
          ${window.shHeartBtn ? window.shHeartBtn(item.id) : ''}
          </div>
        `;
      })
      .join('');
  }

  /* ==========================================================================
     5. NAVIGATION FILTER & ACTION DISPATCHERS
     ========================================================================== */
  bindActionLinks() {
    // Filter links inside Mega Menus, Topbar, and Mobile Drawer
    document.querySelectorAll('[data-sh-filter-type]').forEach((link) => {
      link.addEventListener('click', () => {
        const filterType = link.getAttribute('data-sh-filter-type');
        const filterValue = link.getAttribute('data-sh-filter-value');

        this.closeAllDropdowns();
        if (this.isMobileMenuOpen) this.closeMobileDrawer();

        window.dispatchEvent(
          new CustomEvent('shine:filter', {
            detail: { type: filterType, value: filterValue }
          })
        );
      });
    });

    // Cart Drawer Triggers
    document.querySelectorAll('[data-sh-open-cart]').forEach((btn) => {
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        this.closeAllDropdowns();
        if (this.isMobileMenuOpen) this.closeMobileDrawer();
        window.dispatchEvent(new CustomEvent('shine:open-cart'));
      });
    });

    // Order Tracking Triggers (Topbar & 7th Main Nav Item)
    document.querySelectorAll('[data-sh-open-tracking], [data-sh-nav-tracking]').forEach((btn) => {
      btn.addEventListener('click', (e) => {
        const trackingSection = document.querySelector('#shipping-tracking-section');
        if (trackingSection) {
          e.preventDefault();
          this.closeAllDropdowns();
          if (this.isMobileMenuOpen) this.closeMobileDrawer();
          window.dispatchEvent(new CustomEvent('shine:open-tracking'));
          trackingSection.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
      });
    });
  }

  /* ==========================================================================
     6. TOPBAR ANNOUNCEMENT TICKER
     ========================================================================== */
  startAnnouncementTicker() {
    if (this.tickerMessages.length <= 1) return;
    this.tickerTimer = setInterval(() => {
      this.tickerMessages[this.tickerIndex].classList.remove('is-active');
      this.tickerIndex = (this.tickerIndex + 1) % this.tickerMessages.length;
      this.tickerMessages[this.tickerIndex].classList.add('is-active');
    }, 4200);
  }

  escapeHtml(str) {
    return String(str)
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }
}

document.addEventListener('DOMContentLoaded', () => {
  window.shineHeader = new ShineHeaderController('#shHeaderRoot');
});

/* Smooth scrolling on every page: pause CSS animations in sections that are off screen
   (they resume as soon as the section scrolls back into view). */
(function () {
  if (!('IntersectionObserver' in window)) return;
  var st = document.createElement('style');
  st.textContent = '.sh-offscreen,.sh-offscreen *,.sh-offscreen *::before,.sh-offscreen *::after{animation-play-state:paused!important}';
  (document.head || document.documentElement).appendChild(st);
  function init() {
    var els = document.querySelectorAll('main > section, main > div, body > section, body > div > section, footer');
    if (!els.length) return;
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) { e.target.classList.toggle('sh-offscreen', !e.isIntersecting); });
    }, { rootMargin: '250px 0px' });
    els.forEach(function (el) { io.observe(el); });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();

/* Smooth scrolling: while the user is actively scrolling, freeze the decorative looping
   animations (blurred aurora, beams, glow orbs, particles…). They continue ~200ms after
   scrolling stops, so the look at rest is unchanged but scrolling no longer stutters.
   Uses the Web Animations API (playbackRate) so no page-wide style recalculation happens. */
(function () {
  if (!document.getAnimations) return;
  var t = 0, frozen = null;
  function freeze() {
    frozen = [];
    var list = document.getAnimations();
    for (var i = 0; i < list.length; i++) {
      var a = list[i];
      try {
        if (a.playbackRate !== 1 || !a.effect || a.effect.getComputedTiming().iterations !== Infinity) continue;
        a.playbackRate = 0; frozen.push(a);
      } catch (e) {}
    }
  }
  function thaw() {
    var f = frozen; frozen = null;
    if (f) for (var i = 0; i < f.length; i++) { try { f[i].playbackRate = 1; } catch (e) {} }
  }
  window.addEventListener('scroll', function () {
    if (!frozen) freeze();
    clearTimeout(t); t = setTimeout(thaw, 200);
  }, { passive: true });
})();

/* WhatsApp logo on every WhatsApp link that does not already show an icon
   (topbar "WhatsApp Support", support / order buttons, help cards, JS-rendered links). */
(function () {
  var D = 'M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 0 1 2.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0 0 12.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 0 0 5.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 0 0-3.48-8.413Z';
  var st = document.createElement('style');
  st.textContent = '.sh-wa-ico{display:inline-flex;align-items:center;justify-content:center;flex:0 0 auto;width:1.15em;height:1.15em;margin-right:.4em;vertical-align:-.2em;color:#25D366}.sh-wa-ico svg{width:100%;height:100%;display:block}.sh-whatsapp-btn .sh-wa-ico,[class*="btn"] .sh-wa-ico{color:currentColor}';
  (document.head || document.documentElement).appendChild(st);
  function add(root) {
    var links = (root || document).querySelectorAll('a[href*="wa.me/"],a[href*="api.whatsapp.com"],a[href*="whatsapp://"]');
    for (var i = 0; i < links.length; i++) {
      var a = links[i];
      if (a.querySelector('svg,img,i,.sh-wa-ico') || !a.textContent.trim()) continue;
      var s = document.createElement('span');
      s.className = 'sh-wa-ico'; s.setAttribute('aria-hidden', 'true');
      s.innerHTML = '<svg viewBox="0 0 24 24" fill="currentColor"><path d="' + D + '"/></svg>';
      a.insertBefore(s, a.firstChild);
    }
  }
  function init() {
    add();
    if ('MutationObserver' in window) {
      var q = 0;
      new MutationObserver(function () { if (!q) q = setTimeout(function () { q = 0; add(); }, 300); }).observe(document.body, { childList: true, subtree: true });
    }
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
