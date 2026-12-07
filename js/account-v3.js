/* ==========================================================================
   SHINE & HAPPY — MY ACCOUNT (Document 3)
   All data from api/account.php, api/rewards.php, api/wishlist.php (session-scoped).
   Sections by hash: #dashboard #profile #security #addresses #wishlist #orders[/all|active|delivered|cancelled]
   #returns #track[/ORDERID] #payments #rewards[/points|benefits|history|redeem] #notifications #help
   ========================================================================== */
(function () {
  'use strict';
  var D = null, RW = null, CSRF = '';
  var main = document.getElementById('acxMain');
  var esc = function (v) { return String(v == null ? '' : v).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
  var money = function (n) { n = Number(n) || 0; return '₹' + n.toLocaleString('en-IN', { minimumFractionDigits: n % 1 ? 2 : 0, maximumFractionDigits: 2 }); };
  var num = function (n) { return (Number(n) || 0).toLocaleString('en-IN'); };
  var dateF = function (iso, time) { if (!iso) return '—'; var d = new Date(iso); if (isNaN(d)) return '—'; var o = { day: '2-digit', month: 'short', year: 'numeric' }; if (time) { o.hour = '2-digit'; o.minute = '2-digit'; } return d.toLocaleString('en-IN', o); };
  var SEQ = ['Order Confirmed', 'Packed', 'Picked Up', 'Shipped', 'In Transit', 'Out for Delivery', 'Delivered'];
  var ICON = {
    box: '<svg viewBox="0 0 24 24"><path d="M21 8 12 3 3 8v8l9 5 9-5z"/><path d="M3 8l9 5 9-5M12 13v8"/></svg>',
    truck: '<svg viewBox="0 0 24 24"><path d="M1 4h14v12H1zM15 9h4l3 3v4h-7"/><circle cx="6" cy="18" r="2"/><circle cx="18" cy="18" r="2"/></svg>',
    check: '<svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/></svg>',
    wallet: '<svg viewBox="0 0 24 24"><rect x="2" y="6" width="20" height="14" rx="2"/><path d="M16 13h2M2 10h20"/></svg>',
    gift: '<svg viewBox="0 0 24 24"><path d="M3 9h18v4H3zM12 9v12M5 13v8h14v-8M12 9S11 4 8 4a2.5 2.5 0 0 0 0 5M12 9s1-5 4-5a2.5 2.5 0 0 1 0 5"/></svg>'
  };

  function api(body, isForm) {
    var opt = { method: 'POST', credentials: 'same-origin' };
    if (isForm) { body.append('csrf_token', CSRF); opt.body = body; }
    else { body.csrf_token = CSRF; opt.headers = { 'Content-Type': 'application/json' }; opt.body = JSON.stringify(body); }
    return fetch('api/account.php', opt).then(function (r) { return r.json().then(function (j) { j._ok = r.ok; return j; }); });
  }
  function flash(el, msg, bad) { if (!el) return; el.textContent = msg || ''; el.className = 'acx-msg' + (msg ? (bad ? ' is-err' : ' is-ok') : ''); }
  function displayName(p) {
    if (p.name && p.name.trim()) return p.name.trim();
    if (p.mobileLast4) return 'Shine ' + p.mobileLast4;
    if (p.email) return p.email.split('@')[0];
    return 'Shine Member';
  }

  /* ---------------- load ---------------- */
  function load(cb) {
    fetch('api/account.php', { credentials: 'same-origin', cache: 'no-store' })
      .then(function (r) { if (r.status === 401) throw new Error('guest'); return r.json(); })
      .then(function (d) { D = d; CSRF = d.csrfToken; return fetch('api/rewards.php?action=me', { credentials: 'same-origin' }).then(function (r) { return r.ok ? r.json() : null; }).catch(function () { return null; }); })
      .then(function (rw) { RW = rw; paintShell(); if (cb) cb(); else route(); })
      .catch(function () { guest(); });
  }
  function guest() {
    document.getElementById('acxGuest').hidden = false;
    document.getElementById('acxShell').hidden = true;
    var b = document.querySelector('[data-acx-login]');
    if (b && !b._b) { b._b = 1; b.addEventListener('click', function () { if (window.openAuthModal) window.openAuthModal('mobile', 'Log in to your Shine & Happy account.'); }); }
    document.addEventListener('glowora:auth-changed', function () { location.reload(); });
  }
  function paintShell() {
    document.getElementById('acxGuest').hidden = true;
    document.getElementById('acxShell').hidden = false;
    var n = displayName(D.profile);
    document.querySelectorAll('[data-acx-name]').forEach(function (e) { e.textContent = n; });
    var tier = RW && RW.member ? (RW.member.tierLabel || RW.member.tier) : 'Shine';
    document.querySelectorAll('[data-acx-tier]').forEach(function (e) { e.textContent = tier; });
  }

  /* ---------------- router ---------------- */
  function route() {
    if (!D) return;
    var h = (location.hash || '#dashboard').slice(1);
    var parts = h.split('/');
    var sec = parts[0] || 'dashboard', sub = parts[1] || '';
    var map = { dashboard: secDashboard, profile: secProfile, security: secSecurity, addresses: secAddresses, wishlist: secWishlist, orders: secOrders, returns: secReturns, track: secTrack, payments: secPayments, rewards: secRewards, notifications: secNotifications, help: secHelp };
    if (!map[sec]) sec = 'dashboard';
    main.innerHTML = '';
    map[sec](sub);
    document.querySelectorAll('#acxNav [data-sec]').forEach(function (a) { a.classList.toggle('is-on', a.getAttribute('data-sec') === sec || (sec === 'returns' || sec === 'track') && a.getAttribute('data-sec') === 'orders'); });
    document.querySelectorAll('#acxNav [data-sub]').forEach(function (a) { var s = a.getAttribute('data-sub'); a.classList.toggle('is-on', s === h || (h === 'orders' && s === 'orders/all') || (sec === 'track' && s === 'track') || (h === 'rewards' && s === 'rewards/points')); });
    var sel = document.getElementById('acxMobileMenu');
    if (sel) { var v = sec === 'orders' ? 'orders/all' : sec; if ([].some.call(sel.options, function (o) { return o.value === v; })) sel.value = v; }
    document.querySelectorAll('[data-bnav]').forEach(function (a) { a.classList.toggle('is-on', (a.getAttribute('data-bnav') === 'rewards') === (sec === 'rewards')); });
    var crumb = document.querySelector('[data-acx-crumb]'); var t = main.querySelector('h1'); if (crumb) crumb.textContent = 'My Account' + (t && sec !== 'dashboard' ? ' / ' + t.textContent : '');
    if (window.innerWidth < 900) window.scrollTo({ top: 0 });
  }
  function head(title, lead, actions) {
    return '<header class="acx-head"><div><h1>' + esc(title) + '</h1>' + (lead ? '<p>' + lead + '</p>' : '') + '</div>' + (actions || '') + '</header>';
  }
  function put(html) { main.insertAdjacentHTML('beforeend', html); }

  /* ---------------- DASHBOARD ---------------- */
  function secDashboard() {
    var p = D.profile, s = D.summary, b = RW && RW.balance, m = RW && RW.member;
    put('<section class="acx-welcome"><img src="image/logo/logo.jpeg" alt="Shine &amp; Happy" class="acx-avatar acx-avatar--lg" width="72" height="72" />' +
      '<div><p class="acx-eyebrow">Account Dashboard</p><h1>Welcome back, ' + esc(displayName(p)) + '</h1>' +
      '<p class="acx-welcome__meta"><span class="acx-badge">' + esc(m ? (m.tierLabel || m.tier) : 'Shine') + '</span><span>Member since ' + dateF(p.createdAt) + '</span></p></div>' +
      '<div class="acx-welcome__cta"><a class="acx-btn acx-btn--ghost" href="#track">Track Order</a><a class="acx-btn acx-btn--primary" href="category/all-products.html">Continue Shopping</a></div></section>');
    put('<div class="acx-stats">' +
      stat(ICON.box, 'Total orders', num(s.totalOrders)) + stat(ICON.truck, 'Active orders', num(s.activeOrders)) + stat(ICON.check, 'Delivered', num(s.deliveredOrders)) +
      stat(ICON.wallet, 'Net spend', money(s.netSpend)) + stat(ICON.gift, 'Shine Points', b ? num(b.available) + ' <small>' + money(RW.values.available) + '</small>' : '—', 'gold') + '</div>');
    put('<div class="acx-short"><a href="#orders/all">My Orders</a><a href="#track">Track Order</a><a href="#profile">Edit Profile</a><a href="#addresses">My Addresses</a><a href="#rewards">Shine Rewards</a><a href="category/all-products.html">Continue Shopping</a></div>');
    var recent = D.orders.filter(function (o) { return o.group !== 'pending'; }).slice(0, 3);
    put('<section class="acx-card"><div class="acx-card__h"><h2>Recent orders</h2><a href="#orders/all">View all</a></div>' + (recent.length ? recent.map(orderCard).join('') : emptyOrders()) + '</section>');
    bindOrderActions(main);
  }
  function stat(icon, label, val, tone) { return '<div class="acx-stat' + (tone ? ' acx-stat--' + tone : '') + '"><span class="acx-stat__i" aria-hidden="true">' + icon + '</span><span class="acx-stat__l">' + label + '</span><b class="acx-stat__v">' + val + '</b></div>'; }

  /* ---------------- PERSONAL INFORMATION ---------------- */
  function secProfile() {
    var p = D.profile;
    put(head('Personal Information', 'Your name is shown on your account. If you do not add a name, we show “Shine” with the last 4 digits of your mobile number.'));
    put('<section class="acx-card"><dl class="acx-dl">' +
      '<div><dt>Name</dt><dd><span data-pname>' + esc(p.name || 'Not added — shown as ' + displayName(p)) + '</span> <button type="button" class="acx-link" data-edit-name>Edit</button></dd></div>' +
      '<div><dt>Mobile</dt><dd>' + (p.mobileMasked ? esc(p.mobileMasked) + ' <span class="acx-ok">Verified</span>' : 'Not added') + ' <a class="acx-link" href="#security">Change</a></dd></div>' +
      '<div><dt>Email</dt><dd>' + (p.email ? esc(p.email) + ' <span class="acx-ok">Verified</span>' : 'Not added') + ' <a class="acx-link" href="#security">' + (p.email ? 'Change' : 'Add email') + '</a></dd></div>' +
      '<div><dt>Customer ID</dt><dd>' + esc(p.id) + ' <small class="acx-muted">(read-only)</small></dd></div>' +
      '<div><dt>Registration date</dt><dd>' + dateF(p.createdAt) + ' <small class="acx-muted">(read-only)</small></dd></div>' +
      '</dl><form class="acx-inline" data-name-form hidden><label>Full name<input name="name" maxlength="60" value="' + esc(p.name) + '" autocomplete="name" required /></label><div class="acx-row"><button class="acx-btn acx-btn--primary">Save</button><button type="button" class="acx-btn acx-btn--ghost" data-cancel>Cancel</button></div><p class="acx-msg" aria-live="polite"></p></form></section>');
    var f = main.querySelector('[data-name-form]');
    main.querySelector('[data-edit-name]').addEventListener('click', function () { f.hidden = false; f.name.focus(); });
    f.querySelector('[data-cancel]').addEventListener('click', function () { f.hidden = true; });
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      api({ action: 'update_profile', name: f.name.value }).then(function (j) {
        if (!j._ok) return flash(f.querySelector('.acx-msg'), j.error, true);
        D.profile.name = j.name; paintShell(); syncLocalUser(); route();
      });
    });
  }
  function syncLocalUser() { try { var u = JSON.parse(localStorage.getItem('glowora_auth_user_v1') || 'null'); if (u) { u.name = D.profile.name; localStorage.setItem('glowora_auth_user_v1', JSON.stringify(u)); } } catch (e) {} }

  /* ---------------- LOGIN & SECURITY ---------------- */
  function secSecurity() {
    var p = D.profile;
    put(head('Login & Security', 'Changes to your mobile number or email are made only after OTP verification.'));
    var cards = [
      ['mobile', 'Mobile number', p.mobileMasked || 'Not added', p.mobileMasked ? 'Change' : 'Add'],
      ['email', 'Email', p.email || 'Not added', p.email ? 'Change' : 'Add email'],
      ['password', 'Password', p.hasPassword ? '••••••••' : 'Not set — you log in with OTP', p.hasPassword ? 'Change password' : 'Create password']
    ];
    if (p.googleConnected) cards.push(['google', 'Google account', 'Connected' + (p.googleEmail ? ' · ' + p.googleEmail : ''), 'Disconnect']);
    else if (p.googleAvailable) cards.push(['google', 'Google account', 'Not connected', 'Connect']);
    put('<section class="acx-sec">' + cards.map(function (c) {
      return '<div class="acx-seccard" data-card="' + c[0] + '"><div><b>' + esc(c[1]) + '</b><span>' + esc(c[2]) + '</span></div><button type="button" class="acx-btn acx-btn--ghost acx-btn--sm" data-open="' + c[0] + '">' + esc(c[3]) + '</button><div class="acx-seccard__form" hidden></div></div>';
    }).join('') + '</section>');
    put('<p class="acx-note">For your safety: codes expire in 5 minutes, at most 3 codes can be requested in 15 minutes and 5 wrong attempts block a code. We never ask for your OTP on phone calls.</p>');
    main.querySelectorAll('[data-open]').forEach(function (b) {
      b.addEventListener('click', function () {
        var k = b.getAttribute('data-open'); var box = b.parentNode.querySelector('.acx-seccard__form');
        main.querySelectorAll('.acx-seccard__form').forEach(function (x) { if (x !== box) x.hidden = true; });
        if (k === 'google' && p.googleConnected) {
          if (!confirm('Disconnect Google sign-in from this account?')) return;
          return api({ action: 'disconnect_google' }).then(function (j) { if (j._ok) load(); else alert(j.error); });
        }
        box.hidden = !box.hidden; if (box.hidden) return;
        box.innerHTML = k === 'mobile' ? otpChangeForm('phone') : k === 'email' ? otpChangeForm('email') : k === 'password' ? passwordForm() : '<div id="acxGsi"></div><p class="acx-msg"></p>';
        if (k === 'mobile' || k === 'email') bindOtpChange(box, k === 'mobile' ? 'phone' : 'email');
        if (k === 'password') bindPassword(box);
        if (k === 'google') bindGoogle(box);
      });
    });
  }
  function otpChangeForm(kind) {
    var isP = kind === 'phone';
    return '<form class="acx-inline" data-step="1"><label>' + (isP ? 'New mobile number' : 'New email address') + '<input name="target" ' + (isP ? 'inputmode="numeric" maxlength="10" pattern="[6-9][0-9]{9}" placeholder="10-digit mobile"' : 'type="email" placeholder="name@example.com"') + ' required /></label>' +
      '<div class="acx-row"><button class="acx-btn acx-btn--primary acx-btn--sm" data-send>Send OTP</button></div>' +
      '<label data-otp hidden>Enter the 6-digit OTP<input name="otp" inputmode="numeric" maxlength="6" autocomplete="one-time-code" /></label>' +
      '<div class="acx-row" data-otp hidden><button type="button" class="acx-btn acx-btn--primary acx-btn--sm" data-verify>Verify &amp; update</button></div><p class="acx-msg" aria-live="polite"></p></form>';
  }
  function bindOtpChange(box, kind) {
    var f = box.querySelector('form'), msg = f.querySelector('.acx-msg');
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var body = kind === 'phone' ? { action: 'send_change_phone_otp', newPhone: f.target.value, countryCode: '+91' } : { action: 'send_change_email_otp', newEmail: f.target.value };
      api(body).then(function (j) { flash(msg, j._ok ? j.message : j.error, !j._ok); if (j._ok) f.querySelectorAll('[data-otp]').forEach(function (x) { x.hidden = false; }); });
    });
    f.querySelector('[data-verify]').addEventListener('click', function () {
      var body = kind === 'phone' ? { action: 'verify_change_phone_otp', newPhone: f.target.value, countryCode: '+91', otp: f.otp.value } : { action: 'verify_change_email_otp', newEmail: f.target.value, otp: f.otp.value };
      api(body).then(function (j) { flash(msg, j._ok ? j.message : j.error, !j._ok); if (j._ok) setTimeout(function () { load(); }, 900); });
    });
  }
  function pwField(name, label, ac) { return '<label>' + label + '<span class="acx-pw"><input type="password" name="' + name + '" autocomplete="' + ac + '" minlength="8" /><button type="button" class="acx-pw__t" aria-label="Show password">Show</button></span></label>'; }
  function passwordForm() {
    var has = D.profile.hasPassword;
    return '<form class="acx-inline" novalidate>' +
      (has ? '<div data-mode-cur>' + pwField('currentPassword', 'Current password', 'current-password') + '<button type="button" class="acx-link" data-use-otp>Forgot it? Reset with a security code</button></div>' : '<p class="acx-note">Your account uses OTP login. A password is optional — verify with a security code to create one.</p>') +
      '<div data-mode-otp' + (has ? ' hidden' : '') + '><div class="acx-row"><button type="button" class="acx-btn acx-btn--ghost acx-btn--sm" data-sec-otp="phone"' + (D.profile.hasMobile ? '' : ' hidden') + '>Send code to mobile</button><button type="button" class="acx-btn acx-btn--ghost acx-btn--sm" data-sec-otp="email"' + (D.profile.email ? '' : ' hidden') + '>Send code to email</button></div><label>Security code<input name="otp" inputmode="numeric" maxlength="6" autocomplete="one-time-code" /></label></div>' +
      pwField('newPassword', 'New password (8+ characters, letters &amp; numbers)', 'new-password') + pwField('confirmPassword', 'Confirm new password', 'new-password') +
      '<div class="acx-row"><button class="acx-btn acx-btn--primary acx-btn--sm">' + (has ? 'Change password' : 'Create password') + '</button></div><p class="acx-msg" aria-live="polite"></p></form>';
  }
  function bindPassword(box) {
    var f = box.querySelector('form'), msg = f.querySelector('.acx-msg'), useOtp = !D.profile.hasPassword;
    f.querySelectorAll('.acx-pw__t').forEach(function (t) { t.addEventListener('click', function () { var i = t.previousElementSibling; var show = i.type === 'password'; i.type = show ? 'text' : 'password'; t.textContent = show ? 'Hide' : 'Show'; t.setAttribute('aria-label', show ? 'Hide password' : 'Show password'); }); });
    var u = f.querySelector('[data-use-otp]'); if (u) u.addEventListener('click', function () { useOtp = true; f.querySelector('[data-mode-cur]').hidden = true; f.querySelector('[data-mode-otp]').hidden = false; });
    f.querySelectorAll('[data-sec-otp]').forEach(function (b) { b.addEventListener('click', function () { api({ action: 'send_security_otp', channel: b.getAttribute('data-sec-otp') }).then(function (j) { flash(msg, j._ok ? j.message : j.error, !j._ok); }); }); });
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var body = { action: 'change_password', newPassword: f.newPassword.value, confirmPassword: f.confirmPassword.value };
      if (useOtp) body.otp = f.otp.value; else body.currentPassword = f.currentPassword.value;
      api(body).then(function (j) { flash(msg, j._ok ? j.message : j.error, !j._ok); if (j._ok) { D.profile.hasPassword = true; f.reset(); } });
    });
  }
  function bindGoogle(box) {
    var id = D.profile.googleClientId, msg = box.querySelector('.acx-msg');
    function render() {
      window.google.accounts.id.initialize({ client_id: id, callback: function (r) { api({ action: 'connect_google', credential: r.credential }).then(function (j) { flash(msg, j._ok ? j.message : j.error, !j._ok); if (j._ok) setTimeout(load, 900); }); } });
      window.google.accounts.id.renderButton(box.querySelector('#acxGsi'), { theme: 'outline', size: 'large', text: 'continue_with', shape: 'pill' });
    }
    if (window.google && window.google.accounts) return render();
    var s = document.createElement('script'); s.src = 'https://accounts.google.com/gsi/client'; s.async = true; s.onload = render; s.onerror = function () { flash(msg, 'Google sign-in could not load. Please try again later.', true); }; document.head.appendChild(s);
  }

  /* ---------------- ADDRESSES ---------------- */
  var STATES = ['Andaman and Nicobar Islands', 'Andhra Pradesh', 'Arunachal Pradesh', 'Assam', 'Bihar', 'Chandigarh', 'Chhattisgarh', 'Dadra and Nagar Haveli and Daman and Diu', 'Delhi', 'Goa', 'Gujarat', 'Haryana', 'Himachal Pradesh', 'Jammu and Kashmir', 'Jharkhand', 'Karnataka', 'Kerala', 'Ladakh', 'Lakshadweep', 'Madhya Pradesh', 'Maharashtra', 'Manipur', 'Meghalaya', 'Mizoram', 'Nagaland', 'Odisha', 'Puducherry', 'Punjab', 'Rajasthan', 'Sikkim', 'Tamil Nadu', 'Telangana', 'Tripura', 'Uttar Pradesh', 'Uttarakhand', 'West Bengal'];
  function addrLine(a) { return [a.house, a.street, a.area, a.landmark ? 'Near ' + a.landmark : '', a.city, a.district && a.district !== a.city ? a.district : '', (a.state || '') + ' – ' + (a.pincode || ''), 'India'].filter(Boolean).join(', '); }
  function secAddresses() {
    var list = D.addresses || [];
    put(head('My Addresses', 'Saved addresses can be selected at checkout. Editing an address does not change the address of orders already placed.', '<button type="button" class="acx-btn acx-btn--primary" data-add-addr>+ Add Address</button>'));
    put('<div class="acx-addr-form" hidden></div>');
    put(list.length ? '<div class="acx-addrs">' + list.map(function (a) {
      return '<article class="acx-addr' + (a.isDefault ? ' is-default' : '') + '"><header><span class="acx-tag">' + esc(a.label || 'Home') + '</span>' + (a.isDefault ? '<span class="acx-ok">Default address</span>' : '') + '</header>' +
        '<b>' + esc(a.fullName) + '</b><p>' + esc(addrLine(a)) + '</p><p class="acx-muted">Phone: ' + esc(a.mobile) + (a.altMobile ? ' · Alt: ' + esc(a.altMobile) : '') + '</p>' +
        '<div class="acx-row"><button type="button" class="acx-link" data-edit="' + esc(a.id) + '">Edit</button><button type="button" class="acx-link acx-link--danger" data-del="' + esc(a.id) + '">Remove</button>' + (a.isDefault ? '' : '<button type="button" class="acx-link" data-def="' + esc(a.id) + '">Set as default</button>') + '</div></article>';
    }).join('') + '</div>' : '<div class="acx-empty"><p>No saved addresses yet.</p><button type="button" class="acx-btn acx-btn--primary" data-add-addr>+ Add Address</button></div>');
    main.querySelectorAll('[data-add-addr]').forEach(function (b) { b.addEventListener('click', function () { addrForm(null); }); });
    main.querySelectorAll('[data-edit]').forEach(function (b) { b.addEventListener('click', function () { addrForm(list.filter(function (a) { return a.id === b.getAttribute('data-edit'); })[0]); }); });
    main.querySelectorAll('[data-del]').forEach(function (b) { b.addEventListener('click', function () { if (confirm('Remove this address?')) api({ action: 'delete_address', addressId: b.getAttribute('data-del') }).then(function (j) { if (j._ok) { D.addresses = j.addresses; route(); } }); }); });
    main.querySelectorAll('[data-def]').forEach(function (b) { b.addEventListener('click', function () { api({ action: 'set_default_address', addressId: b.getAttribute('data-def') }).then(function (j) { if (j._ok) { D.addresses = j.addresses; route(); } }); }); });
  }
  function addrForm(a) {
    a = a || { label: 'Home', fullName: D.profile.name || '', mobile: '' };
    var box = main.querySelector('.acx-addr-form'); box.hidden = false;
    var f = function (n, l, req, extra) { return '<label>' + l + (req ? ' *' : '') + '<input name="' + n + '" value="' + esc(a[n] || (n === 'street' && !a.house ? '' : '')) + '"' + (req ? ' required' : '') + (extra || '') + ' /></label>'; };
    box.innerHTML = '<form class="acx-card acx-form" novalidate><h2>' + (a.id ? 'Edit address' : 'Add a new address') + '</h2>' +
      '<div class="acx-chips" role="radiogroup" aria-label="Address type">' + ['Home', 'Work', 'Other'].map(function (t) { return '<label class="acx-chip"><input type="radio" name="label" value="' + t + '"' + ((a.label || 'Home') === t ? ' checked' : '') + ' /> ' + t + '</label>'; }).join('') + '</div>' +
      '<div class="acx-grid2">' + f('fullName', 'Full name', 1, ' autocomplete="name" maxlength="60"') + f('mobile', 'Mobile number', 1, ' inputmode="numeric" maxlength="10" autocomplete="tel-national"') +
      f('house', 'House / flat / building', 1, ' autocomplete="address-line1"') + f('street', 'Street / road', 1, ' autocomplete="address-line2"') + f('area', 'Area / locality') + f('landmark', 'Landmark (optional)') +
      f('city', 'City / town', 1, ' autocomplete="address-level2"') + f('district', 'District (if different)') +
      '<label>State *<select name="state" required><option value="">Select state</option>' + STATES.map(function (s) { return '<option' + (a.state === s ? ' selected' : '') + '>' + s + '</option>'; }).join('') + '</select></label>' +
      f('pincode', 'PIN code', 1, ' inputmode="numeric" maxlength="6" autocomplete="postal-code"') + f('altMobile', 'Alternate phone (optional)', 0, ' inputmode="numeric" maxlength="10"') +
      '<label>Country<input value="India" disabled /></label></div>' +
      '<label class="acx-check"><input type="checkbox" name="isDefault"' + (a.isDefault ? ' checked' : '') + ' /> Make this my default address</label>' +
      '<div class="acx-row"><button class="acx-btn acx-btn--primary">Save address</button><button type="button" class="acx-btn acx-btn--ghost" data-cancel>Cancel</button></div><p class="acx-msg" aria-live="polite"></p></form>';
    var fm = box.querySelector('form');
    if (a.id && !a.house && a.street) { fm.house.value = a.street; fm.street.value = ''; }
    fm.querySelector('[data-cancel]').addEventListener('click', function () { box.hidden = true; box.innerHTML = ''; });
    fm.addEventListener('submit', function (e) {
      e.preventDefault();
      var body = { action: 'save_address', addressId: a.id || '' };
      ['fullName', 'mobile', 'house', 'street', 'area', 'landmark', 'city', 'district', 'state', 'pincode', 'altMobile'].forEach(function (k) { body[k] = fm[k].value; });
      body.label = (fm.querySelector('[name=label]:checked') || {}).value || 'Home'; body.isDefault = fm.isDefault.checked;
      api(body).then(function (j) { if (!j._ok) return flash(fm.querySelector('.acx-msg'), j.error, true); D.addresses = j.addresses; route(); });
    });
    box.scrollIntoView({ behavior: 'smooth', block: 'start' }); fm.fullName.focus();
  }

  /* ---------------- WISHLIST ---------------- */
  function secWishlist() {
    put(head('Wishlist', 'Products you saved. Tap the heart again to remove.'));
    var ids = (window.SHWishlist && window.SHWishlist.ids) || [];
    var list = (window.GLOWORA_PRODUCTS || []).filter(function (p) { return ids.indexOf(p.id) > -1; });
    put(list.length && window.shProductCard ? '<div class="acx-wish">' + list.map(function (p) { return window.shProductCard(p); }).join('') + '</div>' : '<div class="acx-empty"><p>Your wishlist is empty.</p><a class="acx-btn acx-btn--primary" href="category/all-products.html">Shop Now</a></div>');
  }

  /* ---------------- ORDERS ---------------- */
  var ORDER_TABS = [['all', 'All'], ['active', 'Active'], ['delivered', 'Delivered'], ['cancelled', 'Cancelled']];
  function statusTone(o) { return o.group === 'delivered' ? 'ok' : o.group === 'cancelled' ? 'bad' : o.group === 'pending' ? 'warn' : 'info'; }
  function payLabel(o) { return o.paymentStatus === 'Paid' ? 'Paid' : o.paymentStatus === 'Pending' ? 'Payment pending' : o.paymentStatus; }
  function emptyOrders() { return '<div class="acx-empty"><p>No orders here yet.</p><a class="acx-btn acx-btn--primary" href="category/all-products.html">Shop Now</a></div>'; }
  function orderCard(o) {
    var first = o.items[0] || {}, more = o.items.length - 1, qty = o.items.reduce(function (s, i) { return s + i.qty; }, 0);
    var img = first.image || (findP(first.id) || {}).image || 'image/logo/logo.jpeg';
    var rewards = o.rewards.earnPoints ? num(o.rewards.earnPoints) + ' pts · ' + esc(o.rewards.earnLabel) : esc(o.rewards.earnLabel);
    var ship = o.shipment && o.shipment.parcels && o.shipment.parcels[0];
    var acts = '<a class="acx-btn acx-btn--ghost acx-btn--sm" href="#track/' + encodeURIComponent(o.orderId) + '">' + (o.group === 'active' ? 'Track Order' : 'View Details') + '</a>';
    if (o.group !== 'pending') acts += '<button type="button" class="acx-btn acx-btn--ghost acx-btn--sm" data-buy="' + esc(o.orderId) + '">Buy Again</button>';
    if (o.group === 'delivered') {
      // Part 2: one "Write a review" link per delivered product → its product page review form
      o.items.forEach(function (it) { var p = findP(it.id); if (p) acts += '<a class="acx-btn acx-btn--ghost acx-btn--sm" href="product/product-detail.html?id=' + encodeURIComponent(p.id) + '#write-review">&#9998; Review' + (o.items.length > 1 ? ' ' + esc(p.name) : '') + '</a>'; });
      if (o.invoiceUrl) acts += '<a class="acx-btn acx-btn--ghost acx-btn--sm" href="' + esc(o.invoiceUrl) + '" target="_blank" rel="noopener">Invoice</a>';
      acts += '<a class="acx-btn acx-btn--ghost acx-btn--sm" href="#returns/' + encodeURIComponent(o.orderId) + '">Need Help</a>';
    }
    if (o.group === 'pending') acts = '<a class="acx-btn acx-btn--ghost acx-btn--sm" href="checkout.html">Complete payment</a>';
    var extra = '';
    if (o.group === 'active') extra = miniTimeline(o.status) + '<p class="acx-muted">Points from this order are <b>pending</b> and cannot be redeemed until delivery and the return period are over.</p>';
    if (o.group === 'delivered') extra = '<p class="acx-muted">Delivered on <b>' + dateF(o.deliveredAt, true) + '</b>' + (o.claimable ? ' · Report damage or a problem by ' + dateF(o.claimDeadline, true) : '') + '</p>';
    if (o.group === 'cancelled') extra = '<p class="acx-muted">' + (o.cancelReason ? 'Reason: ' + esc(o.cancelReason) + ' · ' : '') + 'Cancelled ' + dateF(o.cancelledAt) + ' · Refund: ' + esc(o.refundStatus || (o.paymentStatus === 'Paid' ? 'Being processed' : 'No payment taken')) + (o.refundReference ? ' (ref ' + esc(o.refundReference) + ')' : '') + (o.rewards.redeemPoints ? ' · ' + num(o.rewards.redeemPoints) + ' redeemed points restored' : '') + '</p>';
    return '<article class="acx-order">' +
      '<img src="' + esc(img) + '" alt="" class="acx-order__img" loading="lazy" onerror="this.src=\'image/logo/logo.jpeg\'" />' +
      '<div class="acx-order__body"><div class="acx-order__top"><b>' + esc(first.name || 'Order') + (more > 0 ? ' <small>+ ' + more + ' more</small>' : '') + '</b><span class="acx-pill acx-pill--' + statusTone(o) + '">' + esc(o.group === 'pending' ? 'Awaiting payment' : o.status) + '</span></div>' +
      '<p class="acx-order__meta">Order <b>' + esc(o.orderId) + '</b> · ' + dateF(o.createdAt) + ' · Qty ' + qty + ' · <b>' + money(o.finalAmount) + '</b></p>' +
      '<p class="acx-order__meta">Payment: ' + esc(payLabel(o)) + (ship ? ' · ' + esc(ship.courier) + ' AWB ' + esc(ship.awb) : '') + ' · Rewards: ' + rewards + '</p>' + extra +
      '<div class="acx-row">' + acts + '</div></div></article>';
  }
  function miniTimeline(st) {
    var i = SEQ.indexOf(st);
    return '<ol class="acx-steps" aria-label="Order progress">' + SEQ.map(function (s, k) { return '<li class="' + (i >= 0 && k <= i ? 'is-done' : '') + (k === i ? ' is-now' : '') + '"><span></span>' + esc(s) + '</li>'; }).join('') + '</ol>' + (i < 0 && st ? '<p class="acx-pill acx-pill--warn" style="display:inline-block">' + esc(st) + '</p>' : '');
  }
  function findP(id) { return (window.GLOWORA_PRODUCTS || []).filter(function (p) { return p.id === id; })[0]; }
  function secOrders(sub) {
    sub = sub || 'all';
    put(head('My Orders', 'Search, track and manage your orders.'));
    put('<div class="acx-tabs" role="tablist">' + ORDER_TABS.map(function (t) { var c = D.orders.filter(function (o) { return t[0] === 'all' ? o.group !== 'pending' || true : o.group === t[0]; }).length; return '<a role="tab" href="#orders/' + t[0] + '" class="' + (sub === t[0] ? 'is-on' : '') + '" aria-selected="' + (sub === t[0]) + '">' + t[1] + ' <small>' + c + '</small></a>'; }).join('') + '<a href="#returns">Returns &amp; Refunds</a><a href="#track">Track Shipment</a></div>');
    put('<label class="acx-search"><span class="acx-sr">Search orders</span><input type="search" placeholder="Search by order ID or product" data-osearch /></label><div data-olist></div>');
    var listEl = main.querySelector('[data-olist]');
    function paint() {
      var q = (main.querySelector('[data-osearch]').value || '').toLowerCase().trim();
      var rows = D.orders.filter(function (o) { return (sub === 'all' || o.group === sub) && (!q || o.orderId.toLowerCase().indexOf(q) > -1 || o.items.some(function (i) { return (i.name || '').toLowerCase().indexOf(q) > -1; })); });
      listEl.innerHTML = rows.length ? rows.map(orderCard).join('') : emptyOrders();
      bindOrderActions(listEl);
    }
    main.querySelector('[data-osearch]').addEventListener('input', paint);
    paint();
  }
  function bindOrderActions(root) {
    root.querySelectorAll('[data-buy]').forEach(function (b) {
      b.addEventListener('click', function () {
        var o = D.orders.filter(function (x) { return x.orderId === b.getAttribute('data-buy'); })[0]; if (!o) return;
        var added = 0, missing = [];
        o.items.forEach(function (i) { var p = findP(i.id) || (window.GLOWORA_PRODUCTS || []).filter(function (x) { return x.name === i.name; })[0]; if (p && window.gloworaStore) { window.gloworaStore.addToCart(p.id, i.qty || 1, null, b); added++; } else missing.push(i.name); });
        if (window.shToast) window.shToast(added ? 'Added ' + added + ' product(s) to your bag' + (missing.length ? ' (' + missing.length + ' no longer available)' : '') : 'These products are no longer available.');
      });
    });
    root.querySelectorAll('[data-review]').forEach(function (b) { b.addEventListener('click', function () { if (window.shOpenReviewModal) window.shOpenReviewModal(b.getAttribute('data-review')); }); });
  }

  /* ---------------- TRACK SHIPMENT ---------------- */
  function secTrack(oid) {
    oid = decodeURIComponent(oid || '');
    var trackable = D.orders.filter(function (o) { return o.group === 'active' || o.group === 'delivered'; });
    put(head('Track Shipment', 'Our team updates the courier, AWB / tracking number, receipt and status by hand after the courier picks up your parcel. For the latest courier scan, use the official courier link.'));
    if (!trackable.length) return put(emptyOrders());
    var o = trackable.filter(function (x) { return x.orderId === oid; })[0] || D.orders.filter(function (x) { return x.orderId === oid; })[0] || trackable[0];
    put('<label class="acx-search"><span>Order</span><select data-tsel>' + D.orders.filter(function (x) { return x.group !== 'pending'; }).map(function (x) { return '<option value="' + esc(x.orderId) + '"' + (x.orderId === o.orderId ? ' selected' : '') + '>' + esc(x.orderId) + ' · ' + esc(x.status) + '</option>'; }).join('') + '</select></label>');
    main.querySelector('[data-tsel]').addEventListener('change', function (e) { location.hash = '#track/' + encodeURIComponent(e.target.value); });
    var s = o.shipment || { parcels: [], timeline: [] };
    var parcels = s.parcels.length ? s.parcels.map(function (p, i) {
      return '<div class="acx-parcel"><dl class="acx-dl acx-dl--tight"><div><dt>Courier</dt><dd>' + esc(p.courier || '—') + '</dd></div><div><dt>AWB / tracking ID</dt><dd><b>' + esc(p.awb) + '</b> <button type="button" class="acx-link" data-copy="' + esc(p.awb) + '">Copy</button></dd></div>' +
        '<div><dt>Dispatch date</dt><dd>' + dateF(s.dispatchedAt, true) + '</dd></div><div><dt>Courier receipt</dt><dd>' + (p.receiptUrl ? '<a class="acx-link" href="' + esc(p.receiptUrl) + '" target="_blank" rel="noopener">View</a> · <a class="acx-link" href="' + esc(p.receiptUrl) + '" download>Download</a>' : 'Not uploaded yet') + '</dd></div></dl>' +
        (p.trackingUrl ? '<a class="acx-btn acx-btn--primary acx-btn--sm" href="' + esc(p.trackingUrl) + '" target="_blank" rel="noopener noreferrer">Official ' + esc(p.courier) + ' tracking ↗</a>' : '') + (s.parcels.length > 1 ? '<small class="acx-muted"> Parcel ' + (i + 1) + ' of ' + s.parcels.length + '</small>' : '') + '</div>';
    }).join('') : '<p class="acx-muted">Courier details will appear here after the parcel is handed to the courier partner.</p>';
    var tl = s.timeline.slice().reverse();
    put('<section class="acx-card"><div class="acx-card__h"><h2>' + esc(o.orderId) + '</h2><span class="acx-pill acx-pill--' + statusTone(o) + '">' + esc(o.status) + '</span></div>' +
      '<p class="acx-muted">Latest status (manually updated): <b>' + esc(o.status) + '</b> · Last updated: <b>' + dateF(s.lastUpdatedAt, true) + '</b></p>' + miniTimeline(o.status) + parcels + '</section>');
    put('<section class="acx-card"><h2>Status history</h2>' + (tl.length ? '<ol class="acx-tl">' + tl.map(function (t) { return '<li><b>' + esc(t.status) + '</b><span>' + dateF(t.at, true) + (t.location ? ' · ' + esc(t.location) : '') + '</span>' + (t.note ? '<p>' + esc(t.note) + '</p>' : '') + '</li>'; }).join('') + '</ol>' : '<p class="acx-muted">No updates yet.</p>') + '<p class="acx-note">This is not live courier tracking. Need help? <a href="#help">Contact support</a> (Monday–Saturday, 10 AM–6 PM IST).</p></section>');
    main.querySelectorAll('[data-copy]').forEach(function (b) { b.addEventListener('click', function () { try { navigator.clipboard.writeText(b.getAttribute('data-copy')); b.textContent = 'Copied'; } catch (e) {} }); });
  }

  /* ---------------- RETURNS & REFUNDS ---------------- */
  function secReturns(oid) {
    oid = decodeURIComponent(oid || '');
    put(head('Returns & Refunds', 'Damaged, wrong or missing product? Report it within <b>24 hours of delivery</b> with photos and your unboxing video link (see <a href="return-refund-policy.html">Return &amp; Refund Policy</a>). Shine Points for the order stay on hold until the claim is closed.'));
    var claimable = D.orders.filter(function (o) { return o.claimable; });
    if (claimable.length) {
      var sel = claimable.filter(function (o) { return o.orderId === oid; })[0] || claimable[0];
      put('<form class="acx-card acx-form" data-claim><h2>Raise a claim</h2><div class="acx-grid2">' +
        '<label>Order<select name="orderId">' + claimable.map(function (o) { return '<option value="' + esc(o.orderId) + '"' + (o === sel ? ' selected' : '') + '>' + esc(o.orderId) + ' · delivered ' + dateF(o.deliveredAt) + '</option>'; }).join('') + '</select></label>' +
        '<label>Problem<select name="type"><option>Damaged product</option><option>Leakage / broken seal</option><option>Wrong product</option><option>Missing product</option><option>Other</option></select></label></div>' +
        '<fieldset class="acx-fs"><legend>Product(s) affected</legend><div data-claim-items></div></fieldset>' +
        '<label>What happened?<textarea name="description" maxlength="1000" rows="3" required placeholder="Describe the problem"></textarea></label>' +
        '<div class="acx-grid2"><label>Photos (1–4, JPG/PNG/WEBP, max 6 MB each)<input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple required /></label><label>Unboxing video link (Google Drive / WhatsApp / YouTube)<input name="videoLink" type="url" placeholder="https://" /></label></div>' +
        '<div class="acx-chips" role="radiogroup" aria-label="Preferred resolution"><label class="acx-chip"><input type="radio" name="resolution" value="Refund" checked /> Refund</label><label class="acx-chip"><input type="radio" name="resolution" value="Replacement" /> Replacement</label></div>' +
        '<div class="acx-row"><button class="acx-btn acx-btn--primary">Submit claim</button></div><p class="acx-msg" aria-live="polite"></p></form>');
      var fm = main.querySelector('[data-claim]');
      var paintItems = function () { var o = claimable.filter(function (x) { return x.orderId === fm.orderId.value; })[0]; fm.querySelector('[data-claim-items]').innerHTML = o.items.map(function (i) { return '<label class="acx-check"><input type="checkbox" name="items[]" value="' + esc(i.id) + '" /> ' + esc(i.name) + ' × ' + i.qty + '</label>'; }).join(''); };
      paintItems(); fm.orderId.addEventListener('change', paintItems);
      fm.addEventListener('submit', function (e) {
        e.preventDefault();
        var fd = new FormData(fm); fd.append('action', 'submit_claim');
        var btn = fm.querySelector('button'); btn.disabled = true;
        api(fd, true).then(function (j) { btn.disabled = false; flash(fm.querySelector('.acx-msg'), j._ok ? j.message : j.error, !j._ok); if (j._ok) setTimeout(function () { load(function () { location.hash = '#returns'; route(); }); }, 1200); }).catch(function () { btn.disabled = false; });
      });
    } else {
      put('<p class="acx-note">No delivered orders are inside the 24-hour claim window right now. For anything else, please <a href="#help">contact support</a>.</p>');
    }
    var claims = D.claims || [];
    put('<section class="acx-card"><h2>Your requests</h2>' + (claims.length ? claims.map(function (c) {
      var steps = ['Submitted', 'Under Review', 'Decision'];
      var at = c.status === 'Submitted' ? 0 : c.status === 'Under Review' ? 1 : 2;
      return '<article class="acx-claim"><div class="acx-order__top"><b>' + esc(c.id) + ' · ' + esc(c.type) + '</b><span class="acx-pill acx-pill--' + (/Rejected/.test(c.status) ? 'bad' : /Refunded|Replacement Sent|Closed/.test(c.status) ? 'ok' : 'info') + '">' + esc(c.status) + '</span></div>' +
        '<p class="acx-order__meta">Order ' + esc(c.orderId) + ' · ' + dateF(c.createdAt) + ' · Requested: ' + esc(c.resolution) + '</p>' +
        '<ol class="acx-steps acx-steps--3">' + steps.map(function (s, k) { return '<li class="' + (k <= at ? 'is-done' : '') + '"><span></span>' + s + '</li>'; }).join('') + '</ol>' +
        (c.decisionReason ? '<p><b>Decision:</b> ' + esc(c.decisionReason) + '</p>' : '') +
        (c.refundAmount != null ? '<p>Refund: <b>' + money(c.refundAmount) + '</b>' + (c.refundReference ? ' · ref ' + esc(c.refundReference) : '') + '</p>' : '') +
        (c.replacementOrderId ? '<p>Replacement order: ' + esc(c.replacementOrderId) + '</p>' : '') +
        '<p class="acx-muted">Rewards: ' + (/Submitted|Under Review|Refund Pending/.test(c.status) ? 'On hold until the claim is closed' : /Refunded/.test(c.status) ? 'Points for refunded products reversed' : 'Released') + '</p>' +
        (c.photos.length ? '<div class="acx-thumbs">' + c.photos.map(function (u, i) { return '<a href="' + esc(u) + '" target="_blank" rel="noopener"><img src="' + esc(u) + '" alt="Claim photo ' + (i + 1) + '" loading="lazy" /></a>'; }).join('') + '</div>' : '') + '</article>';
    }).join('') : '<p class="acx-muted">You have not raised any return or refund requests.</p>') + '</section>');
  }

  /* ---------------- PAYMENTS ---------------- */
  function secPayments() {
    put(head('Payments & Transactions', 'Payments are processed securely by Razorpay and confirmed on our server. We never store your card details.'));
    var rows = D.payments || [];
    put(rows.length ? '<div class="acx-tablewrap"><table class="acx-table"><thead><tr><th>Date</th><th>Order</th><th>Razorpay transaction ID</th><th>Amount</th><th>Status</th><th>Refund</th><th>Invoice</th></tr></thead><tbody>' + rows.map(function (p) {
      return '<tr><td data-l="Date">' + dateF(p.paymentDate, true) + '</td><td data-l="Order">' + esc(p.orderId) + '</td><td data-l="Transaction ID"><code>' + esc(p.paymentId) + '</code></td><td data-l="Amount"><b>' + money(p.amount) + '</b></td><td data-l="Status"><span class="acx-pill acx-pill--' + (p.status === 'Paid' ? 'ok' : /Refund/.test(p.status) ? 'info' : 'bad') + '">' + esc(p.status) + '</span></td><td data-l="Refund">' + esc(p.refundStatus) + (p.refundReference !== '—' ? '<br><small>' + esc(p.refundReference) + '</small>' : '') + '</td><td data-l="Invoice">' + (p.invoiceUrl ? '<a class="acx-link" href="' + esc(p.invoiceUrl) + '" target="_blank" rel="noopener">View</a>' : '—') + '</td></tr>';
    }).join('') + '</tbody></table></div>' : '<div class="acx-empty"><p>No payments yet.</p></div>');
  }

  /* ---------------- SHINE REWARDS ---------------- */
  function secRewards(sub) {
    sub = sub || 'points';
    if (!RW || !RW.balance) { put(head('Shine Rewards', '')); return put('<p class="acx-note">Shine Rewards could not be loaded right now. Please try again.</p>'); }
    var b = RW.balance, m = RW.member, r = RW.rules, pv = RW.pointValue;
    put(head('Shine Rewards', 'Shop • Earn • Redeem • Repeat', '<a class="acx-btn acx-btn--ghost" href="rewards.html">About the program</a>'));
    put('<div class="acx-tabs">' + [['points', 'Points'], ['benefits', 'Benefits'], ['history', 'History'], ['redeem', 'How to Redeem']].map(function (t) { return '<a href="#rewards/' + t[0] + '" class="' + (sub === t[0] ? 'is-on' : '') + '">' + t[1] + '</a>'; }).join('') + '</div>');
    if (sub === 'points') {
      put('<section class="acx-wallet"><div class="acx-wallet__top"><span class="acx-badge acx-badge--gold">' + esc(m.tierLabel || m.tier) + '</span><span>' + (m.discountPercent > 0 ? m.discountPercent + '% off every eligible purchase · ' : '') + 'Earn 2% in rewards (₹100 = ' + m.earnPer100 + ' points)</span></div>' +
        '<div class="acx-wallet__big"><small>Available Shine Points</small><b>' + num(b.available) + '</b><span>Reward value ' + money(b.available * pv) + '</span></div>' +
        '<div class="acx-wallet__grid"><div><small>Pending</small><b>' + num(b.pending) + '</b></div><div><small>Redeemed</small><b>' + num(b.redeemed) + '</b></div><div><small>Expired</small><b>' + num(b.expired) + '</b></div><div><small>Reversed</small><b>' + num(b.reversed) + '</b></div></div>' +
        '<p class="acx-wallet__exp">' + (b.nextExpiry ? 'Next expiry: <b>' + num(b.nextExpiry.points) + ' points on ' + dateF(b.nextExpiry.date) + '</b>' : 'No points expiring soon') + (b.negative ? ' · Negative balance ' + num(b.negative) + ' pts (adjusted from future earnings)' : '') + '</p>' +
        (m.next ? '<div class="acx-prog"><div class="acx-prog__l"><span>Annual eligible spend ' + money(m.eligibleSpend365) + ' / ' + money(m.next.threshold) + '</span><span><b>Unlock ' + esc(m.next.label || m.next.tier) + (m.next.discountPercent ? ' (' + m.next.discountPercent + '% off)' : '') + '</b> · ' + money(m.next.more) + ' more to qualify</span></div><div class="acx-prog__b"><i style="width:' + Math.min(100, m.eligibleSpend365 / m.next.threshold * 100) + '%"></i></div></div>' : '') +
        '<div class="acx-row"><a class="acx-btn acx-btn--gold" href="checkout.html">Redeem at Checkout</a><a class="acx-btn acx-btn--line" href="#rewards/history">Points History</a><a class="acx-btn acx-btn--line" href="#rewards/benefits">Benefits</a></div></section>');
      var notes = (RW.notifications || []).slice(0, 5);
      if (notes.length) put('<section class="acx-card"><h2>Rewards updates</h2><ul class="acx-notes">' + notes.map(function (n) { return '<li class="' + (n.read ? '' : 'is-new') + '"><span>' + esc(n.message) + '</span><small>' + dateF(n.createdAt, true) + '</small></li>'; }).join('') + '</ul></section>');
      fetch('api/rewards.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/x-www-form-urlencoded' }, body: 'action=notifications-read' }).catch(function () {});
    }
    if (sub === 'benefits') {
      put('<div class="acx-tiers">' + r.tiers.map(function (t, i) { var on = t.name === m.tier; return '<article class="acx-tier' + (on ? ' is-on' : '') + '"><h3>' + esc(t.label || t.name) + (on ? ' <small>Your level</small>' : '') + '</h3><p>' + (i ? 'Annual eligible spending ' + money(t.threshold) : 'Free registration') + ' · <b>' + (t.discountPercent > 0 ? t.discountPercent + '% off' : 'Earn 2%') + '</b></p><ul>' + t.benefits.map(function (x) { return '<li>' + esc(x) + '</li>'; }).join('') + '</ul></article>'; }).join('') + '</div><p class="acx-note">Support for all members: Monday–Saturday, 10 AM–6 PM IST; Sunday closed.</p>');
    }
    if (sub === 'history') {
      var h = RW.history || [];
      put(h.length ? '<div class="acx-tablewrap"><table class="acx-table"><thead><tr><th>Date</th><th>Activity</th><th>Order</th><th>Points</th><th>Value</th><th>Status</th><th>Expires</th></tr></thead><tbody>' + h.map(function (x) { return '<tr><td data-l="Date">' + dateF(x.date) + '</td><td data-l="Activity">' + esc(x.type) + '</td><td data-l="Order">' + esc(x.orderId || '—') + '</td><td data-l="Points" class="' + (x.points < 0 ? 'acx-neg' : 'acx-pos') + '">' + (x.points > 0 ? '+' : '') + num(x.points) + '</td><td data-l="Value">' + money(x.value) + '</td><td data-l="Status">' + esc(x.status) + '</td><td data-l="Expires">' + (x.expiresAt ? dateF(x.expiresAt) : '—') + '</td></tr>'; }).join('') + '</tbody></table></div>' : '<div class="acx-empty"><p>No points activity yet.</p></div>');
    }
    if (sub === 'redeem') {
      put('<section class="acx-card"><ol class="acx-howto"><li>Add products to your bag. Your <b>product subtotal must be at least ' + money(r.minOrder) + '</b> (shipping not included).</li><li>At checkout, tap <b>Apply Shine Points</b>. You need at least <b>' + r.minRedeemPoints + ' available points</b>.</li><li>You can use up to <b>' + r.maxRedeemPercent + '% of the product subtotal</b> (1 point = ' + money(pv) + '). Points expiring first are used first.</li><li>Points from the order you are placing are pending and cannot be used on the same order.</li><li>If the payment fails or the order is cancelled, your points are returned with their original expiry date.</li></ol><a class="acx-btn acx-btn--gold" href="checkout.html">Go to checkout</a></section>');
    }
  }

  /* ---------------- NOTIFICATIONS ---------------- */
  function secNotifications() {
    var p = D.profile.notificationPrefs;
    put(head('Notification Preferences', 'Choose what we send you. Order and delivery updates are always sent because they are about your purchase.'));
    var row = function (k, t, d, dis) { return '<label class="acx-toggle"><span><b>' + t + '</b><small>' + d + '</small></span><input type="checkbox" name="' + k + '"' + (p[k] ? ' checked' : '') + (dis ? ' disabled' : '') + ' /></label>'; };
    put('<form class="acx-card" data-prefs>' + row('orderUpdates', 'Order &amp; delivery updates', 'Order confirmation, courier & status updates', true) + row('rewards', 'Shine Rewards', 'Points credited, redeemed and expiry reminders') + row('offers', 'Offers &amp; new launches', 'Occasional offers (no spam)') +
      '<h3>Channels</h3>' + row('whatsapp', 'WhatsApp', 'On your verified mobile number') + row('email', 'Email', D.profile.email ? 'To ' + esc(D.profile.email) : 'Add an email in Login & Security') +
      '<div class="acx-row"><button class="acx-btn acx-btn--primary">Save preferences</button></div><p class="acx-msg" aria-live="polite"></p></form>');
    var f = main.querySelector('[data-prefs]');
    f.addEventListener('submit', function (e) {
      e.preventDefault();
      var body = { action: 'save_notification_prefs' };
      ['orderUpdates', 'rewards', 'offers', 'whatsapp', 'email'].forEach(function (k) { body[k] = f[k].checked; });
      api(body).then(function (j) { flash(f.querySelector('.acx-msg'), j._ok ? j.message : j.error, !j._ok); if (j._ok) D.profile.notificationPrefs = j.prefs; });
    });
  }

  /* ---------------- HELP ---------------- */
  function secHelp() {
    var s = D.support;
    put(head('Help & Support', 'We are here ' + esc(s.hours) + '. Messages received outside these hours are answered on the next working day.'));
    put('<div class="acx-help"><a class="acx-helpcard" href="https://wa.me/' + esc(s.whatsapp) + '?text=' + encodeURIComponent('Hello Shine & Happy, I need help with my order.') + '" target="_blank" rel="noopener noreferrer"><b>WhatsApp</b><span>' + esc(s.phone) + '</span></a>' +
      '<a class="acx-helpcard" href="mailto:' + esc(s.email) + '"><b>Email</b><span>' + esc(s.email) + '</span></a>' +
      '<a class="acx-helpcard" href="#returns"><b>Returns &amp; Refunds</b><span>Report damage within 24 hours of delivery</span></a>' +
      '<a class="acx-helpcard" href="#track"><b>Track Shipment</b><span>Courier, AWB &amp; receipt</span></a>' +
      '<a class="acx-helpcard" href="faqs.html"><b>FAQs</b><span>Orders, delivery, payments, rewards</span></a>' +
      '<a class="acx-helpcard" href="contact.html"><b>Contact us</b><span>All contact options</span></a></div>');
    put('<p class="acx-note">Support hours: ' + esc(s.hours) + '. Please keep your Order ID ready.</p>');
  }

  /* ---------------- init ---------------- */
  function logout() {
    fetch('api/login.php?action=logout&role=customer', { credentials: 'same-origin' }).finally(function () {
      try { localStorage.removeItem('glowora_auth_user_v1'); } catch (e) {}
      location.href = 'index.html';
    });
  }
  function init() {
    window.addEventListener('hashchange', route);
    document.querySelectorAll('[data-acx-logout]').forEach(function (b) { b.addEventListener('click', logout); });
    var sel = document.getElementById('acxMobileMenu'); if (sel) sel.addEventListener('change', function () { location.hash = '#' + sel.value; });
    load();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init); else init();
})();
