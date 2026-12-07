/**
 * INDEX 2 — scroll-driven 3D scenes
 * 1. Complete the Collection: camera travels forward through a zigzag line of products.
 * 2. Why Shine & Happy: benefit cards orbit a floating product; scroll swings each to the front.
 */
(function () {
  'use strict';

  var COLLECTION = [
    { id: 'serum-alpha-arbutin', name: 'Alpha Arbutin Serum', cat: 'Spot-Fading Serum', img: 'image/redesign/1-alpha-serum.webp' },
    { id: 'facegel-red-wine', name: 'Red Wine Face Gel', cat: 'Anti-Aging Polyphenols', img: 'image/redesign/2-red-wine-gel.webp' },
    { id: 'soap-herbal-veppalai', name: 'Herbal Soap – Vetpalai', cat: 'Soothing Herbal Bar', img: 'image/redesign/3-vepali-soap.webp' },
    { id: 'oil-herbal-veppalai', name: 'Herbal Oil – Vetpalai', cat: 'Scalp & Skin Relief', img: 'image/redesign/4-vepali-oil.webp' },
    { id: 'soap-manjistha', name: 'Manjistha Soap', cat: 'Handmade Brightening Bar', img: 'image/redesign/5-manjistha-soap.webp' },
    { id: 'soap-kojic', name: 'Kojic Soap', cat: 'Dark Spot Care Bar', img: 'image/redesign/6-kojic-soap.webp' },
    { id: 'serum-niacinamide', name: 'Herbal Face Serum', cat: 'Niacinamide · Oil Control', img: 'image/redesign/7-niacinamide-serum.webp' },
    { id: 'cream-manjistha-day', name: 'Manjistha Day Cream', cat: 'Even-Tone Day Care', img: 'image/redesign/8-manjistha-cream.webp' },
    { id: 'soap-goat-milk-saffron', name: 'Goat Milk Saffron Soap', cat: 'Deep Moisture Bar', img: 'image/redesign/9-goat-milk-saffron-soap.webp' },
    { id: 'cream-kojic-night', name: 'Kojic Night Cream', cat: 'Overnight Brightening', img: 'image/redesign/10-kojic-night-cream.webp' },
    { id: 'serum-kumkumadi-oil', name: 'Kumkumadi Oil', cat: 'Saffron Radiance Elixir', img: 'image/redesign/11-kumkumadi-oil.webp' },
    { id: 'shampoo-rice-milk', name: 'Rice Milk Shampoo', cat: 'Strength & Shine', img: 'image/redesign/12-rice-milk-shampoo.webp' },
    { id: 'hair-natural-dye', name: 'Herbal Hair Dye', cat: 'Natural Colour Care', img: 'image/redesign/13-hair-dye.webp' },
    { id: 'lipbalm-beetroot', name: 'Beetroot Lip Balm', cat: 'Natural Tint & Care', img: 'image/redesign/14-beetroot-lipbalm.webp' }
  ];


  function clamp(v, a, b) { return Math.max(a, Math.min(b, v)); }
  function lerp(a, b, t) { return a + (b - a) * t; }
  function esc(v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
  function catalog() { return window.SHINE_PRODUCTS || window.GLOWORA_PRODUCTS || []; }
  function findProduct(id) { return catalog().find(function (p) { return p.id === id; }); }
  function money(n) { n = Number(n || 0); return '₹' + (n % 1 ? n.toFixed(2) : n.toFixed(0)); }
  function sectionProgress(el) {
    if (window.__i2Force && el.id in window.__i2Force) return window.__i2Force[el.id]; // preview/testing hook
    var r = el.getBoundingClientRect();
    var total = el.offsetHeight - window.innerHeight;
    return total > 0 ? clamp(-r.top / total, 0, 1) : 0;
  }
  function getLenis() { return (window.greenlakeApp && window.greenlakeApp.lenis) || null; }
  // When the page already has Lenis smooth-scroll, follow it closely (no double smoothing = no lag)
  function ease() { return getLenis() ? 0.45 : 0.16; }
  function scrollToProgress(el, t) {
    var top = el.getBoundingClientRect().top + window.scrollY;
    var y = top + t * (el.offsetHeight - window.innerHeight) + 2;
    var L = getLenis();
    if (L) L.scrollTo(y, { duration: 1 });
    else window.scrollTo({ top: y, behavior: 'smooth' });
  }
  var isMobile = function () { return window.innerWidth < 760; };

  /* ======================================================================
     1. COMPLETE THE COLLECTION
     ====================================================================== */
  function initCollection() {
    var sec = document.getElementById('cxSection');
    if (!sec) return null;
    var world = sec.querySelector('.cx__world');
    var N = COLLECTION.length;
    sec.style.height = (N * 42 + 100) + 'vh';

    var items = COLLECTION.map(function (p, i) {
      var el = document.createElement('div');
      el.className = 'cx__item';
      el.innerHTML = '<span class="tagn">' + String(i + 1).padStart(2, '0') + ' · ' + esc(p.cat) + '</span>' +
        '<span class="glow"></span><img src="' + p.img + '" alt="' + esc(p.name) + '" loading="lazy" /><img class="refl" src="' + p.img + '" alt="" aria-hidden="true" loading="lazy" />';
      el.addEventListener('click', function () { scrollToProgress(sec, N > 1 ? i / (N - 1) : 0); });
      world.appendChild(el);
      return el;
    });

    var nameEl = sec.querySelector('[data-cx-name]');
    var catEl = sec.querySelector('[data-cx-cat]');
    var priceEl = sec.querySelector('[data-cx-price]');
    var countEl = sec.querySelector('[data-cx-count]');
    var barEl = sec.querySelector('[data-cx-bar]');
    var infoEl = sec.querySelector('.cx__info');
    var viewEl = sec.querySelector('[data-cx-view]');
    var addBtn = sec.querySelector('[data-cx-add]');
    var focus = -1;

    function setFocus(i) {
      if (i === focus) return;
      focus = i;
      var p = COLLECTION[i];
      var prod = findProduct(p.id) || {};
      var now = prod.livePrice || prod.offerPrice || prod.salePrice || prod.price || 0;
      var mrp = prod.mrp || prod.regularPrice || 0;
      var badge = prod.offer && prod.offer.badge ? prod.offer.badge : '';
      nameEl.textContent = prod.name || p.name;
      catEl.textContent = p.cat;
      priceEl.innerHTML = (now ? money(now) : '') + (mrp > now ? '<s>' + money(mrp) + '</s>' : '') + (badge ? '<em>' + esc(badge) + '</em>' : '');
      countEl.innerHTML = String(i + 1).padStart(2, '0') + '<small> / ' + String(N).padStart(2, '0') + '</small>';
      viewEl.href = 'product/product-detail.html?id=' + encodeURIComponent(p.id);
      addBtn.setAttribute('data-id', p.id);
      addBtn.classList.remove('is-added');
      addBtn.querySelector('span').textContent = 'Add to Cart';
      infoEl.classList.remove('cx__swap'); void infoEl.offsetWidth; infoEl.classList.add('cx__swap');
      items.forEach(function (el, k) { el.classList.toggle('is-focus', k === i); });
    }

    addBtn.addEventListener('click', function () {
      var id = addBtn.getAttribute('data-id');
      var p = COLLECTION.find(function (x) { return x.id === id; });
      if (window.gloworaStore && typeof window.gloworaStore.addToCart === 'function') {
        window.gloworaStore.addToCart(id, 1, p ? p.img : null, addBtn);
      }
      addBtn.classList.add('is-added');
      addBtn.querySelector('span').textContent = 'Added ✓';
    });

    var headEl = sec.querySelector('.cx__head');
    var panelEl = sec.querySelector('.cx__panel');
    var stickyEl = sec.querySelector('.cx__sticky');
    var smoothP = null;
    // "hold" curve: each product rests in the centre for part of its scroll range
    function hold(raw) {
      var i = Math.floor(raw), f = raw - i;
      var g = clamp((f - 0.3) / 0.4, 0, 1);
      return i + g * g * (3 - 2 * g);
    }
    function fitWorld() {
      var sr = stickyEl.getBoundingClientRect();
      var top = headEl.getBoundingClientRect().bottom - sr.top + 18;
      var bottom = panelEl.getBoundingClientRect().top - sr.top - 14;
      var avail = Math.max(120, bottom - top);
      var PH = isMobile() ? 340 : 480;            // product height in px at scale 1 (above floor line)
      var sc = clamp((avail * 0.8) / PH, 0.35, 1.05);
      var floorY = top + (avail - PH * sc) / 2 + PH * sc;
      return { sc: sc, y: floorY };
    }
    var fit = null, lastP = null;
    window.addEventListener('resize', function () { fit = null; lastP = null; });

    function render() {
      var t = sectionProgress(sec);
      var target = hold(t * (N - 1) + 0.0001);
      target = clamp(target, 0, N - 1);
      if (smoothP === null || Math.abs(target - smoothP) > 3) smoothP = target;
      smoothP += (target - smoothP) * ease();
      if (Math.abs(target - smoothP) < 0.0005) smoothP = target;
      var p = smoothP;
      if (fit && p === lastP) return p;   // idle: nothing to redraw
      lastP = p;
      if (!fit) fit = fitWorld();
      world.style.top = fit.y.toFixed(1) + 'px';
      var S = isMobile() ? 120 : 300;
      var D = isMobile() ? 700 : 900;
      var i0 = Math.floor(p), i1 = Math.min(N - 1, i0 + 1), f = p - i0;
      var side = function (i) { return i % 2 ? 1 : -1; };
      var camX = lerp(side(i0) * S, side(i1) * S, f * f * (3 - 2 * f));
      var yaw = (camX / S) * -7;
      world.style.transform = 'scale3d(' + fit.sc + ',' + fit.sc + ',' + fit.sc + ') translateX(' + (-camX).toFixed(1) + 'px) rotateY(' + yaw.toFixed(2) + 'deg)';

      items.forEach(function (el, i) {
        var d = i - p;
        var X = side(i) * S, Y = 0, Z = -d * D, rz = 0, op, blur;
        if (d < -0.3) {
          var k = (-d - 0.3) / 0.7;
          X += side(i) * k * 520;
          Y += k * 160;
          Z = Math.min(k * 260, 400);
          rz = side(i) * k * 24;
          op = clamp(1 - k * 1.7, 0, 1);
          blur = Math.min(8, k * 10);
        } else {
          var dd = Math.max(0, d);
          op = clamp(1.05 - dd * 0.16, 0.18, 1);
          blur = dd < 0.15 ? 0 : Math.min(5, Math.round(dd * 2.5));
        }
        var ry = -(X - camX) * 0.035;
        el.style.transform = 'translate3d(' + X + 'px,' + Y + 'px,' + Z + 'px) rotateY(' + ry + 'deg) rotateZ(' + rz + 'deg)';
        el.style.opacity = op.toFixed(3);
        var fs = blur > 0.5 ? 'blur(' + Math.round(blur) + 'px)' : 'none';
        if (el._fs !== fs) { el.style.filter = fs; el._fs = fs; }
        el.style.zIndex = String(1000 - Math.round(d * 10));
        el.style.visibility = (d > 5 || op <= 0.01) ? 'hidden' : 'visible';
      });
      barEl.style.width = (t * 100).toFixed(1) + '%';
      setFocus(clamp(Math.round(p), 0, N - 1));
      return p;
    }

    /* drifting light particles */
    var cv = sec.querySelector('.cx__canvas');
    var ctx = cv.getContext('2d');
    var parts = [];
    function sizeCanvas() {
      var dpr = Math.min(window.devicePixelRatio || 1, 2);
      cv.width = cv.clientWidth * dpr; cv.height = cv.clientHeight * dpr;
      ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
    }
    for (var k = 0; k < 40; k++) {
      parts.push({ x: Math.random(), y: Math.random(), z: Math.random(), r: Math.random() * 1.8 + 0.4, s: Math.random() * 0.0006 + 0.0002, gold: Math.random() < 0.55, ph: Math.random() * 6.28 });
    }
    function drawParticles(camP, time) {
      var w = cv.clientWidth, h = cv.clientHeight;
      ctx.clearRect(0, 0, w, h);
      ctx.globalAlpha = 1;
      parts.forEach(function (q) {
        q.y -= q.s * (0.6 + q.z);
        if (q.y < -0.05) { q.y = 1.05; q.x = Math.random(); }
        var px = ((q.x + camP * 0.04 * (q.z - 0.5)) % 1 + 1) % 1 * w + Math.sin(time / 1600 + q.ph) * 12;
        var py = q.y * h;
        var a = 0.25 + 0.55 * (0.5 + 0.5 * Math.sin(time / 700 + q.ph));
        ctx.globalAlpha = a * 0.35;
        ctx.fillStyle = q.gold ? '#f3d27a' : '#8fd6b2';
        ctx.beginPath(); ctx.arc(px, py, q.r * 3.2, 0, 6.283); ctx.fill();
        ctx.globalAlpha = a;
        ctx.beginPath(); ctx.arc(px, py, q.r, 0, 6.283); ctx.fill();
      });
    }
    sizeCanvas();
    window.addEventListener('resize', sizeCanvas);

    var camP = 0;
    return {
      el: sec,
      frame: function (time) {
        camP = render();
        drawParticles(camP, time);
      }
    };
  }

  /* ======================================================================
     2. WHY SHINE & HAPPY — 3D ORBIT
     ====================================================================== */
  function initOrbit() {
    var sec = document.getElementById('wySection');
    if (!sec) return null;
    var REVIEWS = (window.SH_REVIEWS || []).slice();
    if (!REVIEWS.length) return null;
    var sticky = sec.querySelector('.wy__sticky');
    var stage = sec.querySelector('.wy__stage');
    var head = sec.querySelector('.wy__head');
    var dotsWrap = sec.querySelector('.wy__dots');
    var countEl = sec.querySelector('[data-wy-count]');
    var video = sec.querySelector('.wy__video');
    var orbA = sec.querySelector('[data-wy-orb-a]');
    var orbB = sec.querySelector('[data-wy-orb-b]');
    var M = REVIEWS.length;
    var STEP = 0.7;            // angle (rad) between neighbouring cards on the ring
    var SCROLL_N = Math.min(4, M);  // only the first 4 reviews are driven by page scroll
    var manual = null, lastRaw = null, pickRaw = null;  // index picked by click (arrows, side cards, dots)
    function pick(i) { manual = clamp(i, 0, M - 1); pickRaw = sectionProgress(sec); }
    sec.style.height = (SCROLL_N * 28 + 100) + 'vh';

    var cards = REVIEWS.map(function (r, i) {
      var el = document.createElement('article');
      el.className = 'wy__card';
      var initial = (String(r.name || 'V').match(/[A-Za-z]/) || ['V'])[0];
      el.innerHTML = '<span class="qm" aria-hidden="true">&ldquo;</span>' +
        '<div class="st" aria-label="5 out of 5 stars">&#9733;&#9733;&#9733;&#9733;&#9733;<small>Verified</small></div>' +
        '<p>' + esc(r.quote) + '</p>' +
        '<div class="who"><span class="av">' + esc(initial) + '</span><div><b>' + esc(r.name) + '</b><span>Verified Customer</span></div>' +
        '<span class="pr"><img src="' + encodeURI(r.img) + '" alt="" loading="lazy" />' + esc(r.product) + '</span></div>';
      el.addEventListener('click', function () { pick(i); });
      stage.appendChild(el);
      return el;
    });
    var dots = REVIEWS.map(function (r, i) {
      var d = document.createElement('button');
      d.type = 'button';
      d.setAttribute('aria-label', 'Review ' + (i + 1));
      d.addEventListener('click', function () { pick(i); });
      dotsWrap.appendChild(d);
      return d;
    });

    /* background video: always muted, plays only while visible */
    if (video) {
      video.muted = true; video.defaultMuted = true; video.volume = 0;
      var tryPlay = function () { var pr = video.play(); if (pr && pr.catch) pr.catch(function () {}); };
      if ('IntersectionObserver' in window) {
        new IntersectionObserver(function (en) { en.forEach(function (e) { if (e.isIntersecting) tryPlay(); else video.pause(); }); }, { threshold: 0.05 }).observe(sticky);
      } else tryPlay();
    }

    /* centre orb crossfade */
    var orbShown = null, useA = true;
    function setOrb(src) {
      if (src === orbShown) return;
      orbShown = src;
      var next = useA ? orbA : orbB, prev = useA ? orbB : orbA;
      useA = !useA;
      next.onload = function () { next.classList.add('is-on'); prev.classList.remove('is-on'); };
      next.src = encodeURI(src);
      if (next.complete) { next.classList.add('is-on'); prev.classList.remove('is-on'); }
    }

    /* layout fitted to the screen height */
    var L = null;
    function layout() {
      var sr = sticky.getBoundingClientRect();
      var vw = sr.width, vh = sr.height;
      var mob = vw < 760;
      var top = head.getBoundingClientRect().bottom - sr.top + 16;
      var cw = Math.min(mob ? vw - 48 : 460, vw - 40);
      var cardH = cards[0].offsetHeight || 230;
      var free = vh - top - 24 - cardH - 78; // keep room for the arrows under the card (all screens)
      var orb = clamp(free - 30, 110, mob ? 170 : 220);
      var stageY = top + orb + 22;
      sticky.style.setProperty('--cw', cw + 'px');
      sticky.style.setProperty('--orb', orb + 'px');
      sticky.style.setProperty('--r1', Math.round(orb * 2.3) + 'px');
      sticky.style.setProperty('--r2', Math.round(orb * 1.6) + 'px');
      stage.style.top = stageY + 'px';
      cardH = cards[0].offsetHeight || cardH;
      L = { mob: mob, cw: cw, side: vw >= cw * 3 + 140, R: mob ? vw * 0.9 : Math.min(620, vw * 0.42), cardY: Math.min(16, vh - stageY - cardH - 88) };
    }
    window.addEventListener('resize', function () { L = null; });

    var mx = 0, my = 0, tx = 0, ty = 0, front = -1, smooth = null;
    sec.addEventListener('mousemove', function (e) {
      mx = (e.clientX / window.innerWidth - 0.5) * 2;
      my = (e.clientY / window.innerHeight - 0.5) * 2;
    });
    sec.addEventListener('mouseleave', function () { mx = 0; my = 0; });
    var prevBtn = sec.querySelector('[data-wy-prev]'), nextBtn = sec.querySelector('[data-wy-next]');
    if (prevBtn) prevBtn.addEventListener('click', function () { pick((front < 0 ? 0 : front) - 1); });
    if (nextBtn) nextBtn.addEventListener('click', function () { pick((front < 0 ? 0 : front) + 1); });
    document.addEventListener('keydown', function (e) {
      if (e.key !== 'ArrowLeft' && e.key !== 'ArrowRight') return;
      var r = sticky.getBoundingClientRect();
      if (r.top > 10 || r.bottom < window.innerHeight - 10) return;
      pick((front < 0 ? 0 : front) + (e.key === 'ArrowRight' ? 1 : -1));
    });

    function hold(raw) {
      var i = Math.floor(raw), f = raw - i;
      var g = clamp((f - 0.25) / 0.5, 0, 1);
      return i + g * g * (3 - 2 * g);
    }

    return {
      el: sec,
      frame: function () {
        if (!L) layout();
        var raw = sectionProgress(sec);
        // a clicked review stays until the user really scrolls on (not tiny smooth-scroll drift)
        if (manual !== null && pickRaw !== null && Math.abs(raw - pickRaw) > 0.06) { manual = null; pickRaw = null; }
        lastRaw = raw;
        var target = manual !== null ? manual : clamp(hold(raw * (SCROLL_N - 1) + 0.0001), 0, SCROLL_N - 1);
        if (smooth === null || (manual === null && Math.abs(target - smooth) > 3)) smooth = target;
        smooth += (target - smooth) * ease();
        if (Math.abs(target - smooth) < 0.0005) smooth = target;
        var q = smooth;
        tx = lerp(tx, mx, 0.07); ty = lerp(ty, my, 0.07);
        // skip work when nothing moved since the last frame
        var sig = q.toFixed(4) + '|' + tx.toFixed(3) + '|' + ty.toFixed(3);
        if (sig === this._sig && L) return;
        this._sig = sig;
        stage.style.transform = 'rotateX(' + (-ty * 4).toFixed(2) + 'deg) rotateY(' + (tx * 7).toFixed(2) + 'deg)';

        cards.forEach(function (el, i) {
          var d = i - q;
          if (Math.abs(d) > 2.6) { if (el._vis !== 0) { el.style.visibility = 'hidden'; el._vis = 0; } return; }
          if (el._vis !== 1) { el.style.visibility = 'visible'; el._vis = 1; }
          var a = d * STEP;
          // cards sit side by side in a straight row (no overlap): one card width + gap apart
          var x = L.mob ? Math.round(d) * L.R : d * (L.cw + 36);
          var z = L.mob ? (Math.cos(a) - 1) * L.R * 0.9 : -Math.abs(d) * 90;
          var k = Math.min(1, Math.abs(d));
          var ad = Math.abs(d); var op = ad <= 1 ? 1 - ad * 0.5 : clamp(0.5 - (ad - 1) * 0.5, 0, 1);
          if (!L.mob && !L.side) op = clamp(1 - ad * 1.6, 0, 1); // narrow laptops: only the front card, never cut at the edges
          el.style.transform = 'translate3d(' + x.toFixed(1) + 'px,' + (L.cardY - (L.mob ? Math.abs(d) * 18 : 0)).toFixed(1) + 'px,' + z.toFixed(1) + 'px) rotateY(' + (-a * (L.mob ? 40 : 8)).toFixed(1) + 'deg) scale(' + (1 - k * 0.06).toFixed(3) + ')';
          el.style.opacity = op.toFixed(3);
          el.style.zIndex = String(100 - Math.round(Math.abs(d) * 10));
        });

        var f = clamp(Math.round(q), 0, M - 1);
        if (f !== front) {
          front = f;
          cards.forEach(function (el, i) { el.classList.toggle('is-front', i === f); });
          dots.forEach(function (d, i) { d.classList.toggle('is-on', i === f); });
          if (prevBtn) prevBtn.disabled = f === 0;
          if (nextBtn) nextBtn.disabled = f === M - 1;
          countEl.innerHTML = '<b>' + String(f + 1).padStart(2, '0') + '</b> / ' + String(M).padStart(2, '0');
          setOrb(REVIEWS[f].img);
        }
      }
    };
  }

  function boot() {
    var scenes = [initCollection(), initOrbit()].filter(Boolean);
    function inView(el) { var r = el.getBoundingClientRect(); return r.bottom > -200 && r.top < window.innerHeight + 200; }
    function loop(time) {
      scenes.forEach(function (s) { if (inView(s.el)) s.frame(time); });
      requestAnimationFrame(loop);
    }
    scenes.forEach(function (s) { s.frame(0); });
    requestAnimationFrame(loop);
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot);
  else boot();
})();
