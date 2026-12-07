/* ==========================================================================
   SHINE & HAPPY — PART 2 STOREFRONT (Dec 2026)
   §02 first-order welcome badge · §03 offers (announcement / product / cart)
   §04 New Launch badges + rotating announcement bar · §05 PIN checker
   §07 Complete Your Routine · Reviews (card ratings, product reviews, write a review)
   ========================================================================== */
(function () {
  'use strict';
  var P = window.SH_PREFIX || '';
  var esc = window.shEsc || function (v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var rupee = window.shRupee || function (n) { return '₹' + Number(n || 0).toLocaleString('en-IN'); };
  var reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  function products() { return Array.isArray(window.GLOWORA_PRODUCTS) ? window.GLOWORA_PRODUCTS : []; }
  function byId(id) { for (var i = 0, a = products(); i < a.length; i++) if (a[i].id === id) return a[i]; return null; }
  function promos(place) { return (window.SH_PROMOS || []).filter(function (o) { return (o.placements || []).indexOf(place) > -1; }); }
  function priceOf(p) { return window.shPricing ? window.shPricing(p).price : Number(p.price || 0); }
  function pdUrl(id, hash) { return P + 'product/product-detail.html?id=' + encodeURIComponent(id) + (hash || ''); }
  function stars(avg, size) {
    var out = '', v = Number(avg) || 0;
    for (var i = 1; i <= 5; i++) out += '<span class="p2-star' + (v >= i - 0.25 ? ' is-on' : v >= i - 0.75 ? ' is-half' : '') + '" aria-hidden="true">★</span>';
    return '<span class="p2-stars' + (size ? ' p2-stars--' + size : '') + '">' + out + '</span>';
  }
  window.shStars = stars;
  function copyText(t, btn) {
    var done = function () { if (btn) { var o = btn.textContent; btn.textContent = 'Copied ✓'; setTimeout(function () { btn.textContent = o; }, 1600); } if (window.shToast) window.shToast('Code ' + t + ' copied'); };
    if (navigator.clipboard && window.isSecureContext) navigator.clipboard.writeText(t).then(done, fallback); else fallback();
    function fallback() { var ta = document.createElement('textarea'); ta.value = t; ta.style.cssText = 'position:fixed;opacity:0'; document.body.appendChild(ta); ta.select(); try { document.execCommand('copy'); } catch (e) {} ta.remove(); done(); }
  }
  document.addEventListener('click', function (e) {
    var b = e.target.closest && e.target.closest('[data-p2-copy]');
    if (b) { e.preventDefault(); copyText(b.getAttribute('data-p2-copy'), b); }
  });
  window.shPromoCodeHtml = function (code) {
    return code ? '<span class="p2-code"><span class="p2-code__label">Code</span><b>' + esc(code) + '</b><button type="button" class="p2-code__copy" data-p2-copy="' + esc(code) + '">Copy</button></span>' : '';
  };

  /* ---------------- §02 First-order welcome offer (eligible logged-in customers only) ---------------- */
  var WELCOME = null;
  function welcomeCovers(p) {
    if (!WELCOME || !WELCOME.eligible || !p) return false;
    if ((WELCOME.excludeProductIds || []).indexOf(p.id) > -1) return false;
    var cats = WELCOME.categoryIds || [];
    return !cats.length || cats.indexOf(p.categoryId) > -1;
  }
  function welcomeBadge(p) {
    if (!WELCOME || !WELCOME.showBadge || !welcomeCovers(p)) return '';
    return '<span class="p2-welcome" title="' + esc(WELCOME.name) + '">🎁 First order ' + Number(WELCOME.percent) + '% OFF' + (WELCOME.code ? ' · <b>' + esc(WELCOME.code) + '</b>' : '') + '</span>';
  }
  function loadWelcome() {
    fetch(P + 'api/welcome-offer.php', { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) { WELCOME = d && d.eligible ? d : null; decorateCards(true); paintPdWelcome(); }).catch(function () {});
  }

  /* ---------------- Catalogue cards: rating · NEW launch badge · welcome badge ---------------- */
  function ratingLine(p) {
    var r = p.rating || {};
    if (r.rated > 0) return '<a class="p2-rate" href="' + esc(pdUrl(p.id, '#reviews')) + '" aria-label="Rated ' + r.avg + ' out of 5 from ' + r.rated + ' reviews">' + stars(r.avg) + '<b>' + Number(r.avg).toFixed(1) + '</b><span>(' + r.rated + ')</span></a>';
    if (r.count > 0) return '<a class="p2-rate" href="' + esc(pdUrl(p.id, '#reviews')) + '"><span>' + r.count + ' customer review' + (r.count > 1 ? 's' : '') + '</span></a>';
    return '<a class="p2-rate p2-rate--none" href="' + esc(pdUrl(p.id, '#write-review')) + '">☆ Be the first to review</a>';
  }
  function decorateCards(force) {
    document.querySelectorAll('.shx-card, .sh-product-card').forEach(function (card) {
      var w = card.querySelector('[data-sh-wish]');
      var id = w && w.getAttribute('data-sh-wish');
      var p = id && byId(id);
      if (!p) return;
      if (card.getAttribute('data-p2') === id && !force) return;
      card.setAttribute('data-p2', id);
      card.querySelectorAll('.p2-rate, .p2-welcome, .p2-new').forEach(function (n) { n.remove(); });
      var price = card.querySelector('.shx-card__price, .sh-price-block');
      var title = card.querySelector('.sh-product-card__title');
      if (title) title.insertAdjacentHTML('afterend', ratingLine(p));          // catalogue card: under the name
      else if (price) price.insertAdjacentHTML('beforebegin', ratingLine(p)); // shared card: above the price
      var wb = welcomeBadge(p);
      var wbAt = card.querySelector('.sh-product-card__footer') || price;
      if (wb && wbAt) wbAt.insertAdjacentHTML('afterend', wb);
      if (p.isNewLaunch) {
        var media = card.querySelector('.shx-card__media, .sh-product-card__media');
        if (media) media.insertAdjacentHTML('beforeend', '<span class="p2-new">' + esc(p.launchBadge || 'NEW') + '</span>');
      }
    });
  }
  window.shDecorateCards = decorateCards;

  /* ---------------- §04 Rotating announcement bar ---------------- */
  function announcementBar() {
    var list = promos('announcement');
    var inner = document.querySelector('.sh-topbar__inner.shx-topbar');
    if (!list.length || !inner || inner.querySelector('.p2-ann')) return;
    var usp = inner.innerHTML;
    var slides = list.map(function (o) {
      var text = o.announceText || o.title || o.name;
      return '<div class="p2-ann__slide p2-ann__slide--' + esc(o.announceTheme || 'emerald') + '" role="group" aria-roledescription="slide">' +
        '<span class="p2-ann__text">' + esc(text) + '</span>' + window.shPromoCodeHtml(o.code) +
        (o.linkUrl ? '<a class="p2-ann__link" href="' + esc(/^https?:/.test(o.linkUrl) || o.linkUrl.charAt(0) === '/' ? o.linkUrl : P + o.linkUrl) + '">Shop now →</a>' : '') + '</div>';
    });
    slides.push('<div class="p2-ann__slide p2-ann__slide--usp" role="group" aria-roledescription="slide"><div class="p2-ann__usp">' + usp + '</div></div>');
    inner.innerHTML = '<div class="p2-ann" aria-roledescription="carousel" aria-label="Offers and announcements">' +
      '<button type="button" class="p2-ann__nav" data-dir="-1" aria-label="Previous announcement">‹</button>' +
      '<div class="p2-ann__viewport" aria-live="off">' + slides.join('') + '</div>' +
      '<button type="button" class="p2-ann__nav" data-dir="1" aria-label="Next announcement">›</button>' +
      '<button type="button" class="p2-ann__pause" aria-label="Pause announcements" aria-pressed="false">❚❚</button></div>';
    var root = inner.querySelector('.p2-ann'), els = root.querySelectorAll('.p2-ann__slide'), i = 0, timer = null, paused = reduceMotion, hover = false;
    function show(n) { i = (n + els.length) % els.length; els.forEach(function (s, k) { s.classList.toggle('is-on', k === i); s.setAttribute('aria-hidden', k === i ? 'false' : 'true'); }); }
    function plan() { clearInterval(timer); if (!paused && !hover && els.length > 1) timer = setInterval(function () { show(i + 1); }, 6000); }
    var pb = root.querySelector('.p2-ann__pause');
    function paintPause() { pb.textContent = paused ? '▶' : '❚❚'; pb.setAttribute('aria-pressed', paused ? 'true' : 'false'); pb.setAttribute('aria-label', paused ? 'Play announcements' : 'Pause announcements'); }
    root.addEventListener('click', function (e) {
      var nav = e.target.closest('.p2-ann__nav');
      if (nav) { show(i + Number(nav.getAttribute('data-dir'))); plan(); }
      if (e.target.closest('.p2-ann__pause')) { paused = !paused; paintPause(); plan(); }
    });
    root.addEventListener('mouseenter', function () { hover = true; plan(); });
    root.addEventListener('mouseleave', function () { hover = false; plan(); });
    root.addEventListener('focusin', function () { hover = true; plan(); });
    root.addEventListener('focusout', function () { hover = false; plan(); });
    show(0); paintPause(); plan();
  }

  /* ---------------- Promo card (homepage / offers page / product page) ---------------- */
  window.shPromoCard = function (o, opts) {
    opts = opts || {};
    var img = '';
    if (o.imageDesktop || o.imageMobile) {
      var d = o.imageDesktop || o.imageMobile, m = o.imageMobile || o.imageDesktop;
      img = '<picture class="p2-promo__media"><source media="(max-width: 640px)" srcset="' + esc(P + m) + '"><img src="' + esc(P + d) + '" alt="' + esc(o.imageAlt || o.title || o.name) + '" loading="lazy" decoding="async"></picture>';
    }
    var link = o.linkUrl ? (/^https?:/.test(o.linkUrl) || o.linkUrl.charAt(0) === '/' ? o.linkUrl : P + o.linkUrl) : (o.productIds && o.productIds.length === 1 ? pdUrl(o.productIds[0]) : '');
    var ends = o.endsAtTs ? new Date(o.endsAtTs * 1000).toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'Asia/Kolkata' }) : '';
    return '<article class="p2-promo' + (img ? '' : ' p2-promo--text') + (opts.compact ? ' p2-promo--compact' : '') + '">' + img +
      '<div class="p2-promo__body">' + (o.badge ? '<span class="p2-promo__badge">' + esc(o.badge) + '</span>' : '') +
      '<h3 class="p2-promo__title">' + esc(o.title || o.name) + '</h3>' +
      (o.summary ? '<p class="p2-promo__sum">' + esc(o.summary) + '</p>' : '') +
      (o.code ? window.shPromoCodeHtml(o.code) : (o.activation === 'auto' ? '<span class="p2-promo__auto">✓ Applied automatically in your bag</span>' : '')) +
      ((o.terms || ends || o.minOrder) ? '<p class="p2-promo__terms">' + (o.minOrder ? 'Min. order ' + rupee(o.minOrder) + '. ' : '') + (ends ? 'Valid till ' + ends + ' (IST). ' : '') + esc(o.terms || '') + '</p>' : '') +
      (link && !opts.noLink ? '<a class="p2-promo__cta" href="' + esc(link) + '">Shop this offer →</a>' : '') + '</div></article>';
  };

  /* ---------------- Product page ---------------- */
  function pdProduct() {
    var id = new URLSearchParams(location.search).get('id');
    return id ? byId(id) : null;
  }
  function paintPdWelcome() {
    var el = document.getElementById('gwPdWelcome'), p = pdProduct();
    if (!el || !p) return;
    if (WELCOME && WELCOME.showBadge && welcomeCovers(p)) {
      el.innerHTML = '<span class="p2-welcome p2-welcome--lg">🎁 Your first order: <b>' + Number(WELCOME.percent) + '% OFF</b>' + (WELCOME.code ? ' with <b>' + esc(WELCOME.code) + '</b> — applied automatically at checkout' : '') + '</span>' + (WELCOME.minOrder ? '<small>Min. order ' + rupee(WELCOME.minOrder) + '</small>' : '');
      el.hidden = false;
    } else el.hidden = true;
  }

  function pdRating(p) {
    var a = document.getElementById('gwPdRatingLink');
    if (!a) return;
    var r = p.rating || {};
    a.innerHTML = r.rated > 0 ? stars(r.avg) + '<b>' + Number(r.avg).toFixed(1) + '</b><span>' + r.rated + ' rating' + (r.rated > 1 ? 's' : '') + (r.count > r.rated ? ' · ' + r.count + ' reviews' : '') + '</span>'
      : r.count > 0 ? '<span>' + r.count + ' customer review' + (r.count > 1 ? 's' : '') + ' · Read reviews</span>' : '<span>☆ Be the first to review</span>';
    a.onclick = function (e) { e.preventDefault(); var t = document.getElementById('reviews'); if (t) t.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' }); history.replaceState(null, '', '#reviews'); };
  }

  function pdOffers(p) {
    var el = document.getElementById('gwPdOffers');
    if (!el) return;
    var list = promos('product').filter(function (o) {
      var hasP = (o.productIds || []).length, hasC = (o.categoryIds || []).length;
      return (!hasP && !hasC) || (o.productIds || []).indexOf(p.id) > -1 || (o.categoryIds || []).indexOf(p.categoryId) > -1;
    });
    if (!list.length) { el.hidden = true; return; }
    el.innerHTML = '<p class="p2-pdoffers__head">Offers for this product</p>' + list.slice(0, 3).map(function (o) {
      return '<div class="p2-pdoffer"><span class="p2-pdoffer__tag">' + esc(o.badge || 'OFFER') + '</span><div><b>' + esc(o.title || o.name) + '</b>' + (o.summary ? '<small>' + esc(o.summary) + '</small>' : '') + '</div>' + (o.code ? window.shPromoCodeHtml(o.code) : '<span class="p2-promo__auto">Auto-applied</span>') + '</div>';
    }).join('');
    el.hidden = false;
  }

  /* §05 PIN code checker — serviceability + estimated working days (never guaranteed) */
  var PIN_KEY = 'sh_delivery_pin';
  function pinChecker(p) {
    var host = document.getElementById('gwPdPinCheck');
    if (!host || host.getAttribute('data-p2')) return;
    host.setAttribute('data-p2', '1');
    var saved = '';
    try { saved = localStorage.getItem(PIN_KEY) || ''; } catch (e) {}
    host.innerHTML = '<label class="p2-pin__label" for="p2PinInput">Check delivery to your PIN code</label>' +
      '<form class="p2-pin__row" novalidate><input id="p2PinInput" class="p2-pin__input" inputmode="numeric" autocomplete="postal-code" maxlength="6" placeholder="Enter 6-digit PIN code" value="' + esc(saved) + '" aria-describedby="p2PinResult"><button type="submit" class="p2-pin__btn">Check</button></form>' +
      '<div id="p2PinResult" class="p2-pin__result" role="status" aria-live="polite"></div>';
    var form = host.querySelector('form'), inp = host.querySelector('input'), out = host.querySelector('.p2-pin__result');
    inp.addEventListener('input', function () { inp.value = inp.value.replace(/\D+/g, '').slice(0, 6); });
    form.addEventListener('submit', function (e) { e.preventDefault(); check(inp.value); });
    function check(pin) {
      pin = String(pin || '').replace(/\D+/g, '');
      if (!/^[1-9]\d{5}$/.test(pin)) { out.className = 'p2-pin__result is-bad'; out.textContent = 'Please enter a valid 6-digit Indian PIN code.'; return; }
      out.className = 'p2-pin__result'; out.textContent = 'Checking…';
      fetch(P + 'backend/courier/index.php?pincode=' + pin + '&weightGrams=300', { cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (d) {
        if (!d || !d.validPincode) { out.className = 'p2-pin__result is-bad'; out.textContent = (d && d.error) || 'We could not find this PIN code. Please check it.'; return; }
        var ok = (d.couriers || []).filter(function (c) { return c.permitted; });
        if (!ok.length) { out.className = 'p2-pin__result is-bad'; out.innerHTML = 'Sorry, delivery is not available to <b>' + esc(pin) + '</b> right now. Please <a href="https://wa.me/919487281913" target="_blank" rel="noopener">WhatsApp us</a>.'; return; }
        try { localStorage.setItem(PIN_KEY, pin); } catch (e2) {}
        var place = [d.detectedCity || d.detectedDistrict, d.detectedState].filter(Boolean).join(', ');
        out.className = 'p2-pin__result is-ok';
        out.innerHTML = '<b>✓ Delivery available' + (place ? ' to ' + esc(place) : '') + '</b>' +
          '<span>Estimated delivery: <b>4–7 working days</b> after dispatch. This is an estimate, not a guaranteed date.</span>' +
          '<span class="p2-pin__couriers">Courier options: ' + ok.map(function (c) { return esc(c.name); }).join(' · ') + '</span>' +
          '<span class="p2-pin__note">Shipping is calculated at checkout, where we check this PIN code again.</span>';
      }).catch(function () { out.className = 'p2-pin__result is-bad'; out.textContent = 'Could not check right now. Please try again.'; });
    }
    if (saved) check(saved);
  }

  /* §07 Complete Your Routine — bundles from live combo offers that include this product */
  function routine(p) {
    var sec = document.getElementById('gwPdRoutineSection'), host = document.getElementById('gwPdRoutine');
    if (!sec || !host) return;
    var b = (window.SH_BUNDLES || []).filter(function (x) { return x.items.some(function (i) { return i.id === p.id; }); })
      .map(function (x) { return { o: x, items: x.items.map(function (i) { return { p: byId(i.id), qty: i.qty }; }).filter(function (i) { return i.p && i.p.isActive !== false && !(Number(i.p.stock) <= 0 && i.p.stock != null); }) }; })
      .filter(function (x) { return x.items.length === x.o.items.length; })[0];
    if (!b) { sec.hidden = true; return; }
    host.innerHTML = '<div class="p2-rt"><p class="p2-rt__name">' + esc(b.o.name) + '</p><ul class="p2-rt__list">' + b.items.map(function (i, k) {
      var pr = priceOf(i.p);
      return '<li class="p2-rt__item"><label><input type="checkbox" checked data-k="' + k + '"' + (i.p.id === p.id ? ' data-self="1"' : '') + '>' +
        '<img src="' + esc(P + (i.p.frontImage || i.p.image)) + '" alt="" loading="lazy"><span class="p2-rt__pn">' + esc(i.p.name) + (i.qty > 1 ? ' × ' + i.qty : '') + (i.p.id === p.id ? ' <em>(this item)</em>' : '') + '</span><b>' + rupee(pr * i.qty) + '</b></label></li>';
    }).join('') + '</ul><div class="p2-rt__sum" aria-live="polite"></div><button type="button" class="p2-rt__add">Add selected products</button>' +
      (b.o.terms ? '<p class="p2-rt__terms">' + esc(b.o.terms) + '</p>' : '') + '</div>';
    var sum = host.querySelector('.p2-rt__sum');
    function calc() {
      var sel = [], sub = 0;
      host.querySelectorAll('input[type=checkbox]').forEach(function (c) { if (c.checked) { var i = b.items[+c.getAttribute('data-k')]; sel.push(i); sub += priceOf(i.p) * i.qty; } });
      var all = sel.length === b.items.length, disc = 0;
      if (all) {
        var v = Number(b.o.value) || 0;
        disc = b.o.discountType === 'fixed_price' ? sub - v : b.o.discountType === 'percent' ? sub * Math.min(100, v) / 100 : Math.min(v, sub);
        disc = Math.max(0, Math.round(disc * 100) / 100);
      }
      sum.innerHTML = '<div><span>Subtotal (' + sel.length + ' item' + (sel.length === 1 ? '' : 's') + ')</span><b>' + rupee(sub) + '</b></div>' +
        '<div class="p2-rt__disc"><span>Bundle discount</span><b>' + (disc > 0 ? '− ' + rupee(disc) : (all ? rupee(0) : 'Select all items to unlock')) + '</b></div>' +
        '<div class="p2-rt__total"><span>Effective total</span><b>' + rupee(sub - disc) + '</b></div>';
      host.querySelector('.p2-rt__add').disabled = !sel.length;
      return sel;
    }
    host.addEventListener('change', calc);
    host.querySelector('.p2-rt__add').addEventListener('click', function (e) {
      var sel = calc(), s = window.gloworaStore;
      if (!s || !s.addToCart) return;
      sel.forEach(function (i) { s.addToCart(i.p.id, i.qty, null, e.currentTarget); });
    });
    calc();
    sec.hidden = false;
  }

  /* ---------------- Reviews (product page section + write-a-review) ---------------- */
  function fmtDate(d) { try { return new Date(d + 'T00:00:00').toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' }); } catch (e) { return d; } }
  window.shReviewCard = function (r, opts) {
    opts = opts || {};
    var ph = (r.photos || []).map(function (u) { return '<a href="' + esc(P + u) + '" target="_blank" rel="noopener" class="p2-rv__ph"><img src="' + esc(P + u) + '" alt="Photo from ' + esc(r.name) + '" loading="lazy"></a>'; }).join('');
    return '<article class="p2-rv">' +
      '<header class="p2-rv__head">' + (r.rating ? stars(r.rating, 'sm') : '') + (r.title ? '<b class="p2-rv__title">' + esc(r.title) + '</b>' : '') + '</header>' +
      '<p class="p2-rv__text">' + esc(r.text) + '</p>' + (ph ? '<div class="p2-rv__photos">' + ph + '</div>' : '') +
      '<footer class="p2-rv__meta"><span class="p2-rv__name">' + esc(r.name) + '</span>' + (r.verified ? '<span class="p2-rv__ver">✓ Verified buyer</span>' : '') +
      (opts.showProduct && r.productId ? '<a class="p2-rv__prod" href="' + esc(pdUrl(r.productId, '#reviews')) + '">' + esc(r.product) + '</a>' : (opts.showProduct && r.product ? '<span class="p2-rv__prod">' + esc(r.product) + '</span>' : '')) +
      '<time>' + esc(fmtDate(r.date)) + '</time></footer>' +
      (r.reply ? '<div class="p2-rv__reply"><b>Reply from Shine &amp; Happy</b><p>' + esc(r.reply) + '</p></div>' : '') + '</article>';
  };

  function pdReviews(p) {
    var host = document.getElementById('gwPdReviews');
    if (!host || host.getAttribute('data-p2') === p.id) return;
    host.setAttribute('data-p2', p.id);
    var st = { sort: 'recent', photos: 0, verified: 0, page: 1 };
    host.innerHTML = '<div class="p2-rvs__head"><span class="p2-home__eyebrow">Customer reviews</span><h2 class="p2-rvs__title">What customers say about ' + esc(p.name) + '</h2></div><div class="p2-rvs"><div class="p2-rvs__summary"></div><div class="p2-rvs__main">' +
      '<div class="p2-rvs__bar"><div class="p2-rvs__filters" role="group" aria-label="Filter reviews">' +
      '<button type="button" class="p2-chip" data-f="photos" aria-pressed="false">With photos</button><button type="button" class="p2-chip" data-f="verified" aria-pressed="false">Verified buyers</button></div>' +
      '<label class="p2-rvs__sort">Sort <select><option value="recent">Most recent</option><option value="high">Highest rated</option><option value="low">Lowest rated</option></select></label></div>' +
      '<div class="p2-rvs__list" aria-live="polite"></div><nav class="p2-rvs__pager" aria-label="Review pages"></nav></div></div>';
    var sumEl = host.querySelector('.p2-rvs__summary'), list = host.querySelector('.p2-rvs__list'), pager = host.querySelector('.p2-rvs__pager');
    host.querySelector('select').addEventListener('change', function (e) { st.sort = e.target.value; st.page = 1; load(); });
    host.querySelectorAll('[data-f]').forEach(function (b) { b.addEventListener('click', function () { var f = b.getAttribute('data-f'); st[f] = st[f] ? 0 : 1; b.setAttribute('aria-pressed', st[f] ? 'true' : 'false'); st.page = 1; load(); }); });
    pager.addEventListener('click', function (e) { var b = e.target.closest('[data-pg]'); if (!b) return; st.page = +b.getAttribute('data-pg'); load(); host.scrollIntoView({ behavior: reduceMotion ? 'auto' : 'smooth', block: 'start' }); });
    function summary(s) {
      s = s || { count: 0, rated: 0, hist: {} };
      var h = '';
      for (var k = 5; k >= 1; k--) { var n = (s.hist || {})[k] || 0, pc = s.rated ? Math.round(n / s.rated * 100) : 0; h += '<div class="p2-hist__row"><span>' + k + ' ★</span><span class="p2-hist__bar"><i style="width:' + pc + '%"></i></span><span>' + n + '</span></div>'; }
      sumEl.innerHTML = (s.rated > 0 ? '<div class="p2-rvs__avg"><b>' + Number(s.avg).toFixed(1) + '</b><span>out of 5</span>' + stars(s.avg, 'lg') + '<small>Based on ' + s.rated + ' rating' + (s.rated > 1 ? 's' : '') + (s.count > s.rated ? ' · ' + s.count + ' reviews' : '') + '</small></div>'
        : '<div class="p2-rvs__avg p2-rvs__avg--none">' + stars(0, 'lg') + '<small>' + (s.count > 0 ? s.count + ' customer review' + (s.count > 1 ? 's' : '') + ' · no star ratings yet' : 'No reviews yet') + '</small></div>') +
        '<div class="p2-hist">' + h + '</div><button type="button" class="p2-rvs__write" id="write-review">✎ Write a review</button>';
      sumEl.querySelector('.p2-rvs__write').addEventListener('click', function () { openWrite(p); });
    }
    function load() {
      list.innerHTML = '<p class="p2-muted">Loading reviews…</p>';
      var q = 'api/reviews.php?productId=' + encodeURIComponent(p.id) + '&limit=6&page=' + st.page + '&sort=' + st.sort + (st.photos ? '&photos=1' : '') + (st.verified ? '&verified=1' : '');
      fetch(P + q, { cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (d) {
        summary(d.product);
        if (!d.reviews || !d.reviews.length) {
          list.innerHTML = (d.product && d.product.count) ? '<p class="p2-muted">No reviews match these filters.</p>' : '<div class="p2-rvs__empty"><p><b>Be the first to review ' + esc(p.name) + '</b></p><p class="p2-muted">Share your experience to help other customers choose.</p></div>';
          pager.innerHTML = ''; return;
        }
        list.innerHTML = d.reviews.map(function (r) { return window.shReviewCard(r); }).join('');
        var h = '';
        if (d.pages > 1) for (var k = 1; k <= d.pages; k++) h += '<button type="button" data-pg="' + k + '"' + (k === d.page ? ' aria-current="page" class="is-on"' : '') + '>' + k + '</button>';
        pager.innerHTML = h;
      }).catch(function () { list.innerHTML = '<p class="p2-muted">Reviews could not be loaded right now.</p>'; });
    }
    load();
    if (location.hash === '#write-review') setTimeout(function () { openWrite(p); }, 600);
    if (location.hash === '#reviews' || location.hash === '#write-review') setTimeout(function () { var t = document.getElementById('reviews'); if (t) t.scrollIntoView({ block: 'start' }); }, 400);
  }

  /* Write-a-review modal: 1–5 stars, optional title, text (Tamil or English), up to 5 photos (≤5 MB), consent */
  function openWrite(p) {
    var m = document.getElementById('p2WriteModal');
    if (m) m.remove();
    m = document.createElement('div');
    m.id = 'p2WriteModal'; m.className = 'p2-modal'; m.setAttribute('role', 'dialog'); m.setAttribute('aria-modal', 'true'); m.setAttribute('aria-labelledby', 'p2WriteTitle');
    m.innerHTML = '<div class="p2-modal__card"><button type="button" class="p2-modal__x" aria-label="Close">×</button>' +
      '<h3 id="p2WriteTitle">Write a review</h3><p class="p2-muted">' + esc(p.name) + '</p>' +
      '<form class="p2-wr" novalidate><fieldset class="p2-wr__stars"><legend>Your rating <span aria-hidden="true">*</span></legend>' +
      [1, 2, 3, 4, 5].map(function (n) { return '<label><input type="radio" name="rating" value="' + n + '"><span aria-hidden="true">★</span><span class="sr-only">' + n + ' star' + (n > 1 ? 's' : '') + '</span></label>'; }).join('') + '</fieldset>' +
      '<label class="p2-wr__f">Title <small>(optional)</small><input name="title" maxlength="100" placeholder="Sum it up in a few words"></label>' +
      '<label class="p2-wr__f">Your review <small>(Tamil or English, 10–1200 characters)</small><textarea name="text" rows="5" maxlength="1200" required></textarea></label>' +
      '<div class="p2-wr__f">Photos <small>(optional, up to 5 · JPG, PNG or WebP · max 5 MB each)</small><label class="p2-wr__pick">＋ Add photos<input type="file" accept="image/jpeg,image/png,image/webp" multiple hidden></label><div class="p2-wr__prev"></div></div>' +
      '<label class="p2-wr__consent" hidden><input type="checkbox" name="photoConsent" value="1"> I agree that my photos may be published with my review. Location data is removed automatically.</label>' +
      '<p class="p2-wr__msg" role="status" aria-live="polite"></p><button type="submit" class="p2-wr__submit">Submit review</button>' +
      '<p class="p2-muted p2-wr__note">Reviews are checked by our team before they appear.</p></form></div>';
    document.body.appendChild(m);
    var files = [], form = m.querySelector('form'), prev = m.querySelector('.p2-wr__prev'), msg = m.querySelector('.p2-wr__msg'), consent = m.querySelector('.p2-wr__consent');
    function close() { m.remove(); document.removeEventListener('keydown', onKey); }
    function onKey(e) { if (e.key === 'Escape') close(); }
    document.addEventListener('keydown', onKey);
    m.addEventListener('click', function (e) { if (e.target === m || e.target.closest('.p2-modal__x')) close(); });
    function paintPrev() {
      prev.innerHTML = files.map(function (f, k) { return '<span class="p2-wr__th"><img src="' + URL.createObjectURL(f) + '" alt=""><button type="button" data-rm="' + k + '" aria-label="Remove photo">×</button></span>'; }).join('');
      consent.hidden = !files.length;
    }
    prev.addEventListener('click', function (e) { var b = e.target.closest('[data-rm]'); if (b) { files.splice(+b.getAttribute('data-rm'), 1); paintPrev(); } });
    m.querySelector('input[type=file]').addEventListener('change', function (e) {
      Array.prototype.forEach.call(e.target.files, function (f) {
        if (files.length >= 5) { msg.textContent = 'You can add up to 5 photos.'; return; }
        if (!/^image\/(jpeg|png|webp)$/.test(f.type)) { msg.textContent = f.name + ': please use JPG, PNG or WebP.'; return; }
        if (f.size > 5 * 1024 * 1024) { msg.textContent = f.name + ' is larger than 5 MB.'; return; }
        files.push(f);
      });
      e.target.value = ''; paintPrev();
    });
    form.addEventListener('submit', function (e) {
      e.preventDefault();
      var fd = new FormData(form), rating = +fd.get('rating'), text = String(fd.get('text') || '').trim();
      if (!rating) { msg.textContent = 'Please choose a star rating.'; return; }
      if (text.length < 10) { msg.textContent = 'Please write at least 10 characters.'; return; }
      if (files.length && !fd.get('photoConsent')) { msg.textContent = 'Please tick the photo consent box.'; return; }
      fd.delete('photos[]');
      files.forEach(function (f) { fd.append('photos[]', f, f.name); });
      fd.append('productId', p.id);
      var btn = form.querySelector('.p2-wr__submit'); btn.disabled = true; msg.textContent = 'Sending…';
      fetch(P + 'api/reviews.php', { method: 'POST', body: fd, credentials: 'same-origin' }).then(function (r) { return r.json().then(function (d) { return { s: r.status, d: d }; }); }).then(function (x) {
        btn.disabled = false;
        if (x.s === 401) {
          msg.innerHTML = 'Please log in to share your experience. ';
          var lb = document.createElement('button'); lb.type = 'button'; lb.className = 'p2-link'; lb.textContent = 'Log in';
          lb.onclick = function () { close(); if (window.gloworaStore && window.gloworaStore.openAuthModal) window.gloworaStore.openAuthModal('mobile', 'Log in to write your review.'); };
          msg.appendChild(lb); return;
        }
        if (!x.d.success) { msg.textContent = x.d.error || 'Could not send your review.'; return; }
        form.innerHTML = '<p class="p2-wr__done">✓ ' + esc(x.d.message) + '</p>';
      }).catch(function () { btn.disabled = false; msg.textContent = 'Network error. Please try again.'; });
    });
    setTimeout(function () { var f = m.querySelector('input[name=rating]'); if (f) f.focus(); }, 30);
  }
  window.shOpenWriteReview = function (id) { var p = byId(id); if (p) openWrite(p); };

  function productPage() {
    var p = pdProduct(), pc = document.getElementById('gwPdPinCheck');
    if (!p || !pc || pc.getAttribute('data-p2')) return;
    pdRating(p); paintPdWelcome(); pdOffers(p); pinChecker(p); routine(p); pdReviews(p);
  }

  /* ---------------- Checkout: remembered PIN + cart offers ---------------- */
  function checkout() {
    var pin = document.getElementById('chkPincode');
    if (pin && !pin.value && !pin.__p2pin) {
      pin.__p2pin = 1;
      var saved = ''; try { saved = localStorage.getItem(PIN_KEY) || ''; } catch (e) {}
      if (/^\d{6}$/.test(saved)) { pin.value = saved; pin.dispatchEvent(new Event('input', { bubbles: true })); pin.dispatchEvent(new Event('change', { bubbles: true })); }
    }
    var box = document.getElementById('chkCouponEntry');
    var list = promos('cart');
    if (!box || !list.length || document.getElementById('p2CartOffers')) return;
    var wrap = document.createElement('div');
    wrap.id = 'p2CartOffers'; wrap.className = 'p2-cartoffers';
    wrap.innerHTML = '<p class="p2-cartoffers__head">Available offers</p>' + list.map(function (o) {
      return '<div class="p2-cartoffer"><div><b>' + esc(o.title || o.name) + '</b>' + (o.summary ? '<small>' + esc(o.summary) + '</small>' : '') + (o.minOrder ? '<small>Min. order ' + rupee(o.minOrder) + '</small>' : '') + '</div>' +
        (o.code ? '<span class="p2-cartoffer__act"><code>' + esc(o.code) + '</code><button type="button" data-p2-apply="' + esc(o.code) + '">Apply</button></span>' : '<span class="p2-promo__auto">Auto-applied</span>') + '</div>';
    }).join('');
    box.parentNode.insertBefore(wrap, box);
    wrap.addEventListener('click', function (e) {
      var b = e.target.closest('[data-p2-apply]'); if (!b) return;
      var inp = document.getElementById('chkCouponInput'), ap = document.getElementById('chkCouponApplyBtn');
      if (inp && ap) { inp.value = b.getAttribute('data-p2-apply'); ap.click(); }
    });
  }

  /* ---------------- New Launches (homepage + page) and Offers (homepage + offers page) ---------------- */
  function launchList() {
    return products().filter(function (p) { return p.isNewLaunch && p.isActive !== false; })
      .sort(function (a, b) { return (Number(a.launchOrder) || 999) - (Number(b.launchOrder) || 999) || String(b.launchStart || '').localeCompare(String(a.launchStart || '')); });
  }
  function launchSections() {
    var g = document.getElementById('p2NewGrid');
    if (g && !g.getAttribute('data-p2') && window.shProductCard) {
      g.setAttribute('data-p2', '1');
      var all = g.hasAttribute('data-all'), list = launchList();
      var sec = g.closest('section');
      if (!list.length) {
        if (all) { g.innerHTML = '<div class="p2-rvs__empty" style="grid-column:1/-1"><p><b>New launches are coming soon.</b></p><p class="p2-muted">Meanwhile, explore our <a href="' + P + 'category/best-sale.html">Best Sellers</a> and <a href="' + P + 'category/all-products.html">all products</a>.</p></div>'; }
        else if (sec) sec.hidden = true;
      } else {
        g.innerHTML = (all ? list : list.slice(0, 8)).map(function (p) { return window.shProductCard(p); }).join('');
        if (sec) sec.hidden = false;
        var more = sec && sec.querySelector('.p2-home__more'); if (more && !all) more.hidden = list.length <= 4;
      }
    }
    [['p2HomeOffers', 'home'], ['p2OffersPromos', 'offers']].forEach(function (x) {
      var el = document.getElementById(x[0]);
      if (!el || el.getAttribute('data-p2')) return;
      el.setAttribute('data-p2', '1');
      var list = promos(x[1]), sec = el.closest('section');
      if (!list.length) { if (sec) sec.hidden = true; return; }
      el.innerHTML = list.map(function (o) { return window.shPromoCard(o); }).join('');
      if (sec) sec.hidden = false;
    });
  }

  function start() {
    launchSections(); decorateCards(); announcementBar(); productPage(); checkout(); loadWelcome();
    var q = 0;
    new MutationObserver(function () { if (q) return; q = requestAnimationFrame(function () { q = 0; decorateCards(); productPage(); checkout(); }); }).observe(document.body, { childList: true, subtree: true });
    document.addEventListener('sh:pdp-rendered', productPage);
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { setTimeout(start, 50); });
  else setTimeout(start, 50);
})();
