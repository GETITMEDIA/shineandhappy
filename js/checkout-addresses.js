/* Checkout: choose a saved address (from My Account → My Addresses).
   Only shown to logged-in customers who have saved addresses. Fills the
   normal shipping fields so all existing validation / PIN lookup still runs. */
(function () {
  'use strict';
  var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var set = function (id, v) {
    var el = document.getElementById(id);
    if (!el || v == null) return;
    el.value = v;
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
  };
  function fill(a) {
    set('chkFullName', a.fullName);
    set('chkMobile', a.mobile);
    set('chkHouse', a.house);
    set('chkStreet', [a.street, a.area, a.landmark ? 'Near ' + a.landmark : ''].filter(Boolean).join(', '));
    set('chkCity', a.city);
    set('chkDistrict', a.district || a.city);
    set('chkState', a.state);
    set('chkPincode', a.pincode);
  }
  function render(list) {
    if (!document.getElementById('chkSavedAddrCss')) { var st = document.createElement('style'); st.id = 'chkSavedAddrCss'; st.textContent = '.chk-saved{margin:0 0 1.1rem;padding:1rem;border:1px solid #e3dccb;border-radius:14px;background:#fbf8f1}.chk-saved__title{margin:0 0 .6rem;font-weight:800;color:#103D30}.chk-saved__list{display:grid;gap:.55rem}.chk-saved__item{display:flex;gap:.6rem;align-items:flex-start;padding:.7rem .8rem;border:1.5px solid #e3dccb;border-radius:12px;background:#fff;cursor:pointer;font-size:14px;line-height:1.45;color:#2b3a33}.chk-saved__item:has(input:checked){border-color:#103D30;box-shadow:0 0 0 2px rgba(16,61,48,.12)}.chk-saved__item input{margin-top:.25rem;accent-color:#103D30}.chk-saved__item b{display:block;color:#103D30}.chk-saved__item small{color:#5f6d66}.chk-saved__manage{display:inline-block;margin-top:.6rem;font-size:13px;font-weight:700;color:#103D30}'; document.head.appendChild(st); }
    var anchor = document.getElementById('chkHouse');
    var card = anchor && anchor.closest('.gw-checkout-card');
    var head = card && card.querySelector('.gw-checkout-card__head');
    if (!head || document.getElementById('chkSavedAddr')) return;
    var box = document.createElement('div');
    box.id = 'chkSavedAddr';
    box.className = 'chk-saved';
    box.innerHTML = '<p class="chk-saved__title">Deliver to a saved address</p><div class="chk-saved__list" role="radiogroup" aria-label="Saved addresses">' +
      list.map(function (a, i) {
        return '<label class="chk-saved__item"><input type="radio" name="chkSavedAddr" value="' + i + '"' + (a.isDefault ? ' checked' : '') + '>' +
          '<span><b>' + esc(a.label || 'Home') + (a.isDefault ? ' · Default' : '') + '</b>' +
          esc(a.fullName) + ', ' + esc(a.house) + ', ' + esc(a.street) + ', ' + esc(a.city) + ' – ' + esc(a.pincode) + '<br><small>+91 ' + esc(a.mobile) + '</small></span></label>';
      }).join('') +
      '<label class="chk-saved__item"><input type="radio" name="chkSavedAddr" value="new"><span><b>Use a new address</b>Enter it below</span></label></div>' +
      '<a class="chk-saved__manage" href="my-account.html#addresses">Manage addresses</a>';
    head.insertAdjacentElement('afterend', box);
    box.addEventListener('change', function (e) {
      if (e.target.name !== 'chkSavedAddr') return;
      if (e.target.value === 'new') { ['chkHouse', 'chkStreet', 'chkCity', 'chkDistrict', 'chkState', 'chkPincode'].forEach(function (id) { set(id, ''); }); document.getElementById('chkHouse').focus(); return; }
      fill(list[+e.target.value]);
    });
    var def = list.filter(function (a) { return a.isDefault; })[0];
    var house = document.getElementById('chkHouse');
    if (def && house && !house.value) fill(def);
  }
  function load() {
    fetch('api/account.php', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) { if (d && Array.isArray(d.addresses) && d.addresses.length) render(d.addresses); })
      .catch(function () {});
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { setTimeout(load, 400); });
  else setTimeout(load, 400);
})();
