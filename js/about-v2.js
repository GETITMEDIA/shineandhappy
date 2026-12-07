/* About page v2 — Our Story animations */
(function () {
  var st = document.querySelector('.abx-story');
  if (!st) return;
  // split heading into words (keeps <em>)
  var h = st.querySelector('h2'), i = 0;
  [].slice.call(h.childNodes).forEach(function (n) {
    if (n.nodeType === 3) {
      var f = document.createDocumentFragment();
      n.textContent.split(/(\s+)/).forEach(function (t) {
        if (!t) return;
        if (/^\s+$/.test(t)) { f.appendChild(document.createTextNode(t)); return; }
        var sp = document.createElement('span'); sp.className = 'w'; sp.style.setProperty('--i', i++); sp.textContent = t; f.appendChild(sp);
      });
      h.replaceChild(f, n);
    } else if (n.nodeType === 1) { n.classList.add('w'); n.style.setProperty('--i', i++); }
  });
  function play() { st.classList.add('is-play'); }
  if ('IntersectionObserver' in window) {
    var io = new IntersectionObserver(function (e) { if (e[0].isIntersecting) { play(); io.disconnect(); } }, { threshold: 0.3 });
    io.observe(st);
  } else play();
  // 3D tilt on the timeline card
  var card = st.querySelector('.abx-timeline'), tx = 0, ty = 0, cx = 0, cy = 0, raf = 0;
  function loop() {
    cx += (tx - cx) * .1; cy += (ty - cy) * .1;
    card.style.transform = 'perspective(900px) rotateY(' + (cx * 8).toFixed(2) + 'deg) rotateX(' + (cy * 6).toFixed(2) + 'deg)';
    raf = (Math.abs(tx - cx) > .002 || Math.abs(ty - cy) > .002) ? requestAnimationFrame(loop) : 0;
  }
  card.addEventListener('mousemove', function (e) { var r = card.getBoundingClientRect(); tx = (e.clientX - r.left) / r.width - .5; ty = .5 - (e.clientY - r.top) / r.height; if (!raf) raf = requestAnimationFrame(loop); });
  card.addEventListener('mouseleave', function () { tx = ty = 0; if (!raf) raf = requestAnimationFrame(loop); });
})();
