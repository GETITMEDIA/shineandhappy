/**
 * ============================================================================
 * SKIN INSIGHTS SECTION CONTROLLER
 * - Scroll-triggered entrance reveal
 * - Face concern hotspots + matching face effect, one at a time in a loop
 * - "Try Now" skin quiz: name, age, concern -> solution + product -> redirect
 * ============================================================================
 */
(function () {
  var CONCERNS = [
    { slug: 'oil-control-acne', name: 'Oil Control & Acne', icon: '💧', color: '#e07a5f',
      solution: 'Your skin is producing extra oil that blocks pores and causes breakouts. Gentle deep-cleansing with charcoal and niacinamide controls oil and calms pimples without drying your skin.',
      tips: ['Wash your face twice a day — never scrub hard', 'Do not touch or squeeze pimples', 'Use an oil-free, light moisturiser'] },
    { slug: 'tan-removal-sun-protection', name: 'Tan Removal & Sun Shield', icon: '☀️', color: '#e9a23b',
      solution: 'Sun exposure has darkened your skin tone unevenly. Natural de-tan care lifts the tan layer and brightens, while daily protection stops new tan from forming.',
      tips: ['Apply sun protection 15 minutes before going out', 'Use a de-tan pack 2–3 times a week', 'Cover your face and arms in strong sun'] },
    { slug: 'anti-aging-wrinkles', name: 'Anti-Aging & Fine Lines', icon: '✨', color: '#8b6fd6',
      solution: 'Fine lines appear when skin loses moisture and collagen. Antioxidant-rich serums and night care plump the skin and soften lines around the eyes and mouth.',
      tips: ['Apply serum at night on clean skin', 'Massage upwards — never pull the skin down', 'Drink enough water and sleep 7–8 hours'] },
    { slug: 'pigmentation-dark-spots', name: 'Pigmentation & Dark Spots', icon: '🌗', color: '#b5651d',
      solution: 'Extra melanin has collected into dark patches and spots. Kojic, alpha-arbutin and Kumkumadi care fade spots gradually and give an even, glowing tone.',
      tips: ['Be regular — spots fade in 4–8 weeks', 'Always protect from sun during the day', 'Do not pick at marks or scars'] },
    { slug: 'skin-allergies-sensitive-care', name: 'Sensitive Skin & Allergies', icon: '🛡️', color: '#2f9e72',
      solution: 'Your skin reacts easily with redness, itching or rashes. Mild, fragrance-gentle, artisanal care soothes irritation and strengthens the skin barrier.',
      tips: ['Patch-test any new product on your arm first', 'Use lukewarm water, not hot', 'Avoid harsh scrubs and strong perfumes'] },
    { slug: 'hair-fall-growth-scalp', name: 'Hair Fall, Dandruff & Scalp Care', icon: '🌿', color: '#1f6b4f',
      solution: 'Hair fall and dandruff usually start with a weak, dry or flaky scalp. Herbal hair oils nourish the roots, and a gentle herbal shampoo washes away flakes without drying the scalp — reducing breakage and supporting new hair growth.',
      tips: ['Oil and massage the scalp 2–3 times a week', 'Wash with a mild herbal shampoo to keep dandruff away', 'Use a wide-tooth comb on wet hair', 'Eat protein and iron-rich food'] }
  ];

  function ageNote(age) {
    if (age < 18) return 'At your age, keep the routine gentle and simple.';
    if (age < 26) return 'In your 20s, a steady daily routine prevents problems later.';
    if (age < 36) return 'From late 20s, skin repair slows — consistent night care helps most.';
    if (age < 50) return 'After 35, skin needs extra nourishment and moisture every day.';
    return 'Mature skin needs rich, gentle nourishment and daily moisture.';
  }

  function esc(v) {
    return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function getProducts() {
    return window.SHINE_PRODUCTS || window.GLOWORA_PRODUCTS || [];
  }

  function productsFor(slug) {
    var data = (window.SHINE_CONCERNS_DATA || []).find(function (c) { return c.slug === slug; });
    var all = getProducts();
    var list = [];
    (data && data.productIds ? data.productIds : []).forEach(function (id) {
      var p = all.find(function (x) { return x.id === id; });
      if (p && list.indexOf(p) === -1) list.push(p);
    });
    if (!list.length) {
      list = all.filter(function (p) { return (p.concerns || []).join(' ').indexOf(slug.split('-')[0]) !== -1; });
    }
    return list;
  }

  function priceOf(p) {
    var now = Number(p.livePrice || p.offerPrice || p.salePrice || p.price || 0);
    var mrp = Number(p.mrp || p.regularPrice || 0);
    return { now: now, mrp: mrp > now ? mrp : 0 };
  }

  function productUrl(p) {
    return 'product/product-detail.html?id=' + encodeURIComponent(p.id);
  }

  /* ---------------- Quiz popup ---------------- */
  var quiz = null;
  var state = { name: '', age: 0, concern: -1 };
  var redirectTimer = null;

  function buildQuiz() {
    if (quiz) return quiz;
    quiz = document.createElement('div');
    quiz.className = 'sxq';
    quiz.setAttribute('role', 'dialog');
    quiz.setAttribute('aria-modal', 'true');
    quiz.setAttribute('aria-label', 'Skin Insights quiz');
    // Let the mouse wheel scroll inside the popup (the site's Lenis smooth-scroll would otherwise capture it)
    quiz.setAttribute('data-lenis-prevent', '');
    quiz.innerHTML =
      '<div class="sxq__box">' +
        '<div class="sxq__head"><span class="sxq__aur" aria-hidden="true"></span><span class="sxq__spk" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i></span>' +
          '<button type="button" class="sxq__close" aria-label="Close">&#10005;</button>' +
          '<div class="sxq__hrow"><span class="sxq__face" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8V6a2 2 0 0 1 2-2h2M16 4h2a2 2 0 0 1 2 2v2M20 16v2a2 2 0 0 1-2 2h-2M8 20H6a2 2 0 0 1-2-2v-2"/><circle cx="12" cy="11" r="3.6"/><path d="M10.6 12.6c.4.4.9.6 1.4.6s1-.2 1.4-.6"/></svg></span>' +
          '<div><small>SKIN FINDER</small><h3 data-q-title>Let&rsquo;s know your skin</h3><p data-q-sub>3 quick steps &middot; 30 seconds</p></div></div>' +
          '<ol class="sxq__track" aria-hidden="true"><li data-q-dot="1"><b>1</b><span>You</span></li><li data-q-dot="2"><b>2</b><span>Concern</span></li><li data-q-dot="3"><b>3</b><span>Result</span></li><i class="sxq__trackfill" data-q-bar></i></ol></div>' +
        '<div class="sxq__body">' +
          '<div class="sxq__step is-on" data-q-step="1">' +
            '<div class="sxq__fld sxq__in" style="--n:0"><span class="sxq__fi" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="12" cy="8" r="4"/><path d="M4 21v-1a6 6 0 0 1 6-6h4a6 6 0 0 1 6 6v1"/></svg></span><input id="sxqName" type="text" maxlength="40" placeholder=" " autocomplete="given-name" /><label for="sxqName">Your name</label></div>' +
            '<div class="sxq__fld sxq__in" style="--n:1"><span class="sxq__fi" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><rect x="3" y="5" width="18" height="16" rx="3"/><path d="M3 10h18M8 3v4M16 3v4"/></svg></span><input id="sxqAge" type="number" min="10" max="90" inputmode="numeric" placeholder=" " /><label for="sxqAge">Your age</label></div>' +
            '<div class="sxq__ages sxq__in" style="--n:2"><button type="button" data-q-age="17">Under 20</button><button type="button" data-q-age="25">20s</button><button type="button" data-q-age="35">30s</button><button type="button" data-q-age="45">40+</button></div>' +
            '<div class="sxq__err" data-q-err1></div>' +
            '<button type="button" class="sxq__btn sxq__in" style="--n:3" data-q-next><span>Next</span><i aria-hidden="true">&rarr;</i></button>' +
          '</div>' +
          '<div class="sxq__step" data-q-step="2">' +
            '<label>Which problem do you want to solve?</label>' +
            '<div class="sxq__grid">' + CONCERNS.map(function (c, i) {
              return '<button type="button" class="sxq__opt sxq__in" style="--c:' + c.color + ';--n:' + i + '" data-q-opt="' + i + '"><span>' + c.icon + '</span><b>' + esc(c.name) + '</b></button>';
            }).join('') + '</div>' +
            '<div class="sxq__err" data-q-err2></div>' +
            '<button type="button" class="sxq__btn" data-q-analyse><span>Get my solution</span><i aria-hidden="true">&rarr;</i></button>' +
            '<button type="button" class="sxq__btn sxq__btn--ghost" data-q-back>&larr; Back</button>' +
          '</div>' +
          '<div class="sxq__step" data-q-step="3"><div class="sxq__scan"><div class="ring"></div><b>Analysing your skin&hellip;</b><small>Matching the best natural products for you</small></div></div>' +
          '<div class="sxq__step sxq__res" data-q-step="4"></div>' +
        '</div>' +
      '</div>';
    document.body.appendChild(quiz);

    quiz.addEventListener('click', function (e) {
      if (e.target === quiz || e.target.closest('.sxq__close')) closeQuiz();
      var opt = e.target.closest('[data-q-opt]');
      if (opt) {
        state.concern = parseInt(opt.getAttribute('data-q-opt'), 10);
        quiz.querySelectorAll('[data-q-opt]').forEach(function (b) { b.classList.toggle('is-sel', b === opt); });
        quiz.querySelector('[data-q-err2]').textContent = '';
      }
      var ageBtn = e.target.closest('[data-q-age]');
      if (ageBtn) {
        quiz.querySelector('#sxqAge').value = ageBtn.getAttribute('data-q-age');
        quiz.querySelectorAll('[data-q-age]').forEach(function (b) { b.classList.toggle('is-sel', b === ageBtn); });
      }
      if (e.target.closest('[data-q-next]')) stepOne();
      if (e.target.closest('[data-q-back]')) go(1);
      if (e.target.closest('[data-q-analyse]')) analyse();
      if (e.target.closest('[data-q-stay]')) { clearTimeout(redirectTimer); clearInterval(redirectTimer); var c = quiz.querySelector('.sxq__count'); if (c) c.textContent = 'Auto-redirect stopped.'; }
      if (e.target.closest('[data-q-restart]')) { clearInterval(redirectTimer); go(1); }
    });
    quiz.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') closeQuiz();
      if (e.key === 'Enter' && quiz.querySelector('[data-q-step="1"]').classList.contains('is-on')) stepOne();
    });
    return quiz;
  }

  function go(n) {
    quiz.querySelectorAll('[data-q-step]').forEach(function (s) { s.classList.toggle('is-on', s.getAttribute('data-q-step') === String(n)); });
    var lvl = n >= 3 ? 3 : n;
    quiz.querySelector('[data-q-bar]').style.width = ({ 1: '0%', 2: '50%', 3: '100%' })[lvl];
    quiz.querySelectorAll('[data-q-dot]').forEach(function (d) {
      var k = parseInt(d.getAttribute('data-q-dot'), 10);
      d.classList.toggle('is-done', k < lvl || n === 4);
      d.classList.toggle('is-on', k === lvl);
    });
    var t = quiz.querySelector('[data-q-title]'), sub = quiz.querySelector('[data-q-sub]');
    if (n === 1) { t.innerHTML = 'Let&rsquo;s know your skin'; sub.innerHTML = '3 quick steps &middot; 30 seconds'; }
    if (n === 2) { t.textContent = 'Hi ' + state.name + '! 👋'; sub.textContent = 'Choose your main concern'; }
    if (n === 3) { t.textContent = 'Almost there…'; sub.textContent = 'Creating your personal solution'; }
    if (n === 4) { t.textContent = 'Your Personalised Routine'; sub.textContent = 'Made for ' + state.name + ', age ' + state.age; }
  }

  function stepOne() {
    var name = quiz.querySelector('#sxqName').value.trim();
    var age = parseInt(quiz.querySelector('#sxqAge').value, 10);
    var err = quiz.querySelector('[data-q-err1]');
    if (name.length < 2) { err.textContent = 'Please enter your name.'; return; }
    if (!(age >= 10 && age <= 90)) { err.textContent = 'Please enter a valid age (10–90).'; return; }
    err.textContent = '';
    state.name = name; state.age = age;
    go(2);
  }

  function analyse() {
    if (state.concern < 0) { quiz.querySelector('[data-q-err2]').textContent = 'Please choose one concern.'; return; }
    go(3);
    setTimeout(showResult, 1600);
  }

  function showResult() {
    var c = CONCERNS[state.concern];
    var list = productsFor(c.slug);
    var top = list[0];
    var html = '<h4 class="sxq__reshd" tabindex="-1">' + esc(state.name) + ', here&rsquo;s your routine for ' + esc(c.name) + '</h4>' +
      '<p>' + esc(c.solution) + ' ' + esc(ageNote(state.age)) + '</p>' +
      // Final report §07: primary CTA right after the summary (sticky at the bottom on mobile)
      '<a class="sxq__btn sxq__btn--primary sxq__cta" href="shop-by-concern.html?concern=' + c.slug + '#concern-products"><span>Explore Recommended Products</span><i aria-hidden="true">&rarr;</i></a>' +
      '<ul class="sxq__tips">' + c.tips.map(function (t) { return '<li>' + esc(t) + '</li>'; }).join('') + '</ul>';
    if (top) {
      var pr = priceOf(top);
      html += '<a class="sxq__prod" href="' + productUrl(top) + '"><img src="' + esc(top.image || top.frontImage) + '" alt="" />' +
        '<div><small>Best match for you</small><b>' + esc(top.name) + '</b>' +
        (pr.now ? '<em>₹' + pr.now.toFixed(pr.now % 1 ? 2 : 0) + '</em>' + (pr.mrp ? '<s>₹' + pr.mrp + '</s>' : '') : '') + '</div></a>';
      // only 2 more related products for this concern (full list is on Explore Recommended Products)
      var more = list.slice(1, 3);
      if (more.length) {
        html += '<div class="sxq__allhd">Related products</div>' +
          '<div class="sxq__more sxq__more--all">' + more.map(function (p) {
          var pp = priceOf(p);
          return '<a href="' + productUrl(p) + '"><img src="' + esc(p.image || p.frontImage) + '" alt="" loading="lazy" /><span>' + esc(p.name) +
            (pp.now ? '<em>₹' + pp.now.toFixed(pp.now % 1 ? 2 : 0) + '</em>' : '') + '</span></a>';
        }).join('') + '</div>';
      }
      html += '<a class="sxq__btn" href="' + productUrl(top) + '"><span>Use this product</span><i aria-hidden="true">&rarr;</i></a>' +
        '<a class="sxq__btn sxq__btn--more" href="shop-by-concern.html"><span>Shop by Concern</span><i aria-hidden="true">&rarr;</i></a>';
    }
    html += '<div class="sxq__count"><button type="button" data-q-restart>&#8635; Retake Skin Finder</button></div>';
    quiz.querySelector('[data-q-step="4"]').innerHTML = html;
    go(4);
    // show the result from its heading (directly under the popup title); no fixed result height — the popup scrolls
    var box = quiz.querySelector('.sxq__box'), hd = quiz.querySelector('.sxq__reshd');
    if (box) box.scrollTop = 0;
    if (hd) { try { hd.focus({ preventScroll: true }); } catch (e) {} }
    try { localStorage.setItem('sh_skin_quiz', JSON.stringify({ name: state.name, age: state.age, concern: c.slug, at: Date.now() })); } catch (e) {}

  }

  function openQuiz(fromEl) {
    buildQuiz();
    var box = quiz.querySelector('.sxq__box');
    if (fromEl && fromEl.getBoundingClientRect) {
      var r = fromEl.getBoundingClientRect();
      box.style.transformOrigin = 'center';
      quiz.style.setProperty('--ox', (r.left + r.width / 2 - window.innerWidth / 2) + 'px');
      quiz.style.setProperty('--oy', (r.top + r.height / 2 - window.innerHeight / 2) + 'px');
    } else {
      quiz.style.setProperty('--ox', '0px');
      quiz.style.setProperty('--oy', '40px');
    }
    quiz.querySelectorAll('[data-q-age]').forEach(function (b) { b.classList.remove('is-sel'); });
    state = { name: '', age: 0, concern: -1 };
    quiz.querySelector('#sxqName').value = '';
    quiz.querySelector('#sxqAge').value = '';
    quiz.querySelectorAll('[data-q-opt]').forEach(function (b) { b.classList.remove('is-sel'); });
    go(1);
    requestAnimationFrame(function () { quiz.classList.add('is-open'); });
    document.documentElement.style.overflow = 'hidden';
    setTimeout(function () { quiz.querySelector('#sxqName').focus(); }, 300);
  }

  function closeQuiz() {
    clearInterval(redirectTimer);
    if (quiz) quiz.classList.remove('is-open');
    document.documentElement.style.overflow = '';
  }

  /* ---------------- Section ---------------- */
  function initSkinInsightsSection() {
    var section = document.getElementById('skin-insights-section');
    if (!section) return;

    var spots = Array.prototype.slice.call(section.querySelectorAll('[data-sx-spot]'));
    var fx = Array.prototype.slice.call(section.querySelectorAll('[data-sx-fx]'));
    var steps = Array.prototype.slice.call(section.querySelectorAll('[data-sx-step]'));
    var DELAY = 3000;
    var current = 0, timer = null, inView = false;

    var faces = Array.prototype.slice.call(section.querySelectorAll('[data-sx-face]'));
    var chipEl = section.querySelector('[data-sx-chip]');
    var TOTAL = spots.length + (faces.length ? 1 : 0);   // 6 concerns + final clear face
    function show(i) {
      current = (i + TOTAL) % TOTAL;
      faces.forEach(function (f) { f.classList.toggle('is-on', f.getAttribute('data-sx-face') === String(current)); });
      section.classList.toggle('sx-is-clear', current === spots.length);
      if (chipEl) chipEl.classList.toggle('is-glow', current === spots.length);
      spots.forEach(function (s, k) { s.classList.toggle('is-on', k === current); });
      var cc = spots[current] ? getComputedStyle(spots[current]).getPropertyValue('--c').trim() : '';
      section.style.setProperty('--sxc', cc || '#2f9e72');
      fx.forEach(function (f) { f.classList.toggle('is-on', f.getAttribute('data-sx-fx') === String(current)); });
      steps.forEach(function (s, k) {
        s.classList.toggle('is-on', k === current);
        s.setAttribute('aria-selected', k === current ? 'true' : 'false');
      });
    }
    function stop() { if (timer) clearTimeout(timer); timer = null; }
    function start() { stop(); if (spots.length && inView) timer = setTimeout(function () { show(current + 1); start(); }, current === spots.length ? DELAY + 1500 : DELAY); }

    steps.forEach(function (btn) {
      btn.addEventListener('click', function () { show(parseInt(btn.getAttribute('data-sx-step'), 10) || 0); start(); });
    });
    spots.forEach(function (s) {
      s.addEventListener('mouseenter', stop);
      s.addEventListener('mouseleave', start);
      s.addEventListener('focus', function () { show(parseInt(s.getAttribute('data-sx-spot'), 10) || 0); stop(); });
      s.addEventListener('blur', start);
    });
    if (spots.length) show(0);

    var chip = section.querySelector('[data-sx-chip]');
    if (chip) {
      var chipBtn = chip.querySelector('.sx-chip');
      var setChip = function (open) {
        chip.classList.toggle('is-open', open);
        chipBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
      };
      chipBtn.addEventListener('click', function (e) { e.stopPropagation(); setChip(!chip.classList.contains('is-open')); });
      document.addEventListener('click', function (e) { if (!chip.contains(e.target)) setChip(false); });
      document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setChip(false); });
    }

    section.querySelectorAll('[data-sx-quiz]').forEach(function (btn) {
      btn.addEventListener('click', function (e) { e.preventDefault(); openQuiz(btn); });
    });

    if ('IntersectionObserver' in window) {
      var observer = new IntersectionObserver(function (entries) {
        entries.forEach(function (entry) {
          inView = entry.isIntersecting;
          if (inView) { section.classList.add('is-visible'); start(); } else { stop(); }
        });
      }, { threshold: 0.16 });
      observer.observe(section);
    } else {
      section.classList.add('is-visible');
      inView = true;
      start();
    }
    document.addEventListener('visibilitychange', function () { if (document.hidden) stop(); else start(); });
  }

  window.openSkinQuiz = openQuiz;

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initSkinInsightsSection);
  } else {
    initSkinInsightsSection();
  }
})();


