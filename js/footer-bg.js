/* Subtle Rose-Gold & Pink Floating Particles for Footer Ambient Background */
(function () {
  function initFooterParticles() {
    var container = document.getElementById('nxFooterMotes');
    if (!container || container.childElementCount > 0) return;

    var motes = [
      { left: '8%', top: '24%', size: 4, tone: 'gold', dur: '15s', delay: '0s' },
      { left: '16%', top: '68%', size: 5, tone: 'pink', dur: '19s', delay: '-4s' },
      { left: '26%', top: '38%', size: 3, tone: 'gold', dur: '17s', delay: '-7s' },
      { left: '36%', top: '78%', size: 4, tone: 'pink', dur: '21s', delay: '-2s' },
      { left: '47%', top: '18%', size: 5, tone: 'gold', dur: '16s', delay: '-9s' },
      { left: '55%', top: '56%', size: 3, tone: 'pink', dur: '18s', delay: '-5s' },
      { left: '64%', top: '30%', size: 4, tone: 'gold', dur: '20s', delay: '-11s' },
      { left: '74%', top: '74%', size: 5, tone: 'pink', dur: '17s', delay: '-3s' },
      { left: '83%', top: '42%', size: 3, tone: 'gold', dur: '15s', delay: '-8s' },
      { left: '91%', top: '22%', size: 4, tone: 'pink', dur: '22s', delay: '-6s' }
    ];

    var frag = document.createDocumentFragment();
    motes.forEach(function (m) {
      var el = document.createElement('span');
      el.className = 'nx-footer__mote nx-footer__mote--' + m.tone;
      el.style.left = m.left;
      el.style.top = m.top;
      el.style.width = m.size + 'px';
      el.style.height = m.size + 'px';
      el.style.setProperty('--dur', m.dur);
      el.style.setProperty('--delay', m.delay);
      frag.appendChild(el);
    });
    container.appendChild(frag);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initFooterParticles);
  } else {
    initFooterParticles();
  }
})();

