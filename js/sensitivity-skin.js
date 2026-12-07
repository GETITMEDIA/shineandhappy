/* ==========================================================================
   SHINE & HAPPY — SENSITIVITY SKIN CATEGORY PAGE RENDERER
   Hydrates the exact 6 Approved Sensitive-Skin Soaps from window.GLOWORA_PRODUCTS
   and connects directly to window.gloworaStore for Cart & Product Detail navigation.
   ========================================================================== */
(function () {
  'use strict';

  const APPROVED_SENSITIVE_IDS = [
    'soap-potato',
    'soap-herbal-veppalai',
    'soap-pachai-karpooram',
    'soap-goat-milk-saffron',
    'soap-goat-milk',
    'soap-kuppaimeni',
  ];

  const DOC_DISPLAY_NAMES = {
    'soap-potato': 'Potato Soap',
    'soap-herbal-veppalai': 'Herbal Soap (Veppalai)',
    'soap-pachai-karpooram': 'Pachai Karpooram Soap',
    'soap-goat-milk-saffron': 'Goat Milk with Saffron Soap',
    'soap-goat-milk': 'Goat Milk Soap',
    'soap-kuppaimeni': 'Kuppaimeni Soap',
  };

  function escapeHtml(str) {
    return String(str || '')
      .replace(/&/g, '&amp;')
      .replace(/</g, '&lt;')
      .replace(/>/g, '&gt;')
      .replace(/"/g, '&quot;');
  }

  function initSensitivitySkinPage() {
    const grid = document.getElementById('ssProductGrid');
    if (!grid) return;

    const basePrefix = document.body.getAttribute('data-base-prefix') || '../';
    const allProducts = Array.isArray(window.GLOWORA_PRODUCTS) ? window.GLOWORA_PRODUCTS : [];

    const approvedProducts = APPROVED_SENSITIVE_IDS.map((id) =>
      allProducts.find((p) => p.id === id)
    ).filter(Boolean);

    const countEl = document.getElementById('ssProductCount');
    if (countEl) {
      countEl.textContent = `Showing ${approvedProducts.length} Approved Sensitivity Skin Soaps`;
    }

    grid.innerHTML = approvedProducts
      .map((p, idx) => {
        const displayName = DOC_DISPLAY_NAMES[p.id] || p.name;
        const imgSrc = p.image ? `${basePrefix}${p.image}` : `${basePrefix}image/Soap/13.webp`;
        const detailHref = `${basePrefix}product/product-detail.html?id=${encodeURIComponent(p.id)}`;
        const pricing = window.gloworaStore ? window.gloworaStore.calculatePricing(p) : null;
        let priceHtml = '';
        if (pricing && pricing.hasDiscount && pricing.originalPrice) {
          priceHtml = `<span class="ss-card__price">₹${pricing.effectivePrice.toFixed(2)} <del style="font-size:0.82em;color:#8c8290;font-weight:400;margin-left:4px;">₹${pricing.originalPrice.toFixed(2)}</del> <span class="sh-product-card__discount" style="margin-left:4px;font-size:0.65rem;padding:2px 6px;background:#166534;color:#fff;border-radius:999px;font-weight:700;">${pricing.badge}</span></span>`;
        } else {
          const priceVal = pricing ? pricing.effectivePrice : (p.cartPrice ?? p.salePrice ?? p.mrp ?? p.price);
          priceHtml = typeof priceVal === 'number' && !Number.isNaN(priceVal)
            ? `<span class="ss-card__price">₹${Number(priceVal).toFixed(2)}</span>`
            : '';
        }
        const sizeBadge = p.size ? `<span class="ss-pill-size">${escapeHtml(p.size)}</span>` : '';
        const desc = p.shortDescription || p.description || '';
        const benefits = Array.isArray(p.benefits) ? p.benefits.slice(0, 3) : [];
        const benefitsHtml = benefits.length
          ? `<ul class="ss-card__benefits">${benefits
              .map((b) => `<li>${escapeHtml(b)}</li>`)
              .join('')}</ul>`
          : '';
        const ingredientsHtml = p.ingredients
          ? `<p class="ss-card__ingredients"><strong>Ingredients:</strong> ${escapeHtml(p.ingredients)}</p>`
          : '';
        const delayClass = `ss-reveal--d${(idx % 3) + 1}`;

        return `
          <article class="ss-card ss-reveal ${delayClass}" data-product-id="${escapeHtml(p.id)}">
            <a href="${detailHref}" class="ss-card__media-link" aria-label="View ${escapeHtml(displayName)}">
              <img src="${imgSrc}" alt="${escapeHtml(displayName)}" class="ss-card__img" />
              <div class="ss-card__badges">
                <span class="ss-pill-safe">Suitable for Sensitive Skin</span>
                ${sizeBadge}
              </div>
            </a>
            <div class="ss-card__body">
              <div class="ss-card__top">
                <h3 class="ss-card__title">
                  <a href="${detailHref}">${escapeHtml(displayName)}</a>
                </h3>
                ${priceHtml}
              </div>
              <p class="ss-card__desc">${escapeHtml(desc)}</p>
              <span class="ss-card__suitability">✓ Suitable for Sensitive Skin</span>
              ${benefitsHtml}
              ${ingredientsHtml}
              <div class="ss-card__actions">
                <button type="button" class="ss-card__btn ss-card__btn--cart" data-ss-add-cart="${escapeHtml(p.id)}">
                  <span>Add to Bag</span>
                </button>
                <a href="${detailHref}" class="ss-card__btn ss-card__btn--view">
                  <span>View Product &rarr;</span>
                </a>
              </div>
            </div>
          </article>
        `;
      })
      .join('');

    // Wire Add to Bag directly to existing GloworaStore
    grid.querySelectorAll('[data-ss-add-cart]').forEach((btn) => {
      btn.addEventListener('click', () => {
        const prodId = btn.getAttribute('data-ss-add-cart');
        if (window.gloworaStore && typeof window.gloworaStore.addToCart === 'function') {
          window.gloworaStore.addToCart(prodId, 1, null, btn);
          const original = btn.innerHTML;
          btn.innerHTML = '<span>✓ Added to Bag</span>';
          setTimeout(() => {
            btn.innerHTML = original;
          }, 1200);
        }
      });
    });

    // Scroll Reveal Choreography
    const prefersReduced =
      window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const revealEls = document.querySelectorAll('.ss-reveal');
    if (prefersReduced || !('IntersectionObserver' in window)) {
      revealEls.forEach((el) => el.classList.add('is-in'));
    } else {
      const obs = new IntersectionObserver(
        (entries) => {
          entries.forEach((entry) => {
            if (entry.isIntersecting) {
              entry.target.classList.add('is-in');
              obs.unobserve(entry.target);
            }
          });
        },
        { threshold: 0.1, rootMargin: '0px 0px -30px 0px' }
      );
      revealEls.forEach((el) => obs.observe(el));
    }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initSensitivitySkinPage);
  } else {
    initSensitivitySkinPage();
  }

  window.addEventListener('glowora:discount-updated', initSensitivitySkinPage);
})();
