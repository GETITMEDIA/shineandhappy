/* About page v3 — scroll story, expanding panels, spotlight cards, scroll-lit quote */
(function () {
  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  /* reveal */
  var rv = [].slice.call(document.querySelectorAll('.ax-rv'));
  if ('IntersectionObserver' in window && !reduce) {
    var io = new IntersectionObserver(function (en) { en.forEach(function (e) { if (e.isIntersecting) { e.target.classList.add('is-in'); io.unobserve(e.target); } }); }, { threshold: 0.15 });
    rv.forEach(function (el) { io.observe(el); });
  } else rv.forEach(function (el) { el.classList.add('is-in'); });

  /* quote: split into words */
  var quote = document.querySelector('[data-ax-quote]'), words = [];
  if (quote) {
    var gold = { extra: 1, 'happiness.': 1 };
    quote.innerHTML = quote.textContent.trim().split(/\s+/).map(function (w) {
      return '<span class="q' + (gold[w] ? ' is-gold' : '') + '">' + w.replace(/&/g, '&amp;') + '</span>';
    }).join(' ');
    words = [].slice.call(quote.querySelectorAll('.q'));
  }

  /* story: scroll progress + active step */
  var story = document.querySelector('.ax-story'), steps = [].slice.call(document.querySelectorAll('[data-ax-step]'));
  var stepsWrap = document.querySelector('.ax-steps');

  function frame() {
    var vh = window.innerHeight;
    if (story) {
      var r = story.getBoundingClientRect();
      var p = Math.min(1, Math.max(0, (vh * 0.6 - r.top) / (r.height - vh * 0.3)));
      story.style.setProperty('--p', p.toFixed(3));
      if (stepsWrap) {
        var sr = stepsWrap.getBoundingClientRect();
        stepsWrap.style.setProperty('--p', Math.min(1, Math.max(0, (vh * 0.55 - sr.top) / sr.height)).toFixed(3));
      }
      var active = -1;
      steps.forEach(function (s, i) { if (s.getBoundingClientRect().top < vh * 0.62) active = i; });
      steps.forEach(function (s, i) { s.classList.toggle('is-on', i === active || (reduce && true)); });
    }
    if (words.length) {
      var qr = quote.getBoundingClientRect();
      var qp = Math.min(1, Math.max(0, (vh * 0.85 - qr.top) / (vh * 0.5)));
      var lit = Math.round(qp * words.length);
      words.forEach(function (w, i) { w.classList.toggle('is-lit', i < lit || reduce); });
    }
  }
  var ticking = false;
  function onScroll() { if (!ticking) { ticking = true; requestAnimationFrame(function () { ticking = false; frame(); }); } }
  window.addEventListener('scroll', onScroll, { passive: true });
  window.addEventListener('resize', onScroll);
  frame();

  /* expanding panels: hover / tap, auto-cycle while idle */
  var wrap = document.querySelector('[data-ax-panels]');
  if (wrap) {
    var panels = [].slice.call(wrap.querySelectorAll('[data-ax-panel]')), cur = 0, hover = false, t = null;
    function open(i) { cur = i; panels.forEach(function (p, k) { p.classList.toggle('is-open', k === i); }); }
    panels.forEach(function (p, i) {
      p.addEventListener('mouseenter', function () { open(i); });
      p.addEventListener('focus', function () { open(i); });
      p.addEventListener('click', function (e) { if (!p.classList.contains('is-open')) { e.preventDefault(); open(i); } });
    });
    wrap.addEventListener('mouseenter', function () { hover = true; });
    wrap.addEventListener('mouseleave', function () { hover = false; });
    if (!reduce && 'IntersectionObserver' in window) {
      new IntersectionObserver(function (en) {
        clearInterval(t);
        if (en[0].isIntersecting) t = setInterval(function () { if (!hover) open((cur + 1) % panels.length); }, 3200);
      }, { threshold: 0.3 }).observe(wrap);
    }
  }

  /* spotlight cards */
  [].slice.call(document.querySelectorAll('[data-ax-spot]')).forEach(function (c) {
    c.addEventListener('mousemove', function (e) {
      var r = c.getBoundingClientRect();
      c.style.setProperty('--mx', (e.clientX - r.left) + 'px'); c.style.setProperty('--my', (e.clientY - r.top) + 'px');
    });
  });
})();

/* v4: count-up for "What we do" stats */
(function () {
  var els = [].slice.call(document.querySelectorAll('[data-a4-count]'));
  if (!els.length || !('IntersectionObserver' in window)) return;
  var io = new IntersectionObserver(function (en) {
    en.forEach(function (e) {
      if (!e.isIntersecting) return; io.unobserve(e.target);
      var el = e.target, end = +el.getAttribute('data-a4-count'), t0 = null;
      (function f(t) { if (!t0) t0 = t; var k = Math.min(1, (t - t0) / 1200); el.textContent = Math.round(end * (1 - Math.pow(1 - k, 3))); if (k < 1) requestAnimationFrame(f); })(performance.now());
    });
  }, { threshold: 0.5 });
  els.forEach(function (el) { io.observe(el); });
})();

/* Vision & Mission switch: click, keyboard, auto-swap every 6s while visible (stops after user clicks) */
(function () {
  var vm = document.querySelector('[data-vm]'); if (!vm) return;
  var tabs = [].slice.call(vm.querySelectorAll('[data-vm-tab]')), panels = [].slice.call(vm.querySelectorAll('[data-vm-panel]'));
  var ics = [].slice.call(vm.querySelectorAll('.vm__ic')), bar = vm.querySelector('.vm__bar i');
  var cur = 0, timer = null, user = false, seen = false;
  function set(i) {
    cur = i; vm.setAttribute('data-cur', i);
    tabs.forEach(function (t, k) { t.classList.toggle('is-on', k === i); t.setAttribute('aria-selected', k === i); });
    panels.forEach(function (p, k) { if (k === i) { p.hidden = false; p.style.animation = 'none'; void p.offsetWidth; p.style.animation = ''; } else p.hidden = true; });
    ics.forEach(function (c, k) { c.classList.toggle('is-on', k === i); });
    restart();
  }
  function restart() {
    clearTimeout(timer); vm.classList.remove('is-auto');
    if (user || !seen) return;
    if (bar) { void bar.offsetWidth; } vm.classList.add('is-auto');
    timer = setTimeout(function () { set(1 - cur); }, 6000);
  }
  tabs.forEach(function (t, i) {
    t.addEventListener('click', function () { user = true; set(i); });
    t.addEventListener('keydown', function (e) { if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') { e.preventDefault(); user = true; set(1 - cur); tabs[cur].focus(); } });
  });
  if ('IntersectionObserver' in window) new IntersectionObserver(function (en) { seen = en[0].isIntersecting; if (seen) restart(); else { clearTimeout(timer); vm.classList.remove('is-auto'); } }, { threshold: 0.35 }).observe(vm);
  set(0);
})();
