/* WHY CHOOSE SHINE & HAPPY (#why-choose) — reveal + play button */
(function () {
  var sec = document.getElementById('why-choose');
  if (!sec) return;
  var btn = sec.querySelector('[data-wc2-play]'), vid = sec.querySelector('[data-wc2-video]');
  if (btn && vid) btn.addEventListener('click', function () {
    var on = !sec.classList.contains('is-playing');
    sec.classList.toggle('is-playing', on);
    btn.setAttribute('aria-label', on ? 'Pause video' : 'Play video');
    if (on) { var pr = vid.play(); if (pr && pr.catch) pr.catch(function () {}); } else vid.pause();
  });
  function show() { sec.classList.add('is-in'); }
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (en) { if (en[0].isIntersecting) { show(); io.disconnect(); } }, { threshold: 0.15 });
    io.observe(sec);
  } else show();
})();

/* auto-highlight one card at a time (pauses while hovering the grid) */
(function () {
  var sec = document.getElementById('why-choose'); if (!sec) return;
  var cards = [].slice.call(sec.querySelectorAll('.wc2__card')), grid = sec.querySelector('.wc2__grid');
  if (!cards.length) return;
  var i = 0, t = null, hover = false;
  function set(k) { cards.forEach(function (c, n) { c.classList.toggle('is-active', n === k); }); }
  function tick() { if (!hover) { set(i); i = (i + 1) % cards.length; } }
  grid.addEventListener('mouseenter', function () { hover = true; set(-1); });
  grid.addEventListener('mouseleave', function () { hover = false; });
  if ('IntersectionObserver' in window) new IntersectionObserver(function (en) {
    clearInterval(t); if (en[0].isIntersecting) { tick(); t = setInterval(tick, 2600); }
  }, { threshold: 0.2 }).observe(sec);
})();
