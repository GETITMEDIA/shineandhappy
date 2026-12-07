/* ==========================================================================
   SHINE & HAPPY — SITE-WIDE HELPERS (Dec 2026)
   · Header search (product name, category, concern)
   · Wishlist (guest: this browser; logged in: saved to the account)
   · Copyright year, support hours, toast
   ========================================================================== */
(function () {
  'use strict';
  var root = document.getElementById('shHeaderRoot');
  var P = (root && root.getAttribute('data-asset-prefix')) || document.body.getAttribute('data-base-prefix') || '';
  window.SH_PREFIX = P;
  /* Part 2 storefront features (welcome badge, ratings, PIN checker, routine, reviews, announcements) */
  (function () {
    if (document.getElementById('shPart2Css')) return;
    var l = document.createElement('link'); l.id = 'shPart2Css'; l.rel = 'stylesheet'; l.href = P + 'css/part2.css?v=p2a'; document.head.appendChild(l);
    var s = document.createElement('script'); s.src = P + 'js/part2.js?v=p2a'; s.defer = true; document.head.appendChild(s);
  })();

  function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function rupee(n) { n = Number(n) || 0; return '₹' + (Math.round(n * 100) / 100).toLocaleString('en-IN', { minimumFractionDigits: n % 1 ? 2 : 0 }); }
  window.shEsc = esc; window.shRupee = rupee;

  /* ---------------- Toast ---------------- */
  var toastEl, toastT;
  window.shToast = function (msg) {
    if (!toastEl) { toastEl = document.createElement('div'); toastEl.className = 'shx-toast'; toastEl.setAttribute('role', 'status'); document.body.appendChild(toastEl); }
    toastEl.textContent = msg; toastEl.classList.add('is-on');
    clearTimeout(toastT); toastT = setTimeout(function () { toastEl.classList.remove('is-on'); }, 2600);
  };

  function products() { return Array.isArray(window.GLOWORA_PRODUCTS) ? window.GLOWORA_PRODUCTS : (window.SHINE_PRODUCTS || []); }
  function priceOf(p) { return Number(p.livePrice || p.cartPrice || p.salePrice || p.offerPrice || p.price || p.regularPrice || 0); }
  function mrpOf(p) { return Number(p.mrp || p.regularPrice || 0); }
  function imgOf(p) { return p.image || p.frontImage || (p.gallery && p.gallery[0]) || ''; }
  window.shProductPrice = priceOf; window.shProductMrp = mrpOf; window.shProductImg = imgOf;
  window.shProductUrl = function (p) { return P + 'product/product-detail.html?id=' + encodeURIComponent(p.id); };

  /* ---------------- Shared product card (Best Sellers / Offers / Wishlist) ---------------- */
  var BAG_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/><path d="M2 3h3l2.6 12.4a2 2 0 0 0 2 1.6h8.8a2 2 0 0 0 2-1.6L22 7H6"/></svg>';
  window.shPricing = function (p) {
    var pr = window.gloworaStore && window.gloworaStore.calculatePricing ? window.gloworaStore.calculatePricing(p) : null;
    var price = pr ? Number(pr.effectivePrice) : priceOf(p);
    var mrp = Number(p.mrp || p.regularPrice || 0);
    var save = mrp > price && price > 0 ? Math.round(((mrp - price) / mrp) * 100) : 0;
    return { price: price, mrp: mrp, save: save, offerName: pr && pr.offerName ? pr.offerName : '' };
  };
  window.shProductCard = function (p, o) {
    o = o || {};
    var x = window.shPricing(p);
    var stock = p.stock == null ? 1 : Number(p.stock);
    var oos = stock <= 0 || /out of stock/i.test(String(p.stockStatus || ''));
    var url = window.shProductUrl(p);
    var img = o.image || imgOf(p);
    return '<article class="shx-card" role="listitem">' + window.shHeartBtn(p.id) +
      '<a class="shx-card__media" href="' + esc(url) + '" aria-label="' + esc(p.name) + '"><img src="' + esc((/^(https?:|\.\.\/|\/)/.test(img) ? '' : P) + img) + '" alt="' + esc(p.name) + '" loading="lazy" decoding="async" /></a>' +
      '<a class="shx-card__name" href="' + esc(url) + '">' + esc(p.name) + (p.size ? '<small>(' + esc(p.size) + ')</small>' : '') + '</a>' +
      '<div class="shx-card__price"><span class="shx-card__now">' + rupee(x.price) + '</span>' +
      (x.save ? '<span class="shx-card__mrp">' + rupee(x.mrp) + '</span><span class="shx-card__save">Save ' + x.save + '%</span>' : '') + '</div>' +
      (o.extra || '') +
      (oos ? '<span class="shx-card__oos">Out of Stock</span>' : '<button type="button" class="shx-btn shx-btn--sm shx-card__btn" data-shx-add="' + esc(p.id) + '">' + BAG_SVG + ' Add to Bag</button>') +
      '</article>';
  };
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-shx-add]');
    if (!b) return;
    e.preventDefault();
    if (window.gloworaStore && window.gloworaStore.addToCart) window.gloworaStore.addToCart(b.getAttribute('data-shx-add'), 1, null, b);
  });

  /* ---------------- Header search ---------------- */
  var CATS = [
    ['Body Care', 'category/body-care.html', 'soap soaps body lotion bath powder kuliyal skin care'],
    ['Face Care', 'category/face-care.html', 'face serum cream gel wash toner moisturizer pack sunscreen'],
    ['Hair Care', 'category/hair-care.html', 'hair oil shampoo serum dye'],
    ['Lip Care', 'category/lip-care.html', 'lip balm lips stick'],
    ['Best Sellers', 'category/best-sale.html', 'best sellers popular'],
    ['Offers', 'offers.html', 'offers discount sale']
  ];
  var CONCERNS = [
    ['Oil Control & Acne Care', 'oil-control-acne', 'oil oily acne pimple'],
    ['Tan Removal & Sun Protection', 'tan-removal-sun-protection', 'tan sun sunscreen spf'],
    ['Anti-Aging & Fine Lines', 'anti-aging-wrinkles', 'anti aging wrinkles fine lines'],
    ['Pigmentation & Dark Spots', 'pigmentation-dark-spots', 'pigmentation dark spots brightening glow'],
    ['Sensitive Skin & Allergies', 'skin-allergies-sensitive-care', 'sensitive allergy allergies itching'],
    ['Hair Fall, Dandruff & Scalp', 'hair-fall-growth-scalp', 'hair fall dandruff scalp growth']
  ];
  function initSearch() {
    var form = document.querySelector('.shx-search');
    if (!form) return;
    var input = form.querySelector('.shx-search__input');
    var box = form.querySelector('.shx-search__results');
    var focusIdx = -1;
    function norm(s) { return String(s || '').toLowerCase(); }
    function render(q) {
      q = norm(q).trim();
      if (q.length < 2) { box.hidden = true; box.innerHTML = ''; return; }
      var words = q.split(/\s+/);
      var hit = function (hay) { hay = norm(hay); return words.every(function (w) { return hay.indexOf(w) >= 0; }); };
      var prods = products().filter(function (p) {
        return hit([p.name, p.category, p.categoryName, (p.concerns || []).join(' '), (p.skinTypes || []).join(' '), String(p.tags || '')].join(' '));
      }).slice(0, 7);
      var cats = CATS.filter(function (c) { return hit(c[0] + ' ' + c[2]); }).slice(0, 3);
      var cons = CONCERNS.filter(function (c) { return hit(c[0] + ' ' + c[2]); }).slice(0, 3);
      var h = '';
      if (prods.length) {
        h += '<div class="shx-sr__group">Products</div>';
        h += prods.map(function (p) {
          return '<a class="shx-sr__item" href="' + esc(window.shProductUrl(p)) + '"><img src="' + esc(P + imgOf(p)) + '" alt="" loading="lazy" /><span><b>' + esc(p.name) + '</b><small>' + esc(p.categoryName || p.category || '') + (p.size ? ' • ' + esc(p.size) : '') + '</small></span><span class="shx-sr__price">' + rupee(priceOf(p)) + '</span></a>';
        }).join('');
      }
      if (cats.length) {
        h += '<div class="shx-sr__group">Categories</div>' + cats.map(function (c) { return '<a class="shx-sr__item" href="' + P + c[1] + '"><span><b>' + esc(c[0]) + '</b><small>View category</small></span></a>'; }).join('');
      }
      if (cons.length) {
        h += '<div class="shx-sr__group">Concerns</div>' + cons.map(function (c) { return '<a class="shx-sr__item" href="' + P + 'shop-by-concern.html?concern=' + c[1] + '"><span><b>' + esc(c[0]) + '</b><small>Shop by concern</small></span></a>'; }).join('');
      }
      if (!h) h = '<div class="shx-sr__empty">No products found for “' + esc(q) + '”. Try soap, serum, shampoo or a concern like tan.</div>';
      box.innerHTML = h; box.hidden = false; focusIdx = -1;
    }
    input.addEventListener('input', function () { render(input.value); });
    input.addEventListener('focus', function () { if (input.value.trim().length >= 2) render(input.value); });
    input.addEventListener('keydown', function (e) {
      var items = box.querySelectorAll('.shx-sr__item');
      if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
        if (!items.length) return; e.preventDefault();
        focusIdx = (focusIdx + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
        items.forEach(function (it, i) { it.classList.toggle('is-focus', i === focusIdx); });
      } else if (e.key === 'Escape') { box.hidden = true; }
    });
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var items = box.querySelectorAll('.shx-sr__item');
      var target = items[focusIdx >= 0 ? focusIdx : 0];
      if (target) window.location.href = target.getAttribute('href');
      else render(input.value);
    });
    document.addEventListener('click', function (e) { if (!form.contains(e.target)) box.hidden = true; });
  }

  /* ---------------- Logged-in user ---------------- */
  function currentUser() {
    try { var u = JSON.parse(localStorage.getItem('glowora_auth_user_v1') || 'null'); return u && (u.id || u.email || u.mobile) ? u : null; } catch (e) { return null; }
  }
  window.shCurrentUser = currentUser;

  /* ---------------- Wishlist ---------------- */
  var WKEY = 'sh_wishlist_v1';
  var Wish = {
    ids: [],
    load: function () { try { this.ids = JSON.parse(localStorage.getItem(WKEY) || '[]').filter(Boolean); } catch (e) { this.ids = []; } },
    save: function () { try { localStorage.setItem(WKEY, JSON.stringify(this.ids)); } catch (e) {} this.paint(); },
    has: function (id) { return this.ids.indexOf(id) >= 0; },
    toggle: function (id) {
      var on = !this.has(id);
      if (on) this.ids.unshift(id); else this.ids = this.ids.filter(function (x) { return x !== id; });
      this.save();
      if (currentUser()) this.push(on ? 'add' : 'remove', id);
      window.shToast(on ? 'Added to your wishlist' : 'Removed from your wishlist');
      document.dispatchEvent(new CustomEvent('sh:wishlist', { detail: { ids: this.ids.slice() } }));
      return on;
    },
    push: function (action, id) {
      fetch(P + 'api/wishlist.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: action, productId: id }) }).catch(function () {});
    },
    sync: function () {
      if (!currentUser()) return;
      var self = this;
      fetch(P + 'api/wishlist.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ action: 'merge', ids: self.ids }) })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (d) { if (d && Array.isArray(d.ids)) { self.ids = d.ids; self.save(); document.dispatchEvent(new CustomEvent('sh:wishlist', { detail: { ids: self.ids.slice() } })); } })
        .catch(function () {});
    },
    paint: function () {
      var n = this.ids.length;
      // Only touch the page when something really changed: rewriting the same text re-triggers the
      // page-wide MutationObserver below, which made this run on every frame (scroll lag on every page).
      document.querySelectorAll('[data-shx-wish-count]').forEach(function (el) {
        if (el.textContent !== String(n)) el.textContent = n;
        if (el.hidden !== (n === 0)) el.hidden = n === 0;
      });
      var self = this;
      document.querySelectorAll('[data-sh-wish]').forEach(function (b) {
        var on = self.has(b.getAttribute('data-sh-wish'));
        if (b.classList.contains('is-on') !== on) b.classList.toggle('is-on', on);
        var pressed = on ? 'true' : 'false', label = on ? 'Remove from wishlist' : 'Add to wishlist';
        if (b.getAttribute('aria-pressed') !== pressed) b.setAttribute('aria-pressed', pressed);
        if (b.getAttribute('aria-label') !== label) b.setAttribute('aria-label', label);
      });
    }
  };
  window.SHWishlist = Wish;
  window.shHeartBtn = function (id) {
    return '<button type="button" class="shx-heart" data-sh-wish="' + esc(id) + '" aria-pressed="false" aria-label="Add to wishlist"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8l1 1.1L12 21l7.8-7.6 1-1.1a5.5 5.5 0 0 0 0-7.7z"/></svg></button>';
  };
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-sh-wish]');
    if (!b) return;
    e.preventDefault(); e.stopPropagation();
    Wish.toggle(b.getAttribute('data-sh-wish'));
  }, true);

  /* ---------------- Footer: year + support hours ---------------- */
  function paintYear() { var y = new Date().getFullYear(); document.querySelectorAll('[data-sh-year]').forEach(function (el) { el.textContent = y; }); }
  function loadSiteInfo() {
    fetch(P + 'api/site-info.php', { credentials: 'same-origin' }).then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
      if (!d) return;
      window.SH_SITE_INFO = d;
      document.querySelectorAll('[data-sh-support-hours]').forEach(function (el) { el.textContent = d.supportHours || el.textContent; });
      document.querySelectorAll('[data-sh-facebook]').forEach(function (el) { if (d.facebook) { el.href = d.facebook; el.hidden = false; el.style.display = ''; } else { el.hidden = true; el.style.display = 'none'; } });
      document.querySelectorAll('[data-sh-youtube]').forEach(function (el) { if (d.youtube) { el.href = d.youtube; el.hidden = false; } else { el.hidden = true; } });
      document.dispatchEvent(new CustomEvent('sh:siteinfo', { detail: d }));
    }).catch(function () {});
  }

  /* ---------------- Product detail: wishlist button ---------------- */
  function productPageHeart() {
    if (!/product-detail/.test(location.pathname)) return;
    var id = new URLSearchParams(location.search).get('id');
    if (!id) return;
    var tries = 0;
    (function place() {
      var target = document.querySelector('[data-add-to-cart], .pd-add-to-cart, #pdAddToCartBtn, .gw-pd-actions, .pd-actions, .sh-pd-actions');
      if (!target) { if (++tries < 20) setTimeout(place, 250); return; }
      if (document.querySelector('.shx-pd-wish')) return;
      var b = document.createElement('button');
      b.type = 'button'; b.className = 'shx-pd-wish'; b.setAttribute('data-sh-wish', id);
      b.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1-1.1a5.5 5.5 0 0 0-7.8 7.8l1 1.1L12 21l7.8-7.6 1-1.1a5.5 5.5 0 0 0 0-7.7z"/></svg><span>Wishlist</span>';
      b.style.cssText = 'display:inline-flex;align-items:center;gap:.45rem;margin:.6rem 0;padding:.65rem 1.1rem;border-radius:999px;border:1.5px solid #103D30;background:#fff;color:#103D30;font:700 14px/1 Lato,system-ui,sans-serif;cursor:pointer';
      (target.parentNode || document.body).insertBefore(b, target.nextSibling);
      Wish.paint();
    })();
  }

  /* ---------------- Shine Rewards: public rules + cart drawer estimate (pending points) ---------------- */
  var RW = null, rwWaiters = [];
  function rewardsRules(cb) {
    if (RW) return cb(RW);
    rwWaiters.push(cb);
    if (rwWaiters.length > 1) return;
    fetch(P + 'api/rewards.php?action=public', { credentials: 'same-origin' }).then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) { RW = d || { programEnabled: false }; window.SH_REWARDS = RW; rwWaiters.splice(0).forEach(function (f) { f(RW); }); })
      .catch(function () { RW = { programEnabled: false }; rwWaiters.splice(0).forEach(function (f) { f(RW); }); });
  }
  window.shRewardsRules = rewardsRules;
  function cartEstimate() {
    var sub = document.getElementById('shCartSubtotal');
    if (!sub) return;
    rewardsRules(function (d) {
      if (!d.programEnabled || !d.rules || !d.rules.earningEnabled) return;
      var row = document.getElementById('shCartRewardsEst');
      if (!row) {
        row = document.createElement('div');
        row.id = 'shCartRewardsEst';
        row.className = 'sh-cart-summary-row';
        row.style.cssText = 'font-size:.82rem;color:#103D30;background:#F3ECD9;border-radius:10px;padding:8px 10px;margin:6px 0;display:block;line-height:1.4';
        var host = sub.closest('.sh-cart-summary-row');
        if (!host || !host.parentNode) return;
        host.parentNode.insertBefore(row, host.nextSibling);
      }
      var paint = function () {
        var amt = parseFloat((sub.textContent || '').replace(/[^0-9.]/g, '')) || 0;
        var pts = Math.floor(amt * d.rules.earnPer100 / 100 + 1e-9);
        row.hidden = pts <= 0;
        row.innerHTML = '✦ <b>Shine Rewards:</b> earn about <b>' + pts.toLocaleString('en-IN') + ' points</b> on this bag (pending until delivery &amp; return period). <a href="' + P + 'rewards.html" style="color:#103D30;font-weight:700">Know more</a>';
      };
      paint();
      if (!sub.__shRw) { sub.__shRw = 1; new MutationObserver(paint).observe(sub, { childList: true, characterData: true, subtree: true }); }
    });
  }

  function start() {
    Wish.load(); Wish.paint(); Wish.sync();
    initSearch(); paintYear(); loadSiteInfo(); productPageHeart(); cartEstimate();
    var mq = 0; new MutationObserver(function () { if (mq) return; mq = requestAnimationFrame(function () { mq = 0; Wish.paint(); }); }).observe(document.body, { childList: true, subtree: true });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { setTimeout(start, 0); });
  else setTimeout(start, 0);
})();
