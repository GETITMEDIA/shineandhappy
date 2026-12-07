
/* Display name rule (Customer Account instructions 01): registered name, else "Shine" + last 4 digits of mobile. Never the full number. */
window.shDisplayName = window.shDisplayName || function (u) {
  u = u || {};
  var n = String(u.name || '').trim();
  if (n && !/^\+?\d[\d\s-]{5,}$/.test(n) && n.indexOf('@') < 0) return n;
  var m = String(u.mobile || u.phone || '').replace(/\D+/g, '');
  if (m.length >= 4) return 'Shine ' + m.slice(-4);
  var e = String(u.email || '');
  return e ? e.split('@')[0].slice(0, 12) : 'Shine Member';
};
/**
 * ============================================================================
 * GLOWORA / SHINE & HAPPY (GREENLAKE NATURALS) — PHASE 2 E-COMMERCE ENGINE
 * Persistent Cart (localStorage + PHP JSON API), Category Page Renderer,
 * & Dynamic 4-View Product Detail Page Controller
 * ============================================================================
 */

// Offers are managed in the Admin Panel (Offers & Coupons). Product prices arrive from
// api/catalog.php with the best automatic offer already applied — nothing is hard-coded here.
window.gloworaActiveDiscount = null;

/* Live offer texts on the page (announcement bar, banners) — filled from the admin's
   automatic offers; removed when no offer is running. Runs immediately so the header
   ticker (initialised on DOMContentLoaded) only rotates real messages. */
(function applyLiveOfferTexts() {
  const offers = Array.isArray(window.GLOWORA_LIVE_OFFERS) ? window.GLOWORA_LIVE_OFFERS : [];
  const rank = { sitewide: 0, products: 1, combo: 2, cart: 3 };
  const best = offers.slice().sort((a, b) => (rank[a.type] ?? 9) - (rank[b.type] ?? 9))[0] || null;
  const run = () => {
    document.querySelectorAll('[data-live-offer]').forEach((el) => {
      const mode = el.getAttribute('data-live-offer');
      if (best) {
        if (mode === 'summary') el.textContent = `${best.name} — ${best.summary}`;
        else if (mode === 'badge-suffix') el.textContent = ` • ${best.badge} ACTIVE`;
        else if (mode === 'badge') el.textContent = best.badge;
        el.hidden = false;
      } else if (mode === 'badge-suffix') {
        el.textContent = '';
      } else if (el.classList.contains('sh-topbar__message')) {
        if (el.classList.contains('is-active') && el.parentNode) {
          const next = el.parentNode.querySelector('.sh-topbar__message:not([data-live-offer])');
          if (next) next.classList.add('is-active');
        }
        el.remove();
      } else {
        el.hidden = true;
      }
    });
  };
  run();
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run);
})();

class GloworaStoreEngine {
  constructor() {
    this.storageKey = 'glowora_cart_v1';
    this.customImagesKey = 'glowora_custom_views_v1';
    this.categories = window.GLOWORA_CATEGORIES || [];
    this.products = window.GLOWORA_PRODUCTS || window.SHINE_PRODUCTS || [];
    this.basePrefix = document.body.getAttribute('data-base-prefix') || '';
    this.activeDiscount = null;
    this.cart = this.loadCart();
    this.customViews = this.loadCustomViews();

    this.init();
  }

  /* Hard-coded marketing prices on content pages → live prices.
     <span data-live-price="product-id">₹123</span>, and 3D showcase buttons (data-3d-id + data-3d-sub). */
  applyLivePriceBindings() {
    const fmt = (n) => (Math.round(n * 100) % 100 === 0 ? String(Math.round(n)) : Number(n).toFixed(2));
    document.querySelectorAll('[data-live-price]').forEach((el) => {
      const p = this.findProduct(el.getAttribute('data-live-price'));
      if (p) el.textContent = `₹${fmt(this.calculatePricing(p).effectivePrice)}`;
    });
    document.querySelectorAll('[data-3d-id][data-3d-sub]').forEach((el) => {
      const p = this.findProduct(el.getAttribute('data-3d-id'));
      const sub = el.getAttribute('data-3d-sub');
      if (p && sub) el.setAttribute('data-3d-sub', sub.replace(/₹\s?\d+(\.\d+)?/, `₹${fmt(this.calculatePricing(p).effectivePrice)}`));
    });
  }

  init() {
    this.ensureToastElement();
    this.applyLivePriceBindings();
    this.bindCartDrawerUI();
    this.initGlobalDiscountSystem();
    this.renderCartUI();
    this.initCategoryPageIfPresent();
    this.initProductDetailPageIfPresent();
    this.ensureFestivalCelebration();
  }

  /* --------------------------------------------------------------------------
     GLOBAL AUTOMATIC DISCOUNT SYSTEM (Live Campaign Synchronization & Calculation)
     -------------------------------------------------------------------------- */
  initGlobalDiscountSystem() {
    try {
      const cached = sessionStorage.getItem('glowora_active_discount_cache');
      if (cached) {
        const parsed = JSON.parse(cached);
        if (parsed && typeof parsed === 'object') {
          this.activeDiscount = parsed;
          window.gloworaActiveDiscount = this.activeDiscount;
        }
      }
    } catch (e) {}

    const apiUrl = `${this.basePrefix}backend/discount/index.php`;
    const fallbackUrl = `${this.basePrefix}data/discount_campaigns.json`;

    const handleDiscountResponse = (disc) => {
      this.activeDiscount = (disc && disc.active) ? disc : null;
      window.gloworaActiveDiscount = this.activeDiscount;
      
      try {
        if (this.activeDiscount) {
          sessionStorage.setItem('glowora_active_discount_cache', JSON.stringify(this.activeDiscount));
        } else {
          sessionStorage.removeItem('glowora_active_discount_cache');
        }
      } catch (e) {}

      this.recalculateCartPrices();
      this.renderCartUI();
      this.refreshProductDetailPagePricing();
      this.refreshCategoryPagePricing();

      if (window.gloworaCheckout && typeof window.gloworaCheckout.refreshCheckoutSummaryAndCouriers === 'function') {
        window.gloworaCheckout.refreshCheckoutSummaryAndCouriers();
      }

      window.dispatchEvent(new CustomEvent('glowora:discount-updated', { detail: this.activeDiscount }));
    };

    if (window.location.protocol !== 'file:') {
      fetch(apiUrl, { cache: 'no-store' })
        .then((res) => {
          if (!res.ok) throw new Error('API fetch error');
          return res.json();
        })
        .then((data) => {
          if (data && data.success !== undefined) {
            handleDiscountResponse(data.active ? data : null);
          }
        })
        .catch(() => {
          this.fetchFallbackDiscount(fallbackUrl, handleDiscountResponse);
        });
    } else {
      this.fetchFallbackDiscount(fallbackUrl, handleDiscountResponse);
    }
  }

  fetchFallbackDiscount(fallbackUrl, callback) {
    fetch(fallbackUrl, { cache: 'no-store' })
      .then((res) => res.json())
      .then((data) => {
        const now = Date.now();
        let activeCamp = null;
        if (data && Array.isArray(data.campaigns)) {
          for (const c of data.campaigns) {
            if (c.enabled) {
              const start = new Date(c.startDate).getTime();
              const end = new Date(c.endDate).getTime();
              if (now >= start && now <= end) {
                activeCamp = {
                  active: true,
                  status: 'ACTIVE',
                  campaignId: c.id,
                  campaignName: c.name,
                  discountPercent: Number(c.discountPercent),
                  startDate: c.startDate,
                  endDate: c.endDate,
                  durationDays: c.durationDays
                };
                break;
              }
            }
          }
        }
        callback(activeCamp);
      })
      .catch(() => callback(null));
  }

  calculatePricing(product) {
    if (!product) {
      return {
        effectivePrice: 150,
        originalPrice: null,
        hasDiscount: false,
        discountPercent: 0,
        discountAmount: 0,
        badge: '',
        badgeClass: '',
        isGlobal: false
      };
    }

    // 0. Live catalog (api/catalog.php): the server already applied the best automatic offer.
    if (Object.prototype.hasOwnProperty.call(product, 'offer')) {
      const base = Number(product.basePrice || product.cartPrice || product.salePrice || product.offerPrice || product.price || 0);
      const mrp = Number(product.regularPrice || product.mrp || 0);
      if (product.offer && Number(product.livePrice) < base) {
        const price = Number(product.livePrice);
        const amt = Math.round((base - price) * 100) / 100;
        return {
          effectivePrice: price,
          originalPrice: base,
          hasDiscount: true,
          discountPercent: Math.round(Number(product.offer.percent) || (base > 0 ? (amt / base) * 100 : 0)),
          discountAmount: amt,
          badge: product.offer.badge || 'OFFER',
          badgeClass: 'sh-product-card__discount--global',
          isGlobal: true,
          offerName: product.offer.name || ''
        };
      }
      const hasMrp = mrp > base && base > 0;
      const mrpPct = hasMrp ? Math.round(((mrp - base) / mrp) * 100) : 0;
      return {
        effectivePrice: base,
        originalPrice: hasMrp ? mrp : null,
        hasDiscount: hasMrp,
        discountPercent: mrpPct,
        discountAmount: hasMrp ? Math.round((mrp - base) * 100) / 100 : 0,
        badge: hasMrp ? `Save ${mrpPct}%` : '',
        badgeClass: '',
        isGlobal: false
      };
    }

    const baseOriginal = Number(
      product.originalSellingPrice || product.cartPrice || product.salePrice || product.offerPrice || product.price || 150
    );

    // 1. Legacy static catalog only: apply the site-wide discount reported by the server.
    //    (Never for live-catalog objects, which already include it — avoids double discounts.)
    const discountObj = (this && this.activeDiscount) || window.gloworaActiveDiscount;
    if (window.GLOWORA_CATALOG_SOURCE !== 'live' && discountObj && discountObj.active && Number(discountObj.discountPercent) > 0) {
      const pct = Number(discountObj.discountPercent);
      const discountAmount = Math.round(baseOriginal * (pct / 100) * 100) / 100;
      const finalPrice = Math.round((baseOriginal - discountAmount) * 100) / 100;
      return {
        effectivePrice: finalPrice,
        originalPrice: baseOriginal,
        hasDiscount: true,
        discountPercent: pct,
        discountAmount: discountAmount,
        badge: `${pct}% OFF`,
        badgeClass: 'sh-product-card__discount--global',
        isGlobal: true
      };
    }

    // 2. When No Global Discount is Active: Standard catalog regular price / MRP vs offer price
    const salePrice = product.salePrice || product.offerPrice;
    const regularPrice = product.regularPrice || product.mrp;
    const effectivePrice = salePrice || product.cartPrice || 150;
    const hasCatalogDiscount = !!(regularPrice && salePrice && Number(regularPrice) > Number(salePrice));
    const pct = hasCatalogDiscount ? Math.round(((Number(regularPrice) - Number(salePrice)) / Number(regularPrice)) * 100) : 0;

    return {
      effectivePrice: Number(effectivePrice),
      originalPrice: hasCatalogDiscount ? Number(regularPrice) : null,
      hasDiscount: hasCatalogDiscount,
      discountPercent: pct,
      discountAmount: hasCatalogDiscount ? Math.round((Number(regularPrice) - Number(salePrice)) * 100) / 100 : 0,
      badge: hasCatalogDiscount ? `Save ${pct}%` : '',
      badgeClass: '',
      isGlobal: false
    };
  }

  parseProductWeightGrams(productOrWeight, defaultGrams = 100) {
    const parseStr = (raw) => this.parseWeightStringToGrams(raw);

    if (productOrWeight && typeof productOrWeight === 'object') {
      const unitHint = String(productOrWeight.weightUnit || 'g').trim().toLowerCase();
      const unitF = this.weightUnitFactor(unitHint) || 1;
      if (productOrWeight.weightGrams !== undefined && productOrWeight.weightGrams !== null && productOrWeight.weightGrams !== '') {
        if (typeof productOrWeight.weightGrams === 'number' && !isNaN(productOrWeight.weightGrams) && productOrWeight.weightGrams > 0) {
          return Math.round(productOrWeight.weightGrams * unitF * 10000) / 10000;
        }
        const parsed = parseStr(productOrWeight.weightGrams);
        if (parsed > 0) return parsed;
      }
      if (productOrWeight.weight !== undefined && productOrWeight.weight !== null && productOrWeight.weight !== '') {
        if (typeof productOrWeight.weight === 'number' && !isNaN(productOrWeight.weight) && productOrWeight.weight > 0) {
          return Math.round(productOrWeight.weight * unitF * 10000) / 10000;
        }
        const parsed = parseStr(productOrWeight.weight);
        if (parsed > 0) return parsed;
      }
      if (productOrWeight.size) {
        const parsed = parseStr(productOrWeight.size);
        if (parsed > 0) return parsed;
      }
      return defaultGrams;
    }

    if (typeof productOrWeight === 'number' && !isNaN(productOrWeight) && productOrWeight > 0) {
      return productOrWeight;
    }
    if (typeof productOrWeight === 'string') {
      const parsed = parseStr(productOrWeight);
      if (parsed > 0) return parsed;
    }
    return defaultGrams;
  }

  /* Weight units -> grams. Same table as backend/courier/index.php (1 ml = 1 g, 1000 g = 1 kg). */
  weightUnitFactor(unit) {
    const u = String(unit || '').trim().toLowerCase().replace(/\.$/, '');
    const T = {
      mg: 0.001, milligram: 0.001, milligrams: 0.001,
      g: 1, gm: 1, gms: 1, gr: 1, grm: 1, grms: 1, gram: 1, grams: 1, gramme: 1, grammes: 1,
      kg: 1000, kgs: 1000, kilo: 1000, kilos: 1000, kilogram: 1000, kilograms: 1000,
      ml: 1, mls: 1, millilitre: 1, millilitres: 1, milliliter: 1, milliliters: 1, cc: 1,
      cl: 10, centilitre: 10, centiliter: 10, dl: 100, decilitre: 100, deciliter: 100,
      l: 1000, lt: 1000, ltr: 1000, ltrs: 1000, litre: 1000, litres: 1000, liter: 1000, liters: 1000,
      oz: 28.349523125, ounce: 28.349523125, ounces: 28.349523125,
      lb: 453.59237, lbs: 453.59237, pound: 453.59237, pounds: 453.59237
    };
    return T[u] || 0;
  }

  parseWeightStringToGrams(raw) {
    let clean = String(raw == null ? '' : raw).trim().toLowerCase();
    if (!clean) return 0;
    clean = clean.replace(/(\d),(\d{3})(?!\d)/g, '$1$2').replace(/(\d),(\d)/g, '$1.$2');
    const pack = clean.match(/(\d+)\s*(?:x|\*|\u00d7)\s*(\d+(?:\.\d+)?)\s*([a-z]+)/);
    if (pack && this.weightUnitFactor(pack[3]) > 0) {
      return Math.round(parseInt(pack[1], 10) * parseFloat(pack[2]) * this.weightUnitFactor(pack[3]) * 10000) / 10000;
    }
    const m = clean.match(/(\d+(?:\.\d+)?|\.\d+)\s*([a-z]+)?/);
    if (!m) return 0;
    const val = parseFloat(m[1]);
    const unit = m[2] || 'g';
    const f = this.weightUnitFactor(unit);
    if (!f) return 0;
    return val > 0 ? Math.round(val * f * 10000) / 10000 : 0;
  }

  /* "0.2 kg" — weights are shown to customers in kg */
  formatWeightKg(weightGrams) {
    const kg = Math.round((Number(weightGrams) || 0) * 1000) / 1000000;
    return `${String(kg)} kg`;
  }

  formatWeightGrams(weightGrams) {
    const num = Number(weightGrams) || 0;
    if (Number.isInteger(num)) return String(num);
    return String(Math.round(num * 100) / 100);
  }

  recalculateCartPrices() {
    let changed = false;
    for (const item of this.cart) {
      const prod = this.findProduct(item.id);
      if (prod) {
        const pricing = this.calculatePricing(prod);
        const exactWeight = this.parseProductWeightGrams(prod, item.weightGrams || 100);
        if (
          item.price !== pricing.effectivePrice ||
          item.originalPrice !== pricing.originalPrice ||
          item.weightGrams !== exactWeight
        ) {
          item.price = pricing.effectivePrice;
          item.originalPrice = pricing.originalPrice;
          item.discountPercent = pricing.discountPercent;
          item.weightGrams = exactWeight;
          changed = true;
        }
      }
    }
    if (changed) {
      this.saveCart();
    }
  }

  refreshProductDetailPagePricing() {
    if (this.activeDetailProduct && document.querySelector('#gwProductDetailRoot')) {
      this.renderProductDetailView(this.activeDetailProduct);
    }
  }

  refreshCategoryPagePricing() {
    if (document.querySelector('#gwCategoryPageRoot')) {
      this.initCategoryPageIfPresent();
    }
  }

  ensureFestivalCelebration() {
    if (window.location.pathname.includes('/admin-main/') || window.location.pathname.includes('/admin-courier/')) {
      return;
    }
    if (!document.querySelector('script[src*="festival-celebration.js"]')) {
      if (!document.querySelector('link[href*="festival-celebration.css"]')) {
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = `${this.basePrefix}css/festival-celebration.css`;
        document.head.appendChild(link);
      }
      const s = document.createElement('script');
      s.src = `${this.basePrefix}js/festival-celebration.js`;
      s.defer = true;
      document.body.appendChild(s);
    }
  }

  /* --------------------------------------------------------------------------
     1. PERSISTENT CART MANAGEMENT (Preserved Across All Pages + PHP Sync)
     -------------------------------------------------------------------------- */
  loadCart() {
    try {
      const raw = localStorage.getItem(this.storageKey);
      if (!raw) return [];
      const parsed = JSON.parse(raw);
      return Array.isArray(parsed) ? parsed : [];
    } catch (e) {
      return [];
    }
  }

  saveCart() {
    try {
      localStorage.setItem(this.storageKey, JSON.stringify(this.cart));
    } catch (e) {
      // ignore storage quota errors
    }
    this.syncWithPhpBackend();
    this.renderCartUI();
  }

