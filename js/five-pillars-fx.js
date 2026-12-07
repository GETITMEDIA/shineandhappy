/* Five Pillars of Conscious Beauty (#creative-categories) — Ambient FX & Scroll Reveals */
(function () {
  function buildBotanicalAmbient() {
    var ambient = document.querySelector('#creative-categories .nx-cat-ambient');
    if (!ambient || ambient.querySelector('.fp-bg-orb')) return;

    ambient.innerHTML =
      '<div class="fp-bg-orb fp-bg-orb--peach"></div>' +
      '<div class="fp-bg-orb fp-bg-orb--sage"></div>' +
      '<div class="fp-bg-orb fp-bg-orb--blush"></div>' +
      '<div class="fp-bg-wave"></div>' +
      '<div class="fp-bg-rays"></div>' +
      '<svg class="fp-leaf fp-leaf--1" style="--rot:18deg" viewBox="0 0 120 120" fill="currentColor" aria-hidden="true">' +
        '<path d="M98 18C62 20 30 44 20 88c42-6 74-34 78-70zm-60 54c14-18 32-32 50-40-18 16-34 32-44 48l-6-8z"/>' +
      '</svg>' +
      '<svg class="fp-leaf fp-leaf--2" style="--rot:-28deg" viewBox="0 0 120 120" fill="currentColor" aria-hidden="true">' +
        '<path d="M22 22c34 4 64 28 74 72-40-8-70-36-74-72zm16 14c12 16 26 30 44 42-16-14-30-28-40-44l-4 2z"/>' +
      '</svg>' +
      '<svg class="fp-leaf fp-leaf--3" style="--rot:-12deg" viewBox="0 0 120 120" fill="currentColor" aria-hidden="true">' +
        '<path d="M96 24C60 28 32 52 24 92c40-8 68-36 72-68z"/>' +
      '</svg>' +
      '<div class="fp-dust-layer"></div>';

    var dustLayer = ambient.querySelector('.fp-dust-layer');
    var particles = [
      { left: '7%', top: '20%', size: 4, peak: 0.55, dur: '15s', delay: '0s' },
      { left: '15%', top: '65%', size: 3, peak: 0.45, dur: '18s', delay: '-4s' },
      { left: '24%', top: '34%', size: 5, peak: 0.65, dur: '17s', delay: '-8s' },
      { left: '33%', top: '82%', size: 3, peak: 0.5, dur: '21s', delay: '-2s' },
      { left: '42%', top: '16%', size: 4, peak: 0.6, dur: '16s', delay: '-10s' },
      { left: '51%', top: '54%', size: 3, peak: 0.45, dur: '19s', delay: '-5s' },
      { left: '60%', top: '28%', size: 5, peak: 0.65, dur: '20s', delay: '-12s' },
      { left: '68%', top: '76%', size: 4, peak: 0.55, dur: '17s', delay: '-3s' },
      { left: '77%', top: '42%', size: 3, peak: 0.5, dur: '15s', delay: '-7s' },
      { left: '85%', top: '18%', size: 4, peak: 0.6, dur: '22s', delay: '-9s' },
      { left: '92%', top: '66%', size: 5, peak: 0.55, dur: '18s', delay: '-6s' },
      { left: '11%', top: '46%', size: 3, peak: 0.45, dur: '20s', delay: '-11s' }
    ];

    var frag = document.createDocumentFragment();
    particles.forEach(function (p) {
      var dot = document.createElement('span');
      dot.className = 'fp-dust';
      dot.style.left = p.left;
      dot.style.top = p.top;
      dot.style.width = p.size + 'px';
      dot.style.height = p.size + 'px';
      dot.style.setProperty('--peak', p.peak);
      dot.style.setProperty('--dur', p.dur);
      dot.style.setProperty('--delay', p.delay);
      frag.appendChild(dot);
    });
    dustLayer.appendChild(frag);
  }

  function initScrollReveals() {
    var section = document.getElementById('creative-categories');
    if (!section) return;

    var header = section.querySelector('.nx-section-header');
    var cards = Array.prototype.slice.call(section.querySelectorAll('.nx-portal'));
    var targets = [];
    if (header) targets.push(header);
    cards.forEach(function (c) { targets.push(c); });

    var prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    if (prefersReduced || !('IntersectionObserver' in window)) {
      targets.forEach(function (el) { el.classList.add('is-fp-visible'); });
      return;
    }

    var io = new IntersectionObserver(
      function (entries) {
        entries.forEach(function (entry) {
          if (entry.isIntersecting) {
            entry.target.classList.add('is-fp-visible');
            io.unobserve(entry.target);
          }
        });
      },
      { threshold: 0.14, rootMargin: '0px 0px -40px 0px' }
    );

    targets.forEach(function (el) { io.observe(el); });
  }

  function init() {
    buildBotanicalAmbient();
    initScrollReveals();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