/* Footer v2 — adds CTA band, aurora, marquee wordmark, back-to-top and scroll reveal (every page) */
(function () {
  function initFooterV2() {
    var footer = document.getElementById('contact-section');
    if (!footer || footer.classList.contains('fx-ready')) return;
    footer.classList.add('fx-ready');
    var container = footer.querySelector(':scope > .sh-container');
    var bg = footer.querySelector('.nx-footer__bg');
    var top = footer.querySelector('.nx-footer__top');
    var bottom = footer.querySelector('.nx-footer__bottom');
    if (!container || !top) return;

    // base path for links (pages inside /category/ or /product/ use "../")
    var prefix = document.body.getAttribute('data-base-prefix');
    if (prefix == null) {
      var a = footer.querySelector('a[href*="index.html"]');
      var h = a ? a.getAttribute('href') : '';
      prefix = h.indexOf('../') === 0 ? '../' : '';
    }

    if (bg) {
      var aur = document.createElement('div'); aur.className = 'fx-aurora'; bg.appendChild(aur);
      var grid = document.createElement('div'); grid.className = 'fx-grid'; bg.appendChild(grid);
    }

    // CTA band
    var cta = document.createElement('div');
    cta.className = 'fx-cta fx-rv';
    cta.innerHTML =
      '<div><small><i></i>Join the Shine &amp; Happy family</small>' +
      '<h3>Natural care, <em>delivered with love.</em></h3>' +
      '<p>Offers, new launches &amp; skin tips &mdash; straight to your WhatsApp.</p></div>' +
      '<div class="fx-cta__btns">' +
      '<a class="fx-btn fx-btn--gold" href="https://wa.me/919487281913?text=Hi%20Shine%20%26%20Happy%2C%20please%20share%20your%20latest%20offers" target="_blank" rel="noopener noreferrer">Chat on WhatsApp <b aria-hidden="true">&rarr;</b></a>' +
      '<a class="fx-btn fx-btn--ghost" href="' + prefix + 'category/best-sale.html">Shop best sellers <b aria-hidden="true">&#10022;</b></a>' +
      '</div>';
    container.insertBefore(cta, top);

    // marquee wordmark
    if (bottom) {
      var mq = document.createElement('div');
      mq.className = 'fx-marquee';
      mq.setAttribute('aria-hidden', 'true');
      var unit = '<span>Shine &amp; Happy <em>&#10022;</em> Handcrafted <em>&#10022;</em></span>';
      mq.innerHTML = '<div class="fx-marquee__track">' + unit + unit + unit + unit + '</div>';
      container.insertBefore(mq, bottom);
    }

    // back to top
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'fx-top';
    btn.setAttribute('aria-label', 'Back to top');
    btn.innerHTML = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M12 19V5M5 12l7-7 7 7"/></svg>';
    btn.addEventListener('click', function () {
      var app = window.greenlakeApp;
      if (app && app.lenis) app.lenis.scrollTo(0);
      else window.scrollTo({ top: 0, behavior: 'smooth' });
    });
    footer.appendChild(btn);

    // scroll reveal (staggered columns)
    var cols = Array.prototype.slice.call(top.children);
    cols.forEach(function (c, i) { c.classList.add('fx-rv'); c.style.setProperty('--fxd', i + 1); });
    if (bottom) { bottom.classList.add('fx-rv'); bottom.style.setProperty('--fxd', cols.length + 1); }
    if ('IntersectionObserver' in window) {
      var io = new IntersectionObserver(function (en) {
        en.forEach(function (e) { if (e.isIntersecting) { footer.classList.add('fx-in'); io.disconnect(); } });
      }, { threshold: 0.08 });
      io.observe(footer);
    } else footer.classList.add('fx-in');
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', initFooterV2);
  else initFooterV2();
})();

/* Space above the footer wave keeps the colour of the last section (Dec 2026).
   The extra bottom space on <main> showed the plain page colour as a white strip under
   a coloured last section; move that space inside the last coloured block instead. */
(function () {
  function visibleKids(el) {
    return Array.prototype.filter.call(el.children, function (c) {
      if (/^(SCRIPT|STYLE|TEMPLATE|LINK)$/.test(c.tagName)) return false;
      var cs = getComputedStyle(c);
      return cs.display !== 'none' && cs.position !== 'fixed' && cs.position !== 'absolute';
    });
  }
  function hasBg(cs) { return cs.backgroundImage !== 'none' || cs.backgroundColor !== 'rgba(0, 0, 0, 0)'; }
  function blend() {
    var m = document.querySelector('main');
    if (!m || m.dataset.fxBlend) return;
    var mcs = getComputedStyle(m);
    var pb = parseFloat(mcs.paddingBottom) || 0;
    if (pb < 40 || hasBg(mcs)) return;          // no extra space, or main already has its own colour
    var el = m, target = null;
    for (var i = 0; i < 12; i++) {
      var kids = visibleKids(el);
      if (!kids.length) break;
      el = kids[kids.length - 1];
      if (el.getBoundingClientRect().width < m.getBoundingClientRect().width * 0.95) break;  // only full-width blocks, never a card
      if (hasBg(getComputedStyle(el))) { target = el; break; }
    }
    if (!target) return;                        // nothing coloured: the page colour already matches
    var tcs = getComputedStyle(target);
    var mb = parseFloat(tcs.marginBottom) || 0;
    target.style.paddingBottom = ((parseFloat(tcs.paddingBottom) || 0) + pb + mb) + 'px';
    if (mb) target.style.marginBottom = '0px';
    m.style.setProperty('padding-bottom', '0px', 'important');
    m.dataset.fxBlend = '1';
  }
  if (document.readyState === 'complete') setTimeout(blend, 600);
  else window.addEventListener('load', function () { setTimeout(blend, 600); });
})();

/* Performance (Dec 2026): pause every CSS animation inside a section while it is off screen,
   so the browser only animates what the visitor can see -> smooth scrolling */
(function () {
  if (!('IntersectionObserver' in window)) return;
  function init() {
    var targets = [];
    var main = document.querySelector('main');
    if (main) {
      Array.prototype.forEach.call(main.children, function (c) {
        if (c.tagName === 'SECTION' || c.tagName === 'DIV' || c.tagName === 'HEADER') {
          // a wrapper div full of sections: watch each section inside it instead
          var inner = c.tagName === 'DIV' ? c.querySelectorAll(':scope > section') : [];
          if (inner.length > 1) Array.prototype.push.apply(targets, inner); else targets.push(c);
        }
      });
    }
    var foot = document.getElementById('contact-section') || document.querySelector('footer');
    if (foot) targets.push(foot);
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (e) { e.target.classList.toggle('sh-paused', !e.isIntersecting); });
    }, { rootMargin: '250px 0px' });
    targets.forEach(function (t) { io.observe(t); });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