  syncWithPhpBackend() {
    const apiUrl = `${this.basePrefix}backend/cart/index.php`;
    if (window.location.protocol === 'file:') return;
    fetch(apiUrl, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'sync', items: this.cart })
    }).catch(() => {});
  }

  findProduct(idOrSlug) {
    return (
      this.products.find((p) => p.id === idOrSlug || p.slug === idOrSlug) || null
    );
  }

  addToCart(productId, quantity = 1, customImage = null, triggerElement = null) {
    const prod = this.findProduct(productId);
    if (!prod) return;

    const addQty = Math.max(1, parseInt(quantity, 10) || 1);
    const pricing = this.calculatePricing(prod);
    const unitPrice = pricing.effectivePrice;
    const rawImg = customImage || prod.frontImage || prod.image;
    const cleanImg = rawImg ? rawImg.replace(/^(\.\.\/)+/, '') : '';

    const unitWeight = this.parseProductWeightGrams(prod, 100);
    const existing = this.cart.find((item) => item.id === prod.id);
    if (existing) {
      existing.qty += addQty;
      existing.price = unitPrice;
      existing.originalPrice = pricing.originalPrice;
      existing.discountPercent = pricing.discountPercent;
      existing.weightGrams = unitWeight;
    } else {
      this.cart.push({
        id: prod.id,
        name: prod.name,
        image: cleanImg,
        price: unitPrice,
        originalPrice: pricing.originalPrice,
        discountPercent: pricing.discountPercent,
        size: prod.size || 'Standard',
        weightGrams: unitWeight,
        qty: addQty
      });
    }

    // 1. Immediately update cart state, count & subtotal (never delayed by animation)
    this.saveCart();

    // 2. Launch smooth curved Flying-to-Cart animation from the clicked product image to the header cart icon
    const resolvedImgSrc =
      cleanImg && cleanImg.startsWith('data:') ? cleanImg : `${this.basePrefix}${cleanImg}`;
    this.animateFlyToCart(triggerElement, resolvedImgSrc, () => {
      this.triggerCartArrivalEffects();
      this.showToast(prod.name, addQty, unitPrice, cleanImg);
    });
  }

  /* --------------------------------------------------------------------------
     FLYING-TO-CART CURVED BEZIER ANIMATION + CART BOUNCE & BADGE POP
     -------------------------------------------------------------------------- */
  resolveSourceImageElement(triggerEl) {
    if (!triggerEl) return null;

    // 1. Product Detail Page main stage image or first thumbnail
    if (triggerEl.id === 'gwPdAddToCartBtn' || triggerEl.closest('.gw-pd-info')) {
      const mainImg = document.querySelector('#gwPdMainImg');
      if (mainImg && mainImg.offsetWidth > 0) return mainImg;
      const thumbImg = document.querySelector('.gw-pd-thumb-slot__img');
      if (thumbImg) return thumbImg;
    }

    // 2. Standard Product Card (.sh-product-card)
    const prodCard = triggerEl.closest('.sh-product-card');
    if (prodCard) {
      return prodCard.querySelector('.sh-product-card__img');
    }

    // 3. Best Sellers Arched Fan Card (.bs-card)
    const bsCard = triggerEl.closest('.bs-card');
    if (bsCard) {
      const slot = bsCard.querySelector('.bs-card__slot');
      if (slot && slot.hasAttribute('data-slot')) {
        const floatingImg = document.querySelector('#floatingProductImg');
        const floatingWrap = document.querySelector('#floating-product');
        if (floatingImg && floatingWrap && !floatingWrap.classList.contains('is-docked')) {
          return floatingImg;
        }
      }
      return bsCard.querySelector('.bs-card__cutout') || bsCard.querySelector('.bs-card__bg');
    }

    // 4. Interactive 3D Showcase (#showcase-3d)
    if (triggerEl.id === 'nx3dAddBtn' || triggerEl.closest('#showcase-3d')) {
      return document.querySelector('#nx3dBottleImg');
    }

    // 5. Promotional Offer Card (.nx-promo-card)
    const promoCard = triggerEl.closest('.nx-promo-card');
    if (promoCard) {
      return promoCard.querySelector('.nx-promo-card__img');
    }

    // 6. Skincare Lookbook Card (.nx-look-card)
    const lookCard = triggerEl.closest('.nx-look-card');
    if (lookCard) {
      return lookCard.querySelector('.nx-look-card__img');
    }

    // 7. Hair Care Sanctuary (.nx-hair-step)
    if (triggerEl.closest('.nx-hair-step') || triggerEl.closest('#haircare-experience')) {
      return document.querySelector('#nxHairStageImg');
    }

    return null;
  }

  animateFlyToCart(triggerElement, fallbackImgSrc, onComplete) {
    const cartBtn = document.querySelector('.sh-navbar [data-sh-open-cart]') || document.querySelector('[data-sh-open-cart]');
    if (!cartBtn) {
      if (onComplete) onComplete();
      return;
    }

    const sourceImg = this.resolveSourceImageElement(triggerElement);
    const startTarget = sourceImg || triggerElement;
    if (!startTarget) {
      if (onComplete) onComplete();
      return;
    }

    const startRect = startTarget.getBoundingClientRect();
    const cartRect = cartBtn.getBoundingClientRect();
    if (startRect.width === 0 || cartRect.width === 0) {
      if (onComplete) onComplete();
      return;
    }

    const imgSrc = (sourceImg && sourceImg.currentSrc) || (sourceImg && sourceImg.src) || fallbackImgSrc;
    const cloneSize = Math.min(124, Math.max(76, Math.min(startRect.width, startRect.height) * 0.65));

    // Create temporary floating clone
    const clone = document.createElement('div');
    clone.className = 'gw-flying-clone';
    clone.style.width = `${cloneSize}px`;
    clone.style.height = `${cloneSize}px`;
    clone.innerHTML = `<img src="${imgSrc}" alt="" class="gw-flying-clone__img" />`;
    document.body.appendChild(clone);

    const startX = startRect.left + startRect.width / 2 - cloneSize / 2;
    const startY = startRect.top + startRect.height / 2 - cloneSize / 2;
    const endX = cartRect.left + cartRect.width / 2 - cloneSize / 2;
    const endY = cartRect.top + cartRect.height / 2 - cloneSize / 2;

    // Quadratic Bezier control point for a high, graceful curved flight trajectory
    const distance = Math.hypot(endX - startX, endY - startY);
    const arcLift = Math.min(240, Math.max(95, distance * 0.32));
    const ctrlX = (startX + endX) * 0.5 + (endX > startX ? -45 : 45);
    const ctrlY = Math.min(startY, endY) - arcLift;

    const renderFrame = (t) => {
      const inv = 1 - t;
      // Quadratic Bezier position B(t) = (1-t)^2 * P0 + 2(1-t)t * P1 + t^2 * P2
      const x = inv * inv * startX + 2 * inv * t * ctrlX + t * t * endX;
      const y = inv * inv * startY + 2 * inv * t * ctrlY + t * t * endY;

      // Pop slightly at lift-off (0 -> 0.16), then smoothly shrink into the cart (0.16 -> 1.0)
      const scale =
        t < 0.16
          ? 1 + (t / 0.16) * 0.14
          : Math.max(0.16, 1.14 - ((t - 0.16) / 0.84) * 0.98);

      // Subtle tilt & rotation along the curved trajectory
      const rotate = t < 0.2 ? -8 * (t / 0.2) : -8 + ((t - 0.2) / 0.8) * 28;
      const opacity = t > 0.86 ? Math.max(0, 1 - (t - 0.86) / 0.14) : 1;

      clone.style.transform = `translate3d(${x.toFixed(2)}px, ${y.toFixed(2)}px, 0) scale(${scale.toFixed(3)}) rotate(${rotate.toFixed(1)}deg)`;
      clone.style.opacity = opacity.toFixed(3);
    };

    renderFrame(0);

    // Use GSAP if available on the page, otherwise smooth rAF animation
    if (typeof window.gsap !== 'undefined') {
      const proxy = { t: 0 };
      window.gsap.to(proxy, {
        t: 1,
        duration: 0.78,
        ease: 'power2.inOut',
        onUpdate: () => renderFrame(proxy.t),
        onComplete: () => {
          clone.remove();
          if (onComplete) onComplete();
        }
      });
    } else {
      const durationMs = 760;
      const startTime = performance.now();
      const step = (now) => {
        const raw = Math.min(1, (now - startTime) / durationMs);
        // Smooth cubic ease-in-out
        const eased = raw < 0.5 ? 2 * raw * raw : 1 - Math.pow(-2 * raw + 2, 2) / 2;
        renderFrame(eased);
        if (raw < 1) {
          window.requestAnimationFrame(step);
        } else {
          clone.remove();
          if (onComplete) onComplete();
        }
      };
      window.requestAnimationFrame(step);
    }
  }

  triggerCartArrivalEffects() {
    const cartBtn = document.querySelector('.sh-navbar [data-sh-open-cart]') || document.querySelector('[data-sh-open-cart]');
    const cartBadge = document.querySelector('#shCartCountBadge');

    if (cartBtn) {
      // Spawn expanding golden-orange ripple ring at cart icon center
      const rect = cartBtn.getBoundingClientRect();
      const ripple = document.createElement('div');
      ripple.className = 'gw-cart-hit-ripple';
      ripple.style.setProperty('--rx', `${(rect.left + rect.width / 2).toFixed(1)}px`);
      ripple.style.setProperty('--ry', `${(rect.top + rect.height / 2).toFixed(1)}px`);
      document.body.appendChild(ripple);
      setTimeout(() => ripple.remove(), 550);

      // Restart Cart Button Bounce animation cleanly even on rapid clicks
      cartBtn.classList.remove('is-cart-bouncing');
      void cartBtn.offsetWidth;
      cartBtn.classList.add('is-cart-bouncing');
      clearTimeout(this.cartBounceTimer);
      this.cartBounceTimer = setTimeout(() => {
        cartBtn.classList.remove('is-cart-bouncing');
      }, 540);
    }

    if (cartBadge) {
      cartBadge.classList.remove('is-badge-popping');
      void cartBadge.offsetWidth;
      cartBadge.classList.add('is-badge-popping');
      clearTimeout(this.badgePopTimer);
      this.badgePopTimer = setTimeout(() => {
        cartBadge.classList.remove('is-badge-popping');
      }, 500);
    }
  }

  updateCartQty(productId, delta) {
    const idx = this.cart.findIndex((item) => item.id === productId);
    if (idx === -1) return;
    this.cart[idx].qty += delta;
    if (this.cart[idx].qty <= 0) {
      this.cart.splice(idx, 1);
    }
    this.saveCart();
  }

  /* --------------------------------------------------------------------------
     2. CART DRAWER & TOAST NOTIFICATION
     -------------------------------------------------------------------------- */
  ensureToastElement() {
    if (document.querySelector('#gwCartToast')) return;
    const toast = document.createElement('div');
    toast.id = 'gwCartToast';
    toast.className = 'gw-toast';
    toast.setAttribute('role', 'status');
    toast.setAttribute('aria-live', 'polite');
    toast.innerHTML = `
      <span class="gw-toast__check" aria-hidden="true">&#10003;</span>
      <img id="gwToastImg" src="" alt="" class="gw-toast__img" />
      <div>
        <span id="gwToastTitle" class="gw-toast__title">Added to Cart Successfully!</span>
        <span id="gwToastSub" class="gw-toast__sub">View your cart</span>
      </div>
      <button type="button" id="gwToastOpenBagBtn" class="gw-toast__btn">View Bag</button>
    `;
    document.body.appendChild(toast);

    const openBagBtn = toast.querySelector('#gwToastOpenBagBtn');
    if (openBagBtn) {
      openBagBtn.addEventListener('click', () => {
        toast.classList.remove('is-visible');
        this.openCartDrawer();
      });
    }
  }

  showToast(productName, qty, unitPrice, imgPath) {
    const toast = document.querySelector('#gwCartToast');
    const imgEl = document.querySelector('#gwToastImg');
    const titleEl = document.querySelector('#gwToastTitle');
    const subEl = document.querySelector('#gwToastSub');
    if (!toast) return;

    const resolvedImg = imgPath && imgPath.startsWith('data:') ? imgPath : `${this.basePrefix}${imgPath}`;
    if (imgEl) imgEl.src = resolvedImg;
    if (titleEl) titleEl.textContent = `Added to Cart Successfully!`;
    if (subEl) {
      const totalCount = this.cart.reduce((s, i) => s + i.qty, 0);
      const subtotal = this.cart.reduce((s, i) => s + i.price * i.qty, 0);
      subEl.textContent = `${qty} × ${productName} • Bag: ₹${subtotal} (${totalCount})`;
    }

    toast.classList.add('is-visible');
    clearTimeout(this.toastTimer);
    this.toastTimer = setTimeout(() => {
      toast.classList.remove('is-visible');
    }, 3600);
  }

  bindCartDrawerUI() {
    this.cartDrawer = document.querySelector('#shCartDrawer');
    this.cartCloseBtn = document.querySelector('#shCartCloseBtn');

    window.addEventListener('shine:open-cart', () => this.openCartDrawer());
    if (this.cartCloseBtn) {
      this.cartCloseBtn.addEventListener('click', () => this.closeCartDrawer());
    }
  }

  openCartDrawer() {
    if (this.cartDrawer) {
      this.cartDrawer.classList.add('is-open');
      this.cartDrawer.setAttribute('aria-hidden', 'false');
    }
  }

  closeCartDrawer() {
    if (this.cartDrawer) {
      this.cartDrawer.classList.remove('is-open');
      this.cartDrawer.setAttribute('aria-hidden', 'true');
    }
  }

  renderCartUI() {
    const badge = document.querySelector('#shCartCountBadge');
    const itemsContainer = document.querySelector('#shCartItems');
    const subtotalEl = document.querySelector('#shCartSubtotal');
    const weightEl = document.querySelector('#shCartWeight');

    const totalCount = this.cart.reduce((sum, i) => sum + i.qty, 0);
    const subtotal = Math.round(this.cart.reduce((sum, i) => sum + i.price * i.qty, 0) * 100) / 100;
    const totalWeight = Math.round(
      this.cart.reduce((sum, i) => {
        const prod = this.findProduct(i.id);
        const unitW = prod ? this.parseProductWeightGrams(prod, i.weightGrams || 100) : this.parseProductWeightGrams(i, 100);
        return sum + unitW * i.qty;
      }, 0) * 10000
    ) / 10000;

    if (badge) badge.textContent = String(totalCount);
    if (subtotalEl) subtotalEl.textContent = `₹${subtotal.toFixed(2)}`;
    if (weightEl) weightEl.textContent = this.formatWeightKg(totalWeight);

    const subtotalRow = subtotalEl ? subtotalEl.closest('.sh-cart-summary-row') : null;
    let discNotice = document.querySelector('#shCartDiscountNotice');
    if (subtotalRow) {
      if (!discNotice) {
        discNotice = document.createElement('div');
        discNotice.id = 'shCartDiscountNotice';
        discNotice.className = 'sh-cart-summary-row';
        discNotice.style.cssText = 'color: #166534; font-weight: 700; font-size: 0.86rem; margin-bottom: 4px;';
        subtotalRow.parentNode.insertBefore(discNotice, subtotalRow);
      }
      const offerNames = [];
      this.cart.forEach((ci) => {
        const pr = this.findProduct(ci.id);
        const nm = pr && pr.offer && pr.offer.name;
        if (nm && !offerNames.includes(nm)) offerNames.push(nm);
      });
      if (!offerNames.length && window.GLOWORA_CATALOG_SOURCE !== 'live' && this.activeDiscount && this.activeDiscount.active) {
        offerNames.push(this.activeDiscount.campaignName || `${this.activeDiscount.discountPercent}% Offer`);
      }
      const esc = (t) => String(t).replace(/[&<>"']/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
      discNotice.innerHTML = offerNames.length
        ? `<span>${esc(offerNames[0])}${offerNames.length > 1 ? ` +${offerNames.length - 1} more` : ''}:</span><span>Applied &check;</span>`
        : '';
      discNotice.style.display = (offerNames.length && totalCount > 0) ? 'flex' : 'none';
    }

    if (!itemsContainer) return;

    if (this.cart.length === 0) {
      itemsContainer.innerHTML = `
        <p class="sh-product-card__desc sh-cart-empty-msg">
          Your botanical shopping bag is empty. Browse our 12 categories to add products!
        </p>
      `;
      return;
    }

    itemsContainer.innerHTML = this.cart
      .map((item) => {
        const imgSrc = item.image && item.image.startsWith('data:') ? item.image : `${this.basePrefix}${item.image}`;
        const detailHref = `${this.basePrefix}product/product-detail.html?id=${encodeURIComponent(item.id)}`;
        const lineTotal = Math.round(item.price * item.qty * 100) / 100;
        const origLineTotal = (item.originalPrice && item.originalPrice > item.price)
          ? Math.round(item.originalPrice * item.qty * 100) / 100
          : null;
        return `
          <div class="sh-cart-item">
            <img src="${imgSrc}" alt="${item.name}" class="sh-cart-item__img" />
            <div class="sh-cart-item__info">
              <a href="${detailHref}" class="sh-cart-item__name gw-card-title-link">${item.name}</a>
              <span class="sh-cart-item__sub">
                ₹${Number(item.price).toFixed(2)} &times; ${item.qty} = <strong>₹${lineTotal.toFixed(2)}</strong>
                ${origLineTotal && origLineTotal > lineTotal ? `<del style="margin-left: 6px; color: #8c8290; font-size: 0.85em;">₹${origLineTotal.toFixed(2)}</del> <span class="sh-product-card__discount" style="margin-left:6px;font-size:0.65rem;padding:2px 6px;background:#166534;color:#fff;border-radius:999px;font-weight:700;">${Math.round((1 - lineTotal / origLineTotal) * 100)}% OFF</span>` : ''}
              </span>
            </div>
            <div class="sh-cart-item__qty">
              <button type="button" class="sh-qty-btn" data-gw-cart-qty="${item.id}" data-delta="-1" aria-label="Decrease quantity">-</button>
              <span>${item.qty}</span>
              <button type="button" class="sh-qty-btn" data-gw-cart-qty="${item.id}" data-delta="1" aria-label="Increase quantity">+</button>
            </div>
          </div>
        `;
      })
      .join('');

    itemsContainer.querySelectorAll('[data-gw-cart-qty]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const id = btn.getAttribute('data-gw-cart-qty');
        const delta = parseInt(btn.getAttribute('data-delta'), 10);
        this.updateCartQty(id, delta);
      });
    });
  }

  /* --------------------------------------------------------------------------
     3. INDIVIDUAL CATEGORY & SUBCATEGORY COLLECTION PAGE RENDERER
     -------------------------------------------------------------------------- */
  initCategoryPageIfPresent() {
    const catPageRoot = document.querySelector('#gwCategoryPageRoot');
    if (!catPageRoot) return;

    // 1. Subcategory Hub Pages (Hair Care, Body Care, Face Care, Lip Care) only show Subcategory Cards
    if (catPageRoot.hasAttribute('data-hub-category')) {
      return;
    }

    const gridEl = document.querySelector('#gwCategoryProductGrid');
    const countEl = document.querySelector('#gwCategoryCountText');

    // 2. Curated Subcategory / Best Sale Collection Page (data-product-ids)
    const customProductIdsAttr = catPageRoot.getAttribute('data-product-ids');
    if (customProductIdsAttr) {
      const idList = customProductIdsAttr
        .split(',')
        .map((s) => s.trim())
        .filter(Boolean);
      const collectionTitle = catPageRoot.getAttribute('data-collection-title') || 'Collection';
      let customProducts = idList
        .map((id) => this.findProduct(id))
        .filter(Boolean);

      // Hair Care subcollections use explicit product IDs so products can live
      // in their correct catalogue categories while still appearing together.
      // Keep a validated fallback to prevent an empty collection if an older
      // page copy or cached markup contains stale IDs.
      if (!customProducts.length) {
        const collectionFallbackIds = {
          'hair-serum': ['serum-rosemary-hair-growth', 'serum-anti-frizz'],
          'hair-oil': ['oil-herbal-hair', 'oil-herbal-veppalai', 'oil-rabbit-hair-100ml', 'oil-rabbit-hair-500ml']
        };
        const fallbackIds = collectionFallbackIds[catPageRoot.getAttribute('data-collection-key')];
        if (fallbackIds) {
          customProducts = fallbackIds
            .map((id) => this.findProduct(id))
            .filter(Boolean);
        }
      }

      if (countEl) {
        countEl.textContent = `Displaying ${customProducts.length} products in ${collectionTitle}`;
      }
      if (gridEl && customProducts.length > 0) {
        gridEl.innerHTML = customProducts
          .map((p) => this.renderProductCardHTML(p))
          .join('');
        this.bindProductCardEvents(gridEl);
      } else if (gridEl) {
        this.bindProductCardEvents(gridEl);
      }
      return;
    }

    // 3. Standard Category Page (cat-1 .. cat-12)
    const categoryId = catPageRoot.getAttribute('data-category-id');
    const category = this.categories.find((c) => c.id === categoryId) || this.categories[0];
    if (!category) return;

    // Render Category Switcher Bar (All 12 Categories)
    const switcherEl = document.querySelector('#gwCategorySwitcherList');
    if (switcherEl) {
      switcherEl.innerHTML = this.categories
        .map(
          (c) => `
          <a href="category-${c.number}.html" class="gw-cat-switch-link ${c.id === category.id ? 'is-active' : ''}">
            ${c.number}. ${c.name} (${c.productCount})
          </a>
        `
        )
        .join('');
    }

    // Filter strictly products belonging to this category
    const categoryProducts = this.products.filter((p) => p.categoryId === category.id);

    if (countEl) {
      countEl.textContent = `Displaying ${categoryProducts.length} products in ${category.name}`;
    }

    if (gridEl) {
      gridEl.innerHTML = categoryProducts
        .map((p) => this.renderProductCardHTML(p))
        .join('');

      this.bindProductCardEvents(gridEl);
    }
  }

  renderProductCardHTML(p) {
    const suitabilityClass = p.sensitiveSafe ? 'sh-suitability-note--safe' : 'sh-suitability-note--warn';
    const suitabilityIcon = p.sensitiveSafe ? '✓' : '•';
    const suitabilityText = p.sensitiveSafe
      ? 'Suitable for Sensitive Skin'
      : 'Not Suitable for Sensitive Skin';

    const pricing = this.calculatePricing(p);

    let priceHtml = '';
    let discountBadge = '';
    if (pricing.hasDiscount && pricing.originalPrice) {
      discountBadge = `<span class="sh-product-card__discount ${pricing.badgeClass}">${pricing.badge}</span>`;
      priceHtml = `
        <div class="sh-price-block">
          <span class="sh-price-offer">₹${pricing.effectivePrice.toFixed(2)}</span>
          <del class="sh-price-mrp">₹${pricing.originalPrice.toFixed(2)}</del>
          <span class="sh-product-card__discount" style="margin-left:6px;font-size:0.7rem;padding:2px 7px;background:#166534;color:#fff;border-radius:999px;font-weight:700;">${pricing.badge}</span>
        </div>
      `;
    } else {
      priceHtml = `
        <div class="sh-price-block">
          <span class="sh-price-offer">₹${pricing.effectivePrice.toFixed(2)}</span>
        </div>
      `;
    }

    const frontSrc = `${this.basePrefix}${p.frontImage || p.image}`;
    const detailUrl = `${this.basePrefix}product/product-detail.html?id=${encodeURIComponent(p.id)}`;

    return `
      <article class="sh-product-card" id="product-${p.id}">
        ${window.shHeartBtn ? window.shHeartBtn(p.id) : ''}
        <a href="${detailUrl}" class="sh-product-card__media gw-media-link">
          <img src="${frontSrc}" alt="${p.name}" class="sh-product-card__img" loading="lazy" />
          <div class="sh-product-card__badges">
            <span class="sh-product-card__cat-tag">${p.categoryName || p.category}</span>
            ${discountBadge}
          </div>
        </a>

        <div class="sh-product-card__body">
          <div class="sh-product-card__meta-row">
            <span class="sh-product-card__size">Size: ${p.size}</span>
            <div class="sh-product-card__skintypes">
              ${(p.skinTypes || []).map((st) => `<span class="sh-skin-chip">${st}</span>`).join('')}
            </div>
          </div>

          <h3 class="sh-product-card__title">
            <a href="${detailUrl}" class="gw-card-title-link">${p.name}</a>
          </h3>
          <p class="sh-product-card__desc">${p.shortDescription || p.description}</p>

          <div class="sh-suitability-note ${suitabilityClass}">
            <span aria-hidden="true">${suitabilityIcon}</span>
            <span>${suitabilityText}</span>
          </div>

          <div class="sh-product-card__footer">
            ${priceHtml}
          </div>

          <div class="sh-product-card__actions-dual">
            <a href="${detailUrl}" class="gw-view-details-btn">
              View Details
            </a>
            <button type="button" class="sh-add-btn" data-gw-add-cart="${p.id}">
              + Add to Cart
            </button>
          </div>
        </div>
      </article>
    `;
  }

  bindProductCardEvents(container) {
    container.querySelectorAll('[data-gw-add-cart]').forEach((btn) => {
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        const prodId = btn.getAttribute('data-gw-add-cart');
        this.addToCart(prodId, 1, null, btn);
      });
    });

    // Premium left-to-right light-sweep animation before opening Product Detail Page
    container.querySelectorAll('.sh-product-card .gw-media-link, .sh-product-card .gw-card-title-link, .sh-product-card .gw-view-details-btn').forEach((link) => {
      link.addEventListener('click', (e) => {
        if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
        const href = link.getAttribute('href');
        const card = link.closest('.sh-product-card');
        if (!href || !card) return;
        if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

        e.preventDefault();
        card.classList.remove('is-clicked');
        void card.offsetWidth;
        card.classList.add('is-clicked');
        setTimeout(() => {
          window.location.href = href;
        }, 360);
      });
    });

    if (!this._pageshowBound) {
      this._pageshowBound = true;
      window.addEventListener('pageshow', () => {
        document.querySelectorAll('.sh-product-card.is-clicked').forEach((c) => {
          c.classList.remove('is-clicked');
        });
      });
    }
  }

  /* --------------------------------------------------------------------------
     4. DYNAMIC PRODUCT DETAIL PAGE & 4-IMAGE POSITION GALLERY
     -------------------------------------------------------------------------- */
  loadCustomViews() {
    try {
      const raw = localStorage.getItem(this.customImagesKey);
      return raw ? JSON.parse(raw) : {};
    } catch (e) {
      return {};
    }
  }

  saveCustomView(productId, slotKey, dataUrl) {
    if (!this.customViews[productId]) {
      this.customViews[productId] = {};
    }
    this.customViews[productId][slotKey] = dataUrl;
    try {
      localStorage.setItem(this.customImagesKey, JSON.stringify(this.customViews));
    } catch (e) {
      // ignore quota error
    }
  }

  initProductDetailPageIfPresent() {
    const pdRoot = document.querySelector('#gwProductDetailRoot');
    if (!pdRoot) return;

    const params = new URLSearchParams(window.location.search);
    const reqId = params.get('id') || params.get('slug') || pdRoot.getAttribute('data-default-product') || 'soap-manjistha';
    const product = this.findProduct(reqId) || this.products[0];
    if (!product) return;

    this.activeDetailProduct = product;
    this.activeViewIndex = 0;

    document.title = product.seoTitle || `${product.name} — ${product.categoryName} | Shine & Happy (Greenlake Naturals)`;
    this.renderProductDetailView(product);
    this.applyProductSeo(product);
  }

  // Per-product SEO: meta description/keywords, canonical, Open Graph, Twitter and Product schema
  applyProductSeo(product) {
    try {
      const head = document.head;
      const setMeta = (attr, key, val) => {
        if (!val) return;
        let el = head.querySelector(`meta[${attr}="${key}"]`);
        if (!el) { el = document.createElement('meta'); el.setAttribute(attr, key); head.appendChild(el); }
        el.setAttribute('content', val);
      };
      const abs = (p) => (p ? new URL(String(p).replace(/^\.\.\//, ''), new URL(this.basePrefix || '../', location.href)).href : '');
      const url = `${location.origin}${location.pathname}?id=${encodeURIComponent(product.id)}`;
      const desc = product.metaDescription || product.shortDescription || product.description || '';
      const img = abs(product.frontImage || product.image);
      const kw = Array.isArray(product.keywords) ? product.keywords.join(', ') : (product.keywords || '');
      setMeta('name', 'description', desc);
      setMeta('name', 'keywords', kw);
      setMeta('property', 'og:type', 'product');
      setMeta('property', 'og:site_name', 'Shine & Happy');
      setMeta('property', 'og:title', document.title);
      setMeta('property', 'og:description', desc);
      setMeta('property', 'og:url', url);
      setMeta('property', 'og:image', img);
      setMeta('name', 'twitter:card', 'summary_large_image');
      setMeta('name', 'twitter:title', document.title);
      setMeta('name', 'twitter:description', desc);
      setMeta('name', 'twitter:image', img);
      let canon = head.querySelector('link[rel="canonical"]');
      if (!canon) { canon = document.createElement('link'); canon.rel = 'canonical'; head.appendChild(canon); }
      canon.href = url;
      const price = Number(product.offerPrice || product.salePrice || product.cartPrice || 0);
      const ld = {
        '@context': 'https://schema.org', '@type': 'Product',
        name: product.name, description: desc, sku: product.id, category: product.categoryName,
        image: [product.frontImage, product.sideImage1, product.sideImage2, product.backImage].filter(Boolean).map(abs),
        brand: { '@type': 'Brand', name: 'Shine & Happy' },
        keywords: kw,
        offers: { '@type': 'Offer', url, priceCurrency: 'INR', price: price || undefined,
          availability: /out/i.test(product.stockStatus || '') ? 'https://schema.org/OutOfStock' : 'https://schema.org/InStock',
          itemCondition: 'https://schema.org/NewCondition' }
      };
      let s = document.getElementById('shProductLd');
      if (!s) { s = document.createElement('script'); s.type = 'application/ld+json'; s.id = 'shProductLd'; head.appendChild(s); }
      s.textContent = JSON.stringify(ld);
    } catch (e) { /* SEO tags are optional */ }
  }

  getFourImageSlots(product) {
    const custom = this.customViews[product.id] || {};
    const resolveImg = (customVal, docVal) => {
      if (customVal) return customVal;
      if (docVal) return `${this.basePrefix}${docVal}`;
      return null;
    };

    const slots = [];
    const seenSrcs = new Set();

    const addSlot = (key, title, src, isVideo = false) => {
      if (src && !seenSrcs.has(src)) {
        seenSrcs.add(src);
        slots.push({
          position: slots.length + 1,
          key,
          title,
          src,
          isVideo
        });
      }
    };

    // 1. Front View
    addSlot('frontImage', 'Front View', resolveImg(custom.frontImage, product.frontImage || product.image));

    // 2. Left Side View
    addSlot('leftImage', 'Left Side View', resolveImg(custom.leftImage, product.leftImage || product.sideImage1));

    // 3. Right Side View
    addSlot('rightImage', 'Right Side View', resolveImg(custom.rightImage, product.rightImage || product.sideImage2));

    // 4. Back View
    addSlot('backImage', 'Back View', resolveImg(custom.backImage, product.backImage));

    // 5. Product Video (if available)
    if (product.video) {
      const videoSrc = product.video.startsWith('http') ? product.video : `${this.basePrefix}${product.video}`;
      addSlot('video', 'Product Video', videoSrc, true);
    }

    // Fallback if none added
    if (slots.length === 0) {
      slots.push({
        position: 1,
        key: 'frontImage',
        title: 'Front View',
        src: resolveImg(null, product.image),
        isVideo: false
      });
    }

    return slots;
  }

  renderProductDetailView(product) {
    const category = this.categories.find((c) => c.id === product.categoryId) || this.categories[0];

    // 1. Breadcrumbs
    const bcEl = document.querySelector('#gwPdBreadcrumbs');
    if (bcEl && category) {
      bcEl.innerHTML = `
        <a href="${this.basePrefix}index.html">Home</a>
        <span>/</span>
        <a href="${this.basePrefix}category/category-${category.number}.html">${category.name}</a>
        <span>/</span>
        <strong>${product.name}</strong>
      `;
    }

    // 2. Render 4-Slot Image Gallery (Front View, Back View, Side View 1, Side View 2)
    this.renderFourSlotGallery(product);

    // 3. Render Right-Column: Premium Product Information & Buy Box
    const infoEl = document.querySelector('#gwPdInfoPanel');
    if (infoEl) {
      const pricing = this.calculatePricing(product);
      const effectivePrice = pricing.effectivePrice;
      const regularPrice = pricing.originalPrice;
      const discountPercent = pricing.discountPercent;
      const hasDiscount = pricing.hasDiscount;

      // Determine if product is hair care or skincare
      const catNameLower = (product.categoryName || '').toLowerCase();
      const isHairProduct = catNameLower.includes('hair') || catNameLower.includes('shampoo') || product.id.includes('shampoo') || (product.id.includes('oil') && !product.id.includes('kumkumadi'));

      let careTypeLabel = isHairProduct ? 'Hair & Scalp Type' : 'Skin Type';
      let careTypeValue = '';
      let careBadgeClass = '';
      let careIcon = '';

      if (isHairProduct) {
        careTypeValue = (product.skinTypes && product.skinTypes.length)
          ? `Suitable for ${product.skinTypes.join(', ')} Hair / Scalp`
          : 'Suitable for All Hair & Scalp Types';
        careBadgeClass = 'gw-pd-care-badge--hair';
        careIcon = '🌿';
      } else if (product.sensitiveSafe) {
        careTypeValue = product.suitabilityNote || 'Approved for Sensitive Skin';
        careBadgeClass = 'gw-pd-care-badge--sensitive';
        careIcon = '✓';
      } else {
        careTypeValue = product.suitabilityNote || ((product.skinTypes && product.skinTypes.length) ? `Ideal for ${product.skinTypes.join(', ')} Skin` : 'Suitable for All Skin Types');
        careBadgeClass = 'gw-pd-care-badge--standard';
        careIcon = '•';
      }

      const shortDesc = product.shortDescription || product.overview || product.fullDescription || 'Artisanal botanical care handcrafted with traditional herbs, roots, flowers, and cold-pressed oils.';

      infoEl.innerHTML = `
        <div class="gw-pd-top-meta">
          <a href="${this.basePrefix}category/category-${category ? category.number : 1}.html" class="gw-pd-cat-pill">
            ${product.categoryName}
          </a>
          <span class="gw-pd-stock-pill">
            <span class="gw-pd-stock-dot" aria-hidden="true"></span>
            <span>${product.stockStatus || 'In Stock — Handmade Small Batch'}</span>
          </span>
        </div>

        <!-- 1. Product Name -->
        <h1 class="gw-pd-title">${product.name}</h1>
        <!-- Part 2 review system: this product's rating; the link scrolls to its reviews -->
        <a class="gw-pd-rating" id="gwPdRatingLink" href="#reviews" data-pd-rating="${product.id}"></a>

        <!-- 7. Skin Type / Hair Type -->
        <div class="gw-pd-care-badge ${careBadgeClass}">
          <span class="gw-pd-care-icon" aria-hidden="true">${careIcon}</span>
          <span class="gw-pd-care-label">${careTypeLabel}:</span>
          <span class="gw-pd-care-value">${careTypeValue}</span>
        </div>

        <!-- 2, 3, 4. Product Price, Original Price, Discount Percentage -->
        <div class="gw-pd-price-bar">
          <div class="gw-pd-price-main">
            <span class="gw-pd-sale-price">₹${Number(effectivePrice).toFixed(2)}</span>
            ${hasDiscount && regularPrice ? `
              <del class="gw-pd-mrp-price">₹${Number(regularPrice).toFixed(2)}</del>
              <span class="gw-pd-discount-chip" style="margin-left:8px;font-size:0.78rem;padding:3px 9px;background:#166534;color:#fff;border-radius:999px;font-weight:700;">${pricing.badge}</span>
            ` : ''}
          </div>
          <div class="gw-pd-price-meta">
            <span class="gw-pd-tax-note">Inclusive of all taxes${pricing.isGlobal ? ` &bull; ${pricing.offerName || pricing.badge} applied` : ''}</span>
            ${product.size ? `<span class="gw-pd-bullet">&bull;</span><span>Net Vol / Size: <strong>${product.size}</strong></span>` : ''}
          </div>
          <!-- Part 2 §02: first-order welcome badge (eligible logged-in customers only) + offers for this product -->
          <div class="gw-pd-welcome" id="gwPdWelcome" hidden></div>
          <div class="gw-pd-offers" id="gwPdOffers" hidden></div>
        </div>

        <!-- 5. Short Product Description -->
        <p class="gw-pd-short-desc">${shortDesc}</p>

        <!-- 5b. Key Ingredients (short preview from the product label; full list in the Key Ingredients tab) -->
        ${(() => {
          const ingList = String(product.ingredients || '').split(',').map((s) => s.trim()).filter(Boolean);
          if (!ingList.length) return '';
          const skip = /^aqua|^glycerin|fragrance|hydroxide|peg-|phenoxy|propylene|sorbitol|betaine|stearate|carbomer|triethanol|citric|cetyl|myristic|glyceride|polyglyceryl|sesamide|emulsifying|xanthan|toluene|soap base/i;
          const star = /extract|essence|powder|milk|charcoal|kojic|vitamin|hyaluron|ceramide|avaram|turmeric|beetroot|vanilla|strawberry|potato|kuppaimeni|bhringraj|saffron|manjistha|red wine|rice|aloe|lavand|rosa|rose|papaya|zinc/i;
          const actives = ingList.filter((i) => !skip.test(i));
          const ranked = actives.filter((i) => star.test(i)).concat(actives.filter((i) => !star.test(i)));
          const shown = (ranked.length >= 2 ? ranked : ingList).slice(0, 4);
          const more = ingList.length - shown.length;
          return `
        <div class="gw-pd-keying">
          <span class="gw-pd-keying__label">Key Ingredients</span>
          <ul class="gw-pd-keying__list">${shown.map((i) => `<li>${i}</li>`).join('')}</ul>
          <button type="button" class="gw-pd-keying__more" onclick="var b=document.getElementById('tabBtn-ingredients');if(b){b.click();b.scrollIntoView({behavior:'smooth',block:'center'});}">${more > 0 ? `+${more} more &middot; ` : ''}View full ingredients &darr;</button>
        </div>`;
        })()}

        <!-- Trust Features Row -->
        <div class="gw-pd-trust-row">
          <div class="gw-pd-trust-item">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
            <span>Genuine Products</span>
          </div>
          <div class="gw-pd-trust-item">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg>
            <span>Traditional Herbals</span>
          </div>
          <div class="gw-pd-trust-item">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
            <span>Fresh Small Batch</span>
          </div>
        </div>

        <!-- 9, 10, 11. Quantity Selector + Add to Cart & Buy Now -->
        <div class="gw-pd-purchase-box">
          <div class="gw-pd-qty-group">
            <label for="gwPdQtyInput" class="gw-pd-qty-label">Quantity</label>
            <div class="gw-qty-control" aria-label="Select Product Quantity">
              <button type="button" id="gwPdQtyMinus" class="gw-qty-control__btn" aria-label="Decrease quantity">&minus;</button>
              <input type="number" id="gwPdQtyInput" class="gw-qty-control__input" value="1" min="1" max="50" aria-label="Quantity" />
              <button type="button" id="gwPdQtyPlus" class="gw-qty-control__btn" aria-label="Increase quantity">&plus;</button>
            </div>
          </div>

          <div class="gw-pd-cta-group">
            <button type="button" id="gwPdAddToCartBtn" class="gw-pd-add-btn">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4Z"/><path d="M3 6h18"/><path d="M16 10a4 4 0 0 1-8 0"/></svg>
              <span>Add to Cart &bull; ₹<span id="gwPdBtnTotal">${Number(effectivePrice).toFixed(2)}</span></span>
            </button>
            <button type="button" id="gwPdBuyNowBtn" class="gw-pd-buy-btn">
              <span>Buy Now</span>
              <span aria-hidden="true">&rarr;</span>
            </button>
          </div>
        </div>

        <!-- Part 2 §05: PIN code delivery checker, next to Add to Cart -->
        <div class="gw-pin" id="gwPdPinCheck" data-product-id="${product.id}"></div>

        <!-- Courier & Safe Delivery Banner -->
        <div class="gw-pd-delivery-banner">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="1" y="3" width="15" height="13"/><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"/><circle cx="5.5" cy="18.5" r="2.5"/><circle cx="18.5" cy="18.5" r="2.5"/></svg>
          <div>
            <strong>Direct Dispatch:</strong>
            <span>Tamil Nadu ₹60 &bull; South India ₹90 &bull; Rest of India ₹150</span>
          </div>
        </div>
      `;

      // Bind Quantity Selector, Add to Cart & Buy Now on Detail Page
      const qtyInput = document.querySelector('#gwPdQtyInput');
      const minusBtn = document.querySelector('#gwPdQtyMinus');
      const plusBtn = document.querySelector('#gwPdQtyPlus');
      const totalSpan = document.querySelector('#gwPdBtnTotal');
      const addBtn = document.querySelector('#gwPdAddToCartBtn');
      const buyNowBtn = document.querySelector('#gwPdBuyNowBtn');

      const updateLineTotal = () => {
        const q = Math.max(1, parseInt(qtyInput.value, 10) || 1);
        qtyInput.value = String(q);
        if (totalSpan) totalSpan.textContent = (q * effectivePrice).toFixed(2);
      };

      if (minusBtn) {
        minusBtn.addEventListener('click', () => {
          qtyInput.value = String(Math.max(1, (parseInt(qtyInput.value, 10) || 1) - 1));
          updateLineTotal();
        });
      }
      if (plusBtn) {
        plusBtn.addEventListener('click', () => {
          qtyInput.value = String((parseInt(qtyInput.value, 10) || 1) + 1);
          updateLineTotal();
        });
      }
      if (qtyInput) {
        qtyInput.addEventListener('input', updateLineTotal);
      }
      if (addBtn) {
        addBtn.addEventListener('click', () => {
          const q = Math.max(1, parseInt(qtyInput.value, 10) || 1);
          const slots = this.getFourImageSlots(product);
          this.addToCart(product.id, q, slots[0].src, addBtn);
        });
      }
      if (buyNowBtn) {
        buyNowBtn.addEventListener('click', () => {
          const q = Math.max(1, parseInt(qtyInput.value, 10) || 1);
          const slots = this.getFourImageSlots(product);
          this.addToCart(product.id, q, slots[0].src, buyNowBtn);
          window.location.href = `${this.basePrefix}checkout.html`;
        });
      }
    }

    // 4. Render NEW Tabbed Product Information Section (Below 2-Column Section!)
    let tabsContainer = document.querySelector('#gwPdTabsSection');
    if (!tabsContainer) {
      tabsContainer = document.createElement('div');
      tabsContainer.id = 'gwPdTabsSection';
      tabsContainer.className = 'gw-pd-tabs-section';
      const secInner = document.querySelector('.gw-pd-section .sh-container');
      if (secInner) secInner.appendChild(tabsContainer);
    }

    if (tabsContainer) {
      const catNameLower = (product.categoryName || '').toLowerCase();
      const isHairProduct = catNameLower.includes('hair') || catNameLower.includes('shampoo') || product.id.includes('shampoo') || (product.id.includes('oil') && !product.id.includes('kumkumadi'));
      const salePrice = product.salePrice || product.offerPrice;
      const regularPrice = product.regularPrice || product.mrp;
      const effectivePrice = salePrice || product.cartPrice || 150;
      const shortDesc = product.shortDescription || product.overview || product.fullDescription || 'Artisanal botanical care handcrafted with traditional herbs, roots, flowers, and cold-pressed oils.';

      tabsContainer.innerHTML = `
        <div class="gw-pd-tabs-wrapper">
          <!-- Tab Navigation Bar -->
          <div class="gw-pd-tabs-nav" role="tablist" aria-label="Product Information Tabs">
            <button type="button" class="gw-pd-tab-nav-btn is-active" role="tab" id="tabBtn-desc" aria-selected="true" aria-controls="tabPanel-desc" data-tab="desc">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
              <span>Description</span>
            </button>

            <button type="button" class="gw-pd-tab-nav-btn" role="tab" id="tabBtn-benefits" aria-selected="false" aria-controls="tabPanel-benefits" data-tab="benefits">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><polygon points="12 2 15.09 8.26 22 9.27 17 14.14 18.18 21.02 12 17.77 5.82 21.02 7 14.14 2 9.27 8.91 8.26 12 2"/></svg>
              <span>Product Benefits</span>
            </button>

            <button type="button" class="gw-pd-tab-nav-btn" role="tab" id="tabBtn-ingredients" aria-selected="false" aria-controls="tabPanel-ingredients" data-tab="ingredients">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M11 20A7 7 0 0 1 9.8 6.1C15.5 5 17 4.48 19 2c1 2 2 4.18 2 8 0 5.5-4.78 10-10 10Z"/><path d="M2 21c0-3 1.85-5.36 5.08-6C9.5 14.52 12 13 13 12"/></svg>
              <span>Key Ingredients</span>
            </button>

            <button type="button" class="gw-pd-tab-nav-btn" role="tab" id="tabBtn-howToUse" aria-selected="false" aria-controls="tabPanel-howToUse" data-tab="howToUse">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
              <span>How to Use</span>
            </button>

            <button type="button" class="gw-pd-tab-nav-btn" role="tab" id="tabBtn-skinType" aria-selected="false" aria-controls="tabPanel-skinType" data-tab="skinType">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
              <span>${isHairProduct ? 'Hair &amp; Scalp Type' : 'Skin Type / Hair Type'}</span>
            </button>

            <button type="button" class="gw-pd-tab-nav-btn" role="tab" id="tabBtn-additional" aria-selected="false" aria-controls="tabPanel-additional" data-tab="additional">
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
              <span>Additional Information</span>
            </button>
          </div>

          <!-- Tab Content Panels -->
          <div class="gw-pd-tabs-content">
            <!-- 1. Description Panel -->
            <div id="tabPanel-desc" class="gw-pd-tab-panel is-active" role="tabpanel" aria-labelledby="tabBtn-desc">
              <div class="gw-pd-panel-card">
                <div class="gw-pd-panel-head">
                  <h3 class="gw-pd-panel-heading">Product Overview &amp; Botanical Essence</h3>
                  <span class="gw-pd-panel-sub">Traditional artisan formulation crafted in small batches</span>
                </div>
                <div class="gw-pd-panel-content">
                  <p class="gw-pd-lead">${product.fullDescription || product.overview || shortDesc}</p>
                  ${product.overview && product.overview !== product.fullDescription ? `<p class="gw-pd-subtext">${product.overview}</p>` : ''}
                  <div class="gw-pd-callout">
                    <div class="gw-pd-callout-icon" aria-hidden="true">🌿</div>
                    <div>
                      <strong>The Shine &amp; Happy Standard:</strong>
                      <p>Every product is handcrafted with cold-pressed natural oils, genuine herb decoctions, roots, and flowers trusted in Indian beauty rituals for generations. Never formulated with sulphates, parabens, synthetic bleaches, or mineral oils.</p>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- 2. Benefits Panel -->
            <div id="tabPanel-benefits" class="gw-pd-tab-panel" role="tabpanel" aria-labelledby="tabBtn-benefits">
              <div class="gw-pd-panel-card">
                <div class="gw-pd-panel-head">
                  <h3 class="gw-pd-panel-heading">Key Botanical Benefits</h3>
                  <span class="gw-pd-panel-sub">Documented therapeutic results from genuine natural ingredients</span>
                </div>
                <div class="gw-pd-panel-content">
                  <ul class="gw-pd-benefits-grid">
                    ${(product.benefits || []).map((b) => `
                      <li class="gw-pd-benefit-card">
                        <span class="gw-pd-benefit-icon" aria-hidden="true">✓</span>
                        <span>${b}</span>
                      </li>
                    `).join('')}
                  </ul>
                  ${(product.keyFeatures && product.keyFeatures.length) ? `
                    <div class="gw-pd-features-box">
                      <h4>Catalogue Features &amp; Purity Highlights:</h4>
                      <ul>
                        ${product.keyFeatures.map((f) => `<li>${f}</li>`).join('')}
                      </ul>
                    </div>
                  ` : ''}
                </div>
              </div>
            </div>

            <!-- 3. Key Ingredients Panel -->
            <div id="tabPanel-ingredients" class="gw-pd-tab-panel" role="tabpanel" aria-labelledby="tabBtn-ingredients">
              <div class="gw-pd-panel-card">
                <div class="gw-pd-panel-head">
                  <h3 class="gw-pd-panel-heading">Key Botanical Ingredients</h3>
                  <span class="gw-pd-panel-sub">Honest, clean ingredients carefully chosen for safety &amp; nourishment</span>
                </div>
                <div class="gw-pd-panel-content">
                  <div class="gw-pd-ing-box">
                    <div class="gw-pd-ing-tag">
                      <span aria-hidden="true">🍃</span>
                      <span>Active Herbals &amp; Extracts</span>
                    </div>
                    <p class="gw-pd-ing-text">${product.ingredients}</p>
                  </div>
                  <p class="gw-pd-ing-note">Formulation consists of natural herbs, roots, extracts, and plant-based carriers. Refer to product packaging for batch-specific composition.</p>
                </div>
              </div>
            </div>

            <!-- 4. How to Use Panel -->
            <div id="tabPanel-howToUse" class="gw-pd-tab-panel" role="tabpanel" aria-labelledby="tabBtn-howToUse">
              <div class="gw-pd-panel-card">
                <div class="gw-pd-panel-head">
                  <h3 class="gw-pd-panel-heading">How to Use &amp; Application Routine</h3>
                  <span class="gw-pd-panel-sub">Recommended directions for best botanical efficacy and safety</span>
                </div>
                <div class="gw-pd-panel-content">
                  <div class="gw-pd-routine-step">
                    <span class="gw-pd-step-num">1</span>
                    <div>
                      <strong>Directions for Application:</strong>
                      <p>${product.howToUse}</p>
                    </div>
                  </div>
                  ${product.usageInstructions ? `
                    <div class="gw-pd-routine-step">
                      <span class="gw-pd-step-num">2</span>
                      <div>
                        <strong>Usage Notes:</strong>
                        <p>${product.usageInstructions}</p>
                      </div>
                    </div>
                  ` : ''}
                  <div class="gw-pd-routine-step gw-pd-routine-step--warn">
                    <span class="gw-pd-step-num">!</span>
                    <div>
                      <strong>Important Precautions &amp; Patch Test Advice:</strong>
                      <p>${product.precautions}</p>
                      <small>Always perform a patch test on your inner arm 24 hours prior to regular use.</small>
                    </div>
                  </div>
                </div>
              </div>
            </div>

            <!-- 5. Skin Type / Hair Type Panel -->
            <div id="tabPanel-skinType" class="gw-pd-tab-panel" role="tabpanel" aria-labelledby="tabBtn-skinType">
              <div class="gw-pd-panel-card">
                <div class="gw-pd-panel-head">
                  <h3 class="gw-pd-panel-heading">${isHairProduct ? 'Hair &amp; Scalp Suitability Profile' : 'Skin Type Suitability Profile'}</h3>
                  <span class="gw-pd-panel-sub">Carefully matched to target your specific personal care needs</span>
                </div>
                <div class="gw-pd-panel-content">
                  <div class="gw-pd-profile-grid">
                    <div class="gw-pd-profile-item">
                      <span class="gw-pd-profile-label">Sensitive Suitability</span>
                      <strong style="color:${product.sensitiveSafe ? '#166534' : '#103D30'};">${product.suitabilityNote}</strong>
                    </div>
                    <div class="gw-pd-profile-item">
                      <span class="gw-pd-profile-label">${isHairProduct ? 'Suitable Hair & Scalp Types' : 'Suitable Skin Types'}</span>
                      <div class="gw-pd-chips-wrap">
                        ${(product.skinTypes || []).map((st) => `<span class="gw-pd-chip">${st} ${isHairProduct ? 'Scalp' : 'Skin'}</span>`).join('')}
                      </div>
                    </div>
                    <div class="gw-pd-profile-item">
                      <span class="gw-pd-profile-label">Targeted Concerns</span>
                      <strong>${(product.concerns || []).join(' • ') || 'General Natural Care'}</strong>
                    </div>
                    ${product.whoCanUse ? `
                      <div class="gw-pd-profile-item gw-pd-profile-item--full">
                        <span class="gw-pd-profile-label">Recommended Usage Profile</span>
                        <p style="margin:0.25rem 0 0;font-size:0.88rem;color:#3e4e46;">${product.whoCanUse}</p>
                      </div>
                    ` : ''}
                  </div>
                </div>
              </div>
            </div>

            <!-- 6. Additional Information Panel -->
            <div id="tabPanel-additional" class="gw-pd-tab-panel" role="tabpanel" aria-labelledby="tabBtn-additional">
              <div class="gw-pd-panel-card">
                <div class="gw-pd-panel-head">
                  <h3 class="gw-pd-panel-heading">Additional Product Specifications</h3>
                  <span class="gw-pd-panel-sub">Complete catalogue, packaging, and dispatch details</span>
                </div>
                <div class="gw-pd-panel-content">
                  <table class="gw-pd-meta-table">
                    <tbody>
                      <tr><th>Product Name</th><td>${product.name}</td></tr>
                      <tr><th>Product ID / Slug</th><td><code>${product.id}</code></td></tr>
                      <tr><th>Category</th><td>${product.categoryName}</td></tr>
                      <tr><th>Net Volume / Weight</th><td>${product.size || 'Standard Pack'} (Shipping weight: ${this.formatWeightKg ? this.formatWeightKg(this.parseProductWeightGrams(product, 60)) : (product.weightGrams || 60) + ' g'})</td></tr>
                      <tr><th>Catalogue MRP</th><td>${product.mrpDisplay || (regularPrice ? `₹${Number(regularPrice).toFixed(2)}` : `₹${Number(effectivePrice).toFixed(2)}`)}</td></tr>
                      <tr><th>Shine Offer Price</th><td>₹${Number(effectivePrice).toFixed(2)}</td></tr>
                      <tr><th>Dispatch Origin</th><td>Shine &amp; Happy (Greenlake Naturals), Tamil Nadu, India</td></tr>
                      <tr><th>Seller</th><td>Shine &amp; Happy &mdash; beauty, cosmetics &amp; personal care retailer</td></tr>
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          </div>
        </div>
      `;

      // Bind Tab Navigation Switching
      const tabBtns = tabsContainer.querySelectorAll('.gw-pd-tab-nav-btn');
      const tabPanels = tabsContainer.querySelectorAll('.gw-pd-tab-panel');

      tabBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
          const tabKey = btn.getAttribute('data-tab');
          tabBtns.forEach((b) => {
            const isMatch = b === btn;
            b.classList.toggle('is-active', isMatch);
            b.setAttribute('aria-selected', isMatch ? 'true' : 'false');
          });
          tabPanels.forEach((p) => {
            const isMatch = p.id === `tabPanel-${tabKey}`;
            p.classList.toggle('is-active', isMatch);
          });
        });
      });
    }

    // 4. "You May Also Like" (Part 2 §07): admin's manual picks first, then same category, then shared concerns / tags.
    //    Never the current product, duplicates, hidden or out-of-stock products.
    const relatedGrid = document.querySelector('#gwPdRelatedGrid');
    if (relatedGrid) {
      const available = (p) => p && p.id !== product.id && p.active !== false && !(typeof p.stock === 'number' && p.stock <= 0) && !/out of stock/i.test(String(p.stockStatus || ''));
      const byId = new Map(this.products.map((p) => [p.id, p]));
      const manual = (Array.isArray(product.relatedIds) ? product.relatedIds : []).map((id) => byId.get(id)).filter(available);
      const overlap = (a, b) => (Array.isArray(a) && Array.isArray(b) ? a.filter((x) => b.includes(x)).length : 0);
      const used = new Set(manual.map((p) => p.id));
      const auto = this.products
        .filter((p) => available(p) && !used.has(p.id))
        .map((p, i) => ({ p, i, score: (p.categoryId === product.categoryId ? 6 : 0) + overlap(p.concerns, product.concerns) * 3 + overlap(p.tags, product.tags) + overlap(p.skinTypes, product.skinTypes) }))
        .sort((a, b) => b.score - a.score || a.i - b.i)
        .map((x) => x.p);
      const list = manual.concat(product.relatedManualOnly && manual.length ? [] : auto).slice(0, 4);
      relatedGrid.innerHTML = list.map((p) => this.renderProductCardHTML(p)).join('');
      this.bindProductCardEvents(relatedGrid);
      const sec = relatedGrid.closest('section');
      if (sec) sec.hidden = list.length === 0;
    }
    document.dispatchEvent(new CustomEvent('sh:pdp-rendered', { detail: { product } }));
  }

  renderFourSlotGallery(product) {
    const slots = this.getFourImageSlots(product);
    if (this.activeViewIndex >= slots.length) {
      this.activeViewIndex = 0;
    }
    const activeSlot = slots[this.activeViewIndex] || slots[0];

    const mainImg = document.querySelector('#gwPdMainImg');
    const mainVideo = document.querySelector('#gwPdMainVideo');
    const stageLabel = document.querySelector('#gwPdStageLabel');
    const placeholderStage = document.querySelector('#gwPdPlaceholderStage');
    const placeholderTitle = document.querySelector('#gwPdPlaceholderTitle');
    const uploadInput = document.querySelector('#gwPdSlotUploadInput');
    const thumbsContainer = document.querySelector('#gwPdThumbsGrid');

    if (stageLabel) {
      stageLabel.textContent = `${activeSlot.title} — ${product.name}`;
    }

    // Handle video vs image display
    if (activeSlot && activeSlot.src) {
      if (placeholderStage) {
        placeholderStage.classList.remove('is-active');
      }

      if (activeSlot.isVideo) {
        // Show video, hide image
        if (mainImg) mainImg.style.display = 'none';
        if (mainVideo) {
          this._clearSlideshow();
          if (mainVideo.getAttribute('src') !== activeSlot.src) mainVideo.src = activeSlot.src;
          mainVideo.style.display = 'block';
          try { mainVideo.currentTime = 0; } catch (e) { /* not loaded yet */ }
          this._playWithSound(mainVideo);
        }
      } else {
        // Show image, hide and pause video
        if (mainVideo) {
          mainVideo.pause();
          mainVideo.muted = true;
          mainVideo.style.display = 'none';
        }
        if (mainImg) {
          mainImg.src = activeSlot.src;
          mainImg.alt = `${product.name} - ${activeSlot.title}`;
          mainImg.style.display = 'block';
        }
      }
    } else {
      if (mainImg) mainImg.style.display = 'none';
      if (mainVideo) {
        mainVideo.pause();
        mainVideo.style.display = 'none';
      }
      if (placeholderStage) {
        placeholderStage.classList.add('is-active');
      }
      if (placeholderTitle) {
        placeholderTitle.textContent = `${activeSlot ? activeSlot.title : 'View'} — Empty Image Placeholder`;
      }
    }

    if (thumbsContainer) {
      if (slots.length <= 1) {
        thumbsContainer.style.display = 'none';
        thumbsContainer.innerHTML = '';
      } else {
        thumbsContainer.style.display = 'grid';
        thumbsContainer.style.gridTemplateColumns = `repeat(${Math.min(slots.length, 5)}, minmax(0, 1fr))`;
        thumbsContainer.innerHTML = slots
          .map(
            (slot, idx) => {
              if (slot.isVideo) {
                return `
                <button
                  type="button"
                  class="gw-pd-thumb-slot gw-pd-thumb-slot--video ${idx === this.activeViewIndex ? 'is-active' : ''}"
                  data-gw-slot-index="${idx}"
                  aria-label="View ${slot.title}"
                >
                  <div class="gw-pd-thumb-slot__box">
                    <div class="gw-pd-thumb-video-icon">
                      <svg viewBox="0 0 24 24" fill="currentColor" width="28" height="28"><path d="M8 5v14l11-7z"/></svg>
                    </div>
                  </div>
                  <span class="gw-pd-thumb-slot__label">${slot.title}</span>
                </button>`;
              }
              return `
              <button
                type="button"
                class="gw-pd-thumb-slot ${idx === this.activeViewIndex ? 'is-active' : ''}"
                data-gw-slot-index="${idx}"
                aria-label="View ${slot.title}"
              >
                <div class="gw-pd-thumb-slot__box">
                  <img src="${slot.src}" alt="${product.name} ${slot.title}" class="gw-pd-thumb-slot__img" />
                </div>
                <span class="gw-pd-thumb-slot__label">${slot.title}</span>
              </button>`;
            }
          )
          .join('');

        thumbsContainer.querySelectorAll('[data-gw-slot-index]').forEach((btn) => {
          btn.addEventListener('click', () => {
            this._clearSlideshow();
            this._userControlsVideo = false;
            this.activeViewIndex = parseInt(btn.getAttribute('data-gw-slot-index'), 10);
            this.renderFourSlotGallery(product); // renders + restarts the slideshow once
          });
        });
      }
    }

    if (uploadInput && !uploadInput.dataset.bound) {
      uploadInput.dataset.bound = 'true';
      uploadInput.addEventListener('change', (e) => {
        const file = e.target.files && e.target.files[0];
        if (!file || !this.activeDetailProduct) return;
        const reader = new FileReader();
        reader.onload = () => {
          const currentSlots = this.getFourImageSlots(this.activeDetailProduct);
          const targetSlot = currentSlots[this.activeViewIndex];
          if (targetSlot) {
            this.saveCustomView(this.activeDetailProduct.id, targetSlot.key, reader.result);
            this.renderFourSlotGallery(this.activeDetailProduct);
          }
        };
        reader.readAsDataURL(file);
      });
    }

    // Start automatic slideshow
    this.startGallerySlideshow(product);
  }

  /* ---- Automatic Gallery Slideshow (4 images + 1 video) ----
     Rules: images advance every 4s; the video slide auto-plays (muted) and the
     slideshow moves on only when it ENDS. If the shopper presses pause/seeks,
     the slideshow stops and the shopper is in control. Only one video can ever
     play, and it stops when the shopper leaves the page or switches slides. */
  _clearSlideshow() {
    if (this._slideshowTimer) {
      clearInterval(this._slideshowTimer);
      clearTimeout(this._slideshowTimer);
      this._slideshowTimer = null;
    }
    const v = document.querySelector('#gwPdMainVideo');
    if (v && this._videoHandlers) {
      Object.keys(this._videoHandlers).forEach((ev) => v.removeEventListener(ev, this._videoHandlers[ev]));
    }
    this._videoHandlers = null;
  }

  /* Play the gallery video WITH sound. Browsers only allow sound after the
     shopper has interacted with the page (any click/tap/key). If sound is
     blocked we start muted and switch sound on at the very next interaction. */
  _playWithSound(v) {
    if (!v) return;
    v.muted = false;
    v.volume = 1;
    v.play().catch(() => {
      v.muted = true;
      v.play().catch(() => {});
      if (this._soundUnlock) return;
      this._soundUnlock = () => {
        ['pointerdown', 'keydown', 'touchstart'].forEach((ev) => document.removeEventListener(ev, this._soundUnlock, true));
        this._soundUnlock = null;
        const cur = document.querySelector('#gwPdMainVideo');
        if (cur && cur.style.display !== 'none' && !cur.paused) cur.muted = false;
      };
      ['pointerdown', 'keydown', 'touchstart'].forEach((ev) => document.addEventListener(ev, this._soundUnlock, true));
    });
  }

  _stopMainVideo() {
    const v = document.querySelector('#gwPdMainVideo');
    if (!v) return;
    try { v.pause(); v.muted = true; } catch (e) { /* ignore */ }
  }

  _bindVideoPageGuards() {
    if (this._videoGuardsBound) return;
    this._videoGuardsBound = true;
    const stopAll = () => { this._clearSlideshow(); this._stopMainVideo(); };
    window.addEventListener('pagehide', stopAll);
    window.addEventListener('beforeunload', stopAll);
    document.addEventListener('visibilitychange', () => { if (document.hidden) this._stopMainVideo(); });
    // Coming back via the browser back button: never resume an old video
    window.addEventListener('pageshow', (e) => {
      if (e.persisted && this.activeDetailProduct) {
        this._stopMainVideo();
        this.startGallerySlideshow(this.activeDetailProduct);
      }
    });
  }

  startGallerySlideshow(product) {
    this._bindVideoPageGuards();
    this._clearSlideshow();
    if (this._userControlsVideo) return; // shopper paused/seeked the video: no auto-advance

    const slots = this.getFourImageSlots(product);
    if (slots.length <= 1) return;
    const mainVideo = document.querySelector('#gwPdMainVideo');

    const advanceSlide = () => {
      this._clearSlideshow();
      if (!this.activeDetailProduct || this.activeDetailProduct.id !== product.id) return;
      const currentSlots = this.getFourImageSlots(product);
      this.activeViewIndex = (this.activeViewIndex + 1) % currentSlots.length;
      this._renderSlideshowSlot(product);
    };

    const currentSlot = slots[this.activeViewIndex];
    if (currentSlot && currentSlot.isVideo && mainVideo && mainVideo.style.display !== 'none') {
      const h = {
        ended: () => { mainVideo.muted = true; advanceSlide(); },
        pause: () => {
          // a pause that is not the natural end = the shopper took control
          if (!mainVideo.ended) { this._userControlsVideo = true; this._clearSlideshow(); }
        }
      };
      this._videoHandlers = h;
      Object.keys(h).forEach((ev) => mainVideo.addEventListener(ev, h[ev]));
      // safety: if the video never starts (blocked/failed), move on after 8s
      this._slideshowTimer = setTimeout(() => {
        if (mainVideo.currentTime === 0 && mainVideo.paused) advanceSlide();
      }, 8000);
    } else {
      this._slideshowTimer = setTimeout(advanceSlide, 4000);
    }
  }

  _renderSlideshowSlot(product) {
    const slots = this.getFourImageSlots(product);
    const activeSlot = slots[this.activeViewIndex] || slots[0];

    const mainImg = document.querySelector('#gwPdMainImg');
    const mainVideo = document.querySelector('#gwPdMainVideo');
    const stageLabel = document.querySelector('#gwPdStageLabel');
    const placeholderStage = document.querySelector('#gwPdPlaceholderStage');
    const thumbsContainer = document.querySelector('#gwPdThumbsGrid');

    if (stageLabel) {
      stageLabel.textContent = `${activeSlot.title} — ${product.name}`;
    }

    if (activeSlot && activeSlot.src) {
      if (placeholderStage) placeholderStage.classList.remove('is-active');
      if (activeSlot.isVideo) {
        if (mainImg) mainImg.style.display = 'none';
        if (mainVideo) {
          this._clearSlideshow();
          if (mainVideo.getAttribute('src') !== activeSlot.src) mainVideo.src = activeSlot.src;
          mainVideo.style.display = 'block';
          try { mainVideo.currentTime = 0; } catch (e) { /* not loaded yet */ }
          this._playWithSound(mainVideo);
        }
      } else {
        if (mainVideo) {
          mainVideo.pause();
          mainVideo.muted = true;
          mainVideo.style.display = 'none';
        }
        if (mainImg) {
          mainImg.src = activeSlot.src;
          mainImg.alt = `${product.name} - ${activeSlot.title}`;
          mainImg.style.display = 'block';
        }
      }
    }

    // Update thumbnail active state
    if (thumbsContainer) {
      thumbsContainer.querySelectorAll('[data-gw-slot-index]').forEach((btn) => {
        const idx = parseInt(btn.getAttribute('data-gw-slot-index'), 10);
        btn.classList.toggle('is-active', idx === this.activeViewIndex);
      });
    }

    // Restart slideshow for next slide
    this.startGallerySlideshow(product);
  }

  stopGallerySlideshow() {
    this._clearSlideshow();
    this._stopMainVideo();
  }

}

