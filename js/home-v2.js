/* ==========================================================================
   SHINE & HAPPY — APPROVED HOMEPAGE BEHAVIOUR
   · Best Sellers: 5 cards, live name / price / MRP / discount / stock from the database
   · Reviews: only real, admin-approved reviews (api/reviews.php)
   · Share Your Experience: logged-in customers (rating, text, optional photo)
   · Shine Rewards strip: text & visibility managed in Main Admin
   ========================================================================== */
(function () {
  'use strict';
  var esc = function (v) { return (window.shEsc || String)(v); };
  var DEFAULT_BEST = ['soap-manjistha', 'cream-manjistha-day', 'soap-herbal-veppalai', 'cream-sunscreen-spf50', 'serum-alpha-arbutin'];
  var BAG_SVG = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="20" r="1.4"/><circle cx="18" cy="20" r="1.4"/><path d="M2 3h3l2.6 12.4a2 2 0 0 0 2 1.6h8.8a2 2 0 0 0 2-1.6L22 7H6"/></svg>';

  function findProduct(id) {
    var list = window.GLOWORA_PRODUCTS || window.SHINE_PRODUCTS || [];
    for (var i = 0; i < list.length; i++) if (list[i].id === id) return list[i];
    return null;
  }
  function money(n) { n = Number(n) || 0; return '₹' + n.toFixed(2); }

  /* ---------------- Best Sellers ---------------- */
  function renderBestSellers() {
    var track = document.getElementById('shxBsTrack');
    if (!track) return;
    var slides = Array.isArray(window.SH_HERO_PRODUCTS) && window.SH_HERO_PRODUCTS.length ? window.SH_HERO_PRODUCTS : null;
    var ids = slides ? slides.map(function (s) { return s.id; }).filter(Boolean) : DEFAULT_BEST;
    var cut = {};
    (slides || window.BEST_SELLER_PRODUCTS || []).forEach(function (s) { if (s && s.id) cut[s.id] = s.cutout; });
    track.innerHTML = ids.slice(0, 5).map(function (id) {
      var p = findProduct(id);
      return p && window.shProductCard ? window.shProductCard(p, { image: cut[id] || '' }) : '';
    }).join('');
    bindArrows(track, document.querySelector('.shx-bs__prev'), document.querySelector('.shx-bs__next'));
  }

  function bindArrows(track, prev, next) {
    if (!track || !prev || !next) return;
    function step() { var c = track.firstElementChild; return c ? c.getBoundingClientRect().width + 16 : 260; }
    function paint() {
      var over = track.scrollWidth - track.clientWidth > 4;
      prev.hidden = next.hidden = !over;
      if (over) { prev.disabled = track.scrollLeft < 4; next.disabled = track.scrollLeft > track.scrollWidth - track.clientWidth - 4; }
    }
    prev.addEventListener('click', function () { track.scrollBy({ left: -step(), behavior: 'smooth' }); });
    next.addEventListener('click', function () { track.scrollBy({ left: step(), behavior: 'smooth' }); });
    track.addEventListener('scroll', paint, { passive: true });
    window.addEventListener('resize', paint);
    paint(); setTimeout(paint, 600);
  }

  /* ---------------- Reviews ---------------- */
  function stars(n) { n = Math.max(0, Math.min(5, Math.round(Number(n) || 0))); return n ? '<span class="shx-stars" aria-label="' + n + ' out of 5 stars">' + '★★★★★'.slice(0, n) + '<span style="color:#ddd">' + '★★★★★'.slice(n) + '</span></span>' : '<span></span>'; }
  function reviewCard(r) {
    var name = String(r.name || 'Customer');
    var initial = (name.match(/[A-Za-z]/) || ['S'])[0].toUpperCase();
    var pimg = r.productImage || r.img;
    var text = String(r.text || r.quote || '').replace(/^["“”\s]+|["“”\s]+$/g, '');
    return '<article class="shx-rcard" role="listitem">' +
      '<div class="shx-rcard__top"><span class="shx-rcard__mark" aria-hidden="true">“</span>' + (Number(r.rating) > 0 ? stars(r.rating) : '') + (r.verified ? '<span class="shx-verified">✓ Verified Purchase</span>' : '') + '</div>' +
      ((r.photos && r.photos[0]) ? '<img class="shx-rcard__photo" src="' + esc(r.photos[0]) + '" alt="Photo shared by ' + esc(name) + '" loading="lazy" />' : '') +
      (r.title ? '<b class="shx-rcard__title">' + esc(r.title) + '</b>' : '') +
      '<p class="shx-rcard__q" title="' + esc(text) + '">' + esc(text) + '</p>' +
      '<div class="shx-rcard__foot">' +
        (pimg ? '<img class="shx-rcard__av shx-rcard__av--img" src="' + esc(pimg) + '" alt="" loading="lazy" />' : '<span class="shx-rcard__av" aria-hidden="true">' + esc(initial) + '</span>') +
        '<span class="shx-rcard__who"><b>' + esc(name) + '</b>' + (r.productId ? '<a class="shx-rcard__prod" href="product/product-detail.html?id=' + encodeURIComponent(r.productId) + '#reviews" title="See all reviews of ' + esc(r.product || '') + '">' + esc(r.product || '') + ' &rsaquo;</a>' : '<small>' + esc(r.product || '') + '</small>') + '</span></div></article>';
  }
  function renderReviews(list) {
    var track = document.getElementById('shxReviewTrack');
    if (!track) return;
    if (!list || !list.length) { track.innerHTML = '<div class="shx-rv__empty">Customer reviews will appear here once approved.</div>'; return; }
    track.innerHTML = list.slice(0, 12).map(reviewCard).join('');
    // arrows + dots are handled by autoSlide (looping carousel)
    autoSlide(track, 4000);
  }

  /* Reviews carousel: one card per step, dots, auto-slide (4 s), loops; pauses on hover / touch / focus / hidden tab. */
  function autoSlide(track, ms) {
    if (!track || track._shxAuto) return;
    track._shxAuto = true;
    var dotsBox = document.getElementById('shxReviewDots');
    var zone = track.closest('.shx-rv__reviews') || track;
    var paused = false;
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    function step() { var c = track.firstElementChild; if (!c) return 260; var g = parseFloat(getComputedStyle(track).columnGap) || 16; return c.getBoundingClientRect().width + g; }
    function pages() { var n = track.children.length, vis = Math.max(1, Math.round(track.clientWidth / step())); return Math.max(1, n - vis + 1); }
    function current() { return Math.min(pages() - 1, Math.round(track.scrollLeft / step())); }
    function go(i) { var p = pages(); i = (i + p) % p; track.scrollTo({ left: i * step(), behavior: 'smooth' }); }
    function drawDots() {
      if (!dotsBox) return;
      var p = pages(), cur = current();
      if (dotsBox.children.length !== p) {
        dotsBox.innerHTML = '';
        for (var i = 0; i < p; i++) { var d = document.createElement('button'); d.type = 'button'; d.className = 'shx-rv__dot'; d.setAttribute('role', 'tab'); d.setAttribute('aria-label', 'Show review ' + (i + 1)); (function (k) { d.addEventListener('click', function () { go(k); }); })(i); dotsBox.appendChild(d); }
      }
      for (var j = 0; j < dotsBox.children.length; j++) { var on = j === cur; dotsBox.children[j].classList.toggle('is-on', on); dotsBox.children[j].setAttribute('aria-selected', on ? 'true' : 'false'); }
      dotsBox.parentElement.hidden = p <= 1;
    }
    var raf; track.addEventListener('scroll', function () { cancelAnimationFrame(raf); raf = requestAnimationFrame(drawDots); }, { passive: true });
    window.addEventListener('resize', drawDots);
    drawDots(); setTimeout(drawDots, 700);
    var prev = document.querySelector('.shx-rv__prev'), next = document.querySelector('.shx-rv__next');
    if (prev && next) {
      var p2 = prev.cloneNode(true), n2 = next.cloneNode(true);
      prev.replaceWith(p2); next.replaceWith(n2);
      p2.addEventListener('click', function () { go(current() - 1); });
      n2.addEventListener('click', function () { go(current() + 1); });
    }
    if (reduce) return;
    ['mouseenter', 'touchstart', 'focusin'].forEach(function (ev) { zone.addEventListener(ev, function () { paused = true; }, { passive: true }); });
    zone.addEventListener('mouseleave', function () { paused = false; });
    zone.addEventListener('focusout', function (e) { if (!zone.contains(e.relatedTarget)) paused = false; });
    zone.addEventListener('touchend', function () { setTimeout(function () { paused = false; }, 5000); }, { passive: true });
    setInterval(function () { if (!paused && !document.hidden && pages() > 1) go(current() + 1); }, ms);
  }
  function loadReviews() {
    fetch('api/reviews.php?limit=8&featured=1', { credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        // Part 2: overall weighted rating = sum of approved stars ÷ approved rated reviews (no fake score)
        var head = document.querySelector('.shx-rv__head > div > p');
        if (head && d && d.overall && d.overall.approved > 0 && !document.querySelector('.p2-rvline')) {
          var o = d.overall, line = document.createElement('p');
          line.className = 'p2-rvline'; line.style.justifyContent = 'flex-start'; line.style.margin = '6px 0 0';
          line.innerHTML = o.rated > 0 ? (window.shStars ? window.shStars(o.avg) : '★') + ' <b>' + Number(o.avg).toFixed(1) + ' / 5</b> · Based on ' + o.rated + ' rated review' + (o.rated > 1 ? 's' : '') + (o.approved > o.rated ? ' (' + o.approved + ' approved reviews)' : '')
            : 'Based on <b>' + o.approved + '</b> approved customer review' + (o.approved > 1 ? 's' : '');
          head.parentNode.insertBefore(line, head.nextSibling);
        }
        var cnt = document.querySelector('[data-shx-review-count]');
        if (cnt && d && d.total > 0) { cnt.textContent = d.total.toLocaleString('en-IN') + ' Approved Review' + (d.total > 1 ? 's' : ''); cnt.hidden = false; }
        renderReviews(d && Array.isArray(d.reviews) ? d.reviews : (window.SH_REVIEWS || []).map(function (x) { return { name: x.name, text: x.quote, product: x.product, productImage: x.img }; })); })
      .catch(function () { renderReviews((window.SH_REVIEWS || []).map(function (x) { return { name: x.name, text: x.quote, product: x.product, productImage: x.img }; })); });
  }

  /* ---------------- Share Your Experience ---------------- */
  var modal;
  function openReviewModal(pid) {
    var user = window.shCurrentUser ? window.shCurrentUser() : null;
    if (!user) {
      if (window.openAuthModal) window.openAuthModal('mobile', 'Please log in to share your experience.');
      else window.location.href = 'my-account.html';
      return;
    }
    if (!modal) {
      var opts = (window.GLOWORA_PRODUCTS || []).map(function (p) { return '<option value="' + esc(p.id) + '">' + esc(p.name) + '</option>'; }).join('');
      modal = document.createElement('div');
      modal.className = 'shx-modal';
      modal.setAttribute('role', 'dialog'); modal.setAttribute('aria-modal', 'true'); modal.setAttribute('aria-labelledby', 'shxRvTitle');
      modal.innerHTML = '<form class="shx-modal__box" novalidate>' +
        '<h3 id="shxRvTitle">Share Your Experience</h3><p class="shx-muted">Your review is published after a quick check by our team. A “Verified Purchase” badge is shown only when the product is part of your delivered order.</p>' +
        '<div class="shx-field">Your rating<div class="shx-rate" role="radiogroup" aria-label="Rating">' + [1, 2, 3, 4, 5].map(function (n) { return '<button type="button" data-rate="' + n + '" aria-label="' + n + ' star' + (n > 1 ? 's' : '') + '">★</button>'; }).join('') + '</div></div>' +
        '<label class="shx-field">Product<select name="productId" required><option value="">Select the product</option>' + opts + '</select></label>' +
        '<label class="shx-field">Your review<textarea name="text" maxlength="1200" required placeholder="Tell other customers about your experience"></textarea></label>' +
        '<label class="shx-field">Title (optional)<input type="text" name="title" maxlength="100" placeholder="Sum it up in a few words" /></label>' +
        '<label class="shx-field">Photos (optional, up to 5 · JPG/PNG/WEBP · max 5 MB each)<input type="file" name="photos[]" multiple accept="image/jpeg,image/png,image/webp" /></label>' +
        '<label class="shx-field" style="flex-direction:row;align-items:flex-start;gap:8px;font-weight:400"><input type="checkbox" name="photoConsent" value="1" style="width:auto;margin-top:3px" /> I agree that my photos may be published with my review (location data is removed).</label>' +
        '<p class="shx-msg" aria-live="polite"></p>' +
        '<div class="shx-modal__row"><button type="button" class="shx-btn shx-btn--outline shx-btn--sm" data-close>Cancel</button><button type="submit" class="shx-btn shx-btn--sm">Submit Review</button></div></form>';
      document.body.appendChild(modal);
      var rating = 0, form = modal.querySelector('form'), msg = modal.querySelector('.shx-msg');
      modal.querySelectorAll('[data-rate]').forEach(function (b) {
        b.addEventListener('click', function () { rating = +b.getAttribute('data-rate'); modal.querySelectorAll('[data-rate]').forEach(function (x) { x.classList.toggle('is-on', +x.getAttribute('data-rate') <= rating); }); });
      });
      modal.addEventListener('click', function (e) { if (e.target === modal || e.target.hasAttribute('data-close')) modal.classList.remove('is-open'); });
      document.addEventListener('keydown', function (e) { if (e.key === 'Escape') modal.classList.remove('is-open'); });
      form.addEventListener('submit', function (e) {
        e.preventDefault();
        msg.className = 'shx-msg'; msg.textContent = '';
        if (!rating) { msg.className = 'shx-msg is-err'; msg.textContent = 'Please choose a star rating.'; return; }
        if (!form.productId.value) { msg.className = 'shx-msg is-err'; msg.textContent = 'Please select the product.'; return; }
        if (form.text.value.trim().length < 10) { msg.className = 'shx-msg is-err'; msg.textContent = 'Please write at least a few words (10+ characters).'; return; }
        var ph = form.querySelector('input[type=file]').files;
        if (ph.length > 5) { msg.className = 'shx-msg is-err'; msg.textContent = 'You can add up to 5 photos.'; return; }
        for (var q = 0; q < ph.length; q++) if (ph[q].size > 5 * 1024 * 1024) { msg.className = 'shx-msg is-err'; msg.textContent = ph[q].name + ' is larger than 5 MB.'; return; }
        if (ph.length && !form.photoConsent.checked) { msg.className = 'shx-msg is-err'; msg.textContent = 'Please tick the photo consent box.'; return; }
        var fd = new FormData(form); fd.append('rating', rating); fd.append('action', 'submit');
        var btn = form.querySelector('[type=submit]'); btn.disabled = true;
        fetch('api/reviews.php', { method: 'POST', credentials: 'same-origin', body: fd })
          .then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
          .then(function (x) {
            btn.disabled = false;
            if (!x.ok) { msg.className = 'shx-msg is-err'; msg.textContent = x.j.error || 'Could not submit your review.'; if (x.ok === false && /log in/i.test(x.j.error || '') && window.openAuthModal) { modal.classList.remove('is-open'); window.openAuthModal('mobile', 'Please log in again to share your experience.'); } return; }
            msg.className = 'shx-msg is-ok'; msg.textContent = x.j.message || 'Thank you! Your review will appear after approval.';
            form.reset(); rating = 0; modal.querySelectorAll('[data-rate]').forEach(function (b) { b.classList.remove('is-on'); });
          })
          .catch(function () { btn.disabled = false; msg.className = 'shx-msg is-err'; msg.textContent = 'Network error. Please try again.'; });
      });
    }
    if (typeof pid === 'string' && pid) { var ps = modal.querySelector('select[name=productId]'); if (ps) ps.value = pid; }
    modal.classList.add('is-open');
    var first = modal.querySelector('[data-rate]'); if (first) first.focus();
  }
  window.shOpenReviewModal = openReviewModal;

  /* ---------------- Rewards strip content (admin managed) ---------------- */
  function loadRewardsStrip() {
    var strip = document.querySelector('[data-shx-rewards-strip]');
    if (!strip) return;
    fetch('api/rewards.php?action=public', { credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        if (!d || !d.content) return;
        var c = d.content;
        if (c.homepageVisible === false || d.programEnabled === false) { strip.hidden = true; return; }
        var t = strip.querySelector('[data-rw-title]'); if (t && c.stripTitle) t.textContent = c.stripTitle;
        var g = strip.querySelector('[data-rw-tagline]'); if (g && c.stripTagline) g.textContent = c.stripTagline;
        var a = strip.querySelector('[data-rw-cta]');
        if (a) { if (d.loggedIn) { a.textContent = (c.ctaTextLoggedIn || 'View My Rewards') + ' →'; a.href = 'my-account.html#rewards'; } else if (c.ctaText) a.textContent = c.ctaText + ' →'; }
        var r = d.rules || {};
        var sw = strip.querySelector('[data-rw-s-welcome]'); if (sw && r.welcomePoints) sw.textContent = r.welcomePoints + ' points (₹' + Math.round(r.welcomePoints * r.pointValue * 100) / 100 + ') on registration';
        var se = strip.querySelector('[data-rw-s-earn]'); if (se && r.earnPer100) se.textContent = r.earnPer100 + ' points for every ₹100';
      })
      .catch(function () {});
  }

  function init() {
    renderBestSellers();
    loadReviews();
    loadRewardsStrip();
    document.querySelectorAll('[data-shx-share-review]').forEach(function (b) { b.addEventListener('click', function () { openReviewModal(); }); });
    if (/[#&?]share-review/.test(location.hash + location.search)) setTimeout(openReviewModal, 600);
    document.addEventListener('sh:siteinfo', function (e) { var fb = document.querySelector('[data-sh-facebook]'); if (fb && e.detail && e.detail.facebook) fb.href = e.detail.facebook; });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { setTimeout(init, 0); }); else setTimeout(init, 0);
})();
