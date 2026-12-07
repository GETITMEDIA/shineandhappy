/* Shine Rewards landing page — rules & content come from Main Admin (api/rewards.php) */
(function () {
  'use strict';
  var esc = function (v) { return (window.shEsc || String)(v); };
  var fmt = function (n) { return Number(n).toLocaleString('en-IN'); };
  var rupee = function (n) { n = Math.round(Number(n) * 100) / 100; return '₹' + (n % 1 ? n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) : fmt(n)); };
  var $ = function (s) { return document.querySelector(s); };
  var R = { welcomePoints: 50, pointValue: 0.1, earnPer100: 20, minOrder: 499, minRedeemPoints: 100, maxRedeemPercent: 10, validityDays: 365, returnWindowDays: 3, tiersEnabled: true, tiers: [] };
  var C = null;

  function paintRules() {
    // Final report §04 / §23: ₹100 = 20 points = ₹2; Shine / Silver Shine 5% off / Gold Shine 10% off; everyone earns 2%
    var pct = function (n) { return (Math.round(Number(n) * 100) / 100) + '%'; };
    var earnPct = pct(R.earnPer100 * R.pointValue);
    var t = $('[data-rwp-earn]'); if (t) t.textContent = '₹100 = ' + R.earnPer100 + ' points = ' + rupee(R.earnPer100 * R.pointValue);
    var w = $('[data-rwp-welcome]'); if (w) w.textContent = 'Get ' + R.welcomePoints + ' points worth ' + rupee(R.welcomePoints * R.pointValue) + ' on registration';
    var tiers = R.tiers && R.tiers.length ? R.tiers : [];
    var host = $('[data-rwp-tiers]');
    if (host) host.innerHTML = tiers.map(function (t, i) {
      var d = Number(t.discountPercent || 0);
      return '<article class="rwp-tier rwp-tier--' + i + '"><header><h3>' + esc(t.label || t.name) + '</h3></header>' +
        '<p class="rwp-tier__q">' + (i === 0 ? 'Free registration' : 'Annual eligible spending ' + rupee(t.threshold)) + '</p>' +
        '<p class="rwp-tier__rate"><b>' + (d > 0 ? pct(d) + ' off' : 'Earn ' + earnPct) + '</b>' + (d > 0 ? ' every eligible purchase' : ' in rewards') + '</p>' +
        '<ul>' + (t.benefits || []).map(function (b) { return '<li>' + esc(b) + '</li>'; }).join('') + '</ul></article>';
    }).join('');
  }

  function paintContent() {
    if (!C) return;
    var tg = $('[data-rwp-tagline]'); if (tg && C.stripTagline) tg.textContent = C.stripTagline;
    var faq = $('[data-rwp-faq]');
    if (faq) faq.innerHTML = (C.faq || []).map(function (f) { return '<details><summary>' + esc(f.q) + '</summary><div>' + esc(f.a) + '</div></details>'; }).join('');
    var terms = $('[data-rwp-terms]');
    if (terms) terms.innerHTML = String(C.terms || '').split(/\n+/).filter(Boolean).map(function (l) { return '<p>' + esc(l) + '</p>'; }).join('');
  }

  function wallet(loggedIn) {
    var join = $('[data-rwp-join]');
    if (join) {
      if (loggedIn) { join.textContent = (C && C.ctaTextLoggedIn) || 'View My Rewards'; join.href = 'my-account.html#rewards'; }
      else {
        join.textContent = (C && C.ctaText) || 'Join Shine Rewards';
        join.addEventListener('click', function (e) { e.preventDefault(); if (window.openAuthModal) window.openAuthModal('mobile', 'Join Shine Rewards — log in or create your free account.'); else location.href = 'my-account.html'; });
      }
    }
    if (!loggedIn) return;
    fetch('api/rewards.php?action=me', { credentials: 'same-origin' }).then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
      if (!d || !d.balance) return;
      var w = $('#rwpWallet'); w.hidden = false;
      $('[data-rwp-tier]').textContent = d.member.tierLabel || d.member.tier;
      $('[data-rwp-av]').textContent = fmt(d.balance.available);
      $('[data-rwp-val]').textContent = rupee(d.values.available);
      $('[data-rwp-pend]').textContent = fmt(d.balance.pending);
      $('[data-rwp-exp]').textContent = d.balance.nextExpiry ? fmt(d.balance.nextExpiry.points) + ' pts on ' + new Date(d.balance.nextExpiry.date).toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' }) : '—';
      if (d.member.next) {
        var p = $('[data-rwp-progress]'); p.hidden = false;
        $('[data-rwp-prog-lbl]').textContent = 'Annual eligible spend ' + rupee(d.member.eligibleSpend365) + ' / ' + rupee(d.member.next.threshold);
        $('[data-rwp-prog-more]').textContent = rupee(d.member.next.more) + ' more to unlock ' + (d.member.next.label || d.member.next.tier);
        $('[data-rwp-prog-bar]').style.width = Math.min(100, d.member.eligibleSpend365 / d.member.next.threshold * 100) + '%';
      }
    }).catch(function () {});
  }

  function init() {
    paintRules();
    fetch('api/rewards.php?action=public', { credentials: 'same-origin' }).then(function (r) { return r.ok ? r.json() : null; }).then(function (d) {
      if (!d) { wallet(!!(window.shCurrentUser && window.shCurrentUser())); return; }
      if (d.rules) R = d.rules; C = d.content;
      paintRules(); paintContent();
      wallet(d.loggedIn);
    }).catch(function () { wallet(false); });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