document.addEventListener('DOMContentLoaded', () => {
  window.gloworaStore = new GloworaStoreEngine();
});


/* ============================================================================
   5. MANDATORY LOGIN POPUP, CHECKOUT ENGINE, 5 COURIERS, RAZORPAY & ADMIN
   ============================================================================ */
class GloworaAuthAndCheckoutController {
  constructor(store) {
    this.store = store;
    this.basePrefix = store.basePrefix || '';
    this.userSessionKey = 'glowora_auth_user_v1';
    this.localUsersKey = 'glowora_local_users_v1';
    this.localOrdersKey = 'glowora_local_orders_v1';
    this.currentUser = this.loadCachedUser();
    this.pendingRedirectToCheckout = false;
    this.selectedCourierId = 'dtdc';
    this.lastCourierCalc = null;

    this.init();
  }

  init() {
    this.ensureAuthModalDOM();
    this.checkServerAuthSession();
    this.bindCheckoutTriggers();
    this.initCheckoutPageIfPresent();
    this.initAdminOrdersPageIfPresent();
  }

  loadCachedUser() {
    try {
      const raw = localStorage.getItem(this.userSessionKey);
      return raw ? JSON.parse(raw) : null;
    } catch (e) {
      return null;
    }
  }

  saveCachedUser(user) {
    this.currentUser = user;
    try {
      if (user) {
        localStorage.setItem(this.userSessionKey, JSON.stringify(user));
      } else {
        localStorage.removeItem(this.userSessionKey);
      }
    } catch (e) {}
    this.updateHeaderAuthUI();
  }

  async checkServerAuthSession() {
    if (window.location.protocol === 'file:') {
      this.updateHeaderAuthUI();
      return;
    }
    try {
      const res = await fetch(`${this.basePrefix}backend/auth/index.php`, {
        credentials: 'same-origin'
      });
      if (res.ok) {
        const data = await res.json();
        if (data.authenticated && data.user) {
          this.saveCachedUser(data.user);
        }
      }
    } catch (e) {
      // Static server fallback uses cached session
    }
    this.updateHeaderAuthUI();
  }

  injectAccountMenuStyles() {
    if (document.getElementById('gwAcctStyles')) return;
    const st = document.createElement('style');
    st.id = 'gwAcctStyles';
    st.textContent = `
/* ===== Header: split-pill Login / Sign up ===== */
@property --gwAng{syntax:"<angle>";inherits:false;initial-value:0deg}
.gw-acct{position:relative;display:inline-flex;align-items:center}
#gwHeaderAuthBtn.gw-acct-btn{--gwAng:0deg;position:relative;display:inline-flex;align-items:center;justify-content:flex-start;gap:0;width:auto;height:42px;padding:3px;border-radius:999px;cursor:pointer;flex:none;border:1.5px solid transparent;background:linear-gradient(#ffffff,#fbf8f1) padding-box,conic-gradient(from var(--gwAng),#e9d9ac,#c9a04a,#1f6b4f,#7cc8a4,#e9d9ac,#c9a04a,#1f6b4f,#e9d9ac) border-box;box-shadow:0 1px 0 #fff inset,0 6px 18px -6px rgba(15,61,46,.35),0 2px 4px rgba(15,61,46,.06);font:600 13px/1 'Lato',system-ui,sans-serif;color:#0f3d2e;transition:transform .45s cubic-bezier(.34,1.56,.64,1),box-shadow .4s;animation:gwBorderSpin 3.5s linear infinite}
@keyframes gwBorderSpin{to{--gwAng:360deg}}
#gwHeaderAuthBtn.gw-acct-btn:hover{transform:translateY(-2px);box-shadow:0 1px 0 #fff inset,0 14px 28px -8px rgba(15,61,46,.45),0 0 0 4px rgba(201,160,74,.14)}
#gwHeaderAuthBtn.gw-acct-btn:active{transform:translateY(0) scale(.97)}
.gw-acct-btn__ic{position:relative;width:32px;height:32px;flex:none;border-radius:50%;display:grid;place-items:center;color:#fff;background:linear-gradient(145deg,#2a8a63,#0f3d2e);box-shadow:0 3px 8px rgba(15,61,46,.35),inset 0 1px 0 rgba(255,255,255,.3);transition:transform .5s cubic-bezier(.34,1.56,.64,1)}
.gw-acct-btn__ic::after{content:"";position:absolute;inset:-2px;border-radius:50%;border:2px solid rgba(42,138,99,.55);animation:gwRing 2.4s ease-out infinite}
@keyframes gwRing{0%{transform:scale(.95);opacity:.9}100%{transform:scale(1.5);opacity:0}}
.gw-acct-btn__ic svg{width:16px;height:16px}
#gwHeaderAuthBtn.gw-acct-btn:hover .gw-acct-btn__ic{transform:rotate(-12deg) scale(1.08)}
.gw-acct-btn__login{padding:0 10px 0 9px;white-space:nowrap;font-weight:700;letter-spacing:.01em;position:relative;transition:color .3s}
#gwHeaderAuthBtn.gw-acct-btn:hover .gw-acct-btn__login{color:#1f6b4f}
.gw-acct-btn__chip{position:relative;height:32px;display:inline-flex;align-items:center;gap:5px;padding:0 13px 0 12px;border-radius:999px;white-space:nowrap;overflow:hidden;background:linear-gradient(135deg,#0f3d2e,#1a5c43 60%,#0f3d2e);box-shadow:inset 0 1px 0 rgba(255,255,255,.15),0 3px 8px rgba(15,61,46,.3);transition:padding .4s cubic-bezier(.34,1.56,.64,1)}
.gw-acct-btn__chip::after{content:"";position:absolute;top:0;bottom:0;left:-80%;width:50%;background:linear-gradient(100deg,transparent,rgba(255,255,255,.4),transparent);transform:skewX(-22deg);animation:gwSweep 3.8s ease-in-out infinite}
@keyframes gwSweep{0%,65%{left:-80%}100%{left:150%}}
.gw-acct-btn__chip b{font-weight:800;letter-spacing:.02em;color:#f3d27a}
@keyframes gwTextShine{to{background-position:-220% 0}}
.gw-acct-btn__spark{display:inline-block;color:#f3d27a;font-size:11px;line-height:1;filter:drop-shadow(0 0 4px rgba(243,210,122,.9));animation:gwSpark 2.6s ease-in-out infinite}
@keyframes gwSpark{0%,100%{transform:rotate(0) scale(.85);opacity:.8}50%{transform:rotate(180deg) scale(1.2);opacity:1}}
#gwHeaderAuthBtn.gw-acct-btn:hover .gw-acct-btn__chip{padding:0 16px 0 14px}
#gwHeaderAuthBtn.gw-acct-btn:hover .gw-acct-btn__spark{animation-duration:.9s}
.gw-acct__avatar{width:32px;height:32px;flex:none;border-radius:50%;display:grid;place-items:center;font:800 14px/1 'Lato',system-ui,sans-serif;color:#fff;text-transform:uppercase;background:linear-gradient(145deg,#2a8a63,#0f3d2e);position:relative;box-shadow:0 3px 8px rgba(15,61,46,.35),inset 0 1px 0 rgba(255,255,255,.3)}
.gw-acct__avatar::after{content:"";position:absolute;right:-1px;bottom:-1px;width:9px;height:9px;border-radius:50%;background:#22c55e;border:2px solid #fff}
.sh-actions:has(#gwAcctWrap) .sh-action-btn__kbd{display:none}
@media (max-width:1366px){.sh-actions:has(#gwAcctWrap){gap:.4rem}#gwHeaderAuthBtn.gw-acct-btn{height:40px;font-size:12px}.gw-acct-btn__ic,#gwHeaderAuthBtn .gw-acct__avatar{width:30px;height:30px}.gw-acct-btn__chip{height:30px;padding:0 8px;gap:4px}.gw-acct-btn__login{padding:0 6px}#gwHeaderAuthBtn.gw-acct-btn:hover .gw-acct-btn__chip{padding:0 10px}#gwHeaderAuthBtn.gw-acct-btn{padding:2px;font-size:11.5px}}
@media (max-width:1280px){.gw-acct-btn__login,.gw-acct-btn__chip{display:none}}
@media (prefers-reduced-motion:reduce){#gwHeaderAuthBtn.gw-acct-btn,.gw-acct-btn__chip::after,.gw-acct-btn__ic::after,.gw-acct-btn__chip b,.gw-acct-btn__spark{animation:none}}

/* ===== Login popup (new design) ===== */
#gwAuthModal{background:rgba(10,30,22,.55);backdrop-filter:blur(12px) saturate(1.2);-webkit-backdrop-filter:blur(12px) saturate(1.2)}
#gwAuthModal .gw-auth-dialog.gw-auth-dialog--nx{max-width:430px;padding:0;border:0;border-radius:28px;background:#fffdf8;box-shadow:0 40px 90px rgba(8,30,20,.45);overflow:hidden auto;transform:translateY(28px) scale(.94);opacity:0;transition:transform .55s cubic-bezier(.22,1.4,.36,1),opacity .35s ease}
#gwAuthModal.is-open .gw-auth-dialog--nx{transform:none;opacity:1}
.gw-nx-hero{position:relative;padding:26px 26px 54px;color:#fff;background:radial-gradient(120% 90% at 100% 0%,rgba(243,210,122,.55),transparent 55%),linear-gradient(140deg,#0b2f23 0%,#145238 55%,#1f6b4f 100%);overflow:hidden}
.gw-nx-hero::before,.gw-nx-hero::after{content:"";position:absolute;border-radius:50%;background:rgba(255,255,255,.08)}
.gw-nx-hero::before{width:180px;height:180px;right:-50px;top:-70px}#gwAuthModal.is-open .gw-nx-hero::before{animation:gwNxOrb 9s ease-in-out infinite}
.gw-nx-hero::after{width:90px;height:90px;left:-30px;bottom:-20px}#gwAuthModal.is-open .gw-nx-hero::after{animation:gwNxOrb 7s ease-in-out infinite reverse}
@keyframes gwNxOrb{50%{transform:translate(-14px,12px) scale(1.12)}}
.gw-nx-brand{display:flex;align-items:center;gap:10px;position:relative;z-index:1}
.gw-nx-brand img{width:42px;height:42px;border-radius:50%;object-fit:cover;border:2px solid rgba(243,210,122,.9);background:#fff}
.gw-nx-brand small{display:block;font:700 10px/1.2 'Lato',system-ui,sans-serif;letter-spacing:.16em;color:#f3d27a}
.gw-nx-brand strong{font:800 15px/1.2 'Lato',system-ui,sans-serif}
#gwAuthModal .gw-nx-hero h2{margin:16px 0 4px;font:800 26px/1.15 'Lato',system-ui,sans-serif;color:#fff;position:relative;z-index:1}
#gwAuthModal .gw-nx-hero .gw-auth-notice{position:relative;z-index:1;margin:0!important;padding:0!important;text-align:left!important;background:none;border:0;color:rgba(255,255,255,.82);font-size:13px;line-height:1.45}
#gwAuthModal .gw-auth-close{top:16px;right:16px;width:34px;height:34px;border-radius:50%;border:0;background:rgba(255,255,255,.16);color:#fff;font-size:14px;z-index:3;transition:transform .3s,background .3s;display:grid;place-items:center}
#gwAuthModal .gw-auth-close:hover{transform:rotate(90deg);background:rgba(255,255,255,.3)}
.gw-nx-body{position:relative;margin-top:-30px;background:#fffdf8;border-radius:26px 26px 0 0;padding:22px 24px 24px}
#gwAuthModal .gw-auth-tabs.gw-nx-tabs{position:relative;display:grid;grid-template-columns:1fr 1fr;gap:0;padding:5px;margin:0 0 18px;background:#f1ede3;border-radius:16px;border:0}
.gw-nx-slider{position:absolute;top:5px;bottom:5px;left:5px;width:calc(50% - 5px);border-radius:12px;background:#fff;box-shadow:0 6px 16px rgba(15,61,46,.14);transition:transform .45s cubic-bezier(.34,1.4,.64,1)}
#gwAuthModal .gw-nx-tabs[data-active="email"] .gw-nx-slider{transform:translateX(100%)}
#gwAuthModal .gw-nx-tabs .gw-auth-tab{position:relative;z-index:1;display:flex;align-items:center;justify-content:center;gap:7px;padding:11px 8px;border:0;border-radius:12px;background:none;box-shadow:none;font:700 13.5px/1 'Lato',system-ui,sans-serif;color:#6b6457;cursor:pointer;transition:color .3s}
#gwAuthModal .gw-nx-tabs .gw-auth-tab.is-active{color:#0f3d2e;background:none}
#gwAuthModal .gw-nx-tabs .gw-auth-tab svg{width:17px;height:17px}
#gwAuthModal .gw-auth-panel.is-active{animation:gwNxIn .45s cubic-bezier(.22,1,.36,1)}
@keyframes gwNxIn{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:none}}
#gwAuthModal .gw-nx-body .sh-form-label{font:700 12px/1.2 'Lato',system-ui,sans-serif;color:#3f3a34;letter-spacing:.02em;margin-bottom:7px;display:block}
#gwAuthModal .gw-nx-body .sh-input{height:50px;border-radius:14px;border:1.5px solid #e4ddcc;background:#fff;font-size:15px;padding:0 14px;transition:border-color .25s,box-shadow .25s;width:100%;box-sizing:border-box}
#gwAuthModal .gw-nx-body .sh-input:focus{outline:0;border-color:#1f6b4f;box-shadow:0 0 0 4px rgba(31,107,79,.14)}
#gwAuthModal .gw-nx-body .gw-phone-row{display:flex;gap:8px}
#gwAuthModal .gw-nx-body .gw-cc-select{width:104px;flex:none;padding:0 8px;font-weight:700;color:#0f3d2e}
#gwAuthModal .gw-nx-body .gw-auth-otp-input{text-align:center;letter-spacing:10px;font:800 22px/1 Consolas,monospace}
#gwAuthModal .gw-nx-body .gw-auth-submit{width:100%;height:52px;margin-top:14px;border:0;border-radius:15px;cursor:pointer;color:#fff;font:800 15px/1 'Lato',system-ui,sans-serif;letter-spacing:.02em;background:linear-gradient(120deg,#0f3d2e,#1f6b4f 50%,#0f3d2e);background-size:200% 100%;box-shadow:0 12px 24px rgba(15,61,46,.3);transition:background-position .5s,transform .25s,box-shadow .25s}
#gwAuthModal .gw-nx-body .gw-auth-submit:hover{background-position:100% 0;transform:translateY(-2px);box-shadow:0 16px 30px rgba(15,61,46,.36)}
#gwAuthModal .gw-nx-body .gw-auth-submit:active{transform:translateY(0) scale(.98)}
#gwAuthModal .gw-nx-body .gw-auth-otp-hint{font-size:13px;color:#4b5563;background:#f3f8f5;border-radius:12px;padding:10px 12px;margin:0 0 12px}
#gwAuthModal .gw-nx-body .gw-auth-sublinks{display:flex;flex-wrap:wrap;justify-content:center;gap:14px;margin-top:12px}
#gwAuthModal .gw-nx-body .gw-auth-linkbtn{background:none;border:0;color:#1f6b4f;font:700 12.5px/1 'Lato',system-ui,sans-serif;cursor:pointer;text-decoration:underline;text-underline-offset:3px}
#gwAuthModal .gw-nx-body .gw-auth-divider{display:flex;align-items:center;gap:12px;margin:20px 0 14px;color:#a39b8a;font:600 11.5px/1 'Lato',system-ui,sans-serif;letter-spacing:.12em;text-transform:uppercase}
#gwAuthModal .gw-nx-body .gw-auth-divider::before,#gwAuthModal .gw-nx-body .gw-auth-divider::after{content:"";flex:1;height:1px;background:linear-gradient(90deg,transparent,#e0d8c6,transparent)}
#gwAuthModal .gw-nx-body .gw-auth-divider span{background:none;padding:0}
#gwAuthModal .gw-nx-body .gw-google-wrap{display:flex;flex-direction:column;align-items:stretch;gap:8px;width:100%;padding:0;margin:0}
#gwAuthModal .gw-nx-body .gw-google-btn{width:100%;height:50px;display:flex;align-items:center;justify-content:center;gap:10px;border-radius:15px;border:1.5px solid #e4ddcc;background:#fff;font:700 14.5px/1 'Lato',system-ui,sans-serif;color:#1f2937;cursor:pointer;transition:transform .25s,box-shadow .25s,border-color .25s}
#gwAuthModal .gw-nx-body .gw-google-btn:hover{transform:translateY(-2px);border-color:#c9a04a;box-shadow:0 10px 22px rgba(0,0,0,.08)}
.gw-nx-foot{margin:16px 0 0;text-align:center;font-size:11.5px;color:#8a8273}
.gw-nx-foot b{color:#0f3d2e}
#gwAuthModal .gw-auth-msg{margin-top:12px}
@media (max-width:480px){#gwAuthModal{padding:0;align-items:flex-end}#gwAuthModal .gw-auth-dialog.gw-auth-dialog--nx{max-width:none;border-radius:26px 26px 0 0;max-height:94vh;transform:translateY(100%)}#gwAuthModal.is-open .gw-auth-dialog--nx{transform:none}}
@media (prefers-reduced-motion:reduce){.gw-nx-hero::before,.gw-nx-hero::after{animation:none}}
`;
    document.head.appendChild(st);
  }

