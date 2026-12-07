/* Shine & Happy — shared on-page SEO helpers.
   Adds canonical URL, og:url and og:image using the live domain the page is served from,
   so nothing has to be hard-coded. Product pages set their own tags in store.js. */
(function () {
  try {
    var head = document.head;
    var isProduct = document.body && document.body.getAttribute('data-page') === 'product-detail';
    var base = document.querySelector('script[src*="js/seo-head.js"]');
    var root = base ? new URL(base.getAttribute('src').replace(/js\/seo-head\.js.*$/, ''), location.href).href : location.origin + '/';
    function meta(attr, key, val) {
      var el = head.querySelector('meta[' + attr + '="' + key + '"]');
      if (el) return;
      el = document.createElement('meta'); el.setAttribute(attr, key); el.setAttribute('content', val); head.appendChild(el);
    }
    if (!isProduct) {
      var url = location.origin + location.pathname;
      if (!head.querySelector('link[rel="canonical"]')) {
        var c = document.createElement('link'); c.rel = 'canonical'; c.href = url; head.appendChild(c);
      }
      meta('property', 'og:url', url);
      meta('property', 'og:image', root + 'image/logo/favicon.png');
      meta('name', 'twitter:image', root + 'image/logo/favicon.png');
    }
    // Organization / WebSite schema: give it the real site URL
    var ld = head.querySelector('script[type="application/ld+json"]:not(#shProductLd)');
    if (ld) {
      var data = JSON.parse(ld.textContent);
      (data['@graph'] || []).forEach(function (n) {
        if (!n.url) n.url = root;
        if (n['@type'] !== 'WebSite' && !n.logo) n.logo = root + 'image/logo/favicon.png';
      });
      ld.textContent = JSON.stringify(data);
    }
  } catch (e) { /* optional */ }
})();