/* Skin Insights — background parallax (Dec 2026) */
(function () {
  var sec = document.getElementById('skin-insights-section');
  if (!sec || !window.matchMedia || window.matchMedia('(prefers-reduced-motion: reduce)').matches || window.matchMedia('(hover: none)').matches) return;
  /* set the vars only on the background layer that uses them — setting them on the
     whole section forced a style recalculation of every element on each mouse move */
  var layer = sec.querySelector('.sx2'); if (!layer) return;
  var raf = 0, tx = 0, ty = 0, rect = null;
  sec.addEventListener('mouseenter', function () { rect = sec.getBoundingClientRect(); });
  window.addEventListener('scroll', function () { rect = null; }, { passive: true });
  sec.addEventListener('mousemove', function (e) {
    var r = rect || (rect = sec.getBoundingClientRect());
    tx = (e.clientX - r.left) / r.width - .5; ty = (e.clientY - r.top) / r.height - .5;
    if (!raf) raf = requestAnimationFrame(function () { raf = 0; layer.style.setProperty('--px', tx.toFixed(2)); layer.style.setProperty('--py', ty.toFixed(2)); });
  });
  sec.addEventListener('mouseleave', function () { layer.style.setProperty('--px', 0); layer.style.setProperty('--py', 0); });
})();


/* Performance (Dec 2026): pause all CSS animations of Skin Insights + Shop by Ritual while off-screen */
(function () {
  if (!('IntersectionObserver' in window)) return;
  [['skin-insights-section', 'sx-off'], ['rituals', 'rt-off']].forEach(function (p) {
    var el = document.getElementById(p[0]); if (!el) return;
    el.classList.add(p[1]);
    new IntersectionObserver(function (en) { en.forEach(function (x) { el.classList.toggle(p[1], !x.isIntersecting); }); }, { rootMargin: '100px 0px' }).observe(el);
  });
})();