  enhanceSearchButton() {
    const btn = document.querySelector('.sh-actions [data-sh-open-search]');
    if (!btn || btn.classList.contains('gw-srch-btn')) return;
    btn.classList.add('gw-srch-btn');

    if (!document.getElementById('gwSrchStyles')) {
      const st = document.createElement('style');
      st.id = 'gwSrchStyles';
      st.textContent = `
.sh-action-btn.gw-srch-btn{position:relative;width:46px!important;height:46px!important;padding:0!important;gap:0!important;border-radius:50%!important;display:grid!important;place-items:center;overflow:visible;isolation:isolate;cursor:pointer;
  border:0!important;background:radial-gradient(circle at 30% 25%,#ffffff,#f4efe3 75%)!important;color:#0f3d2e!important;
  box-shadow:0 8px 20px -8px rgba(15,61,46,.45),inset 0 1px 0 #fff,inset 0 -2px 6px rgba(201,160,74,.15);transition:transform .45s cubic-bezier(.34,1.56,.64,1),box-shadow .35s}
.gw-srch-btn::before{content:"";position:absolute;inset:-2px;border-radius:50%;z-index:-1;background:conic-gradient(from var(--gwAng,0deg),#1f6b4f,rgba(31,107,79,0) 28%,#f3d27a 50%,rgba(243,210,122,0) 78%,#1f6b4f);animation:gwBorderSpin 4s linear infinite;-webkit-mask:radial-gradient(circle,transparent 64%,#000 66%);mask:radial-gradient(circle,transparent 64%,#000 66%)}
.gw-srch-btn:hover{transform:translateY(-2px) scale(1.07);box-shadow:0 14px 26px -10px rgba(15,61,46,.55),0 0 0 4px rgba(47,158,114,.12),inset 0 1px 0 #fff}
.gw-srch-btn:active{transform:scale(.94)}
.gw-srch-btn .sh-action-btn__label,.gw-srch-btn .sh-action-btn__kbd{position:absolute!important;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap;padding:0!important;border:0!important}
.gw-srch-btn > .sh-action-btn__icon{display:none!important}
.gw-lens{position:relative;display:block;width:24px;height:24px;animation:gwLensSeek 3.2s ease-in-out infinite;transform-origin:40% 40%}
.gw-lens svg{width:24px;height:24px;display:block;overflow:visible}
.gw-lens .ring{fill:rgba(143,214,178,.18);stroke:#0f3d2e;stroke-width:2.2}
.gw-lens .handle{stroke:#0f3d2e;stroke-width:2.6;stroke-linecap:round}
.gw-lens .glint{fill:none;stroke:#fff;stroke-width:1.8;stroke-linecap:round;opacity:.95}
.gw-lens .sweep{position:absolute;left:2px;top:2px;width:16px;height:16px;border-radius:50%;overflow:hidden;pointer-events:none}
.gw-lens .sweep::after{content:"";position:absolute;top:-4px;bottom:-4px;left:-120%;width:60%;background:linear-gradient(100deg,transparent,rgba(243,210,122,.95),transparent);transform:skewX(-20deg);animation:gwLensSweep 3.2s ease-in-out infinite}
@keyframes gwLensSeek{0%,100%{transform:rotate(0) translate(0,0)}20%{transform:rotate(-14deg) translate(-1px,-1px)}45%{transform:rotate(10deg) translate(1px,0)}65%{transform:rotate(-4deg) translate(0,1px)}}
@keyframes gwLensSweep{0%,40%{left:-120%}75%,100%{left:160%}}
.gw-srch-btn .spark{position:absolute;width:6px;height:6px;pointer-events:none;opacity:0}
.gw-srch-btn .spark::before,.gw-srch-btn .spark::after{content:"";position:absolute;left:50%;top:50%;background:#c9a04a;border-radius:2px;transform:translate(-50%,-50%)}
.gw-srch-btn .spark::before{width:6px;height:1.6px}.gw-srch-btn .spark::after{width:1.6px;height:6px}
.gw-srch-btn .s1{top:6px;right:6px;animation:gwSrchSpark 3.2s ease-in-out infinite 1.1s}
.gw-srch-btn .s2{bottom:8px;left:7px;animation:gwSrchSpark 3.2s ease-in-out infinite 2.2s}
@keyframes gwSrchSpark{0%,100%{opacity:0;transform:scale(.3) rotate(0)}15%{opacity:1;transform:scale(1.1) rotate(45deg)}35%{opacity:0;transform:scale(.4) rotate(90deg)}}
.gw-srch-btn:hover .gw-lens{animation:none;transform:scale(1.18) rotate(-10deg);transition:transform .4s cubic-bezier(.34,1.56,.64,1)}
.gw-srch-btn:hover .gw-lens .sweep::after{animation-duration:1s}
@media (prefers-reduced-motion:reduce){.gw-srch-btn::before,.gw-lens,.gw-lens *,.gw-srch-btn .spark{animation:none!important}}
`;
      document.head.appendChild(st);
    }

    const lens = document.createElement('span');
    lens.className = 'gw-lens';
    lens.setAttribute('aria-hidden', 'true');
    lens.innerHTML = `<svg viewBox="0 0 24 24">
        <circle class="ring" cx="10" cy="10" r="7"/>
        <path class="glint" d="M6.6 8.2a4 4 0 0 1 2.6-2.4"/>
        <line class="handle" x1="15.4" y1="15.4" x2="21" y2="21"/>
      </svg><span class="sweep"></span>`;
    btn.insertBefore(lens, btn.firstChild);
    btn.insertAdjacentHTML('beforeend', '<span class="spark s1" aria-hidden="true"></span><span class="spark s2" aria-hidden="true"></span>');
    btn.setAttribute('title', 'Search (Ctrl + K)');
  }

  enhanceBagButton() {
    const btn = document.querySelector('.sh-actions [data-sh-open-cart]');
    if (!btn || btn.classList.contains('gw-bag-btn')) return;
    btn.classList.add('gw-bag-btn');

    if (!document.getElementById('gwBagStyles')) {
      const st = document.createElement('style');
      st.id = 'gwBagStyles';
      st.textContent = `
.sh-action-btn.gw-bag-btn{position:relative;width:48px!important;height:48px!important;padding:0!important;gap:0!important;border-radius:50%!important;display:grid!important;place-items:center;border:0!important;overflow:visible;isolation:isolate;cursor:pointer;
  background:radial-gradient(circle at 30% 25%,#2a8a63,#0f3d2e 70%)!important;color:#fff!important;
  box-shadow:0 10px 24px -8px rgba(15,61,46,.75),inset 0 1px 0 rgba(255,255,255,.25),0 0 0 0 rgba(243,210,122,.6);
  animation:gwBagGlow 2.6s ease-in-out infinite;transition:transform .45s cubic-bezier(.34,1.56,.64,1)}
.gw-bag-btn::before{content:"";position:absolute;inset:-4px;border-radius:50%;z-index:-1;background:conic-gradient(from var(--gwAng,0deg),#f3d27a,rgba(243,210,122,0) 30%,#8fd6b2 55%,rgba(143,214,178,0) 75%,#f3d27a);animation:gwBorderSpin 3s linear infinite;-webkit-mask:radial-gradient(circle,transparent 62%,#000 64%);mask:radial-gradient(circle,transparent 62%,#000 64%)}
.gw-bag-btn::after{content:"";position:absolute;inset:-2px;border-radius:50%;border:2px solid rgba(243,210,122,.7);animation:gwBagRing 2.6s ease-out infinite;pointer-events:none}
@keyframes gwBagGlow{0%,100%{box-shadow:0 10px 24px -8px rgba(15,61,46,.75),inset 0 1px 0 rgba(255,255,255,.25),0 0 14px 0 rgba(243,210,122,.25)}50%{box-shadow:0 12px 28px -8px rgba(15,61,46,.8),inset 0 1px 0 rgba(255,255,255,.25),0 0 26px 4px rgba(243,210,122,.45)}}
@keyframes gwBagRing{0%{transform:scale(.95);opacity:.9}100%{transform:scale(1.45);opacity:0}}
.gw-bag-btn:hover{transform:translateY(-2px) scale(1.07)}
.gw-bag-btn:active{transform:scale(.94)}
.gw-bag-btn .sh-action-btn__label{position:absolute!important;width:1px;height:1px;overflow:hidden;clip:rect(0 0 0 0);white-space:nowrap}
.gw-bag-btn > .sh-action-btn__icon{display:none!important}
.gw-cart{position:relative;width:28px;height:26px;display:block;animation:gwCartPush 2.4s cubic-bezier(.45,0,.25,1) infinite}
.gw-cart svg{width:28px;height:26px;overflow:visible;display:block}
.gw-cart .body{fill:none;stroke:#fff;stroke-width:1.9;stroke-linecap:round;stroke-linejoin:round}
.gw-cart .wheel{fill:#f3d27a;stroke:#fff;stroke-width:1.1;transform-box:fill-box;transform-origin:center;animation:gwWheel .6s linear infinite}
.gw-cart .spoke{stroke:#0f3d2e;stroke-width:1;transform-box:fill-box;transform-origin:center;animation:gwWheel .6s linear infinite}
.gw-cart .box{fill:#f3d27a;opacity:0;transform-box:fill-box;transform-origin:center bottom}
.gw-bag-btn.has-items .gw-cart .box{opacity:1;animation:gwBoxBob 2.4s ease-in-out infinite}
.gw-cart .speed{position:absolute;left:-9px;top:6px;width:10px;height:12px;pointer-events:none}
.gw-cart .speed i{position:absolute;left:0;height:2px;border-radius:2px;background:linear-gradient(90deg,rgba(243,210,122,0),#f3d27a);animation:gwSpeed 2.4s ease-in-out infinite}
.gw-cart .speed i:nth-child(1){top:0;width:8px}.gw-cart .speed i:nth-child(2){top:5px;width:10px;animation-delay:.08s}.gw-cart .speed i:nth-child(3){top:10px;width:6px;animation-delay:.16s}
@keyframes gwCartPush{0%,100%{transform:translateX(-2px) rotate(0)}35%{transform:translateX(3px) rotate(-4deg)}55%{transform:translateX(2px) rotate(1deg)}75%{transform:translateX(-1px) rotate(0)}}
@keyframes gwWheel{to{transform:rotate(360deg)}}
@keyframes gwSpeed{0%,15%{opacity:0;transform:translateX(4px)}35%{opacity:1;transform:translateX(-2px)}60%,100%{opacity:0;transform:translateX(-8px)}}
@keyframes gwBoxBob{0%,100%{transform:translateY(0)}35%{transform:translateY(-1.5px) rotate(-6deg)}}
.gw-bag-btn:hover .gw-cart{animation-duration:1.1s}
.gw-bag-btn:hover .gw-cart .wheel,.gw-bag-btn:hover .gw-cart .spoke{animation-duration:.3s}
.gw-bag-btn #shCartCountBadge{position:absolute!important;top:-5px!important;right:-5px!important;left:auto!important;min-width:20px;height:20px;padding:0 5px;border-radius:999px;display:grid;place-items:center;font:800 11px/1 'Lato',system-ui,sans-serif;color:#0f3d2e;background:linear-gradient(145deg,#fff6d8,#f3d27a 60%,#c9a04a);border:2px solid #fff;box-shadow:0 4px 10px rgba(201,160,74,.55);z-index:2}
.gw-bag-btn #shCartCountBadge.gw-bump{animation:gwBadgeBump .6s cubic-bezier(.34,1.8,.64,1)}
@keyframes gwBadgeBump{0%{transform:scale(1)}40%{transform:scale(1.5) rotate(-10deg)}100%{transform:scale(1)}}
.gw-bag-btn.gw-shake .gw-cart{animation:gwCartHit .6s cubic-bezier(.34,1.56,.64,1)}
@keyframes gwCartHit{0%{transform:translateY(0)}30%{transform:translateY(3px) scale(1.1,.9)}60%{transform:translateY(-3px) scale(.95,1.05)}100%{transform:none}}
@media (prefers-reduced-motion:reduce){.gw-bag-btn,.gw-bag-btn::before,.gw-bag-btn::after,.gw-cart,.gw-cart *{animation:none!important}}
`;
      document.head.appendChild(st);
    }

    const cart = document.createElement('span');
    cart.className = 'gw-cart';
    cart.setAttribute('aria-hidden', 'true');
    cart.innerHTML = `<span class="speed"><i></i><i></i><i></i></span>
      <svg viewBox="0 0 28 26">
        <rect class="box" x="11" y="5.5" width="8" height="6" rx="1.2"/>
        <path class="body" d="M1.5 2.5h3.4l3 13.2a1.6 1.6 0 0 0 1.6 1.3h11.4a1.6 1.6 0 0 0 1.6-1.2l2.2-8.3H7"/>
        <circle class="wheel" cx="10.5" cy="21.8" r="2.3"/><line class="spoke" x1="9" y1="21.8" x2="12" y2="21.8"/>
        <circle class="wheel" cx="20.5" cy="21.8" r="2.3"/><line class="spoke" x1="19" y1="21.8" x2="22" y2="21.8"/>
      </svg>`;
    btn.insertBefore(cart, btn.firstChild);
    btn.setAttribute('aria-label', 'View the bag');
    btn.setAttribute('title', 'View the bag');

    const badge = btn.querySelector('#shCartCountBadge');
    const syncCount = () => {
      const n = parseInt((badge && badge.textContent) || '0', 10) || 0;
      btn.classList.toggle('has-items', n > 0);
      return n;
    };
    let last = syncCount();
    if (badge && 'MutationObserver' in window) {
      new MutationObserver(() => {
        const n = syncCount();
        if (n !== last) {
          badge.classList.remove('gw-bump'); void badge.offsetWidth; badge.classList.add('gw-bump');
          btn.classList.remove('gw-shake'); void btn.offsetWidth; btn.classList.add('gw-shake');
          setTimeout(() => btn.classList.remove('gw-shake'), 700);
        }
        last = n;
      }).observe(badge, { childList: true, characterData: true, subtree: true });
    }
  }

  injectAvatarStyles() {
    if (document.getElementById('gwAvStyles')) return;
    const st = document.createElement('style');
    st.id = 'gwAvStyles';
    st.textContent = `
#gwHeaderAuthBtn.gw-acct-btn.is-user{width:48px!important;height:48px!important;padding:0!important;border:0!important;border-radius:50%!important;background:none!important;box-shadow:none!important;animation:none!important;overflow:visible!important;justify-content:center}
#gwHeaderAuthBtn.gw-acct-btn.is-user::before,#gwHeaderAuthBtn.gw-acct-btn.is-user::after{display:none!important}
.gw-av{position:relative;display:block;width:48px;height:48px;transition:transform .5s cubic-bezier(.34,1.56,.64,1)}
.gw-av__ring{position:absolute;inset:0;border-radius:50%;background:conic-gradient(from var(--gwAng,0deg),#f3d27a,#2f9e72,#8fd6b2,#c9a04a,#f3d27a);animation:gwBorderSpin 3.5s linear infinite;box-shadow:0 8px 20px -6px rgba(15,61,46,.55),0 0 16px rgba(243,210,122,.35)}
.gw-av__ring::after{content:"";position:absolute;inset:-3px;border-radius:50%;border:2px solid rgba(243,210,122,.6);animation:gwAvPulse 2.4s ease-out infinite}
@keyframes gwAvPulse{from{transform:scale(.95);opacity:.9}to{transform:scale(1.35);opacity:0}}
.gw-av__face{position:absolute;inset:3px;border-radius:50%;display:grid;place-items:center;overflow:hidden;background:radial-gradient(circle at 30% 25%,#2a8a63,#0f3d2e 72%);box-shadow:inset 0 1px 0 rgba(255,255,255,.25),inset 0 -6px 12px rgba(0,0,0,.25)}
.gw-av__face::after{content:"";position:absolute;top:0;bottom:0;left:-70%;width:45%;background:linear-gradient(100deg,transparent,rgba(255,255,255,.35),transparent);transform:skewX(-20deg);animation:gwAvSweep 4s ease-in-out infinite}
@keyframes gwAvSweep{0%,65%{left:-70%}100%{left:150%}}
.gw-av__face b{font:700 21px/1 'Lato', sans-serif;letter-spacing:0;color:#f3d27a;filter:drop-shadow(0 1px 1px rgba(0,0,0,.35));transition:transform .6s cubic-bezier(.34,1.56,.64,1)}
.gw-av__orbit{position:absolute;inset:-5px;border-radius:50%;animation:gwAvOrbit 5s linear infinite;pointer-events:none}
.gw-av__orbit i{position:absolute;top:0;left:50%;width:6px;height:6px;margin-left:-3px;border-radius:50%;background:#fff6d8;box-shadow:0 0 8px 2px rgba(243,210,122,.9)}
@keyframes gwAvOrbit{to{transform:rotate(360deg)}}
.gw-av__dot{position:absolute;right:0;bottom:1px;width:12px;height:12px;border-radius:50%;background:#22c55e;border:2px solid #fff;box-shadow:0 0 0 0 rgba(34,197,94,.6);animation:gwAvOnline 2s infinite;z-index:2}
@keyframes gwAvOnline{70%{box-shadow:0 0 0 7px rgba(34,197,94,0)}100%{box-shadow:0 0 0 0 rgba(34,197,94,0)}}
#gwHeaderAuthBtn.is-user:hover .gw-av{transform:translateY(-2px) scale(1.08)}
#gwHeaderAuthBtn.is-user:hover .gw-av__face b{transform:rotateY(360deg) scale(1.1)}
#gwHeaderAuthBtn.is-user:hover .gw-av__orbit{animation-duration:1.4s}
#gwHeaderAuthBtn.is-user:active .gw-av{transform:scale(.93)}
.gw-av__face svg{width:22px;height:22px;color:#f3d27a;filter:drop-shadow(0 1px 1px rgba(0,0,0,.35));transition:transform .6s cubic-bezier(.34,1.56,.64,1);position:relative;z-index:1}
#gwHeaderAuthBtn.is-user:hover .gw-av__face svg{transform:rotateY(360deg) scale(1.1)}
.gw-av__name{position:absolute;left:50%;top:calc(100% + 3px);display:inline-flex;align-items:center;gap:3px;padding:2px 8px 2px 6px;border-radius:999px;white-space:nowrap;font:800 9.5px/1.3 'Lato',system-ui,sans-serif;letter-spacing:.02em;
  background:radial-gradient(120% 140% at 30% 0%,rgba(255,255,255,.95),rgba(255,248,230,.88) 60%,rgba(243,226,180,.85)) padding-box,linear-gradient(120deg,#f3d27a,#2f9e72,#c9a04a) border-box;border:1px solid transparent;
  backdrop-filter:blur(6px);box-shadow:0 6px 14px -6px rgba(15,61,46,.55),0 0 10px rgba(243,210,122,.4),inset 0 1px 0 #fff;
  transform:translateX(-50%) scale(0);transform-origin:50% -30%;
  animation:gwNamePop .8s cubic-bezier(.34,1.8,.5,1) .35s forwards,gwNameBubble 4.2s ease-in-out 1.2s infinite;z-index:3;pointer-events:none}
.gw-av__name em{font-style:normal;color:#0f3d2e}
@keyframes gwNameShine{to{background-position:-220% 0}}
.gw-av__name::before{content:"";position:absolute;left:6px;top:2px;width:40%;height:35%;border-radius:999px;background:linear-gradient(rgba(255,255,255,.9),rgba(255,255,255,0));pointer-events:none}
.gw-av__name::after{content:"";position:absolute;left:50%;top:0;width:5px;height:5px;margin:-3px 0 0 -2.5px;background:#f5e6bf;border-right:1px solid #2f9e72;border-bottom:1px solid #c9a04a;transform:rotate(225deg);border-radius:0 0 2px 0}
.gw-av__wave{font-style:normal;display:inline-block;font-size:9px;transform-origin:70% 80%;animation:gwWave 4.2s ease-in-out 1.2s infinite}
.gw-av__pf{position:absolute;left:50%;top:50%;width:0;height:0;text-decoration:none}
.gw-av__pf i{position:absolute;width:4px;height:4px;margin:-2px;border-radius:50%;background:#f3d27a;box-shadow:0 0 6px #f3d27a;opacity:0;animation:gwPuff 4.2s ease-out 1.2s infinite}
.gw-av__pf i:nth-child(2){background:#8fd6b2;box-shadow:0 0 6px #8fd6b2;--dx:26px;--dy:-10px}
.gw-av__pf i:nth-child(1){--dx:-28px;--dy:-9px}
.gw-av__pf i:nth-child(3){--dx:-18px;--dy:-16px;width:3px;height:3px}
.gw-av__pf i:nth-child(4){background:#8fd6b2;--dx:20px;--dy:-17px;width:3px;height:3px}
@keyframes gwPuff{0%,74%{opacity:0;transform:translate(0,0) scale(.4)}80%{opacity:1}96%,100%{opacity:0;transform:translate(var(--dx),var(--dy)) scale(1)}}
@keyframes gwNamePop{0%{transform:translateX(-50%) translateY(-10px) scale(0);opacity:0}60%{transform:translateX(-50%) translateY(5px) scale(1.15);opacity:1}100%{transform:translateX(-50%) translateY(0) scale(1);opacity:1}}
@keyframes gwNameBubble{0%,100%{transform:translateX(-50%) translateY(0) scale(1)}35%{transform:translateX(-50%) translateY(-3px) scale(1)}70%{transform:translateX(-50%) translateY(-1px) scale(1)}76%{transform:translateX(-50%) translateY(-4px) scale(1.16,.9)}82%{transform:translateX(-50%) translateY(-2px) scale(.94,1.06)}88%{transform:translateX(-50%) translateY(-1px) scale(1.03)}}
@keyframes gwWave{0%,68%,100%{transform:rotate(0)}74%,84%{transform:rotate(18deg)}79%,89%{transform:rotate(-10deg)}}
#gwHeaderAuthBtn.is-user:hover .gw-av__name{animation:gwNamePop .5s cubic-bezier(.34,1.8,.5,1) forwards}
@media (prefers-reduced-motion:reduce){.gw-av__name{animation:none!important;transform:translateX(-50%)}}
@media (prefers-reduced-motion:reduce){.gw-av *,.gw-av__ring::after,.gw-av__face::after{animation:none!important}}
`;
    document.head.appendChild(st);
  }

  updateHeaderAuthUI() {
    const actionsBar = document.querySelector('.sh-actions');
    if (!actionsBar) return;
    this.injectAccountMenuStyles();
    this.enhanceBagButton();
    this.enhanceSearchButton();

    let wrap = document.querySelector('#gwAcctWrap');
    let authBtn = document.querySelector('#gwHeaderAuthBtn');
    if (!wrap) {
      wrap = document.createElement('div');
      wrap.id = 'gwAcctWrap';
      wrap.className = 'gw-acct';
      if (!authBtn) {
        authBtn = document.createElement('button');
        authBtn.type = 'button';
        authBtn.id = 'gwHeaderAuthBtn';
      }
      authBtn.className = 'gw-acct-btn';
      actionsBar.insertBefore(wrap, actionsBar.firstChild);
      wrap.appendChild(authBtn);
      authBtn.addEventListener('click', () => {
        if (this.currentUser) {
          window.location.href = `${this.basePrefix}my-account.html`;
        } else {
          this.pendingRedirectToCheckout = false;
          const drawer = document.querySelector('#shCartDrawer');
          this._reopenCartAfterLogin = !!(drawer && drawer.classList.contains('is-open'));
          if (this._reopenCartAfterLogin) this.store.closeCartDrawer();
          this.openAuthModal('mobile', 'Login or create your account in seconds.');
        }
      });
    }

    const esc = (v) => String(v == null ? '' : v).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

    const logoSrc = `${this.basePrefix}image/logo/logo.jpeg`;
    if (this.currentUser) {
      const display = (window.shDisplayName ? window.shDisplayName(this.currentUser) : String(this.currentUser.name || 'Customer')).trim();
      const shortName = display.length > 14 ? display.split(/\s+/)[0].slice(0, 14) : display;
      authBtn.classList.add('is-user', 'shx-acct');
      authBtn.innerHTML = `<span class="shx-hico shx-hico--logo"><img src="${logoSrc}" alt="" width="30" height="30" /></span><span class="shx-hlabel">${esc(shortName)}</span>`;
      authBtn.setAttribute('aria-label', `My Account (${display})`);
      authBtn.setAttribute('title', `${display} — My Account`);
    } else {
      authBtn.classList.remove('is-user');
      authBtn.classList.add('shx-acct');
      authBtn.innerHTML = `<span class="shx-hico"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg></span><span class="shx-hlabel">My Account</span>`;
      authBtn.setAttribute('aria-label', 'My Account — Login or Sign up');
      authBtn.setAttribute('title', 'My Account — Login / Sign up');
    }
  }

  /* --------------------------------------------------------------------------
     MANDATORY LOGIN POPUP BEFORE CHECKOUT
     -------------------------------------------------------------------------- */
  bindCheckoutTriggers() {
    document.querySelectorAll('#shProceedShippingBtn, [data-gw-checkout-btn]').forEach((btn) => {
      btn.setAttribute('href', `${this.basePrefix}checkout.html`);
      btn.textContent = 'Proceed to Checkout →';
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        if (!this.currentUser) {
          this.pendingRedirectToCheckout = true;
          this.store.closeCartDrawer();
          this.openAuthModal('mobile', 'Please log in to continue with your checkout.');
        } else {
          window.location.href = `${this.basePrefix}checkout.html`;
        }
      });
    });
  }

  ensureAuthModalDOM() {
    if (document.querySelector('#gwAuthModal')) return;
    const modal = document.createElement('div');
    modal.id = 'gwAuthModal';
    modal.className = 'gw-auth-modal';
    modal.setAttribute('role', 'dialog');
    modal.setAttribute('aria-modal', 'true');
    modal.setAttribute('aria-labelledby', 'gwAuthModalTitle');
    modal.innerHTML = `
      <div class="gw-auth-dialog gw-auth-dialog--modern gw-auth-dialog--nx">
        <button type="button" id="gwAuthCloseBtn" class="gw-auth-close" aria-label="Close login modal">&#10005;</button>
        <div class="gw-nx-hero">
          <div class="gw-nx-brand">
            <img src="${this.basePrefix}image/logo/logo.jpeg" alt="" onerror="this.style.display='none'" />
            <div><small>SHINE &amp; HAPPY</small><strong>Welcome &#10024;</strong></div>
          </div>
          <h2 id="gwAuthModalTitle">Login / Sign up</h2>
          <div id="gwAuthMandatoryBanner" class="gw-auth-notice">Login or create your account in seconds.</div>
        </div>
        <div class="gw-nx-body">

        <div id="gwAuthTabsBar" class="gw-auth-tabs gw-auth-tabs--two gw-nx-tabs" role="tablist" data-active="mobile">
          <span class="gw-nx-slider" aria-hidden="true"></span>
          <button type="button" class="gw-auth-tab is-active" data-auth-tab="mobile"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="6" y="2" width="12" height="20" rx="3"/><path d="M11 18h2"/></svg>Phone</button>
          <button type="button" class="gw-auth-tab" data-auth-tab="email"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="3"/><path d="m3 7 9 6 9-6"/></svg>Email</button>
        </div>

        <!-- Option 2: Continue with Phone Number (Country Code + OTP) -->
        <form id="gwMobileLoginForm" class="gw-auth-panel is-active" data-auth-panel="mobile" novalidate>
          <div id="gwPhoneStep1">
            <div class="sh-form-group">
              <label for="gwLoginMobile" class="sh-form-label">Phone Number</label>
              <div class="gw-phone-row">
                <select id="gwLoginCountryCode" class="sh-input gw-cc-select" aria-label="Country Code">
                  <option value="+91" selected>+91 (IN)</option>
                  <option value="+1">+1 (US)</option>
                  <option value="+44">+44 (UK)</option>
                  <option value="+971">+971 (AE)</option>
                  <option value="+65">+65 (SG)</option>
                  <option value="+61">+61 (AU)</option>
                </select>
                <input type="tel" id="gwLoginMobile" class="sh-input gw-auth-input" placeholder="e.g. 9876543210" maxlength="14" autocomplete="tel-national" required />
              </div>
            </div>
            <button type="submit" id="gwPhoneSendBtn" class="gw-pd-add-btn gw-auth-submit">Continue &rarr;</button>
          </div>
          <div id="gwPhoneStep2" style="display:none;">
            <p class="gw-auth-otp-hint">Enter the 6-digit OTP sent to <strong id="gwPhoneTargetLabel"></strong></p>
            <div class="sh-form-group">
              <label for="gwPhoneOtpInput" class="sh-form-label">6-Digit OTP</label>
              <input type="text" id="gwPhoneOtpInput" class="sh-input gw-auth-input gw-auth-otp-input" inputmode="numeric" maxlength="6" placeholder="000000" />
            </div>
            <button type="button" id="gwPhoneVerifyBtn" class="gw-pd-add-btn gw-auth-submit">Verify OTP &amp; Sign In &rarr;</button>
            <div class="gw-auth-sublinks">
              <button type="button" id="gwPhoneResendBtn" class="gw-auth-linkbtn">Resend OTP</button>
              <button type="button" id="gwPhoneChangeBtn" class="gw-auth-linkbtn">Change Number</button>
            </div>
          </div>
        </form>

        <!-- Option 1: Continue with Email (OTP Verification, No Password) -->
        <form id="gwEmailLoginForm" class="gw-auth-panel" data-auth-panel="email" novalidate>
          <div id="gwEmailStep1">
            <div class="sh-form-group">
              <label for="gwLoginEmail" class="sh-form-label">Email Address</label>
              <input type="email" id="gwLoginEmail" class="sh-input gw-auth-input" placeholder="you@example.com" autocomplete="email" required />
            </div>
            <button type="submit" id="gwEmailSendBtn" class="gw-pd-add-btn gw-auth-submit">Continue &rarr;</button>
          </div>
          <div id="gwEmailStep2" style="display:none;">
            <p class="gw-auth-otp-hint">Enter the 6-digit verification code sent to <strong id="gwEmailTargetLabel"></strong></p>
            <div id="gwEmailOtpFields">
              <div class="sh-form-group">
                <label for="gwEmailOtpInput" class="sh-form-label">6-Digit Verification Code</label>
                <input type="text" id="gwEmailOtpInput" class="sh-input gw-auth-input gw-auth-otp-input" inputmode="numeric" maxlength="6" placeholder="000000" />
              </div>
              <button type="button" id="gwEmailVerifyBtn" class="gw-pd-add-btn gw-auth-submit">Verify &amp; Sign In &rarr;</button>
            </div>
            <div id="gwEmailPasswordFields" style="display:none;">
              <div class="sh-form-group">
                <label for="gwEmailPwInput" class="sh-form-label">Account Password</label>
                <input type="password" id="gwEmailPwInput" class="sh-input gw-auth-input" placeholder="Enter your password" autocomplete="current-password" />
              </div>
              <button type="button" id="gwEmailPwSubmitBtn" class="gw-pd-add-btn gw-auth-submit">Sign In with Password &rarr;</button>
            </div>
            <div class="gw-auth-sublinks">
              <button type="button" id="gwEmailResendBtn" class="gw-auth-linkbtn">Resend Code</button>
              <button type="button" id="gwEmailUsePwToggle" class="gw-auth-linkbtn" style="display:none;">Use Password Instead</button>
              <button type="button" id="gwEmailChangeBtn" class="gw-auth-linkbtn">Change Email</button>
            </div>
          </div>
        </form>

        <!-- Continue with Google -->
        <div id="gwGoogleDivider" class="gw-auth-divider"><span>or connect with</span></div>
        <div id="gwGoogleSection" class="gw-google-wrap">
          <div id="gwGoogleGsiSlot"></div>
          <button type="button" id="gwGoogleFallbackBtn" class="gw-google-btn">
            <svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true">
              <path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/>
              <path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/>
              <path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/>
              <path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/>
            </svg>
            <span>Continue with Google</span>
          </button>
        </div>

        <!-- Logged-in Account Profile & Logout -->
        <div id="gwAccountPanel" class="gw-auth-panel" data-auth-panel="account">
          <div id="gwAccountSummary" class="sh-shipping-result"></div>
          <div class="sh-product-card__actions-dual">
            <a href="${this.basePrefix}my-account.html" class="gn-btn-primary">My Account &rarr;</a>
            <button type="button" id="gwLogoutBtn" class="gw-view-details-btn">Logout</button>
          </div>
        </div>

        <div id="gwAuthFeedback" class="gw-auth-msg" role="alert"></div>
        <p class="gw-nx-foot">New here? Your account is created <b>automatically</b> on first login.</p>
        </div>
      </div>
    `;
    document.body.appendChild(modal);

    modal.querySelector('#gwAuthCloseBtn').addEventListener('click', () => this.closeAuthModal());
    modal.addEventListener('click', (e) => {
      if (e.target === modal) this.closeAuthModal();
    });

    modal.querySelectorAll('[data-auth-tab]').forEach((tabBtn) => {
      tabBtn.addEventListener('click', () => {
        this.switchAuthTab(tabBtn.getAttribute('data-auth-tab'));
      });
    });

    // Option 1: Email OTP Flow
    const sendEmailOtp = async () => {
      const email = document.querySelector('#gwLoginEmail').value.trim();
      if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
        return this.showAuthFeedback('Please enter a valid email address.', true);
      }
      const btn = document.querySelector('#gwEmailSendBtn');
      const res = await this.postAuthRequest({ action: 'send_email_otp', email }, btn);
      if (res && res.success) {
        document.querySelector('#gwEmailTargetLabel').textContent = email;
        document.querySelector('#gwEmailStep1').style.display = 'none';
        document.querySelector('#gwEmailStep2').style.display = 'block';
        const otpInputEl = document.querySelector('#gwEmailOtpInput');
        if (otpInputEl) {
          otpInputEl.value = res.previewOtp ? res.previewOtp : '';
          otpInputEl.focus();
        }
        const pwToggle = document.querySelector('#gwEmailUsePwToggle');
        const otpFields = document.querySelector('#gwEmailOtpFields');
        const pwFields = document.querySelector('#gwEmailPasswordFields');
        if (otpFields) otpFields.style.display = 'block';
        if (pwFields) pwFields.style.display = 'none';
        if (pwToggle) {
          pwToggle.style.display = res.hasPassword ? 'inline' : 'none';
          pwToggle.textContent = 'Use Password Instead';
        }
        this.showAuthFeedback(res.message || 'Verification code sent.', false);
      }
    };
    modal.querySelector('#gwEmailLoginForm').addEventListener('submit', (e) => {
      e.preventDefault();
      if (document.querySelector('#gwEmailStep2').style.display !== 'none') {
        if (document.querySelector('#gwEmailPasswordFields').style.display !== 'none') {
          document.querySelector('#gwEmailPwSubmitBtn').click();
        } else {
          document.querySelector('#gwEmailVerifyBtn').click();
        }
      } else {
        sendEmailOtp();
      }
    });
    modal.querySelector('#gwEmailUsePwToggle').addEventListener('click', () => {
      const otpFields = document.querySelector('#gwEmailOtpFields');
      const pwFields = document.querySelector('#gwEmailPasswordFields');
      const pwToggle = document.querySelector('#gwEmailUsePwToggle');
      const showingPw = pwFields.style.display !== 'none';
      pwFields.style.display = showingPw ? 'none' : 'block';
      otpFields.style.display = showingPw ? 'block' : 'none';
      pwToggle.textContent = showingPw ? 'Use Password Instead' : 'Use Verification Code';
    });
    modal.querySelector('#gwEmailPwSubmitBtn').addEventListener('click', async () => {
      const email = document.querySelector('#gwLoginEmail').value.trim();
      const password = document.querySelector('#gwEmailPwInput').value;
      if (!password) return this.showAuthFeedback('Please enter your password.', true);
      const btn = document.querySelector('#gwEmailPwSubmitBtn');
      const res = await this.postAuthRequest({ action: 'email_password_login', email, password }, btn);
      if (res && res.success) {
        this.handleAuthSuccess('email_password_login', res);
      }
    });
    modal.querySelector('#gwEmailResendBtn').addEventListener('click', sendEmailOtp);
    modal.querySelector('#gwEmailChangeBtn').addEventListener('click', () => {
      document.querySelector('#gwEmailStep2').style.display = 'none';
      document.querySelector('#gwEmailStep1').style.display = 'block';
      document.querySelector('#gwEmailOtpInput').value = '';
    });
    modal.querySelector('#gwEmailVerifyBtn').addEventListener('click', async () => {
      const email = document.querySelector('#gwLoginEmail').value.trim();
      const otp = document.querySelector('#gwEmailOtpInput').value.trim();
      if (!/^\d{6}$/.test(otp)) {
        return this.showAuthFeedback('Please enter the 6-digit verification code.', true);
      }
      const btn = document.querySelector('#gwEmailVerifyBtn');
      const res = await this.postAuthRequest({ action: 'verify_email_otp', email, otp }, btn);
      if (res && res.success) {
        this.handleAuthSuccess('verify_email_otp', res);
      }
    });

    // Option 2: Phone OTP Flow
    const normalizePhoneClient = (cc, raw) => {
      let d = String(raw || '').replace(/\D+/g, '');
      const ccDigits = String(cc || '+91').replace(/\D+/g, '');
      if (d.length > 10 && ccDigits && d.startsWith(ccDigits)) {
        d = d.slice(ccDigits.length);
      }
      if (d.length === 11 && d.startsWith('0')) {
        d = d.slice(1);
      }
      return d;
    };
    const sendPhoneOtp = async () => {
      const countryCode = document.querySelector('#gwLoginCountryCode').value;
      const rawPhone = document.querySelector('#gwLoginMobile').value.trim();
      const digits = normalizePhoneClient(countryCode, rawPhone);
      if (digits.length < 7 || (countryCode === '+91' && !/^[6-9]\d{9}$/.test(digits))) {
        return this.showAuthFeedback('Please enter a valid 10-digit mobile number (e.g. 9043370533).', true);
      }
      const btn = document.querySelector('#gwPhoneSendBtn');
      const res = await this.postAuthRequest({ action: 'send_phone_otp', countryCode, phone: digits }, btn);
      if (res && res.success) {
        document.querySelector('#gwPhoneTargetLabel').textContent = res.phone || `${countryCode}${digits}`;
        document.querySelector('#gwPhoneStep1').style.display = 'none';
        document.querySelector('#gwPhoneStep2').style.display = 'block';
        const phoneOtpEl = document.querySelector('#gwPhoneOtpInput');
        if (phoneOtpEl) {
          phoneOtpEl.value = res.previewOtp ? res.previewOtp : '';
          phoneOtpEl.focus();
        }
        this.showAuthFeedback(res.message || 'OTP sent to your phone.', false);
      }
    };
    modal.querySelector('#gwMobileLoginForm').addEventListener('submit', (e) => {
      e.preventDefault();
      if (document.querySelector('#gwPhoneStep2').style.display !== 'none') {
        document.querySelector('#gwPhoneVerifyBtn').click();
      } else {
        sendPhoneOtp();
      }
    });
    modal.querySelector('#gwPhoneResendBtn').addEventListener('click', sendPhoneOtp);
    modal.querySelector('#gwPhoneChangeBtn').addEventListener('click', () => {
      document.querySelector('#gwPhoneStep2').style.display = 'none';
      document.querySelector('#gwPhoneStep1').style.display = 'block';
      document.querySelector('#gwPhoneOtpInput').value = '';
    });
    modal.querySelector('#gwPhoneVerifyBtn').addEventListener('click', async () => {
      const countryCode = document.querySelector('#gwLoginCountryCode').value;
      const rawPhone = document.querySelector('#gwLoginMobile').value.trim();
      const phone = normalizePhoneClient(countryCode, rawPhone);
      const otp = document.querySelector('#gwPhoneOtpInput').value.trim();
      if (!/^\d{6}$/.test(otp)) {
        return this.showAuthFeedback('Please enter the 6-digit OTP.', true);
      }
      const btn = document.querySelector('#gwPhoneVerifyBtn');
      const res = await this.postAuthRequest({ action: 'verify_phone_otp', countryCode, phone, otp }, btn);
      if (res && res.success) {
        this.handleAuthSuccess('verify_phone_otp', res);
      }
    });

    // Continue with Google
    modal.querySelector('#gwGoogleFallbackBtn').addEventListener('click', () => {
      this.triggerGoogleSignIn();
    });

    // Logout
    modal.querySelector('#gwLogoutBtn').addEventListener('click', () => {
      this.submitAuthAction({ action: 'logout' });
    });

    this.initGoogleIdentityIfConfigured();
  }

  async initGoogleIdentityIfConfigured() {
    try {
      let targetUrl = `${this.basePrefix}backend/auth/index.php`;
      if (window.location.protocol === 'file:' || (window.location.port && window.location.port !== '8080')) {
        targetUrl = 'http://localhost:8080/backend/auth/index.php';
      }
      const res = await fetch(targetUrl, { credentials: 'same-origin' });
      const rawText = await res.text();
      let data = null;
      try { data = JSON.parse(rawText); } catch (_) {}
      this.googleClientId = (data && data.googleClientId) ? String(data.googleClientId).trim() : '';
      if (!this.googleClientId) return;

      if (!document.querySelector('#shGsiScript')) {
        const s = document.createElement('script');
        s.id = 'shGsiScript';
        s.src = 'https://accounts.google.com/gsi/client';
        s.async = true;
        s.defer = true;
        s.onload = () => this.renderGoogleButton();
        document.head.appendChild(s);
      } else if (window.google && window.google.accounts) {
        this.renderGoogleButton();
      }
    } catch (_) {}
  }

  renderGoogleButton() {
    if (!this.googleClientId || !window.google || !window.google.accounts || !window.google.accounts.id) return;
    try {
      window.google.accounts.id.initialize({
        client_id: this.googleClientId,
        callback: async (response) => {
          if (!response || !response.credential) {
            return this.showAuthFeedback('Google authentication was cancelled.', true);
          }
          const res = await this.postAuthRequest({ action: 'google_login', credential: response.credential });
          if (res && res.success) {
            this.handleAuthSuccess('google_login', res);
          }
        }
      });
      const slot = document.querySelector('#gwGoogleGsiSlot');
      const fallback = document.querySelector('#gwGoogleFallbackBtn');
      if (slot) {
        slot.innerHTML = '';
        window.google.accounts.id.renderButton(slot, {
          theme: 'outline',
          size: 'large',
          width: Math.min(340, Math.max(240, window.innerWidth - 68)),
          text: 'continue_with',
          shape: 'pill'
        });
        if (fallback) fallback.style.display = 'none';
      }
    } catch (e) {
      console.warn('Google Identity initialization error:', e);
    }
  }

  async triggerGoogleSignIn() {
    if (!this.googleClientId) {
      const btn = document.querySelector('#gwGoogleFallbackBtn');
      const emailInput = document.querySelector('#gwLoginEmail');
      const enteredEmail = (emailInput && emailInput.value.trim()) ? emailInput.value.trim() : 'mugundhanbusiness208@gmail.com';
      const res = await this.postAuthRequest({
        action: 'google_login',
        credential: 'demo_google_token',
        email: enteredEmail,
        name: 'Mugundhan k'
      }, btn);
      if (res && res.success) {
        this.handleAuthSuccess('google_login', res);
      } else {
        this.showAuthFeedback((res && res.error) || 'Google sign-in could not be completed.', true);
      }
      return;
    }
    if (window.google && window.google.accounts && window.google.accounts.id) {
      try {
        window.google.accounts.id.prompt((notification) => {
          if (notification.isNotDisplayed() || notification.isSkippedMoment()) {
            console.log('Google prompt not displayed/skipped:', notification.getNotDisplayedReason() || notification.getSkippedReason());
          }
        });
      } catch (err) {
        console.warn('Google One Tap prompt error:', err);
        this.showAuthFeedback('Unable to start Google Sign-In. Please check your browser popup settings.', true);
      }
    } else {
      this.showAuthFeedback('Google Sign-In is still loading. Please try again in a moment.', true);
    }
  }

  async postAuthRequest(payload, btnEl = null) {
    const origHtml = btnEl ? btnEl.innerHTML : '';
    if (btnEl) {
      btnEl.disabled = true;
      btnEl.classList.add('is-loading');
      btnEl.innerHTML = '<span class="gw-auth-spinner" aria-hidden="true"></span> Please wait...';
    }

    // Determine target URL for backend/auth/index.php
    let primaryUrl = `${this.basePrefix}backend/auth/index.php`;
    if (window.location.protocol === 'file:' || (window.location.port && window.location.port !== '8080')) {
      primaryUrl = 'http://localhost:8080/backend/auth/index.php';
    }

    const tryFetch = async (url) => {
      try {
        const res = await fetch(url, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify(payload)
        });
        const rawText = await res.text();
        try {
          return JSON.parse(rawText);
        } catch (e) {
          console.warn('Invalid JSON from auth endpoint:', rawText);
          return { error: 'Invalid response from server. Please try again.' };
        }
      } catch (err) {
        return null;
      }
    };

    let data = await tryFetch(primaryUrl);
    if (!data && primaryUrl !== `${this.basePrefix}backend/auth/index.php`) {
      data = await tryFetch(`${this.basePrefix}backend/auth/index.php`);
    }

    if (btnEl) {
      btnEl.disabled = false;
      btnEl.classList.remove('is-loading');
      btnEl.innerHTML = origHtml;
    }

    if (!data) {
      this.showAuthFeedback('Unable to connect to authentication server. Please check your network or ensure backend is running.', true);
      return null;
    }

    if (data.error) {
      this.showAuthFeedback(data.error, true);
      return null;
    }

    return data;
  }

  showLoginSuccessPopup(userName, onDone) {
    let pop = document.querySelector('#shLoginSuccessOverlay');
    if (!pop) {
      pop = document.createElement('div');
      pop.id = 'shLoginSuccessOverlay';
      pop.className = 'sh-login-success-overlay';
      pop.setAttribute('role', 'status');
      pop.setAttribute('aria-live', 'polite');
      pop.innerHTML = `
        <div class="sh-login-success-card">
          <div class="sh-login-success-check" aria-hidden="true">
            <svg viewBox="0 0 52 52">
              <circle class="sh-check-circle" cx="26" cy="26" r="24" fill="none" />
              <path class="sh-check-mark" fill="none" d="M14 27l7.5 7.5L38 18" />
            </svg>
          </div>
          <h3>Login Successful!</h3>
          <p id="shLoginSuccessWelcome"></p>
        </div>
      `;
      document.body.appendChild(pop);
    }
    const welcomeEl = pop.querySelector('#shLoginSuccessWelcome');
    if (welcomeEl) welcomeEl.textContent = `Welcome back, ${userName || 'Customer'}! Redirecting...`;
    requestAnimationFrame(() => pop.classList.add('is-visible'));
    setTimeout(() => {
      pop.classList.remove('is-visible');
      if (typeof onDone === 'function') onDone();
    }, 1500);
  }

  openAuthModal(tab = 'mobile', noticeText = 'Login or create your account in seconds.') {
    this.injectAccountMenuStyles();
    this.ensureAuthModalDOM();
    const modal = document.querySelector('#gwAuthModal');
    const banner = document.querySelector('#gwAuthMandatoryBanner');
    const tabsBar = document.querySelector('#gwAuthTabsBar');
    const gDiv = document.querySelector('#gwGoogleDivider');
    const gSec = document.querySelector('#gwGoogleSection');
    const summary = document.querySelector('#gwAccountSummary');
    if (!modal) return;

    if (banner) banner.textContent = noticeText;

    if (tab === 'account' && this.currentUser) {
      if (tabsBar) tabsBar.style.display = 'none';
      if (gDiv) gDiv.style.display = 'none';
      if (gSec) gSec.style.display = 'none';
      if (banner) banner.textContent = `Welcome back, ${this.currentUser.name}!`;
      if (summary) {
        summary.innerHTML = `
          <div><strong>Customer Name:</strong> ${this.currentUser.name}</div>
          <div><strong>Email:</strong> ${this.currentUser.email || 'Not linked'}</div>
          <div><strong>Phone:</strong> ${this.currentUser.mobile ? `${this.currentUser.countryCode || '+91'} ${this.currentUser.mobile}` : 'Not linked'}</div>
        `;
      }
      this.switchAuthTab('account');
    } else {
      if (tabsBar) tabsBar.style.display = 'grid';
      if (gDiv) gDiv.style.display = 'flex';
      if (gSec) gSec.style.display = 'flex';
      this.switchAuthTab(tab === 'email' ? 'email' : 'mobile');
    }

    modal.classList.add('is-open');
  }

  closeAuthModal() {
    const modal = document.querySelector('#gwAuthModal');
    if (modal) modal.classList.remove('is-open');
  }

  switchAuthTab(tabName) {
    const tabsBarEl = document.querySelector('#gwAuthTabsBar');
    if (tabsBarEl) tabsBarEl.setAttribute('data-active', tabName);
    document.querySelectorAll('[data-auth-tab]').forEach((t) => {
      t.classList.toggle('is-active', t.getAttribute('data-auth-tab') === tabName);
    });
    document.querySelectorAll('[data-auth-panel]').forEach((p) => {
      p.classList.toggle('is-active', p.getAttribute('data-auth-panel') === tabName);
    });
    const fb = document.querySelector('#gwAuthFeedback');
    if (fb) fb.className = 'gw-auth-msg';
  }

  showAuthFeedback(msg, isError = true) {
    const fb = document.querySelector('#gwAuthFeedback');
    if (!fb) return;
    fb.textContent = msg;
    fb.className = `gw-auth-msg ${isError ? 'is-error' : 'is-success'}`;
  }

  async submitAuthAction(payload) {
    const data = await this.postAuthRequest(payload);
    if (data) {
      this.handleAuthSuccess(payload.action, data);
    }
  }

  handleLocalFallbackAuth(payload) {
    const users = JSON.parse(localStorage.getItem(this.localUsersKey) || '[]');
    const action = payload.action;

    if (action === 'logout') {
      this.saveCachedUser(null);
      this.closeAuthModal();
      if (document.querySelector('#gwCheckoutPageRoot')) {
        window.location.reload();
      }
      return;
    }

    if (action === 'register') {
      const mobile = String(payload.mobile || '').replace(/\D+/g, '');
      const email = String(payload.email || '').toLowerCase();
      if (!payload.name || payload.name.length < 2) {
        return this.showAuthFeedback('Please enter your full name.', true);
      }
      if (!email.includes('@')) {
        return this.showAuthFeedback('Please enter a valid email address.', true);
      }
      if (!/^[6-9]\d{9}$/.test(mobile)) {
        return this.showAuthFeedback('Please enter a valid 10-digit Indian mobile number.', true);
      }
      if (!payload.password || payload.password.length < 6) {
        return this.showAuthFeedback('Password must be at least 6 characters long.', true);
      }
      if (payload.password !== payload.confirmPassword) {
        return this.showAuthFeedback('Password and Confirm Password do not match.', true);
      }
      if (users.some((u) => u.email === email || u.mobile === mobile)) {
        return this.showAuthFeedback('An account with this email or mobile already exists.', true);
      }
      const user = {
        id: 'USR-' + Math.random().toString(36).slice(2, 8).toUpperCase(),
        name: payload.name,
        email,
        mobile,
        passKey: btoa(payload.password)
      };
      users.push(user);
      localStorage.setItem(this.localUsersKey, JSON.stringify(users));
      this.handleAuthSuccess('register', { user, message: 'Account created and logged in!' });
      return;
    }

    if (action === 'login') {
      const isMob = payload.loginMethod === 'mobile';
      const target = isMob
        ? String(payload.mobile || '').replace(/\D+/g, '')
        : String(payload.email || '').toLowerCase();
      const matched = users.find((u) => (isMob ? u.mobile === target : u.email === target));
      if (!matched || matched.passKey !== btoa(payload.password || '')) {
        return this.showAuthFeedback('Invalid credentials. Please check your email/mobile and password.', true);
      }
      this.handleAuthSuccess('login', { user: matched, message: 'Logged in successfully!' });
      return;
    }

    if (action === 'forgot_password') {
      const email = String(payload.email || '').toLowerCase();
      const mobile = String(payload.mobile || '').replace(/\D+/g, '');
      const matched = users.find((u) => u.email === email && u.mobile === mobile);
      if (!matched) {
        return this.showAuthFeedback('No account found matching both email and mobile number.', true);
      }
      matched.passKey = btoa(payload.newPassword || '');
      localStorage.setItem(this.localUsersKey, JSON.stringify(users));
      this.showAuthFeedback('Password updated! You can now log in.', false);
      setTimeout(() => this.switchAuthTab('email'), 900);
    }
  }

  handleAuthSuccess(action, data) {
    if (action === 'logout') {
      this.saveCachedUser(null);
      this.closeAuthModal();
      if (document.querySelector('#gwCheckoutPageRoot')) {
        window.location.reload();
      }
      return;
    }

    if (action === 'forgot_password') {
      this.showAuthFeedback(data.message || 'Password updated! Please log in.', false);
      setTimeout(() => this.switchAuthTab('email'), 1000);
      return;
    }

    if (data.authenticated && data.user) {
      this.saveCachedUser(data.user);
      this.closeAuthModal();
      this.showLoginSuccessPopup(data.user.name, () => {
        if (document.querySelector('#gwCheckoutPageRoot')) {
          this.populateCheckoutUserFields();
          this.loadCustomerOrdersHistory();
        } else if (document.querySelector('#maAuthGate')) {
          window.location.reload();
        } else if (this.pendingRedirectToCheckout) {
          // shopper was on the way to checkout: continue there
          this.pendingRedirectToCheckout = false;
          window.location.href = `${this.basePrefix}checkout.html`;
        } else {
          // logged in from the header: stay on this page, refresh the header and
          // re-open the bag if it has items so the shopper continues where they were
          try { this.updateHeaderAuthUI(); } catch (e) { /* ignore */ }
          if (this.store && this.store.cart && this.store.cart.length && this._reopenCartAfterLogin) {
            this._reopenCartAfterLogin = false;
            this.store.openCartDrawer();
          }
        }
      });
    }
  }

  /* --------------------------------------------------------------------------
     CHECKOUT PAGE CONTROLLER (checkout.html & checkout.php)
     - 700g Initial Weight Threshold & Slab Calculator
     - Automatic PIN Code Detection (State, District, City, Post Office)
     - Full Manual Address & State Editing Support
     -------------------------------------------------------------------------- */
  initCheckoutPageIfPresent() {
    const checkoutRoot = document.querySelector('#gwCheckoutPageRoot');
    if (!checkoutRoot) return;

    window.gloworaCheckout = this;

    // Enforce Mandatory Login Before Checkout
    if (!this.currentUser) {
      this.pendingRedirectToCheckout = false;
      this.openAuthModal('mobile', 'Please log in to continue with your checkout.');
    } else {
      this.populateCheckoutUserFields();
    }

    const pinInput = document.querySelector('#chkPincode');
    const postOfficeInput = document.querySelector('#chkPostOffice');
    const postOfficeSelect = document.querySelector('#chkPostOfficeSelect');
    const houseInput = document.querySelector('#chkHouse');
    const streetInput = document.querySelector('#chkStreet');
    const cityInput = document.querySelector('#chkCity');
    const districtInput = document.querySelector('#chkDistrict');
    const stateInput = document.querySelector('#chkState');
    const countryInput = document.querySelector('#chkCountry');
    const pinStatusEl = document.querySelector('#chkPincodeLookupStatus');

    // Ensure no address field is locked or read-only
    [pinInput, postOfficeInput, houseInput, streetInput, cityInput, districtInput, stateInput, countryInput].forEach((el) => {
      if (el) {
        el.removeAttribute('readonly');
        el.removeAttribute('disabled');
      }
    });

    const updateAddressPreviewAndCouriers = () => {
      const h = houseInput ? houseInput.value.trim() : '';
      const s = streetInput ? streetInput.value.trim() : '';
      const po = postOfficeInput ? postOfficeInput.value.trim() : '';
      const c = cityInput ? cityInput.value.trim() : '';
      const d = districtInput ? districtInput.value.trim() : '';
      const st = stateInput ? stateInput.value.trim() : '';
      const pin = pinInput ? pinInput.value.trim() : '';
      const cnt = countryInput ? countryInput.value.trim() : 'India';

      const destEl = document.querySelector('#chkShippingTo');
      const addrPreviewEl = document.querySelector('#chkDeliveryAddressPreview');
      if (destEl) {
        destEl.value = [c || d, st, pin].filter(Boolean).join(', ') || 'Enter City, State & PIN Code';
      }
      if (addrPreviewEl) {
        const parts = [
          h,
          s,
          po ? `PO: ${po}` : '',
          c,
          d && d.toLowerCase() !== c.toLowerCase() ? `Dist: ${d}` : '',
          st,
          pin,
          cnt
        ].filter(Boolean);
        addrPreviewEl.value = parts.join(', ') || 'Complete shipping address above';
      }

      this.refreshCheckoutSummaryAndCouriers();
    };

    const applyPincodeLocationData = (loc) => {
      if (!loc || !loc.valid) return;
      if (stateInput && loc.state) stateInput.value = loc.state;
      if (districtInput && loc.district) districtInput.value = loc.district;
      if (cityInput && loc.city) cityInput.value = loc.city;
      if (postOfficeInput && loc.postOffice) postOfficeInput.value = loc.postOffice;

      if (postOfficeSelect) {
        const offices = Array.isArray(loc.postOffices) ? loc.postOffices : [];
        if (offices.length > 1) {
          postOfficeSelect.innerHTML = offices
            .map((po, idx) => `<option value="${idx}">${po.name}${po.branchType ? ` (${po.branchType})` : ''}</option>`)
            .join('');
          postOfficeSelect.style.display = 'block';
          postOfficeSelect._officesData = offices;
        } else {
          postOfficeSelect.style.display = 'none';
          postOfficeSelect.innerHTML = '';
          postOfficeSelect._officesData = [];
        }
      }

      if (pinStatusEl) {
        pinStatusEl.style.color = '#15803d';
        pinStatusEl.textContent = `✓ Auto-detected: ${loc.city || loc.district}, ${loc.district}, ${loc.state}`;
      }

      updateAddressPreviewAndCouriers();
    };

    if (postOfficeSelect) {
      postOfficeSelect.addEventListener('change', () => {
        const offices = postOfficeSelect._officesData || [];
        const chosen = offices[parseInt(postOfficeSelect.value, 10)];
        if (chosen) {
          if (postOfficeInput) postOfficeInput.value = chosen.name || '';
          if (chosen.city && cityInput) cityInput.value = chosen.city;
          if (chosen.district && districtInput) districtInput.value = chosen.district;
          if (chosen.state && stateInput) stateInput.value = chosen.state;
          updateAddressPreviewAndCouriers();
        }
      });
    }

    // Dedicated PIN code input handler: only auto-fills State/District/City/PostOffice when PIN changes
    if (pinInput) {
      let lastLookedUpPin = '';
      const onPincodeInput = () => {
        const rawVal = pinInput.value;
        const cleanPin = rawVal.replace(/\D+/g, '').slice(0, 6);
        if (rawVal !== cleanPin) {
          pinInput.value = cleanPin;
        }

        if (cleanPin.length < 6) {
          lastLookedUpPin = '';
          if (postOfficeSelect) postOfficeSelect.style.display = 'none';
          if (pinStatusEl) {
            pinStatusEl.style.color = '#6b626e';
            pinStatusEl.textContent = cleanPin.length > 0
              ? 'Enter all 6 digits to auto-detect State, District & Post Office (or enter State manually).'
              : 'Enter 6-digit PIN code or type State manually.';
          }
          updateAddressPreviewAndCouriers();
          return;
        }

        if (cleanPin === lastLookedUpPin) {
          updateAddressPreviewAndCouriers();
          return;
        }
        lastLookedUpPin = cleanPin;

        // 1. Instant local verified dataset lookup
        const localLoc = this.lookupIndianPincodeLocally(cleanPin);
        if (localLoc.valid) {
          applyPincodeLocationData(localLoc);
        } else {
          if (postOfficeSelect) postOfficeSelect.style.display = 'none';
          if (pinStatusEl) {
            pinStatusEl.style.color = '#b45309';
            pinStatusEl.textContent = 'PIN code not recognized automatically. You may enter State, District & City manually.';
          }
          updateAddressPreviewAndCouriers();
        }

        // 2. Asynchronous backend / India Post API lookup for exact Post Office list
        if (window.location.protocol !== 'file:') {
          fetch(`${this.basePrefix}backend/courier/index.php?action=pincode_lookup&pincode=${encodeURIComponent(cleanPin)}`, {
            cache: 'no-store'
          })
            .then((r) => (r.ok ? r.json() : null))
            .then((apiLoc) => {
              if (apiLoc && apiLoc.valid && pinInput.value.trim() === cleanPin) {
                applyPincodeLocationData(apiLoc);
              }
            })
            .catch(() => {});
        }
      };

      pinInput.addEventListener('input', onPincodeInput);
      pinInput.addEventListener('change', onPincodeInput);

      // Run initial lookup for pre-filled PIN if present
      if (pinInput.value && pinInput.value.replace(/\D+/g, '').length === 6) {
        const initLoc = this.lookupIndianPincodeLocally(pinInput.value.replace(/\D+/g, ''));
        if (initLoc.valid) {
          applyPincodeLocationData(initLoc);
        }
      }
    }

    // Bind manual edits on all other address fields WITHOUT overwriting State
    [houseInput, streetInput, postOfficeInput, cityInput, districtInput, stateInput, countryInput].forEach((inp) => {
      if (inp) {
        inp.addEventListener('input', updateAddressPreviewAndCouriers);
        inp.addEventListener('change', updateAddressPreviewAndCouriers);
      }
    });

    const form = document.querySelector('#gwCheckoutForm');
    if (form) {
      form.addEventListener('submit', (e) => {
        e.preventDefault();
        this.initiateRazorpayCheckout();
      });
    }

    this.refreshCheckoutSummaryAndCouriers();
    this.loadCustomerOrdersHistory();
  }

  populateCheckoutUserFields() {
    if (!this.currentUser) return;
    const nameEl = document.querySelector('#chkFullName');
    const emailEl = document.querySelector('#chkEmail');
    const mobileEl = document.querySelector('#chkMobile');
    const authStatusBanner = document.querySelector('#chkAuthStatusBanner');

    if (nameEl && !nameEl.value) nameEl.value = this.currentUser.name || '';
    if (emailEl && !emailEl.value) emailEl.value = this.currentUser.email || '';
    if (mobileEl && !mobileEl.value) mobileEl.value = this.currentUser.mobile || '';
    if (authStatusBanner) {
      authStatusBanner.innerHTML = `
        <span>Logged in as <strong>${String(window.shDisplayName(this.currentUser)).replace(/[<>&"]/g, '')}</strong>${this.currentUser.mobile ? ` (+91 XXXXXX${String(this.currentUser.mobile).replace(/\D+/g, '').slice(-4)})` : ''}</span>
      `;
    }
  }

  /**
   * Verified Indian PIN Code Directory (Client-Side Instant Resolution + Multi-Post-Office Support)
   */
  lookupIndianPincodeLocally(pincode) {
    const cleanPin = String(pincode || '').replace(/\D+/g, '');
    if (cleanPin.length !== 6) {
      return { valid: false, pincode: cleanPin, error: 'Please enter a valid 6-digit Indian PIN code.' };
    }
    const p2 = parseInt(cleanPin.slice(0, 2), 10);
    const p3 = parseInt(cleanPin.slice(0, 3), 10);
    if (p2 < 11 || p2 > 85) {
      return { valid: false, pincode: cleanPin, error: 'Unsupported PIN code prefix (110000 - 855999).' };
    }

    const exactPins = {
      '600001': { state: 'Tamil Nadu', district: 'Chennai', city: 'Chennai', offices: ['Chennai GPO', 'Flower Bazaar SO', 'Mannady SO', 'Parrys SO', 'High Court Building SO'] },
      '600002': { state: 'Tamil Nadu', district: 'Chennai', city: 'Chennai', offices: ['Anna Road HO', 'Chintadripet SO', 'Mount Road SO'] },
      '600004': { state: 'Tamil Nadu', district: 'Chennai', city: 'Chennai', offices: ['Mylapore HO', 'Mandaveli SO', 'Vivekananda College SO'] },
      '600017': { state: 'Tamil Nadu', district: 'Chennai', city: 'T. Nagar, Chennai', offices: ['Thyagaraya Nagar HO', 'Thyagaraya Nagar North SO', 'Thyagaraya Nagar South SO'] },
      '600028': { state: 'Tamil Nadu', district: 'Chennai', city: 'Raja Annamalaipuram, Chennai', offices: ['Raja Annamalaipuram SO', 'Foreshore Estate SO'] },
      '600040': { state: 'Tamil Nadu', district: 'Chennai', city: 'Anna Nagar, Chennai', offices: ['Anna Nagar SO', 'Anna Nagar East SO', 'Anna Nagar West SO'] },
      '641001': { state: 'Tamil Nadu', district: 'Coimbatore', city: 'Coimbatore', offices: ['Coimbatore HO', 'R.S. Puram SO', 'Town Hall SO'] },
      '625001': { state: 'Tamil Nadu', district: 'Madurai', city: 'Madurai', offices: ['Madurai HO', 'Madurai Bazaar SO', 'Simmakkal SO'] },
      '620001': { state: 'Tamil Nadu', district: 'Tiruchirappalli', city: 'Tiruchirappalli', offices: ['Tiruchirappalli HO', 'Cantonment SO', 'Edamalaipatti Pudur SO'] },
      '636001': { state: 'Tamil Nadu', district: 'Salem', city: 'Salem', offices: ['Salem HO', 'Salem Bazaar SO', 'Fort Salem SO'] },
      '627001': { state: 'Tamil Nadu', district: 'Tirunelveli', city: 'Tirunelveli', offices: ['Tirunelveli HO', 'Tirunelveli Junction SO'] },
      '638001': { state: 'Tamil Nadu', district: 'Erode', city: 'Erode', offices: ['Erode HO', 'Erode Bazaar SO'] },
      '632001': { state: 'Tamil Nadu', district: 'Vellore', city: 'Vellore', offices: ['Vellore HO', 'Vellore Bazaar SO'] },
      '605001': { state: 'Puducherry', district: 'Puducherry', city: 'Pondicherry', offices: ['Pondicherry HO', 'Muthialpet SO', 'Nellithope SO', 'Lawspet SO'] },
      '605008': { state: 'Puducherry', district: 'Puducherry', city: 'Lawspet, Pondicherry', offices: ['Lawspet SO'] },
      '609609': { state: 'Puducherry', district: 'Karaikal', city: 'Karaikal', offices: ['Karaikal HO', 'Kottucherry SO'] },
      '682001': { state: 'Kerala', district: 'Ernakulam', city: 'Kochi', offices: ['Fort Kochi SO', 'Mattancherry SO', 'Kochi HO'] },
      '695001': { state: 'Kerala', district: 'Thiruvananthapuram', city: 'Thiruvananthapuram', offices: ['Thiruvananthapuram GPO', 'Puthenchanthai SO', 'Secretariat SO'] },
      '673001': { state: 'Kerala', district: 'Kozhikode', city: 'Kozhikode', offices: ['Kozhikode HO', 'Mananchira SO'] },
      '680001': { state: 'Kerala', district: 'Thrissur', city: 'Thrissur', offices: ['Thrissur HO', 'Thrissur City SO'] },
      '560001': { state: 'Karnataka', district: 'Bengaluru Urban', city: 'Bengaluru', offices: ['Bengaluru GPO', 'Mahatma Gandhi Road SO', 'High Court SO', 'Vidhana Soudha SO'] },
      '560034': { state: 'Karnataka', district: 'Bengaluru Urban', city: 'Koramangala, Bengaluru', offices: ['Koramangala SO', "St. John's Medical College SO", 'Agara BO'] },
      '570001': { state: 'Karnataka', district: 'Mysuru', city: 'Mysuru', offices: ['Mysuru HO', 'Devaraja Mohalla SO'] },
      '575001': { state: 'Karnataka', district: 'Dakshina Kannada', city: 'Mangaluru', offices: ['Mangaluru HO', 'Hampankatta SO'] },
      '500001': { state: 'Telangana', district: 'Hyderabad', city: 'Hyderabad', offices: ['Hyderabad GPO', 'Abids SO', 'Moazzam Jahi Market SO', 'Gandhi Bhawan SO'] },
      '500081': { state: 'Telangana', district: 'Rangareddy', city: 'HITEC City, Hyderabad', offices: ['Cyberabad SO', 'Madhapur BO', 'Gachibowli SO'] },
      '530001': { state: 'Andhra Pradesh', district: 'Visakhapatnam', city: 'Visakhapatnam', offices: ['Visakhapatnam HO', 'Velampeta SO'] },
      '520001': { state: 'Andhra Pradesh', district: 'NTR (Vijayawada)', city: 'Vijayawada', offices: ['Vijayawada HO', 'Buckinghampet SO', 'One Town SO'] },
      '517501': { state: 'Andhra Pradesh', district: 'Tirupati', city: 'Tirupati', offices: ['Tirupati HO', 'Tirupati Bazaar SO'] },
      '110001': { state: 'Delhi', district: 'New Delhi', city: 'New Delhi', offices: ['New Delhi GPO', 'Connaught Place SO', 'Parliament House SO', 'Janpath SO'] },
      '400001': { state: 'Maharashtra', district: 'Mumbai', city: 'Mumbai', offices: ['Mumbai GPO', 'Fort Market SO', 'Stock Exchange SO', 'Bazargate SO'] },
      '411001': { state: 'Maharashtra', district: 'Pune', city: 'Pune', offices: ['Pune HO', 'Pune Cantt East SO'] },
      '700001': { state: 'West Bengal', district: 'Kolkata', city: 'Kolkata', offices: ['Kolkata GPO', 'LalBazar SO', 'Council House Street SO'] },
      '380001': { state: 'Gujarat', district: 'Ahmedabad', city: 'Ahmedabad', offices: ['Ahmedabad GPO', 'Lal Darwaja SO', 'Raipur Gate SO'] },
      '302001': { state: 'Rajasthan', district: 'Jaipur', city: 'Jaipur', offices: ['Jaipur GPO', 'MI Road SO', 'Sansar Chandra Road SO'] },
      '226001': { state: 'Uttar Pradesh', district: 'Lucknow', city: 'Lucknow', offices: ['Lucknow GPO', 'Hazratganj SO', 'Council House SO'] },
      '462001': { state: 'Madhya Pradesh', district: 'Bhopal', city: 'Bhopal', offices: ['Bhopal GPO', 'Royal Market SO'] },
      '800001': { state: 'Bihar', district: 'Patna', city: 'Patna', offices: ['Patna GPO', 'New Secretariat SO'] },
      '751001': { state: 'Odisha', district: 'Khordha', city: 'Bhubaneswar', offices: ['Bhubaneswar GPO', 'Station Square SO'] },
      '781001': { state: 'Assam', district: 'Kamrup Metropolitan', city: 'Guwahati', offices: ['Guwahati GPO', 'Panbazar SO'] },
      '160001': { state: 'Chandigarh', district: 'Chandigarh', city: 'Chandigarh', offices: ['Chandigarh GPO', 'High Court SO'] }
    };

    if (exactPins[cleanPin]) {
      const entry = exactPins[cleanPin];
      const postOffices = entry.offices.map((oName, idx) => ({
        name: oName,
        branchType: idx === 0 ? 'Head Post Office' : 'Sub Post Office',
        deliveryStatus: 'Delivery',
        district: entry.district,
        city: entry.city,
        state: entry.state
      }));
      return {
        valid: true,
        pincode: cleanPin,
        state: entry.state,
        district: entry.district,
        city: entry.city,
        postOffice: postOffices[0].name,
        postOffices
      };
    }

    let state = '';
    let district = '';
    let city = '';

    if (p3 >= 600 && p3 <= 643) {
      state = 'Tamil Nadu';
      const tnMap = {
        600: ['Chennai', 'Chennai'], 601: ['Tiruvallur', 'Tiruvallur'], 602: ['Tiruvallur', 'Avadi / Tiruvallur'],
        603: ['Chengalpattu', 'Chengalpattu'], 604: ['Villupuram', 'Tindivanam'], 605: ['Villupuram', 'Villupuram'],
        606: ['Tiruvannamalai', 'Tiruvannamalai'], 607: ['Cuddalore', 'Cuddalore'], 608: ['Cuddalore', 'Chidambaram'],
        609: ['Mayiladuthurai', 'Mayiladuthurai'], 610: ['Tiruvarur', 'Tiruvarur'], 611: ['Nagapattinam', 'Nagapattinam'],
        612: ['Thanjavur', 'Kumbakonam'], 613: ['Thanjavur', 'Thanjavur'], 614: ['Thanjavur', 'Pattukkottai'],
        620: ['Tiruchirappalli', 'Tiruchirappalli'], 621: ['Perambalur', 'Perambalur'], 622: ['Pudukkottai', 'Pudukkottai'],
        623: ['Ramanathapuram', 'Ramanathapuram'], 624: ['Dindigul', 'Dindigul'], 625: ['Madurai', 'Madurai'],
        626: ['Virudhunagar', 'Virudhunagar'], 627: ['Tirunelveli', 'Tirunelveli'], 628: ['Thoothukudi', 'Thoothukudi'],
        629: ['Kanyakumari', 'Nagercoil'], 630: ['Sivaganga', 'Karaikudi'], 631: ['Kanchipuram', 'Kanchipuram'],
        632: ['Vellore', 'Vellore'], 635: ['Krishnagiri', 'Hosur / Krishnagiri'], 636: ['Salem', 'Salem'],
        637: ['Namakkal', 'Namakkal'], 638: ['Erode', 'Erode'], 639: ['Karur', 'Karur'],
        641: ['Coimbatore', 'Coimbatore'], 642: ['Coimbatore', 'Pollachi'], 643: ['The Nilgiris', 'Udhagamandalam (Ooty)']
      };
      const matched = tnMap[p3] || ['Chennai', 'Chennai'];
      district = matched[0];
      city = matched[1];
    } else if (p3 >= 670 && p3 <= 695) {
      state = 'Kerala';
      const klMap = {
        670: ['Kannur', 'Kannur'], 671: ['Kasaragod', 'Kasaragod'], 673: ['Kozhikode', 'Kozhikode'],
        676: ['Malappuram', 'Malappuram'], 678: ['Palakkad', 'Palakkad'], 679: ['Palakkad', 'Ottapalam'],
        680: ['Thrissur', 'Thrissur'], 682: ['Ernakulam', 'Kochi'], 683: ['Ernakulam', 'Aluva'],
        685: ['Idukki', 'Thodupuzha'], 686: ['Kottayam', 'Kottayam'], 688: ['Alappuzha', 'Alappuzha'],
        689: ['Pathanamthitta', 'Pathanamthitta'], 690: ['Alappuzha', 'Kayamkulam'], 691: ['Kollam', 'Kollam'],
        695: ['Thiruvananthapuram', 'Thiruvananthapuram']
      };
      const matched = klMap[p3] || ['Ernakulam', 'Kochi'];
      district = matched[0];
      city = matched[1];
    } else if (p3 >= 560 && p3 <= 591) {
      state = 'Karnataka';
      const kaMap = {
        560: ['Bengaluru Urban', 'Bengaluru'], 561: ['Bengaluru Rural', 'Doddaballapura'], 562: ['Chikkaballapur', 'Chikkaballapur'],
        563: ['Kolar', 'Kolar'], 570: ['Mysuru', 'Mysuru'], 571: ['Mysuru', 'Mandya'],
        572: ['Tumakuru', 'Tumakuru'], 573: ['Hassan', 'Hassan'], 574: ['Dakshina Kannada', 'Bantwal'],
        575: ['Dakshina Kannada', 'Mangaluru'], 576: ['Udupi', 'Udupi'], 577: ['Shivamogga', 'Shivamogga'],
        580: ['Dharwad', 'Hubballi-Dharwad'], 581: ['Haveri', 'Haveri'], 582: ['Gadag', 'Gadag'],
        583: ['Ballari', 'Ballari'], 584: ['Raichur', 'Raichur'], 585: ['Kalaburagi', 'Kalaburagi'],
        586: ['Vijayapura', 'Vijayapura'], 587: ['Bagalkot', 'Bagalkot'], 590: ['Belagavi', 'Belagavi'], 591: ['Belagavi', 'Gokak']
      };
      const matched = kaMap[p3] || ['Bengaluru Urban', 'Bengaluru'];
      district = matched[0];
      city = matched[1];
    } else if (p3 >= 500 && p3 <= 509) {
      state = 'Telangana';
      const tsMap = {
        500: ['Hyderabad', 'Hyderabad'], 501: ['Rangareddy', 'Rangareddy'], 502: ['Sangareddy', 'Sangareddy'],
        503: ['Nizamabad', 'Nizamabad'], 504: ['Adilabad', 'Adilabad'], 505: ['Karimnagar', 'Karimnagar'],
        506: ['Warangal', 'Warangal'], 507: ['Khammam', 'Khammam'], 508: ['Nalgonda', 'Nalgonda'], 509: ['Mahabubnagar', 'Mahabubnagar']
      };
      const matched = tsMap[p3] || ['Hyderabad', 'Hyderabad'];
      district = matched[0];
      city = matched[1];
    } else if (p3 >= 515 && p3 <= 535) {
      state = 'Andhra Pradesh';
      const apMap = {
        515: ['Anantapur', 'Anantapur'], 516: ['YSR Kadapa', 'Kadapa'], 517: ['Tirupati', 'Tirupati'],
        518: ['Kurnool', 'Kurnool'], 520: ['NTR', 'Vijayawada'], 521: ['Krishna', 'Machilipatnam'],
        522: ['Guntur', 'Guntur'], 523: ['Prakasam', 'Ongole'], 524: ['SPSR Nellore', 'Nellore'],
        530: ['Visakhapatnam', 'Visakhapatnam'], 531: ['Anakapalli', 'Anakapalli'], 532: ['Srikakulam', 'Srikakulam'],
        533: ['East Godavari', 'Kakinada / Rajahmundry'], 534: ['West Godavari', 'Eluru'], 535: ['Vizianagaram', 'Vizianagaram']
      };
      const matched = apMap[p3] || ['Visakhapatnam', 'Visakhapatnam'];
      district = matched[0];
      city = matched[1];
    } else if (p2 === 11) { state = 'Delhi'; district = 'New Delhi'; city = 'New Delhi'; }
    else if (p2 >= 12 && p2 <= 13) { state = 'Haryana'; district = p3 === 122 ? 'Gurugram' : (p3 === 121 ? 'Faridabad' : 'Ambala'); city = district; }
    else if (p3 === 160) { state = 'Chandigarh'; district = 'Chandigarh'; city = 'Chandigarh'; }
    else if (p2 >= 14 && p2 <= 16) { state = 'Punjab'; district = p3 === 141 ? 'Ludhiana' : (p3 === 143 ? 'Amritsar' : 'Jalandhar'); city = district; }
    else if (p2 === 17) { state = 'Himachal Pradesh'; district = 'Shimla'; city = 'Shimla'; }
    else if (p2 >= 18 && p2 <= 19) { state = 'Jammu & Kashmir'; district = p2 === 18 ? 'Jammu' : 'Srinagar'; city = district; }
    else if ((p3 >= 244 && p3 <= 249) || p3 === 263) { state = 'Uttarakhand'; district = 'Dehradun'; city = 'Dehradun'; }
    else if (p2 >= 20 && p2 <= 28) { state = 'Uttar Pradesh'; district = p3 === 201 ? 'Gautam Buddha Nagar (Noida)' : (p3 === 226 ? 'Lucknow' : (p3 === 221 ? 'Varanasi' : 'Kanpur')); city = district; }
    else if (p2 >= 30 && p2 <= 34) { state = 'Rajasthan'; district = p3 === 302 ? 'Jaipur' : (p3 === 313 ? 'Udaipur' : 'Jodhpur'); city = district; }
    else if (p2 >= 36 && p2 <= 39) { state = 'Gujarat'; district = p3 === 380 ? 'Ahmedabad' : (p3 === 395 ? 'Surat' : 'Vadodara'); city = district; }
    else if (p3 === 403) { state = 'Goa'; district = 'North Goa'; city = 'Panaji'; }
    else if (p2 >= 40 && p2 <= 44) { state = 'Maharashtra'; district = p3 === 400 ? 'Mumbai' : (p3 === 411 ? 'Pune' : (p3 === 440 ? 'Nagpur' : 'Thane')); city = district; }
    else if (p2 >= 45 && p2 <= 48) { state = 'Madhya Pradesh'; district = p3 === 452 ? 'Indore' : 'Bhopal'; city = district; }
    else if (p2 === 49) { state = 'Chhattisgarh'; district = 'Raipur'; city = 'Raipur'; }
    else if (p2 >= 70 && p2 <= 74) { state = 'West Bengal'; district = p3 === 700 ? 'Kolkata' : 'Howrah'; city = district; }
    else if (p2 >= 75 && p2 <= 77) { state = 'Odisha'; district = p3 === 751 ? 'Khordha' : 'Cuttack'; city = p3 === 751 ? 'Bhubaneswar' : 'Cuttack'; }
    else if (p2 === 78) { state = 'Assam'; district = 'Kamrup Metropolitan'; city = 'Guwahati'; }
    else if (p2 === 79) { state = 'Meghalaya'; district = 'East Khasi Hills'; city = 'Shillong'; }
    else if (p3 >= 814 && p3 <= 835) { state = 'Jharkhand'; district = 'Ranchi'; city = 'Ranchi'; }
    else if (p2 >= 80 && p2 <= 85) { state = 'Bihar'; district = 'Patna'; city = 'Patna'; }
    else {
      return { valid: false, pincode: cleanPin, error: 'Unrecognized PIN code prefix. Please enter State manually.' };
    }

    const postOffices = [
      { name: `${city} HO (${cleanPin})`, branchType: 'Head Post Office', district, city, state },
      { name: `${city} Central SO`, branchType: 'Sub Post Office', district, city, state },
      { name: `${district} Bazar SO`, branchType: 'Sub Post Office', district, city, state }
    ];

    return {
      valid: true,
      pincode: cleanPin,
      state,
      district,
      city,
      postOffice: postOffices[0].name,
      postOffices
    };
  }

  classifyZoneFromStateOrPin(stateStr, p2 = 0, p3 = 0) {
    const norm = String(stateStr || '').trim().toLowerCase();
    if (norm) {
      if (norm.includes('tamil') || norm === 'tn' || norm.includes('tamilnadu') || norm.includes('pondi') || norm.includes('puducherry') || norm === 'py') {
        return 'TAMIL_NADU';
      }
      if (
        norm.includes('kerala') ||
        norm.includes('karnataka') ||
        norm.includes('andhra') ||
        norm.includes('telangana') ||
        ['kl', 'ka', 'ap', 'ts', 'tg'].includes(norm)
      ) {
        return 'SOUTH_INDIA';
      }
      return 'REST_OF_INDIA';
    }
    if (p3 >= 600 && p3 <= 643) return 'TAMIL_NADU';
    if ((p3 >= 670 && p3 <= 695) || (p3 >= 560 && p3 <= 591) || (p3 >= 500 && p3 <= 535)) return 'SOUTH_INDIA';
    return 'REST_OF_INDIA';
  }

  /**
   * 700g Threshold & State-Wise Courier Rate Calculator
   * Formula: Additional Weight Slabs = Ceiling((Total Parcel Weight - 700) / 700)
   * If Total Parcel Weight <= 700g, Additional Weight Slabs = 0 and Additional Charge = 0
   */
  calculateCourierLocally(pincode, weightGrams, selectedCourierId, manualState = '') {
    const cleanPin = String(pincode || '').replace(/\D+/g, '');
    const cleanManualState = String(manualState || '').trim();

    const couriersMeta = [
      { id: 'st-courier', name: 'ST Courier', shortName: 'ST Courier', trackingUrl: 'https://stcourier.com/track/shipment' },
      { id: 'french-express', name: 'French Express', shortName: 'French Express', trackingUrl: 'https://frenchexpress.in/' },
      { id: 'professional', name: 'Professional Courier', shortName: 'Professional Courier', trackingUrl: 'https://www.tpcindia.com/' },
      { id: 'dtdc', name: 'DTDC', shortName: 'DTDC', trackingUrl: 'https://www.dtdc.in/trace.asp' },
      { id: 'india-post', name: 'India Post', shortName: 'India Post', trackingUrl: 'https://www.indiapost.gov.in/_layouts/15/dop.portal.tracking/trackconsignment.aspx' }
    ];

    const pinLookup = this.lookupIndianPincodeLocally(cleanPin);

    if (!pinLookup.valid && !cleanManualState) {
      return {
        validPincode: false,
        error: pinLookup.error || 'Please enter a valid 6-digit Indian PIN code or delivery state.',
        couriers: [],
        permittedCouriers: []
      };
    }

    const p2 = cleanPin.length >= 2 ? parseInt(cleanPin.slice(0, 2), 10) : 0;
    const p3 = cleanPin.length >= 3 ? parseInt(cleanPin.slice(0, 3), 10) : 0;

    let detectedState = pinLookup.valid ? pinLookup.state : cleanManualState;
    if (cleanManualState && (!pinLookup.valid || cleanManualState.toLowerCase() !== detectedState.toLowerCase())) {
      detectedState = cleanManualState;
    }

    const zoneId = this.classifyZoneFromStateOrPin(detectedState, p2, p3);

    let permitted = ['professional', 'dtdc', 'india-post'];
    let baseMap = { professional: 150, dtdc: 150, 'india-post': 150 };
    let extraPer700g = 50;

    if (zoneId === 'TAMIL_NADU') {
      permitted = ['st-courier', 'french-express', 'professional', 'dtdc', 'india-post'];
      baseMap = { 'st-courier': 60, 'french-express': 60, professional: 60, dtdc: 60, 'india-post': 70 };
      extraPer700g = 30;
    } else if (zoneId === 'SOUTH_INDIA') {
      permitted = ['professional', 'dtdc', 'india-post'];
      baseMap = { professional: 90, dtdc: 90, 'india-post': 90 };
      extraPer700g = 30;
    }

    // Rates saved in Main Admin -> Couriers (same values the server charges)
    const adminRates = (window.SH_COURIER_RATES && window.SH_COURIER_RATES[zoneId]) || null;
    let extraMap = {};
    if (adminRates) {
      const off = window.SH_COURIER_RATES.inactive || [];
      const kept = permitted.filter((id) => !off.includes(id));
      if (kept.length) permitted = kept;
      permitted.forEach((id) => {
        if (adminRates.base && typeof adminRates.base[id] === 'number') baseMap[id] = adminRates.base[id];
        if (adminRates.extra && typeof adminRates.extra[id] === 'number') extraMap[id] = adminRates.extra[id];
      });
    }

    const rawW = Number(weightGrams);
    const w = !isNaN(rawW) && rawW > 0 ? rawW : 0;
    const baseWeight = 700;
    const incrementWeight = 700;

    let excessGrams = 0;
    let additionalSlabs = 0;
    if (w > baseWeight) {
      excessGrams = Math.round((w - baseWeight) * 10000) / 10000;
      additionalSlabs = Math.ceil(excessGrams / incrementWeight);
    }
    const extraFee = additionalSlabs * extraPer700g;

    const courierOptions = couriersMeta.map((c) => {
      const isPerm = permitted.includes(c.id);
      const base = isPerm ? baseMap[c.id] : null;
      const cExtraPer = typeof extraMap[c.id] === 'number' ? extraMap[c.id] : extraPer700g;
      const cExtraFee = additionalSlabs * cExtraPer;
      const total = isPerm ? base + cExtraFee : null;
      return {
        ...c,
        permitted: isPerm,
        baseCharge: base,
        additionalWeightSlabs: isPerm ? additionalSlabs : 0,
        additionalChargePerSlab: isPerm ? cExtraPer : 0,
        additionalWeightCharge: isPerm ? cExtraFee : null,
        deliveryCharge: total,
        restrictionNote: isPerm
          ? `Base ₹${base} (up to 0.7 kg)${additionalSlabs > 0 ? ` + ${additionalSlabs} addl. 0.7 kg slab(s) × ₹${cExtraPer} = ₹${cExtraFee}` : ' + ₹0 additional charge'}`
          : `Permitted for Tamil Nadu & Pondicherry only`
      };
    });

    const permittedCouriers = courierOptions.filter((o) => o.permitted);

    const normSel = String(selectedCourierId || '').trim().toLowerCase().replace(/_/g, '-');
    let selectedOption = permittedCouriers.find(
      (o) =>
        o.id === normSel ||
        o.name.toLowerCase() === normSel ||
        o.shortName.toLowerCase() === normSel
    );
    if (!selectedOption) {
      selectedOption = permittedCouriers[0] || null;
    }

    return {
      validPincode: true,
      zoneId,
      detectedState,
      detectedDistrict: pinLookup.district || '',
      detectedCity: pinLookup.city || '',
      detectedPostOffice: pinLookup.postOffice || '',
      weightGrams: w,
      weightKg: Math.round(w) / 1000,
      baseWeightGrams: baseWeight,
      incrementWeightGrams: incrementWeight,
      excessGrams,
      additionalWeightSlabs: additionalSlabs,
      additionalChargePerSlab: extraPer700g,
      additionalWeightCharge: extraFee,
      couriers: courierOptions,
      permittedCouriers,
      selectedCourier: selectedOption
    };
  }

  /* --------------------------------------------------------------------------
     OFFERS & COUPON CODE (server-calculated quote — backend/offers/quote.php)
     -------------------------------------------------------------------------- */
  getCouponCode() {
    try {
      return sessionStorage.getItem('glowora_coupon') || '';
    } catch (e) {
      return this._couponCode || '';
    }
  }

  setCouponCode(code) {
    this._couponCode = code || '';
    try {
      if (code) sessionStorage.setItem('glowora_coupon', code);
      else sessionStorage.removeItem('glowora_coupon');
    } catch (e) {}
  }

  showCouponMsg(msg, isErr) {
    const el = document.querySelector('#chkCouponMsg');
    if (!el) return;
    el.textContent = msg || '';
    el.className = 'gw-coupon-box__msg' + (msg ? (isErr ? ' is-err' : ' is-ok') : '');
  }

  ensureCouponUI() {
    if (document.querySelector('#chkCouponBox')) return;
    const finalEl = document.querySelector('#chkSummaryFinalAmount');
    const anchor = finalEl ? finalEl.closest('.gw-summary-row') : null;
    if (!anchor) return;

    if (!document.querySelector('#gwCouponStyles')) {
      const st = document.createElement('style');
      st.id = 'gwCouponStyles';
      st.textContent = `
        .gw-coupon-box{margin:14px 0 10px;padding:14px;border:1px dashed #9fc5ae;border-radius:12px;background:#f4faf6}
        .gw-coupon-box__label{display:block;font-weight:700;font-size:.86rem;color:#174432;margin-bottom:8px}
        .gw-coupon-box__row{display:flex;gap:8px}
        .gw-coupon-box__input{flex:1;min-width:0;padding:10px 12px;border:1px solid #c9d9cf;border-radius:10px;font:inherit;text-transform:uppercase;letter-spacing:.06em;background:#fff}
        .gw-coupon-box__input:focus{outline:2px solid #174432;outline-offset:1px}
        .gw-coupon-box__btn{padding:10px 18px;border:0;border-radius:10px;background:#174432;color:#fff;font-weight:700;cursor:pointer}
        .gw-coupon-box__btn:disabled{opacity:.6;cursor:wait}
        .gw-coupon-box__applied{display:flex;justify-content:space-between;align-items:center;gap:8px;padding:10px 12px;border-radius:10px;background:#e1f5ea;color:#166534;font-size:.88rem}
        .gw-coupon-box__applied[hidden]{display:none}
        .gw-coupon-box__remove{border:0;background:none;color:#b42318;font-weight:700;cursor:pointer;text-decoration:underline}
        .gw-coupon-box__msg{font-size:.82rem;margin-top:8px;min-height:1px}
        .gw-coupon-box__msg.is-err{color:#b42318}
        .gw-coupon-box__msg.is-ok{color:#166534}
        .gw-coupon-box__offers{list-style:none;margin:8px 0 0;padding:0;font-size:.82rem;color:#166534}
        .gw-coupon-box__offers li{display:flex;justify-content:space-between;gap:8px;padding:2px 0}
        .gw-coupon-box__offers li.gw-coupon-box__note{color:#8a5a12;font-size:.78rem}
      `;
      document.head.appendChild(st);
    }

    const discRow = document.createElement('div');
    discRow.className = 'gw-summary-row';
    discRow.id = 'chkSummaryOffersRow';
    discRow.style.display = 'none';
    discRow.innerHTML = '<span>Offers &amp; Coupon Discount</span><strong id="chkSummaryOffersAmount" style="color:#166534">-₹0.00</strong>';
    const mrpRow = document.createElement('div');
    mrpRow.className = 'gw-summary-row';
    mrpRow.id = 'chkSummaryMrpRow';
    mrpRow.style.display = 'none';
    mrpRow.innerHTML = '<span>MRP Discount <small style="font-weight:500;opacity:.75">(already in prices)</small></span><strong id="chkSummaryMrpAmount" style="color:#166534">₹0.00</strong>';

    const box = document.createElement('div');
    box.id = 'chkCouponBox';
    box.className = 'gw-coupon-box';
    box.innerHTML = `
      <label for="chkCouponInput" class="gw-coupon-box__label">Have a coupon code?</label>
      <div class="gw-coupon-box__row" id="chkCouponEntry">
        <input id="chkCouponInput" class="gw-coupon-box__input" type="text" maxlength="30" placeholder="Enter coupon code" autocomplete="off" />
        <button type="button" id="chkCouponApplyBtn" class="gw-coupon-box__btn">Apply</button>
      </div>
      <div id="chkCouponApplied" class="gw-coupon-box__applied" hidden>
        <span><strong id="chkCouponAppliedCode"></strong> applied</span>
        <button type="button" id="chkCouponRemoveBtn" class="gw-coupon-box__remove">Remove</button>
      </div>
      <div id="chkCouponMsg" class="gw-coupon-box__msg" role="status" aria-live="polite"></div>
      <ul id="chkOffersList" class="gw-coupon-box__offers"></ul>`;

    anchor.parentNode.insertBefore(mrpRow, anchor);
    anchor.parentNode.insertBefore(box, anchor);
    anchor.parentNode.insertBefore(discRow, anchor);
    this.ensureRewardsUI(anchor);

    const input = box.querySelector('#chkCouponInput');
    const applyBtn = box.querySelector('#chkCouponApplyBtn');
    const apply = () => {
      const code = (input.value || '').trim().toUpperCase().replace(/[^A-Z0-9_-]/g, '');
      if (!code) {
        this.showCouponMsg('Please enter a coupon code.', true);
        return;
      }
      applyBtn.disabled = true;
      this.showCouponMsg('Checking code...', false);
      this.setCouponCode(code);
      this.requestCheckoutQuote(true).finally(() => {
        applyBtn.disabled = false;
      });
    };
    applyBtn.addEventListener('click', apply);
    input.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') {
        e.preventDefault();
        apply();
      }
    });
    box.querySelector('#chkCouponRemoveBtn').addEventListener('click', () => {
      this.setCouponCode('');
      this.showCouponMsg('Coupon removed.', false);
      this.requestCheckoutQuote(true);
    });
  }

  /* ---------------- SHINE REWARDS at checkout (server validates & reserves) ---------------- */
  ensureRewardsUI(anchor) {
    if (document.querySelector('#chkRewardsBox') || !anchor) return;
    if (!document.querySelector('#shRwStyles')) {
      const st = document.createElement('style');
      st.id = 'shRwStyles';
      st.textContent = `
        .sh-rw-box{margin:10px 0;padding:14px;border-radius:12px;background:#103D30;color:#FAF7EF}
        .sh-rw-box__head{display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap}
        .sh-rw-box__title{font-weight:800;letter-spacing:.04em;font-size:.86rem;color:#E9D7A6;text-transform:uppercase}
        .sh-rw-box__bal{font-size:.84rem;opacity:.9}
        .sh-rw-box__info{font-size:.84rem;margin:8px 0;line-height:1.45}
        .sh-rw-box__row{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
        .sh-rw-box__btn{padding:9px 16px;border:0;border-radius:999px;background:#C5A059;color:#103D30;font-weight:800;cursor:pointer}
        .sh-rw-box__btn:disabled{opacity:.5;cursor:not-allowed}
        .sh-rw-box__rm{border:1px solid rgba(250,247,239,.5);background:none;color:#FAF7EF;border-radius:999px;padding:8px 14px;font-weight:700;cursor:pointer}
        .sh-rw-box__msg{font-size:.8rem;margin-top:6px;color:#F3E3B5}
        .sh-rw-box__est{font-size:.8rem;margin-top:8px;padding-top:8px;border-top:1px solid rgba(250,247,239,.18)}
        .sh-rw-box a{color:#E9D7A6}
      `;
      document.head.appendChild(st);
    }
    const box = document.createElement('div');
    box.id = 'chkRewardsBox';
    box.className = 'sh-rw-box';
    box.setAttribute('aria-live', 'polite');
    box.innerHTML = '<div class="sh-rw-box__head"><span class="sh-rw-box__title">✦ Shine Points</span><span class="sh-rw-box__bal" id="chkRwBal">Loading…</span></div><div class="sh-rw-box__info" id="chkRwInfo"></div><div class="sh-rw-box__row" id="chkRwRow"></div><div class="sh-rw-box__msg" id="chkRwMsg"></div><div class="sh-rw-box__est" id="chkRwEst"></div>';
    const rwRow = document.createElement('div');
    rwRow.className = 'gw-summary-row';
    rwRow.id = 'chkSummaryRewardsRow';
    rwRow.style.display = 'none';
    rwRow.innerHTML = '<span>Shine Points used</span><strong id="chkSummaryRewardsAmount" style="color:#166534">-₹0.00</strong>';
    anchor.parentNode.insertBefore(box, anchor);
    anchor.parentNode.insertBefore(rwRow, anchor);
    box.addEventListener('click', (e) => {
      const t = e.target.closest('[data-rw-act]');
      if (!t) return;
      if (t.getAttribute('data-rw-act') === 'apply') {
        const q = this.rewardsQuote && this.rewardsQuote.calc;
        if (!q || !q.eligible) return;
        this.rewardsPoints = q.maxUsable;
        this.rewardsMsg = q.maxUsable + ' points applied.';
      } else {
        this.rewardsPoints = 0;
        this.rewardsMsg = 'Shine Points removed.';
      }
      this.rewardsQuoteKey = '';
      this.refreshCheckoutSummaryAndCouriers();
    });
  }

  rewardsDiscountFor(productsPayable) {
    const q = this.rewardsQuote && this.rewardsQuote.calc;
    const pts = Number(this.rewardsPoints || 0);
    if (!pts || !q || !q.eligible || this.rewardsQuoteSubtotal !== productsPayable) return { points: 0, discount: 0 };
    const usable = Math.min(pts, q.maxUsable);
    return { points: usable, discount: Math.round(usable * q.pointValue * 100) / 100 };
  }

  updateRewardsUI(productsPayable) {
    const box = document.querySelector('#chkRewardsBox');
    if (!box) return;
    if (!this.currentUser) {
      box.querySelector('#chkRwBal').textContent = '';
      box.querySelector('#chkRwInfo').innerHTML = 'Log in to use your Shine Points and earn points on this order. <a href="' + this.basePrefix + 'rewards.html">How it works</a>';
      box.querySelector('#chkRwRow').innerHTML = '';
      return;
    }
    const key = productsPayable.toFixed(2) + '|' + Number(this.rewardsPoints || 0);
    if (this.rewardsQuoteKey !== key) {
      this.rewardsQuoteKey = key;
      const url = `${this.basePrefix}api/rewards.php?action=quote&subtotal=${encodeURIComponent(productsPayable.toFixed(2))}&points=${Number(this.rewardsPoints || 0)}`;
      fetch(url, { credentials: 'same-origin' }).then((r) => (r.ok ? r.json() : null)).then((d) => {
        if (!d || !d.calc) { box.hidden = true; return; }
        box.hidden = false;
        this.rewardsQuote = d;
        this.rewardsQuoteSubtotal = productsPayable;
        if (this.rewardsPoints && (!d.calc.eligible || this.rewardsPoints > d.calc.maxUsable)) this.rewardsPoints = d.calc.eligible ? d.calc.maxUsable : 0;
        this.refreshCheckoutSummaryAndCouriers();
      }).catch(() => {});
      return;
    }
    const d = this.rewardsQuote;
    if (!d || !d.calc) return;
    const c = d.calc;
    const money = (v) => '₹' + Number(v).toFixed(2);
    box.querySelector('#chkRwBal').textContent = `Available: ${c.available.toLocaleString('en-IN')} pts (${money(c.available * c.pointValue)})`;
    const used = this.rewardsDiscountFor(productsPayable);
    if (used.points > 0) {
      box.querySelector('#chkRwInfo').textContent = `${used.points.toLocaleString('en-IN')} points applied — you save ${money(used.discount)}. Product amount after points: ${money(productsPayable - used.discount)}.`;
      box.querySelector('#chkRwRow').innerHTML = '<button type="button" class="sh-rw-box__rm" data-rw-act="remove">Remove Shine Points</button>';
    } else if (c.eligible) {
      box.querySelector('#chkRwInfo').textContent = `Maximum usable on this order (${d.calc.maxUsable === c.available ? 'your full balance' : '10% of product subtotal'}): ${c.maxUsable.toLocaleString('en-IN')} points / ${money(c.maxUsable * c.pointValue)}.`;
      box.querySelector('#chkRwRow').innerHTML = `<button type="button" class="sh-rw-box__btn" data-rw-act="apply">Apply ${c.maxUsable.toLocaleString('en-IN')} Shine Points</button>`;
    } else {
      box.querySelector('#chkRwInfo').textContent = c.reason || 'Shine Points cannot be used on this order.';
      box.querySelector('#chkRwRow').innerHTML = '<button type="button" class="sh-rw-box__btn" disabled>Apply Shine Points</button>';
    }
    box.querySelector('#chkRwMsg').textContent = this.rewardsMsg || '';
    const estBase = productsPayable - used.discount;
    const rate = d.estimate ? d.estimate.rate : 20;
    const est = Math.floor(Math.max(0, estBase) * rate / 100 + 1e-9);
    box.querySelector('#chkRwEst').textContent = est > 0 ? `You will earn about ${est.toLocaleString('en-IN')} points on this order (pending until delivery & return period). Shipping does not earn points.` : '';
  }

  currentQuoteKey() {
    const items = (this.store.cart || []).map((i) => ({ id: i.id, qty: i.qty }));
    return JSON.stringify([items, this.getCouponCode(), ...this.shipQuoteParts()]);
  }

  // PIN + courier go with the quote so the server can show the payable shipping after any free-shipping offer
  shipQuoteParts() {
    const pinEl = document.querySelector('#chkPincode');
    const pin = pinEl ? String(pinEl.value || '').replace(/\D+/g, '') : '';
    return pin.length === 6 && this.selectedCourierId ? [pin, String(this.selectedCourierId)] : ['', ''];
  }

  requestCheckoutQuote(force = false) {
    const cart = this.store.cart || [];
    const code = this.getCouponCode();
    const items = cart.map((i) => ({ id: i.id, qty: i.qty }));
    const [pincode, courierId] = this.shipQuoteParts();
    const stateEl = document.querySelector('#chkState');
    const key = JSON.stringify([items, code, pincode, courierId]);
    if (!force && key === this.quoteRequestKey) return Promise.resolve();
    this.quoteRequestKey = key;
    if (!items.length) {
      this.checkoutQuote = null;
      return Promise.resolve();
    }
    const seq = (this.quoteSeq = (this.quoteSeq || 0) + 1);
    return fetch(`${this.basePrefix}backend/offers/quote.php`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      credentials: 'same-origin',
      body: JSON.stringify({ items, couponCode: code, pincode, courierId, state: stateEl ? stateEl.value : '' })
    })
      .then((r) => r.json().then((d) => ({ ok: r.ok, d })))
      .then(({ ok, d }) => {
        if (seq !== this.quoteSeq) return;
        if (!ok || !d || !Array.isArray(d.lines)) {
          this.checkoutQuote = null;
          if (code) this.setCouponCode('');
          if (d && d.error) this.showCouponMsg(d.error, true);
          this.refreshCheckoutSummaryAndCouriers();
          return;
        }
        if (code && !(d.coupon && d.coupon.applied)) {
          this.setCouponCode('');
          this.showCouponMsg((d.coupon && d.coupon.message) || 'This code cannot be used.', true);
          this.quoteRequestKey = JSON.stringify([items, '', pincode, courierId]);
          this.checkoutQuoteKey = this.quoteRequestKey;
        } else {
          if (code) this.showCouponMsg(d.coupon.message, false);
          this.checkoutQuoteKey = key;
        }
        this.checkoutQuote = d;
        if (Array.isArray(d.shippingOptions)) this.lastShipOptions = { pin: pincode, opts: d.shippingOptions };
        this.syncCartPricesFromQuote(d);
        this.refreshCheckoutSummaryAndCouriers();
      })
      .catch(() => {
        if (seq === this.quoteSeq) this.checkoutQuote = null;
      });
  }

  syncCartPricesFromQuote(q) {
    let changed = false;
    (q.lines || []).forEach((line) => {
      const item = (this.store.cart || []).find((i) => i.id === line.id);
      if (!item) return;
      const orig = line.unitDiscount > 0 ? line.basePrice : (line.mrp > line.basePrice ? line.mrp : null);
      if (item.price !== line.unitPrice || item.originalPrice !== orig) {
        item.price = line.unitPrice;
        item.originalPrice = orig;
        item.discountPercent = line.basePrice > 0 ? Math.round((line.unitDiscount / line.basePrice) * 100) : 0;
        changed = true;
      }
    });
    if (changed) this.store.saveCart();
  }

  renderCouponState(quote) {
    const code = this.getCouponCode();
    const entry = document.querySelector('#chkCouponEntry');
    const appliedBox = document.querySelector('#chkCouponApplied');
    const applied = !!(quote && quote.coupon && quote.coupon.applied && code);
    if (entry) entry.style.display = applied ? 'none' : 'flex';
    if (appliedBox) appliedBox.hidden = !applied;
    const codeEl = document.querySelector('#chkCouponAppliedCode');
    if (codeEl) codeEl.textContent = applied ? quote.coupon.code : '';

    const list = document.querySelector('#chkOffersList');
    if (list) {
      const rows = [];
      const esc = (t) => String(t).replace(/[&<>"']/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
      if (quote) {
        (quote.combos || []).forEach((c) => rows.push([`${c.name}${c.bundles > 1 ? ` ×${c.bundles}` : ''}`, c.discount]));
        if (quote.cartOffer) rows.push([quote.cartOffer.name, quote.cartOffer.discount]);
        // Separate first-order welcome offer
        if (quote.firstOrder && quote.firstOrder.applied) {
          const fo = quote.firstOrder;
          const label = fo.mode === 'per_product' ? `${fo.name} — ${fo.percent}% off each product (included in prices above)` : `${fo.name} (${fo.percent}% off)`;
          rows.push([label, fo.discount]);
        }
        // Silver Shine / Gold Shine membership discount — its own row (final report §23)
        if (quote.shipping && Number(quote.shipping.amount) > 0) rows.push([`${quote.shipping.name} (shipping)`, quote.shipping.amount]);
        if (quote.member && quote.member.applied) rows.push([`${quote.member.tierLabel} Member Discount (${quote.member.percent}% off)`, quote.member.discount]);
      }
      let note = '';
      const mi = quote && quote.member;
      if (mi && mi.eligible && mi.ineligible && mi.ineligible.length) note = `<li class="gw-coupon-box__note"><span>${esc(mi.tierLabel)} discount is not available on: ${esc(mi.ineligible.map((x) => x.name).join(', '))}</span></li>`;
      else if (mi && mi.eligible && !mi.applied && mi.message) note = `<li class="gw-coupon-box__note"><span>${esc(mi.message)}</span></li>`;
      list.innerHTML = rows.map(([n, a]) => `<li><span>&check; ${esc(n)}</span><strong>-₹${Number(a).toFixed(2)}</strong></li>`).join('') + note;
    }
  }

  refreshCheckoutSummaryAndCouriers() {
    this.ensureCouponUI();
    this.requestCheckoutQuote();
    const itemsEl = document.querySelector('#chkOrderItemsList');
    const couriersEl = document.querySelector('#chkCourierCardsList');
    const stateInput = document.querySelector('#chkState');
    const pinInput = document.querySelector('#chkPincode');

    const cart = this.store.cart || [];
    const subtotal = Math.round(cart.reduce((s, i) => s + i.price * i.qty, 0) * 100) / 100;
    const totalWeight = Math.round(
      cart.reduce((s, i) => {
        const prod = this.store.findProduct(i.id);
        const unitW = prod
          ? this.store.parseProductWeightGrams(prod, i.weightGrams || 100)
          : this.store.parseProductWeightGrams(i, 100);
        return s + unitW * i.qty;
      }, 0) * 10000
    ) / 10000;

    if (itemsEl) {
      if (cart.length === 0) {
        itemsEl.innerHTML = `<p class="sh-product-card__desc">Your cart is empty. <a href="${this.basePrefix}category/all-products.html">Add products to checkout</a>.</p>`;
      } else {
        itemsEl.innerHTML = cart
          .map((item) => {
            const imgSrc = item.image && item.image.startsWith('data:') ? item.image : `${this.basePrefix}${item.image}`;
            const prod = this.store.findProduct(item.id);
            const unitW = prod
              ? this.store.parseProductWeightGrams(prod, item.weightGrams || 100)
              : this.store.parseProductWeightGrams(item, item.weightGrams || 100);
            const itemTotalW = Math.round(unitW * item.qty * 100) / 100;
            const lineTotal = Math.round(item.price * item.qty * 100) / 100;
            const origLineTotal = (item.originalPrice && item.originalPrice > item.price)
              ? Math.round(item.originalPrice * item.qty * 100) / 100
              : null;
            return `
              <div class="sh-cart-item">
                <img src="${imgSrc}" alt="${item.name}" class="sh-cart-item__img" />
                <div class="sh-cart-item__info">
                  <span class="sh-cart-item__name">${item.name}</span>
                  <span class="sh-cart-item__sub">
                    ₹${Number(item.price).toFixed(2)} &times; ${item.qty} = <strong>₹${lineTotal.toFixed(2)}</strong> (${this.store.formatWeightKg(itemTotalW)})
                    ${origLineTotal && origLineTotal > lineTotal ? `<span class="sh-product-card__discount" style="display:inline-block; margin-left: 6px; font-size:0.65rem; padding: 2px 6px; background:#166534; color:#fff; border-radius:999px; font-weight:700;">${(prod && this.store.calculatePricing(prod).badge) || 'OFFER'}</span> <del style="margin-left: 4px; color: #8c8290; font-size: 0.82em;">₹${origLineTotal.toFixed(2)}</del>` : ''}
                  </span>
                </div>
                <div class="sh-cart-item__qty">
                  <button type="button" class="sh-qty-btn" data-chk-qty="${item.id}" data-delta="-1">-</button>
                  <span>${item.qty}</span>
                  <button type="button" class="sh-qty-btn" data-chk-qty="${item.id}" data-delta="1">+</button>
                </div>
              </div>
            `;
          })
          .join('');

        itemsEl.querySelectorAll('[data-chk-qty]').forEach((btn) => {
          btn.addEventListener('click', () => {
            const id = btn.getAttribute('data-chk-qty');
            const delta = parseInt(btn.getAttribute('data-delta'), 10);
            this.store.updateCartQty(id, delta);
            this.refreshCheckoutSummaryAndCouriers();
          });
        });
      }
    }

    const pin = pinInput ? pinInput.value.trim() : '';
    const manualState = stateInput ? stateInput.value.trim() : '';
    const calc = this.calculateCourierLocally(pin, totalWeight, this.selectedCourierId, manualState);
    this.lastCourierCalc = calc;

    if (couriersEl) {
      if (!calc.validPincode || !calc.permittedCouriers || calc.permittedCouriers.length === 0) {
        couriersEl.innerHTML = `<div class="gw-auth-notice">${calc.error || 'Please enter a valid 6-digit PIN code or State to view permitted courier options.'}</div>`;
      } else {
        this.selectedCourierId = calc.selectedCourier ? calc.selectedCourier.id : calc.permittedCouriers[0].id;
        // Part 2 §06: when a free-shipping offer applies, show courier names only (no courier amounts)
        const so = this.lastShipOptions && this.lastShipOptions.pin === pin.replace(/\D+/g, '') ? this.lastShipOptions.opts : [];
        const freeIds = new Set(so.filter((o) => o.free).map((o) => o.courierId));
        const allFree = calc.permittedCouriers.length > 0 && calc.permittedCouriers.every((c) => freeIds.has(c.id));
        couriersEl.classList.toggle('is-free-shipping', allFree);
        couriersEl.innerHTML = (allFree ? '<div class="gw-courier-free-note">&#10003; Free shipping applied &mdash; choose your preferred courier</div>' : '') + calc.permittedCouriers
          .map((c, idx) => {
            const isSel = c.id === this.selectedCourierId;
            return `
              <div
                class="gw-courier-card ${isSel ? 'is-selected' : ''}"
                data-chk-courier-id="${c.id}"
                data-chk-permitted="1"
              >
                <div class="gw-courier-card__left">
                  <input
                    type="radio"
                    name="selectedCourierRadio"
                    class="gw-courier-card__radio"
                    value="${c.id}"
                    ${isSel ? 'checked' : ''}
                  />
                  <div>
                    <span class="gw-courier-card__name">${idx + 1}. ${c.name}</span>
                    <span class="gw-courier-card__meta">${c.restrictionNote}</span>
                  </div>
                </div>
                <span class="gw-courier-card__price">
                  ${freeIds.has(c.id) ? '<b class="gw-courier-free">FREE</b>' : `₹${c.deliveryCharge}`}
                </span>
              </div>
            `;
          })
          .join('');

        couriersEl.querySelectorAll('[data-chk-courier-id]').forEach((cardEl) => {
          cardEl.addEventListener('click', () => {
            this.selectedCourierId = cardEl.getAttribute('data-chk-courier-id');
            this.refreshCheckoutSummaryAndCouriers();
          });
        });
      }
    }

    const hasValidCartAndCourier = calc.validPincode && calc.selectedCourier && calc.selectedCourier.permitted && cart.length > 0;
    const baseCourierCharge = hasValidCartAndCourier ? Number(calc.selectedCourier.baseCharge || 0) : 0;
    const additionalWeightSlabs = hasValidCartAndCourier ? Number(calc.selectedCourier.additionalWeightSlabs || 0) : 0;
    const additionalWeightCharge = hasValidCartAndCourier ? Number(calc.selectedCourier.additionalWeightCharge || 0) : 0;
    const normalShipping = hasValidCartAndCourier ? Number(calc.selectedCourier.deliveryCharge || 0) : 0;
    // Server quote (combo / order-total / coupon discounts) when it matches the current cart
    const quote = this.checkoutQuote && this.checkoutQuoteKey === this.currentQuoteKey() ? this.checkoutQuote : null;
    // Free shipping offer: the normal courier charge stays as calculated; the server takes one eligible subsidy off it
    const shipOffer = hasValidCartAndCourier && quote && quote.shipping && quote.shipping.courierId === calc.selectedCourier.id && Number(quote.shipping.amount) > 0 ? quote.shipping : null;
    const shippingCharge = shipOffer ? Number(shipOffer.payable) : normalShipping;
    const productsPayable = quote ? Number(quote.total) : subtotal;
    const extraDiscount = Math.max(0, Math.round((subtotal - productsPayable) * 100) / 100);
    const rwUsed = this.rewardsDiscountFor(productsPayable);
    const finalAmount = Math.round((productsPayable - rwUsed.discount + shippingCharge) * 100) / 100;
    const rwRowEl = document.querySelector('#chkSummaryRewardsRow');
    if (rwRowEl) {
      rwRowEl.style.display = rwUsed.points > 0 ? 'flex' : 'none';
      const lbl = rwRowEl.querySelector('span'); if (lbl) lbl.textContent = `Shine Points used (${rwUsed.points.toLocaleString('en-IN')} pts)`;
      const amt = rwRowEl.querySelector('strong'); if (amt) amt.textContent = `-₹${rwUsed.discount.toFixed(2)}`;
    }
    this.updateRewardsUI(productsPayable);
    const offersRow = document.querySelector('#chkSummaryOffersRow');
    if (offersRow) offersRow.style.display = extraDiscount > 0 ? 'flex' : 'none';
    const offersAmt = document.querySelector('#chkSummaryOffersAmount');
    if (offersAmt) offersAmt.textContent = `-₹${extraDiscount.toFixed(2)}`;
    // MRP discount shown separately from the welcome / membership / offer discounts (final report §14)
    const mrpSave = Math.round(cart.reduce((s, i) => {
      const ql = quote && (quote.lines || []).find((l) => l.id === i.id);
      const mrp = Number((ql && ql.mrp) || i.mrp || i.originalPrice || 0);
      const sell = Number(ql ? ql.basePrice : i.price);
      return s + (mrp > sell ? (mrp - sell) * i.qty : 0);
    }, 0) * 100) / 100;
    const mrpRowEl = document.querySelector('#chkSummaryMrpRow');
    if (mrpRowEl) mrpRowEl.style.display = mrpSave > 0 ? 'flex' : 'none';
    const mrpAmt = document.querySelector('#chkSummaryMrpAmount');
    if (mrpAmt) mrpAmt.textContent = `₹${mrpSave.toFixed(2)}`;
    this.renderCouponState(quote);
    this.renderPriceBreakdown({ quote, cart, subtotal, productsPayable, shipOffer, shippingCharge, normalShipping, hasCourier: hasValidCartAndCourier, rwUsed, finalAmount });

    const setElText = (sel, txt) => {
      const el = document.querySelector(sel);
      if (el) el.textContent = txt;
    };

    const formattedWeight = `${this.store.formatWeightKg(totalWeight)} (${this.store.formatWeightGrams(totalWeight)} g)`;
    const activeStateLabel = calc.detectedState || manualState || '—';
    const slabText = additionalWeightSlabs > 0
      ? `${additionalWeightSlabs} slab${additionalWeightSlabs > 1 ? 's' : ''} (× ₹${calc.selectedCourier ? calc.selectedCourier.additionalChargePerSlab : 0})`
      : '0 (Up to 0.7 kg)';

    setElText('#chkSummarySubtotal', `₹${subtotal.toFixed(2)}`);
    setElText('#chkSummaryWeight', formattedWeight);
    setElText('#chkSummaryState', activeStateLabel);
    setElText('#chkSummaryCourierName', calc.selectedCourier ? calc.selectedCourier.name : 'Select Courier');
    setElText('#chkSummaryBaseCharge', `₹${baseCourierCharge.toFixed(2)}`);
    setElText('#chkSummaryAddSlabs', slabText);
    setElText('#chkSummaryAddCharge', `₹${additionalWeightCharge.toFixed(2)}`);
    setElText('#chkSummaryShipping', shipOffer ? `₹${shippingCharge.toFixed(2)} (was ₹${normalShipping.toFixed(2)})` : `₹${shippingCharge.toFixed(2)}`);
    setElText('#chkSummaryFinalAmount', `₹${finalAmount.toFixed(2)}`);
    setElText('#chkPayNowAmountBtnText', `Pay Now with Razorpay • ₹${finalAmount.toFixed(2)}`);
  }

  /* Part 2 §01: one clear order summary — MRP total → current selling total → each discount → effective product total
     → shipping → final payable → savings against MRP. The server quote is the source of truth for every amount. */
  renderPriceBreakdown(o) {
    const finalRow = document.querySelector('#chkSummaryFinalAmount')?.closest('.gw-summary-row');
    if (!finalRow) return;
    const esc = (t) => String(t).replace(/[&<>"']/g, (ch) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]));
    const inr = (n) => `₹${Number(n || 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
    if (!document.querySelector('#gwBreakdownStyles')) {
      const st = document.createElement('style');
      st.id = 'gwBreakdownStyles';
      st.textContent = `
        .gw-pb{margin:6px 0 4px;padding:14px 16px;border:1px solid #e6ddc9;border-radius:14px;background:#fffdf8}
        .gw-pb__title{margin:0 0 8px;font:800 .95rem/1.2 inherit;color:#103d30}
        .gw-pb__row{display:flex;justify-content:space-between;gap:12px;padding:5px 0;font-size:.9rem;color:#2c3a33}
        .gw-pb__row strong{white-space:nowrap}
        .gw-pb__row--muted{color:#7b847f}
        .gw-pb__row--muted strong{text-decoration:line-through;font-weight:600}
        .gw-pb__row--disc{color:#166534}
        .gw-pb__row--disc span small{display:block;font-size:.75rem;color:#5d7a68}
        .gw-pb__row--eff{border-top:1px dashed #d9ccb0;margin-top:4px;padding-top:9px;font-weight:800;color:#103d30}
        .gw-pb__free{color:#166534;font-weight:900;letter-spacing:.04em}
        .gw-pb__save{margin-top:8px;padding:8px 10px;border-radius:10px;background:#e8f4ec;color:#166534;font-weight:800;font-size:.86rem;text-align:center}
        .gw-ship-details{margin:4px 0 8px;border:1px solid #eee5d3;border-radius:12px;background:#fff}
        .gw-ship-details>summary{cursor:pointer;padding:10px 14px;font-weight:700;font-size:.86rem;color:#174432;list-style:none}
        .gw-ship-details>summary::-webkit-details-marker{display:none}
        .gw-ship-details>summary::after{content:' +';float:right}
        .gw-ship-details[open]>summary::after{content:' \u2212'}
        .gw-ship-details>.gw-summary-row{padding-left:14px;padding-right:14px}
        .gw-courier-free{color:#166534;font-weight:900;letter-spacing:.04em}
        .gw-courier-free-note{margin:0 0 10px;padding:9px 12px;border-radius:10px;background:#e8f4ec;color:#166534;font-weight:800;font-size:.88rem}
      `;
      document.head.appendChild(st);
    }
    // one-time layout: hide the old subtotal / offer / MRP rows, fold the courier calculation rows into "Shipping details"
    let box = document.querySelector('#chkPriceBreakdown');
    if (!box) {
      box = document.createElement('div');
      box.id = 'chkPriceBreakdown';
      box.className = 'gw-pb';
      box.setAttribute('aria-live', 'polite');
      const det = document.createElement('details');
      det.className = 'gw-ship-details';
      det.id = 'chkShipDetails';
      det.innerHTML = '<summary>Shipping calculation details</summary>';
      ['#chkSummaryWeight', '#chkSummaryState', '#chkSummaryCourierName', '#chkSummaryBaseCharge', '#chkSummaryAddSlabs', '#chkSummaryAddCharge', '#chkSummaryShipping']
        .map((sel) => document.querySelector(sel)?.closest('.gw-summary-row')).filter(Boolean)
        .forEach((row, i, arr) => { if (i === 0) row.parentNode.insertBefore(det, row); det.appendChild(row); });
      const sub = document.querySelector('#chkSummarySubtotal')?.closest('.gw-summary-row');
      if (sub) sub.style.display = 'none';
      finalRow.parentNode.insertBefore(box, finalRow);
    }
    ['#chkSummaryOffersRow', '#chkSummaryMrpRow', '#chkSummaryRewardsRow'].forEach((sel) => { const r = document.querySelector(sel); if (r) r.style.setProperty('display', 'none', 'important'); });

    const q = o.quote;
    const cart = o.cart || [];
    if (!cart.length) { box.innerHTML = ''; return; }
    const mrpTotal = q ? Number(q.mrpTotal || 0) : cart.reduce((s, i) => s + Number(i.mrp || i.originalPrice || i.price) * i.qty, 0);
    const sellTotal = q ? Number(q.baseSubtotal || 0) : o.subtotal;
    const eff = q ? Number(q.total) : o.productsPayable;
    const rows = [];
    if (q) {
      const couponId = q.coupon && q.coupon.applied ? q.coupon.offerId : null;
      (q.appliedOffers || []).forEach((a) => {
        const amt = Number(a.amount || 0);
        if (amt <= 0) return;
        let label = esc(a.name);
        let sub = '';
        if (a.id === couponId) { label = `${esc(q.coupon.code)}`; sub = esc(a.name); }
        else if (a.kind === 'first_order' && q.firstOrder) { label = q.firstOrder.code ? esc(q.firstOrder.code) : 'Welcome offer'; sub = `${esc(q.firstOrder.name)} · ${q.firstOrder.percent}%`; }
        else if (a.kind === 'membership' && q.member) { label = `${esc(q.member.tierLabel)} member discount`; sub = `${q.member.percent}% off`; }
        else if (a.kind === 'combo') sub = 'Combo offer';
        else if (a.kind === 'cart') sub = 'Order-total offer';
        else sub = a.activation === 'code' ? 'Coupon code' : 'Automatic offer';
        rows.push(`<div class="gw-pb__row gw-pb__row--disc"><span>${label}<small>${sub}</small></span><strong>&minus; ${inr(amt)}</strong></div>`);
      });
      const listed = (q.appliedOffers || []).reduce((s, a) => s + Number(a.amount || 0), 0);
      const rest = Math.round((sellTotal - eff - listed) * 100) / 100;
      if (rest > 0.009) rows.push(`<div class="gw-pb__row gw-pb__row--disc"><span>Other eligible discount</span><strong>&minus; ${inr(rest)}</strong></div>`);
    }
    let shipCell = '<span style="color:#7b847f">Enter PIN &amp; courier</span>';
    if (o.hasCourier) shipCell = o.shipOffer && Number(o.shippingCharge) <= 0 ? '<span class="gw-pb__free">FREE</span>' : inr(o.shippingCharge);
    const save = Math.round((mrpTotal - eff) * 100) / 100;
    box.innerHTML = `
      <p class="gw-pb__title">Order summary</p>
      ${mrpTotal > sellTotal + 0.009 ? `<div class="gw-pb__row gw-pb__row--muted"><span>MRP total</span><strong>${inr(mrpTotal)}</strong></div>` : ''}
      <div class="gw-pb__row"><span>Current selling total</span><strong>${inr(sellTotal)}</strong></div>
      ${rows.join('')}
      <div class="gw-pb__row gw-pb__row--eff"><span>Effective product total</span><strong>${inr(eff)}</strong></div>
      <div class="gw-pb__row"><span>Shipping${o.shipOffer && o.shipOffer.name ? ` <small style="color:#5d7a68">(${esc(o.shipOffer.name)})</small>` : ''}</span><strong>${shipCell}</strong></div>
      ${o.rwUsed && o.rwUsed.points > 0 ? `<div class="gw-pb__row gw-pb__row--disc"><span>Shine Points used (${o.rwUsed.points.toLocaleString('en-IN')} pts)</span><strong>&minus; ${inr(o.rwUsed.discount)}</strong></div>` : ''}
      ${save > 0.009 ? `<div class="gw-pb__save">Total savings against MRP: ${inr(save)}</div>` : ''}`;
    const det = document.querySelector('#chkShipDetails');
    // free shipping: courier-specific amounts are not shown to the customer
    if (det) det.style.display = o.shipOffer && Number(o.shippingCharge) <= 0 ? 'none' : '';
  }

  /* --------------------------------------------------------------------------
     RAZORPAY PAYMENT GATEWAY INTEGRATION & SIGNATURE VERIFICATION
     -------------------------------------------------------------------------- */
  async initiateRazorpayCheckout() {
    const feedbackEl = document.querySelector('#chkPaymentFeedback');
    const showCheckoutMsg = (msg, isErr = true) => {
      if (!feedbackEl) return;
      feedbackEl.textContent = msg;
      feedbackEl.className = `gw-auth-msg ${isErr ? 'is-error' : 'is-success'}`;
    };

    if (!this.currentUser) {
      this.openAuthModal('mobile', 'Please log in to continue with your checkout.');
      return;
    }

    if (!this.store.cart || this.store.cart.length === 0) {
      showCheckoutMsg('Your shopping cart is empty. Please add products first.', true);
      return;
    }

    const payload = {
      customerId: this.currentUser.id || '',
      fullName: document.querySelector('#chkFullName')?.value.trim() || '',
      email: document.querySelector('#chkEmail')?.value.trim() || '',
      mobile: document.querySelector('#chkMobile')?.value.trim() || '',
      house: document.querySelector('#chkHouse')?.value.trim() || '',
      street: document.querySelector('#chkStreet')?.value.trim() || '',
      postOffice: document.querySelector('#chkPostOffice')?.value.trim() || '',
      city: document.querySelector('#chkCity')?.value.trim() || '',
      district: document.querySelector('#chkDistrict')?.value.trim() || '',
      state: document.querySelector('#chkState')?.value.trim() || '',
      pincode: document.querySelector('#chkPincode')?.value.trim() || '',
      country: document.querySelector('#chkCountry')?.value.trim() || 'India',
      orderNotes: document.querySelector('#chkOrderNotes')?.value.trim() || '',
      selectedCourier: this.selectedCourierId,
      items: this.store.cart,
      couponCode: (this.checkoutQuote && this.checkoutQuote.coupon && this.checkoutQuote.coupon.applied) ? this.checkoutQuote.coupon.code : '',
      redeemPoints: Number(this.rewardsPoints || 0)
    };

    if (!payload.house || !payload.street || !payload.city || !payload.state || !/^\d{6}$/.test(payload.pincode)) {
      showCheckoutMsg('Please fill in all Shipping Address fields including House, Street, City, State, and a valid 6-digit PIN Code.', true);
      return;
    }

    const payBtn = document.querySelector('#chkPayNowBtn');
    if (payBtn) payBtn.disabled = true;
    showCheckoutMsg('Preparing secure order and calculating courier charges...', false);

    let orderData = null;
    try {
      const res = await fetch(`${this.basePrefix}backend/payment/create_order.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        credentials: 'same-origin',
        body: JSON.stringify(payload)
      });
      const text = await res.text();
      let parsed = null;
      try {
        parsed = JSON.parse(text);
      } catch (jsonErr) {
        parsed = null;
      }

      if (parsed && res.ok && !parsed.error && parsed.orderId) {
        orderData = parsed;
      } else if (parsed && parsed.error) {
        if (res.status === 401) {
          if (payBtn) payBtn.disabled = false;
          this.openAuthModal('mobile', 'Please log in to continue with your checkout.');
          return;
        }
        if (res.status >= 400) {
          if (payBtn) payBtn.disabled = false;
          if (parsed.rewardsError) { this.rewardsPoints = 0; this.rewardsQuoteKey = ''; this.rewardsMsg = parsed.error; this.refreshCheckoutSummaryAndCouriers(); }
          showCheckoutMsg(parsed.error, true);
          return;
        }
        orderData = this.createLocalVerifiedOrder(payload);
      } else {
        orderData = this.createLocalVerifiedOrder(payload);
      }
    } catch (err) {
      orderData = this.createLocalVerifiedOrder(payload);
    }

    if (payBtn) payBtn.disabled = false;

    if (!orderData || orderData.error) {
      showCheckoutMsg(orderData?.error || 'Could not prepare order for checkout.', true);
      return;
    }

    if (typeof window.Razorpay === 'undefined') {
      showCheckoutMsg('Razorpay Checkout SDK could not be loaded. Please check your internet connection.', true);
      return;
    }

    let paymentHandled = false;

    const options = {
      key: orderData.razorpayKeyId,
      amount: orderData.amountInPaise,
      currency: orderData.currency || 'INR',
      name: 'Shine & Happy',
      description: `Order ${orderData.orderId} • ${orderData.selectedCourier}`,
      prefill: {
        name: payload.fullName,
        email: payload.email,
        contact: payload.mobile
      },
      notes: {
        glowora_order_id: orderData.orderId,
        courier: orderData.selectedCourier,
        weight_grams: String(orderData.totalWeightGrams)
      },
      theme: {
        color: '#174432'
      },
      handler: (response) => {
        paymentHandled = true;
        this.verifyRazorpayPaymentOnServer({
          orderId: orderData.orderId,
          razorpay_order_id: response.razorpay_order_id || orderData.razorpayOrderId || '',
          razorpay_payment_id: response.razorpay_payment_id || '',
          razorpay_signature: response.razorpay_signature || '',
          status: 'success'
        });
      },
      modal: {
        ondismiss: () => {
          if (paymentHandled) return;
          this.verifyRazorpayPaymentOnServer({
            orderId: orderData.orderId,
            razorpay_order_id: orderData.razorpayOrderId || '',
            status: 'cancelled'
          });
        }
      }
    };

    if (orderData.razorpayOrderId && String(orderData.razorpayOrderId).startsWith('order_')) {
      options.order_id = orderData.razorpayOrderId;
    }

    const rzp = new window.Razorpay(options);
    rzp.on('payment.failed', (failResp) => {
      this.verifyRazorpayPaymentOnServer({
        orderId: orderData.orderId,
        razorpay_order_id: orderData.razorpayOrderId || '',
        razorpay_payment_id: failResp?.error?.metadata?.payment_id || '',
        status: 'failed'
      });
    });
    rzp.open();
  }

  createLocalVerifiedOrder(payload) {
    const catalog = window.GLOWORA_PRODUCTS || [];
    const catalogMap = {};
    catalog.forEach((p) => {
      if (p && p.id) catalogMap[p.id] = p;
    });

    let subtotal = 0;
    let totalWeightGrams = 0;
    const verifiedItems = [];

    (payload.items || []).forEach((ci) => {
      const qty = Math.max(1, parseInt(ci.qty || 1, 10));
      const p = catalogMap[ci.id] || ci;
      const pricing = this.store ? this.store.calculatePricing(p) : { effectivePrice: Number(ci.price || p.cartPrice || 150) };
      const unitPrice = pricing.effectivePrice;
      const unitWeight = this.store
        ? this.store.parseProductWeightGrams(p, ci.weightGrams || 100)
        : Number(p.weightGrams || ci.weightGrams || 100);
      const lineTotal = Math.round(unitPrice * qty * 100) / 100;
      const lineWeight = Math.round(unitWeight * qty * 10000) / 10000;

      subtotal = Math.round((subtotal + lineTotal) * 100) / 100;
      totalWeightGrams = Math.round((totalWeightGrams + lineWeight) * 10000) / 10000;
      verifiedItems.push({
        productId: p.id || ci.id,
        name: p.name || ci.name,
        categoryName: p.categoryName || ci.categoryName || '',
        size: p.size || ci.size || '',
        weightGrams: unitWeight,
        unitPrice,
        qty,
        lineTotal,
        lineWeightGrams: lineWeight,
        image: (p.images && p.images[0]) || ci.image || ''
      });
    });

    const calc = this.calculateCourierLocally(
      payload.pincode,
      totalWeightGrams,
      payload.selectedCourier,
      payload.state
    );

    if (!calc.validPincode || !calc.selectedCourier || !calc.selectedCourier.permitted) {
      return { error: calc.error || 'Selected courier is not permitted for this delivery state.' };
    }

    const baseCourierCharge = Number(calc.selectedCourier.baseCharge || 0);
    const additionalWeightSlabs = Number(calc.selectedCourier.additionalWeightSlabs || 0);
    const additionalWeightCharge = Number(calc.selectedCourier.additionalWeightCharge || 0);
    const courierCharge = Number(calc.selectedCourier.deliveryCharge || 0);
    const finalAmount = Math.round((subtotal + courierCharge) * 100) / 100;
    const amountInPaise = Math.round(finalAmount * 100);
    const datePart = new Date().toISOString().slice(0, 10).replace(/-/g, '');
    const randPart = Math.floor(1000 + Math.random() * 9000);
    const orderId = `GW-ORD-${datePart}-${randPart}`;
    const resolvedState = calc.detectedState || payload.state;
    const resolvedDistrict = payload.district || calc.detectedDistrict || payload.city;
    const resolvedPostOffice = payload.postOffice || calc.detectedPostOffice || '';

    const newOrderRecord = {
      orderId,
      razorpayOrderId: '',
      razorpayPaymentId: '',
      razorpaySignature: '',
      customerId: payload.customerId || this.currentUser?.id || 'CUST-LOCAL',
      customer: {
        name: payload.fullName,
        email: payload.email,
        mobile: payload.mobile
      },
      shippingAddress: {
        house: payload.house,
        street: payload.street,
        postOffice: resolvedPostOffice,
        city: payload.city,
        district: resolvedDistrict,
        state: resolvedState,
        pincode: payload.pincode,
        country: payload.country || 'India'
      },
      deliveryInfo: {
        deliveryName: payload.fullName,
        deliveryPhone: payload.mobile,
        house: payload.house,
        street: payload.street,
        postOffice: resolvedPostOffice,
        city: payload.city,
        district: resolvedDistrict,
        state: resolvedState,
        pincode: payload.pincode,
        country: payload.country || 'India',
        orderNotes: payload.orderNotes || '',
        deliveryAddress: [
          payload.house,
          payload.street,
          resolvedPostOffice ? `PO: ${resolvedPostOffice}` : '',
          payload.city,
          resolvedDistrict && resolvedDistrict.toLowerCase() !== payload.city.toLowerCase() ? `Dist: ${resolvedDistrict}` : '',
          `${resolvedState} - ${payload.pincode}`,
          payload.country || 'India'
        ].filter(Boolean).join(', ')
      },
      items: verifiedItems,
      productNames: verifiedItems.map((i) => `${i.name} (x${i.qty})`),
      totalQuantity: verifiedItems.reduce((s, i) => s + i.qty, 0),
      totalWeightGrams,
      productSubtotal: subtotal,
      selectedCourier: {
        id: calc.selectedCourier.id,
        name: calc.selectedCourier.name,
        trackingUrl: calc.selectedCourier.trackingUrl || 'https://www.dtdc.in/trace.asp',
        baseCharge: baseCourierCharge,
        additionalWeightSlabs,
        additionalWeightCharge,
        totalCourierCharge: courierCharge
      },
      baseCourierCharge,
      additionalWeightSlabs,
      additionalWeightCharge,
      courierCharge,
      totalCourierCharge: courierCharge,
      finalAmount,
      amountInPaise,
      currency: 'INR',
      paymentMethod: 'Razorpay',
      paymentMode: 'Test Mode',
      paymentStatus: 'Pending',
      orderStatus: 'Awaiting Payment',
      trackingId: '',
      createdAt: new Date().toISOString()
    };

    try {
      const existing = JSON.parse(localStorage.getItem('glowora_local_orders_v1') || '[]');
      existing.unshift(newOrderRecord);
      localStorage.setItem('glowora_local_orders_v1', JSON.stringify(existing));
    } catch (e) {}

    return {
      success: true,
      orderId,
      razorpayOrderId: '',
      razorpayKeyId: '',
      amount: finalAmount,
      amountInPaise,
      currency: 'INR',
      productSubtotal: subtotal,
      baseCourierCharge,
      additionalWeightSlabs,
      additionalWeightCharge,
      courierCharge,
      deliveryState: resolvedState,
      selectedCourier: calc.selectedCourier.name,
      totalWeightGrams,
      isTestMode: true
    };
  }

  openRazorpayTestSandboxModal(orderData) {
    let modal = document.querySelector('#gwRzpSandboxModal');
    if (!modal) {
      modal = document.createElement('div');
      modal.id = 'gwRzpSandboxModal';
      modal.className = 'gw-auth-modal';
      document.body.appendChild(modal);
    }

    modal.innerHTML = `
      <div class="gw-auth-dialog">
        <span class="nx-eyebrow">RAZORPAY TEST MODE SANDBOX</span>
        <h2 class="gw-checkout-card__title">Razorpay Test Checkout</h2>
        <div class="gw-auth-notice">
          Test Mode Active: Configure your live/test <code>RAZORPAY_KEY_ID</code> &amp; <code>RAZORPAY_KEY_SECRET</code> in <code>backend/config.php</code>.
        </div>
        <div class="sh-shipping-result">
          <div><strong>Order ID:</strong> ${orderData.orderId}</div>
          <div><strong>Razorpay Order ID:</strong> ${orderData.razorpayOrderId}</div>
          <div><strong>Product Subtotal:</strong> ₹${orderData.productSubtotal}</div>
          <div><strong>Courier (${orderData.selectedCourier}):</strong> ₹${orderData.courierCharge}</div>
          <div class="sh-shipping-total-highlight"><strong>Payable Amount: ₹${orderData.amount}</strong></div>
        </div>
        <div class="sh-product-card__actions-dual">
          <button type="button" id="gwSimSuccessBtn" class="sh-add-btn">✓ Complete Test Payment</button>
          <button type="button" id="gwSimFailBtn" class="gw-view-details-btn">✕ Simulate Failure</button>
        </div>
      </div>
    `;
    modal.classList.add('is-open');

    modal.querySelector('#gwSimSuccessBtn').addEventListener('click', () => {
      modal.classList.remove('is-open');
      this.verifyRazorpayPaymentOnServer({
        orderId: orderData.orderId,
        razorpay_order_id: orderData.razorpayOrderId,
        razorpay_payment_id: orderData.sandboxPaymentId,
        razorpay_signature: orderData.sandboxSignature,
        status: 'success'
      });
    });

    modal.querySelector('#gwSimFailBtn').addEventListener('click', () => {
      modal.classList.remove('is-open');
      this.verifyRazorpayPaymentOnServer({
        orderId: orderData.orderId,
        razorpay_order_id: orderData.razorpayOrderId,
        status: 'failed'
      });
    });
  }

  async verifyRazorpayPaymentOnServer(verifyPayload) {
    const feedbackEl = document.querySelector('#chkPaymentFeedback');
    const confirmationBox = document.querySelector('#chkOrderConfirmationBox');

    let serverData = null;
    try {
      const res = await fetch(`${this.basePrefix}backend/payment/verify_payment.php`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        credentials: 'same-origin',
        body: JSON.stringify(verifyPayload)
      });
      const text = await res.text();
      const parsed = JSON.parse(text);
      if (parsed && (parsed.success || parsed.error)) {
        serverData = { ok: res.ok, data: parsed };
      }
    } catch (e) {
      serverData = null;
    }

    // Also update local order storage if present
    let localUpdatedOrder = null;
    try {
      const localOrders = JSON.parse(localStorage.getItem('glowora_local_orders_v1') || '[]');
      const idx = localOrders.findIndex((o) => o.orderId === verifyPayload.orderId);
      if (idx !== -1) {
        if (verifyPayload.status === 'success' && verifyPayload.razorpay_payment_id) {
          localOrders[idx].paymentStatus = 'Paid';
          localOrders[idx].orderStatus = 'Confirmed & Processing';
          localOrders[idx].razorpayPaymentId = verifyPayload.razorpay_payment_id;
          localOrders[idx].razorpayOrderId = verifyPayload.razorpay_order_id || localOrders[idx].razorpayOrderId || '';
          localOrders[idx].razorpaySignature = verifyPayload.razorpay_signature || '';
          localOrders[idx].paidAt = new Date().toISOString();
          localOrders[idx].emailNotificationStatus = {
            customerEmail: { status: 'Queued / Logged (Test Mode)' },
            ownerEmail: { status: 'Queued / Logged (Test Mode)' }
          };
          localOrders[idx].whatsappNotificationStatus = {
            customerStatus: 'Queued / Logged (Test Mode)'
          };
        } else {
          localOrders[idx].paymentStatus = verifyPayload.status === 'cancelled' ? 'Cancelled' : 'Failed';
          localOrders[idx].orderStatus = 'Payment Failed / Cancelled';
        }
        localUpdatedOrder = localOrders[idx];
        localStorage.setItem('glowora_local_orders_v1', JSON.stringify(localOrders));
      }
    } catch (e) {}

    if (verifyPayload.status !== 'success') {
      if (feedbackEl) {
        feedbackEl.textContent =
          serverData?.data?.error || 'Payment was cancelled or failed. Your cart is preserved so you can retry.';
        feedbackEl.className = 'gw-auth-msg is-error';
      }
      return;
    }

    const confirmedOrder = serverData?.data?.order || localUpdatedOrder;
    if (!confirmedOrder) {
      if (feedbackEl) {
        feedbackEl.textContent =
          serverData?.data?.error || 'Payment could not be verified. Your cart is preserved.';
        feedbackEl.className = 'gw-auth-msg is-error';
      }
      return;
    }

    // Clear client cart ONLY after payment verification succeeds
    this.store.cart = [];
    this.store.saveCart();
    this.refreshCheckoutSummaryAndCouriers();

    if (feedbackEl) {
      feedbackEl.textContent = `Your order (${confirmedOrder.orderId}) is confirmed! Payment received successfully. Redirecting...`;
      feedbackEl.className = 'gw-auth-msg is-success';
    }

    const redirectUrl = `${this.basePrefix}my-account.html?view=orders-all&order_confirmed=${encodeURIComponent(confirmedOrder.orderId || '')}`;

    if (confirmationBox) {
      const ord = confirmedOrder;
      const custName = ord.customer?.name || 'Customer';
      const courierLabel = ord.selectedCourier?.name || ord.selectedCourierName || 'Selected Courier';
      const deliveryAddr = ord.deliveryInfo?.deliveryAddress || '';
      const custEmailStatus = ord.emailNotificationStatus?.customerEmail?.sent
        ? 'Sent'
        : (ord.emailNotificationStatus?.customerEmail?.status || 'Sent / Logged');
      const ownerEmailStatus = ord.emailNotificationStatus?.ownerEmail?.sent
        ? 'Sent'
        : (ord.emailNotificationStatus?.ownerEmail?.status || 'Sent / Logged');

      confirmationBox.innerHTML = `
        <div class="gw-checkout-card" style="border: 2px solid #22c55e; background: #f0fdf4;">
          <span class="gw-status-pill gw-status-pill--paid">✓ PAYMENT VERIFIED &amp; ORDER CONFIRMED</span>
          <h3 class="gw-checkout-card__title" style="color: #166534; margin-top: 0.5rem;">Your order is confirmed! Payment received successfully.</h3>
          <p class="sh-product-card__desc" style="color: #14532d;">
            Thank you, <strong>${custName}</strong>! Your payment of <strong>₹${ord.finalAmount}</strong>
            (Order ID: <code>${ord.orderId}</code>${ord.razorpayPaymentId ? `, Ref: <code>${ord.razorpayPaymentId}</code>` : ''}) has been verified.
          </p>
          <div class="sh-shipping-result">
            <div><strong>Selected Courier:</strong> ${courierLabel} (Shipping Charge: ₹${ord.courierCharge} for ${this.store ? this.store.formatWeightKg(ord.totalWeightGrams) : (Number(ord.totalWeightGrams) / 1000) + ' kg'})</div>
            ${deliveryAddr ? `<div><strong>Delivery Address:</strong> ${deliveryAddr}</div>` : ''}
            <div><strong>Customer Email Notification:</strong> ${custEmailStatus}</div>
            <div><strong>Owner Email Notification:</strong> ${ownerEmailStatus}</div>
            <div><strong>WhatsApp Notification:</strong> ${ord.whatsappNotificationStatus?.customerStatus || 'Sent / Logged'}</div>
          </div>
          <div style="margin-top: 1rem; padding: 0.9rem 1rem; border-radius: 10px; background: rgba(22, 101, 52, 0.1); border: 1px solid rgba(22, 101, 52, 0.25); display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 0.75rem;">
            <span style="color: #166534; font-weight: 600; font-size: 0.92rem;">
              Redirecting to your Account / Login page in <strong id="gwRedirectCountdown">3</strong> seconds...
            </span>
            <div style="display: flex; align-items: center; gap: 0.65rem; flex-wrap: wrap;">
              <a href="${redirectUrl}" class="gn-btn-primary" style="padding: 0.55rem 1.2rem; font-size: 0.85rem; text-decoration: none;">
                Go to My Account / Login &rarr;
              </a>
              <a href="${this.basePrefix}index.html" style="color: #166534; font-weight: 600; font-size: 0.85rem; text-decoration: underline;">
                Home
              </a>
            </div>
          </div>
        </div>
      `;
      confirmationBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    this.loadCustomerOrdersHistory();

    // Automatically redirect to the customer login / account page after confirmation message
    let secondsLeft = 3;
    const countdownEl = document.querySelector('#gwRedirectCountdown');
    if (this._postPaymentRedirectTimer) {
      clearInterval(this._postPaymentRedirectTimer);
    }
    this._postPaymentRedirectTimer = setInterval(() => {
      secondsLeft -= 1;
      if (countdownEl) {
        countdownEl.textContent = String(Math.max(0, secondsLeft));
      }
      if (secondsLeft <= 0) {
        clearInterval(this._postPaymentRedirectTimer);
        window.location.href = redirectUrl;
      }
    }, 1000);
  }

  async loadCustomerOrdersHistory() {
    const historyEl = document.querySelector('#chkCustomerOrdersHistory');
    if (!historyEl) return;

    let serverOrders = [];
    try {
      const res = await fetch(`${this.basePrefix}backend/orders/index.php?scope=customer`, {
        credentials: 'same-origin'
      });
      if (res.ok) {
        const parsed = await res.json();
        if (Array.isArray(parsed)) serverOrders = parsed;
      }
    } catch (e) {}

    let localOrders = [];
    try {
      const allLocal = JSON.parse(localStorage.getItem('glowora_local_orders_v1') || '[]');
      if (Array.isArray(allLocal)) {
        localOrders = allLocal.filter((o) => {
          if (!this.currentUser) return true;
          return (
            o.customerId === this.currentUser.id ||
            (o.customer?.email &&
              this.currentUser.email &&
              o.customer.email.toLowerCase() === this.currentUser.email.toLowerCase()) ||
            (o.customer?.mobile && o.customer.mobile === this.currentUser.mobile)
          );
        });
      }
    } catch (e) {}

    const seenIds = new Set();
    const mergedOrders = [];
    [...serverOrders, ...localOrders].forEach((o) => {
      if (o && o.orderId && !seenIds.has(o.orderId)) {
        seenIds.add(o.orderId);
        mergedOrders.push(o);
      }
    });

    if (mergedOrders.length === 0) {
      historyEl.innerHTML = `<p class="sh-product-card__desc">No previous orders found for your account yet.</p>`;
      return;
    }

    historyEl.innerHTML = mergedOrders
      .map((o) => {
        const trackHtml = o.trackingId
          ? `<a href="${o.selectedCourier?.trackingUrl || '#'}" target="_blank" rel="noopener noreferrer">${o.trackingId} &nearr;</a>`
          : `<span>Awaiting Dispatch Consignment Number</span>`;
        return `
          <div class="sh-shipping-result gw-order-history-card">
            <div><strong>Order ID:</strong> ${o.orderId} &bull; <span class="gw-status-pill ${o.paymentStatus === 'Paid' ? 'gw-status-pill--paid' : 'gw-status-pill--pending'}">${o.paymentStatus}</span></div>
            <div><strong>Items:</strong> ${(o.productNames || []).join(', ')} (${(Math.round((Number(o.totalWeightGrams) || 0) * 1000) / 1000000)} kg)</div>
            <div><strong>Courier &amp; Total:</strong> ${o.selectedCourier?.name} (₹${o.courierCharge}) &bull; <strong>Final Paid: ₹${o.finalAmount}</strong></div>
            <div><strong>Tracking ID / Consignment No:</strong> ${trackHtml}</div>
          </div>
        `;
      })
      .join('');
  }

  /* --------------------------------------------------------------------------
     ADMIN ORDER MANAGEMENT DASHBOARD (admin/orders.html & admin/orders.php)
     -------------------------------------------------------------------------- */
  async initAdminOrdersPageIfPresent() {
    const adminRoot = document.querySelector('#gwAdminOrdersRoot');
    if (!adminRoot) return;

    const tbody = document.querySelector('#gwAdminOrdersTableBody');
    const countEl = document.querySelector('#gwAdminOrdersCount');

    const loadOrders = async () => {
      let serverOrders = [];
      try {
        const res = await fetch(`${this.basePrefix}backend/orders/index.php?scope=admin`);
        if (res.ok) {
          const parsed = await res.json();
          if (Array.isArray(parsed)) serverOrders = parsed;
        }
      } catch (e) {}

      let localOrders = [];
      try {
        const parsedLocal = JSON.parse(localStorage.getItem('glowora_local_orders_v1') || '[]');
        if (Array.isArray(parsedLocal)) localOrders = parsedLocal;
      } catch (e) {}

      const seenIds = new Set();
      const orders = [];
      [...serverOrders, ...localOrders].forEach((o) => {
        if (o && o.orderId && !seenIds.has(o.orderId)) {
          seenIds.add(o.orderId);
          orders.push(o);
        }
      });

      if (countEl) countEl.textContent = `${orders.length} Total Orders Recorded`;
      if (!tbody) return;

      if (orders.length === 0) {
        tbody.innerHTML = `<tr><td colspan="8">No orders have been placed yet.</td></tr>`;
        return;
      }

      tbody.innerHTML = orders
        .map((o) => {
          const itemsList = (o.items || [])
            .map((i) => `${i.name} &times; ${i.qty} (₹${i.lineTotal})`)
            .join('<br/>');
          return `
            <tr>
              <td>
                <strong>${o.orderId}</strong><br/>
                <span class="sh-product-card__size">${o.createdAt || ''}</span>
              </td>
              <td>
                <strong>${o.customer?.name || ''}</strong><br/>
                ${o.customer?.email || ''}<br/>
                +91 ${o.customer?.mobile || ''}
              </td>
              <td>${o.deliveryInfo?.deliveryAddress || ''}</td>
              <td>${itemsList}<br/><strong>Weight: ${(Math.round((Number(o.totalWeightGrams) || 0) * 1000) / 1000000)} kg</strong></td>
              <td>
                <strong>${o.selectedCourier?.name || ''}</strong><br/>
                Shipping: ₹${o.courierCharge}<br/>
                Subtotal: ₹${o.productSubtotal}<br/>
                <strong>Total: ₹${o.finalAmount}</strong>
              </td>
              <td>
                <span class="gw-status-pill ${o.paymentStatus === 'Paid' ? 'gw-status-pill--paid' : 'gw-status-pill--pending'}">${o.paymentStatus}</span><br/>
                <small>${o.razorpayPaymentId || o.razorpayOrderId || ''}</small>
              </td>
              <td>
                <input type="text" class="sh-input" data-admin-track-input="${o.orderId}" value="${o.trackingId || ''}" placeholder="Tracking ID" />
              </td>
              <td>
                <select class="sh-input" data-admin-status-select="${o.orderId}">
                  <option value="Confirmed & Processing" ${o.orderStatus === 'Confirmed & Processing' ? 'selected' : ''}>Confirmed &amp; Processing</option>
                  <option value="Dispatched" ${o.orderStatus === 'Dispatched' ? 'selected' : ''}>Dispatched</option>
                  <option value="Delivered" ${o.orderStatus === 'Delivered' ? 'selected' : ''}>Delivered</option>
                </select>
                <button type="button" class="sh-add-btn" data-admin-save-order="${o.orderId}">Save</button>
              </td>
            </tr>
          `;
        })
        .join('');

      tbody.querySelectorAll('[data-admin-save-order]').forEach((btn) => {
        btn.addEventListener('click', async () => {
          const oid = btn.getAttribute('data-admin-save-order');
          const trk = document.querySelector(`[data-admin-track-input="${oid}"]`)?.value.trim() || '';
          const st = document.querySelector(`[data-admin-status-select="${oid}"]`)?.value || '';
          try {
            await fetch(`${this.basePrefix}backend/orders/index.php`, {
              method: 'POST',
              headers: { 'Content-Type': 'application/json' },
              body: JSON.stringify({ action: 'update_order', orderId: oid, trackingId: trk, orderStatus: st })
            });
          } catch (e) {}
          try {
            const loc = JSON.parse(localStorage.getItem('glowora_local_orders_v1') || '[]');
            const idx = loc.findIndex((x) => x.orderId === oid);
            if (idx !== -1) {
              loc[idx].trackingId = trk;
              loc[idx].orderStatus = st;
              localStorage.setItem('glowora_local_orders_v1', JSON.stringify(loc));
            }
          } catch (e) {}
          btn.textContent = '✓ Saved';
          setTimeout(() => (btn.textContent = 'Save'), 1200);
        });
      });
    };

    loadOrders();
  }
}

document.addEventListener('DOMContentLoaded', () => {
  if (window.gloworaStore) {
    window.gloworaAuthCheckout = new GloworaAuthAndCheckoutController(window.gloworaStore);
    window.gloworaStore.auth = window.gloworaAuthCheckout;
    window.gloworaStore.openAuthModal = function (tab, notice) {
      return window.gloworaAuthCheckout.openAuthModal(tab, notice);
    };
    window.gloworaStore.closeAuthModal = function () {
      return window.gloworaAuthCheckout.closeAuthModal();
    };
    window.openAuthModal = function (tab, notice) {
      return window.gloworaAuthCheckout.openAuthModal(tab, notice);
    };
  }
});
