/* ==========================================================================
   MY ACCOUNT DASHBOARD CONTROLLER (js/my-account.js)
   Connects Luxury E-Commerce UI to /api/account.php & /api/track-order.php
   ========================================================================== */
(function () {
  var ACCOUNT_DATA = null;
  var STAGES = [
    'Order Placed',
    'Processing',
    'Packed',
    'Shipped',
    'In Transit',
    'Out for Delivery',
    'Delivered'
  ];

  function esc(v) {
    return String(v == null ? '' : v)
      .replace(/&/g, '&amp;').replace(/</g, '&lt;')
      .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
  }

  function showMsg(text, isErr) {
    var el = document.getElementById('maGlobalMsg');
    if (!el) return;
    el.innerHTML = '<div class="ma-alert ' + (isErr ? 'ma-alert--err' : 'ma-alert--ok') + '">' + esc(text) + '</div>';
    window.scrollTo({ top: 120, behavior: 'smooth' });
  }

  function stageIdx(status) {
    var map = {
      'Awaiting Payment': 0,
      'Order Placed': 0,
      'New': 0,
      'Payment Successful': 0,
      'Confirmed & Processing': 1,
      'Order Confirmed': 1,
      'Processing': 1,
      'Order Processing': 1,
      'Shipment Booked': 1,
      'Packed': 2,
      'Picked Up': 3,
      'Shipped': 3,
      'In Transit': 4,
      'Reached Destination Hub': 4,
      'Out for Delivery': 5,
      'Delivered': 6
    };
    return map.hasOwnProperty(status) ? map[status] : 0;
  }

  function buildProgressHtml(order) {
    var cur = stageIdx(order.orderStatus || '');
    var times = {};
    (order.timeline || []).forEach(function (t) {
      times[t.status] = (t.date || '') + ' ' + (t.time || '');
    });
    return '<div class="ma-progress">' + STAGES.map(function (st, idx) {
      var cls = 'ma-pstep';
      if ((order.orderStatus || '') === 'Delivered' || idx < cur) cls += ' is-done';
      else if (idx === cur) cls += ' is-current';
      return '<div class="' + cls + '">' + esc(st) + (times[st] ? '<small>' + esc(times[st]) + '</small>' : '') + '</div>';
    }).join('') + '</div>';
  }

  function statusBadgeClass(st) {
    if (st === 'Delivered' || st === 'Paid') return 'ma-status ma-status--ok';
    if (st === 'Cancelled' || st === 'Failed' || st === 'Rejected') return 'ma-status ma-status--err';
    if (st === 'In Transit' || st === 'Shipped' || st === 'Out for Delivery') return 'ma-status ma-status--info';
    return 'ma-status';
  }

  function emptyStateHtml(title, desc, ctaText, ctaHref) {
    return '<div class="ma-empty">' +
      '<div class="ma-empty__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path d="M6 2L3 6v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6l-3-4z"/><line x1="3" y1="6" x2="21" y2="6"/><path d="M16 10a4 4 0 0 1-8 0"/></svg></div>' +
      '<h3>' + esc(title) + '</h3>' +
      '<p>' + esc(desc) + '</p>' +
      (ctaText ? '<a href="' + esc(ctaHref || 'index.html') + '" class="ma-btn ma-btn--primary">' + esc(ctaText) + '</a>' : '') +
    '</div>';
  }

  function switchView(viewKey, clickedBtn) {
    document.querySelectorAll('.ma-nav-item[data-view]').forEach(function (btn) {
      if (clickedBtn) {
        btn.classList.toggle('is-active', btn === clickedBtn);
      } else {
        var isFirstMatch = btn.getAttribute('data-view') === viewKey && btn.hasAttribute('data-primary');
        btn.classList.toggle('is-active', isFirstMatch || (!document.querySelector('.ma-nav-item[data-primary][data-view="' + viewKey + '"]') && btn.getAttribute('data-view') === viewKey));
      }
    });
    document.querySelectorAll('.ma-panel[data-panel]').forEach(function (p) {
      var keys = (p.getAttribute('data-panel') || '').split(/\s+/);
      p.classList.toggle('is-active', keys.indexOf(viewKey) !== -1);
    });
    var mobileSel = document.getElementById('maMobileNav');
    if (mobileSel && mobileSel.querySelector('option[value="' + viewKey + '"]')) {
      mobileSel.value = viewKey;
    }
    if (viewKey.indexOf('orders-') === 0 && ACCOUNT_DATA) {
      renderOrdersPanel(viewKey.replace('orders-', ''));
    }
  }
  window.maSwitchView = switchView;

  function renderOrdersPanel(filter) {
    if (!ACCOUNT_DATA) return;
    var orders = ACCOUNT_DATA.orders || [];
    var filtered = orders.filter(function (o) {
      var st = o.orderStatus || '';
      var pay = o.paymentStatus || '';
      if (filter === 'active') return st !== 'Delivered' && st !== 'Cancelled' && pay !== 'Failed';
      if (filter === 'delivered') return st === 'Delivered';
      if (filter === 'cancelled') return st === 'Cancelled' || pay === 'Cancelled' || pay === 'Failed';
      if (filter === 'refunds') return !!(o.refundStatus && o.refundStatus !== '—') || st === 'Cancelled';
      return true;
    });

    var titles = {
      all: 'All Orders',
      active: 'Active Orders',
      delivered: 'Delivered Orders',
      cancelled: 'Cancelled Orders',
      refunds: 'Return & Refund Status'
    };
    document.getElementById('maOrdersHeading').textContent = titles[filter] || 'My Orders';

    var listEl = document.getElementById('maOrdersContainer');
    if (!filtered.length) {
      listEl.innerHTML = emptyStateHtml(
        'No orders in "' + (titles[filter] || 'this view') + '" yet',
        'Explore our handmade Ayurvedic soaps, serums, hair oils, and botanical skincare.',
        'Explore Botanicals',
        'index.html#creative-categories'
      );
      return;
    }

    listEl.innerHTML = filtered.map(function (o) {
      var firstItem = (o.items && o.items[0]) || {};
      var extraCount = Math.max(0, (o.items || []).length - 1);
      var itemTitle = (firstItem.name || 'Botanical Product') + (extraCount > 0 ? ' + ' + extraCount + ' more item(s)' : '');
      var totalQty = (o.items || []).reduce(function (a, i) { return a + parseInt(i.qty || 1, 10); }, 0);
      var delivText = o.deliveredAt ? 'Delivered on ' + o.deliveredAt.slice(0, 10) : (o.expectedDeliveryDate ? 'Expected: ' + o.expectedDeliveryDate : '');

      return '<article class="ma-order-card">' +
        '<div class="ma-order-card__head">' +
          '<div class="ma-order-meta">' +
            '<div><span>Order Placed</span><strong>' + esc((o.createdAt || '').slice(0, 10)) + '</strong></div>' +
            '<div><span>Total Paid</span><strong>&#8377;' + parseInt(o.finalAmount || 0, 10) + '</strong></div>' +
            '<div><span>Courier</span><strong>' + esc(o.actualCourierName || o.selectedCourierName || 'Pending') + '</strong></div>' +
            '<div><span>Order #</span><strong>' + esc(o.orderId) + '</strong></div>' +
          '</div>' +
          '<div style="display:flex;gap:0.45rem;flex-wrap:wrap;">' +
            '<span class="' + statusBadgeClass(o.paymentStatus) + '">Payment: ' + esc(o.paymentStatus || 'Pending') + '</span>' +
            '<span class="' + statusBadgeClass(o.orderStatus) + '">' + esc(o.orderStatus || 'Placed') + '</span>' +
          '</div>' +
        '</div>' +
        '<div class="ma-order-card__body">' +
          '<div class="ma-order-item">' +
            (firstItem.image ? '<img src="' + esc(firstItem.image) + '" alt="' + esc(itemTitle) + '">' : '') +
            '<div>' +
              '<strong style="font-size:0.98rem;color:#111827;display:block;">' + esc(itemTitle) + '</strong>' +
              '<div style="font-size:0.83rem;color:#4b5563;margin-top:3px;">Qty: ' + totalQty + ' &bull; Price: &#8377;' + parseInt(firstItem.price || 0, 10) + '</div>' +
              (delivText ? '<div style="font-size:0.78rem;color:#047857;font-weight:700;margin-top:4px;">' + esc(delivText) + '</div>' : '') +
            '</div>' +
          '</div>' +
          '<div class="ma-order-actions">' +
            '<button type="button" class="ma-btn ma-btn--outline" onclick="maViewOrderDetail(\'' + esc(o.orderId) + '\')">View Order Details</button>' +
            '<button type="button" class="ma-btn ma-btn--primary" onclick="maTrackOrderById(\'' + esc(o.orderId) + '\')">Track Package</button>' +
          '</div>' +
        '</div>' +
      '</article>';
    }).join('');
  }

  window.maViewOrderDetail = function (orderId) {
    if (!ACCOUNT_DATA) return;
    var o = (ACCOUNT_DATA.orders || []).find(function (x) { return x.orderId === orderId; });
    if (!o) return;
    var sa = o.shippingAddress || {};

    var itemsRows = (o.items || []).map(function (it) {
      return '<tr>' +
        '<td>' + (it.image ? '<img src="' + esc(it.image) + '" alt="" style="width:46px;height:46px;object-fit:contain;border-radius:8px;border:1px solid #f1f5f9;">' : '') + '</td>' +
        '<td><strong>' + esc(it.name) + '</strong></td>' +
        '<td>' + parseInt(it.qty || 1, 10) + '</td>' +
        '<td>&#8377;' + parseInt(it.price || 0, 10) + '</td>' +
        '<td><strong>&#8377;' + parseInt(it.lineTotal || (it.price * it.qty) || 0, 10) + '</strong></td>' +
      '</tr>';
    }).join('');

    var histHtml = (o.timeline || []).map(function (h) {
      return '<li style="margin-bottom:0.4rem;"><strong>' + esc(h.status) + '</strong>' +
        (h.location ? ' &mdash; ' + esc(h.location) : '') +
        (h.date ? ' <small style="color:#6b7280;">(' + esc(h.date + ' ' + (h.time || '')) + ')</small>' : '') +
        (h.description ? '<div style="font-size:0.8rem;color:#4b5563;">' + esc(h.description) + '</div>' : '') + '</li>';
    }).join('');

    document.getElementById('maOrderDetailContent').innerHTML =
      '<div class="ma-card__head">' +
        '<div><h2 class="ma-card__title">Order # ' + esc(o.orderId) + '</h2><p class="ma-card__sub">Ordered on ' + esc((o.createdAt || '').slice(0, 16)) + '</p></div>' +
        '<button type="button" class="ma-btn ma-btn--outline" onclick="maGoBackOrders()">&larr; Back to Orders</button>' +
      '</div>' +
      '<div class="ma-form-grid" style="margin-bottom:1.25rem;">' +
        '<div style="background:#faf7f2;padding:1rem;border-radius:12px;border:1px solid #f1ece4;">' +
          '<strong style="font-size:0.74rem;text-transform:uppercase;color:#6b7280;display:block;margin-bottom:0.35rem;">Shipping Address</strong>' +
          '<div><strong>' + esc(o.customer && o.customer.name) + '</strong></div>' +
          '<div style="font-size:0.84rem;color:#374151;">' + esc((sa.house || '') + ', ' + (sa.street || '') + ', ' + (sa.city || '') + ', ' + (sa.state || '') + ' - ' + (sa.pincode || '')) + '</div>' +
          '<div style="font-size:0.82rem;color:#4b5563;margin-top:4px;">Phone: ' + esc(o.customer && o.customer.mobile) + '</div>' +
        '</div>' +
        '<div style="background:#faf7f2;padding:1rem;border-radius:12px;border:1px solid #f1ece4;">' +
          '<strong style="font-size:0.74rem;text-transform:uppercase;color:#6b7280;display:block;margin-bottom:0.35rem;">Payment Information</strong>' +
          '<div style="font-size:0.84rem;">Method: <strong>' + esc(o.paymentMethod || 'Razorpay') + '</strong></div>' +
          '<div style="font-size:0.84rem;margin:3px 0;">Status: <span class="' + statusBadgeClass(o.paymentStatus) + '">' + esc(o.paymentStatus || 'Pending') + '</span></div>' +
          '<div style="font-size:0.8rem;color:#4b5563;">Txn ID: <code>' + esc(o.razorpayPaymentId || o.razorpayOrderId || '—') + '</code></div>' +
        '</div>' +
        '<div style="background:#faf7f2;padding:1rem;border-radius:12px;border:1px solid #f1ece4;">' +
          '<strong style="font-size:0.74rem;text-transform:uppercase;color:#6b7280;display:block;margin-bottom:0.35rem;">Order Summary</strong>' +
          '<div style="font-size:0.84rem;">Subtotal: <strong>&#8377;' + parseInt(o.productSubtotal || 0, 10) + '</strong></div>' +
          '<div style="font-size:0.84rem;">Shipping: <strong>&#8377;' + parseInt(o.courierCharge || 0, 10) + '</strong></div>' +
          '<div style="font-size:0.95rem;margin-top:4px;color:#e86a33;"><strong>Grand Total: &#8377;' + parseInt(o.finalAmount || 0, 10) + '</strong></div>' +
        '</div>' +
      '</div>' +
      '<div class="ma-table-wrap" style="margin-bottom:1.25rem;">' +
        '<table class="ma-table"><thead><tr><th>Image</th><th>Product</th><th>Qty</th><th>Price</th><th>Total</th></tr></thead><tbody>' + itemsRows + '</tbody></table>' +
      '</div>' +
      '<div style="background:#fffaf7;border:1px solid #fed7aa;border-radius:14px;padding:1.15rem;">' +
        '<div style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:0.5rem;">' +
          '<strong>Courier: ' + esc(o.actualCourierName || o.selectedCourierName || 'Pending') + ' &bull; AWB: <code>' + esc(o.trackingId || 'Not Assigned') + '</code></strong>' +
          '<span class="' + statusBadgeClass(o.orderStatus) + '">' + esc(o.orderStatus || '') + '</span>' +
        '</div>' +
        '<div style="font-size:0.82rem;color:#4b5563;margin-top:0.35rem;">' +
          'Shipping Date: ' + esc(o.shippingDate || 'Pending') +
          (o.expectedDeliveryDate ? ' &bull; Expected Delivery: ' + esc(o.expectedDeliveryDate) : '') +
          (o.currentLocation ? ' &bull; Current Location: ' + esc(o.currentLocation) : '') +
        '</div>' +
        buildProgressHtml(o) +
        (histHtml ? '<ul style="margin:0.5rem 0 0.75rem 1.2rem;font-size:0.82rem;">' + histHtml + '</ul>' : '') +
        (o.actualTrackingUrl ? '<a href="' + esc(o.actualTrackingUrl) + '" target="_blank" rel="noopener noreferrer" class="ma-btn ma-btn--primary">Track Order on ' + esc(o.actualCourierName) + ' &nearr;</a>' : '') +
      '</div>';

    document.querySelectorAll('.ma-panel[data-panel]').forEach(function (p) {
      p.classList.toggle('is-active', p.getAttribute('data-panel') === 'order-detail');
    });
  };

  window.maGoBackOrders = function () { switchView('orders-all'); };

  window.maTrackOrderById = function (queryId) {
    document.getElementById('maTrackQueryInput').value = queryId;
    switchView('track-order');
    runLiveTrack(queryId);
  };

  function runLiveTrack(q) {
    var box = document.getElementById('maTrackResultBox');
    box.innerHTML = '<p style="color:#6b7280;">Checking live shipment tracking...</p>';
    fetch('api/track-order.php?q=' + encodeURIComponent(q))
      .then(function (r) { return r.json(); })
      .then(function (res) {
        if (!res || !res.success) {
          box.innerHTML = '<div class="ma-alert ma-alert--err">' + esc((res && res.error) || 'Tracking details not found.') + '</div>';
          return;
        }
        var t = res.tracking;
        var hist = (t.history || []).map(function (h) {
          return '<li style="margin-bottom:0.35rem;"><strong>' + esc(h.status || '') + '</strong>' +
            (h.location ? ' &mdash; ' + esc(h.location) : '') +
            (h.date ? ' <small style="color:#6b7280;">(' + esc(h.date + ' ' + (h.time || '')) + ')</small>' : '') + '</li>';
        }).join('');
        box.innerHTML = '<div style="border:1px solid #fed7aa;border-radius:14px;padding:1.15rem;background:#fffaf7;">' +
          '<div style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:0.5rem;">' +
            '<strong>Order # ' + esc(t.orderId) + ' &bull; ' + esc(t.courierName || 'Courier') + '</strong>' +
            '<span class="' + statusBadgeClass(t.currentStatus) + '">' + esc(t.currentStatus) + '</span>' +
          '</div>' +
          '<div style="font-size:0.84rem;color:#4b5563;margin-top:0.35rem;">' +
            'AWB: <code>' + esc(t.trackingId || 'Pending') + '</code> &bull; Booking: ' + esc(t.bookingDate || '—') +
            (t.expectedDeliveryDate ? ' &bull; Expected: ' + esc(t.expectedDeliveryDate) : '') +
          '</div>' +
          buildProgressHtml({ orderStatus: t.currentStatus, timeline: t.history || [] }) +
          (hist ? '<ul style="margin:0.5rem 0 0.75rem 1.2rem;font-size:0.83rem;">' + hist + '</ul>' : '') +
          (t.officialTrackingUrl ? '<a href="' + esc(t.officialTrackingUrl) + '" target="_blank" rel="noopener noreferrer" class="ma-btn ma-btn--primary">Open Official ' + esc(t.courierName) + ' Tracking &nearr;</a>' : '') +
        '</div>';
      });
  }

  function renderAddresses(list) {
    var box = document.getElementById('maAddrGrid');
    if (!list.length) {
      box.innerHTML = emptyStateHtml('No Saved Addresses', 'Add a delivery address above for faster checkout.', '', '');
      return;
    }
    box.innerHTML = list.map(function (a) {
      return '<div class="ma-addr-card ' + (a.isDefault ? 'is-default' : '') + '">' +
        '<div>' +
          (a.isDefault ? '<span class="ma-status ma-status--ok" style="margin-bottom:0.45rem;">Default Address</span>' : '') +
          '<div style="font-weight:700;color:#111827;">' + esc(a.fullName) + '</div>' +
          '<div style="font-size:0.84rem;color:#374151;margin:0.3rem 0;">' + esc(a.street) + ', ' + esc(a.city) + ', ' + esc(a.state) + ' - ' + esc(a.pincode) + ', ' + esc(a.country) + '</div>' +
          '<div style="font-size:0.82rem;color:#6b7280;">Phone: ' + esc(a.mobile) + '</div>' +
        '</div>' +
        '<div style="display:flex;gap:0.45rem;flex-wrap:wrap;">' +
          '<button type="button" class="ma-btn ma-btn--outline" style="padding:0.35rem 0.75rem;font-size:0.76rem;" onclick=\'maEditAddr(' + JSON.stringify(a) + ')\'>Edit</button>' +
          (!a.isDefault ? '<button type="button" class="ma-btn ma-btn--outline" style="padding:0.35rem 0.75rem;font-size:0.76rem;" onclick="maSetDefaultAddr(\'' + esc(a.id) + '\')">Set Default</button>' : '') +
          '<button type="button" class="ma-btn ma-btn--danger" style="padding:0.35rem 0.75rem;font-size:0.76rem;" onclick="maDeleteAddr(\'' + esc(a.id) + '\')">Delete</button>' +
        '</div>' +
      '</div>';
    }).join('');
  }

  function renderAll(data) {
    ACCOUNT_DATA = data;
    var p = data.profile || {};
    var s = data.summary || {};
    var orders = data.orders || [];

    document.getElementById('maGreetName').textContent = p.name || 'Customer';
    document.getElementById('maHeroIdBadge').textContent = p.id || '';
    document.getElementById('maHeroEmailBadge').textContent = p.email || '';
    document.getElementById('maHeroPhoneBadge').textContent = p.mobile || '';
    document.getElementById('maHeroAvatar').innerHTML = p.profilePicture
      ? '<img src="' + esc(p.profilePicture) + '" alt="">'
      : esc((p.name || 'S').charAt(0).toUpperCase());

    document.getElementById('kpiTotalOrders').textContent = s.totalOrders || 0;
    document.getElementById('kpiActiveOrders').textContent = s.activeOrders || 0;
    document.getElementById('kpiDeliveredOrders').textContent = s.deliveredOrders || 0;
    document.getElementById('kpiTotalSpent').innerHTML = '&#8377;' + (s.totalSpent || 0);
    document.getElementById('navAllCount').textContent = orders.length;

    document.getElementById('profId').value = p.id || '';
    document.getElementById('profReg').value = (p.createdAt || '').slice(0, 10) || '—';
    document.getElementById('profName').value = p.name || '';
    document.getElementById('profEmail').value = p.email || '';
    document.getElementById('profMobile').value = p.mobile || '';
    document.getElementById('profBilling').value = p.billingAddress || '';
    document.getElementById('profShipping').value = p.shippingAddress || '';

    document.getElementById('secEmail').value = p.email || '';
    document.getElementById('secMobile').value = p.mobile ? ((p.countryCode || '+91') + ' ' + p.mobile) : '';

    var pwCurWrap = document.getElementById('pwCurrentWrap');
    var pwCurInput = document.getElementById('pwCurrent');
    var pwHeading = document.getElementById('secPwHeading');
    if (pwCurWrap && pwCurInput) {
      if (p.hasPassword) {
        pwCurWrap.style.display = 'block';
        pwCurInput.required = true;
        if (pwHeading) pwHeading.textContent = 'Change Password';
      } else {
        pwCurWrap.style.display = 'none';
        pwCurInput.required = false;
        if (pwHeading) pwHeading.textContent = 'Create Password (Optional)';
      }
    }

    var gStatus = document.getElementById('secGoogleStatusText');
    var gDiscBtn = document.getElementById('secDisconnectGoogleBtn');
    if (gStatus) {
      if (p.googleConnected) {
        gStatus.textContent = 'Connected to Google' + (p.googleEmail ? ' (' + p.googleEmail + ')' : '') + '.';
        if (gDiscBtn) gDiscBtn.style.display = 'inline-flex';
      } else {
        gStatus.textContent = 'Not connected to a Google account.';
        if (gDiscBtn) gDiscBtn.style.display = 'none';
      }
    }

    renderOrdersPanel('all');
    renderAddresses(data.addresses || []);

    var pays = data.payments || [];
    document.getElementById('maPaymentsTable').innerHTML = !pays.length
      ? emptyStateHtml('No Payment Transactions Yet', 'Your verified Razorpay payments and transaction receipts will appear here after placing an order.', 'Shop Best Sellers', 'index.html#best-sellers')
      : '<div class="ma-table-wrap"><table class="ma-table"><thead><tr><th>Order ID</th><th>Payment / Txn ID</th><th>Date</th><th>Method</th><th>Amount</th><th>Status</th><th>Refund</th></tr></thead><tbody>' +
        pays.map(function (py) {
          return '<tr><td><strong>' + esc(py.orderId) + '</strong></td><td><code>' + esc(py.paymentId) + '</code></td><td>' + esc((py.paymentDate || '').slice(0, 16)) + '</td><td>' + esc(py.paymentMethod) + '</td><td><strong>&#8377;' + parseInt(py.amount || 0, 10) + '</strong></td><td><span class="' + statusBadgeClass(py.status) + '">' + esc(py.status) + '</span></td><td>' + esc(py.refundStatus || '—') + '</td></tr>';
        }).join('') + '</tbody></table></div>';
  }

  function safeParseJson(text) {
    try {
      return JSON.parse(text);
    } catch (_) {
      return null;
    }
  }

  function postAccount(payload, onOk) {
    payload.csrf_token = ACCOUNT_DATA ? ACCOUNT_DATA.csrfToken : '';
    fetch('api/account.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    })
      .then(function (r) { return r.text(); })
      .then(function (text) {
        var d = safeParseJson(text);
        if (!d) {
          showMsg('Invalid server response. Please try again.', true);
          return;
        }
        if (d.success) onOk(d);
        else showMsg(d.error || 'Action failed.', true);
      })
      .catch(function () {
        showMsg('Network error. Please check your connection.', true);
      });
  }

  window.maEditAddr = function (a) {
    document.getElementById('addrId').value = a.id || '';
    document.getElementById('addrName').value = a.fullName || '';
    document.getElementById('addrMobile').value = a.mobile || '';
    document.getElementById('addrStreet').value = a.street || '';
    document.getElementById('addrCity').value = a.city || '';
    document.getElementById('addrState').value = a.state || '';
    document.getElementById('addrPin').value = a.pincode || '';
    document.getElementById('addrCountry').value = a.country || 'India';
    document.getElementById('addrDefault').checked = !!a.isDefault;
    document.getElementById('addrName').focus();
  };
  window.maResetAddr = function () {
    document.getElementById('addrId').value = '';
    document.getElementById('maAddressForm').reset();
    document.getElementById('addrCountry').value = 'India';
  };
  window.maSetDefaultAddr = function (id) {
    postAccount({ action: 'set_default_address', addressId: id }, function (d) { renderAddresses(d.addresses || []); showMsg('Default delivery address updated.'); });
  };
  window.maDeleteAddr = function (id) {
    postAccount({ action: 'delete_address', addressId: id }, function (d) { renderAddresses(d.addresses || []); showMsg('Address deleted.'); });
  };

  function loadAccount() {
    var cached = null;
    try {
      cached = JSON.parse(localStorage.getItem('glowora_auth_user_v1') || 'null');
    } catch (_) {}

    if (cached) {
      document.getElementById('maAuthGate').style.display = 'none';
      document.getElementById('maDashboardShell').style.display = 'block';
      renderAll({
        success: true,
        profile: {
          id: cached.id || 'USR-101',
          name: cached.name || 'Customer',
          email: cached.email || '',
          mobile: cached.mobile || '',
          countryCode: cached.countryCode || '+91',
          createdAt: cached.createdAt || new Date().toISOString()
        },
        summary: {
          totalOrders: 0,
          activeOrders: 0,
          deliveredOrders: 0,
          totalSpent: 0
        },
        orders: JSON.parse(localStorage.getItem('glowora_local_orders_v1') || '[]'),
        addresses: [],
        payments: []
      });
    }

    var primaryUrl = 'api/account.php';
    if (window.location.protocol === 'file:' || ((window.location.hostname === 'localhost' || window.location.hostname === '127.0.0.1') && window.location.port && window.location.port !== '8080')) {
      primaryUrl = 'http://localhost:8080/api/account.php';
    }

    fetch(primaryUrl, { credentials: 'include' })
      .then(function (r) {
        if (r.status === 401) {
          if (!cached) {
            document.getElementById('maAuthGate').style.display = 'block';
            document.getElementById('maDashboardShell').style.display = 'none';
          }
          return null;
        }
        return r.text();
      })
      .then(function (rawText) {
        if (!rawText) return;
        var data = safeParseJson(rawText);
        if (!data || !data.success) {
          if (!cached) {
            document.getElementById('maAuthGate').style.display = 'block';
            document.getElementById('maDashboardShell').style.display = 'none';
          }
          return;
        }
        document.getElementById('maAuthGate').style.display = 'none';
        document.getElementById('maDashboardShell').style.display = 'block';
        renderAll(data);
      })
      .catch(function () {
        if (!cached) {
          document.getElementById('maAuthGate').style.display = 'block';
          document.getElementById('maDashboardShell').style.display = 'none';
        }
      });
  }

  // Bind navigation (single active highlight!)
  document.querySelectorAll('.ma-nav-item[data-view]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.getElementById('maGlobalMsg').innerHTML = '';
      switchView(btn.getAttribute('data-view'), btn);
    });
  });
  document.getElementById('maMobileNav').addEventListener('change', function (e) {
    if (e.target.value === 'logout') {
      document.getElementById('maLogoutBtn').click();
      return;
    }
    switchView(e.target.value);
  });

  // Bind forms
  var openAuthBtn = document.getElementById('maOpenNewAuthBtn');
  if (openAuthBtn) {
    openAuthBtn.addEventListener('click', function () {
      if (window.gloworaAuthCheckout && typeof window.gloworaAuthCheckout.openAuthModal === 'function') {
        window.gloworaAuthCheckout.openAuthModal('email', 'Sign in with Email, Phone (OTP), or Google.');
      } else if (window.gloworaStore && typeof window.gloworaStore.openAuthModal === 'function') {
        window.gloworaStore.openAuthModal('email', 'Sign in with Email, Phone (OTP), or Google.');
      } else if (typeof window.openAuthModal === 'function') {
        window.openAuthModal('email', 'Sign in with Email, Phone (OTP), or Google.');
      }
    });
  }

  // Change Email OTP flow
  var sendEmailOtpBtn = document.getElementById('secSendEmailOtpBtn');
  var verifyEmailOtpBtn = document.getElementById('secVerifyEmailOtpBtn');
  if (sendEmailOtpBtn) {
    sendEmailOtpBtn.addEventListener('click', function () {
      var newEmail = document.getElementById('secNewEmail').value.trim();
      postAccount({ action: 'send_change_email_otp', newEmail: newEmail }, function (d) {
        document.getElementById('secNewEmailOtpWrap').style.display = 'block';
        verifyEmailOtpBtn.style.display = 'inline-flex';
        showMsg(d.message || 'Verification code sent.');
      });
    });
  }
  if (verifyEmailOtpBtn) {
    verifyEmailOtpBtn.addEventListener('click', function () {
      var newEmail = document.getElementById('secNewEmail').value.trim();
      var otp = document.getElementById('secNewEmailOtp').value.trim();
      postAccount({ action: 'verify_change_email_otp', newEmail: newEmail, otp: otp }, function (d) {
        document.getElementById('secNewEmailOtpWrap').style.display = 'none';
        verifyEmailOtpBtn.style.display = 'none';
        document.getElementById('secNewEmail').value = '';
        document.getElementById('secNewEmailOtp').value = '';
        showMsg(d.message || 'Email updated successfully.');
        loadAccount();
      });
    });
  }

  // Change Phone OTP flow
  var sendPhoneOtpBtn = document.getElementById('secSendPhoneOtpBtn');
  var verifyPhoneOtpBtn = document.getElementById('secVerifyPhoneOtpBtn');
  if (sendPhoneOtpBtn) {
    sendPhoneOtpBtn.addEventListener('click', function () {
      var countryCode = document.getElementById('secPhoneCc').value;
      var newPhone = document.getElementById('secNewPhone').value.trim();
      postAccount({ action: 'send_change_phone_otp', countryCode: countryCode, newPhone: newPhone }, function (d) {
        document.getElementById('secNewPhoneOtpWrap').style.display = 'block';
        verifyPhoneOtpBtn.style.display = 'inline-flex';
        showMsg(d.message || 'OTP sent.');
      });
    });
  }
  if (verifyPhoneOtpBtn) {
    verifyPhoneOtpBtn.addEventListener('click', function () {
      var countryCode = document.getElementById('secPhoneCc').value;
      var newPhone = document.getElementById('secNewPhone').value.trim();
      var otp = document.getElementById('secNewPhoneOtp').value.trim();
      postAccount({ action: 'verify_change_phone_otp', countryCode: countryCode, newPhone: newPhone, otp: otp }, function (d) {
        document.getElementById('secNewPhoneOtpWrap').style.display = 'none';
        verifyPhoneOtpBtn.style.display = 'none';
        document.getElementById('secNewPhone').value = '';
        document.getElementById('secNewPhoneOtp').value = '';
        showMsg(d.message || 'Phone updated successfully.');
        loadAccount();
      });
    });
  }

  // Disconnect Google
  var discGoogleBtn = document.getElementById('secDisconnectGoogleBtn');
  if (discGoogleBtn) {
    discGoogleBtn.addEventListener('click', function () {
      postAccount({ action: 'disconnect_google' }, function (d) {
        showMsg(d.message || 'Google disconnected.');
        loadAccount();
      });
    });
  }

  // Forgot Password OTP reset inside Security section
  var forgotPwBtn = document.getElementById('secForgotPwBtn');
  var forgotBox = document.getElementById('secForgotBox');
  var resetState = { channel: 'email', target: '' };
  if (forgotPwBtn && forgotBox) {
    forgotPwBtn.addEventListener('click', function () {
      forgotBox.style.display = forgotBox.style.display === 'none' ? 'block' : 'none';
    });
  }
  var sendResetOtpBtn = document.getElementById('secSendResetOtpBtn');
  if (sendResetOtpBtn) {
    sendResetOtpBtn.addEventListener('click', function () {
      var identifier = document.getElementById('secResetId').value.trim();
      fetch('backend/auth/index.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ action: 'send_reset_otp', identifier: identifier })
      })
        .then(function (r) { return r.text(); })
        .then(function (text) {
          var d = safeParseJson(text);
          if (!d) {
            showMsg('Invalid server response.', true);
            return;
          }
          if (d.success) {
            resetState.channel = d.channel;
            resetState.target = d.target;
            document.getElementById('secResetStep2').style.display = 'block';
            showMsg(d.message || 'Reset code sent.');
          } else {
            showMsg(d.error || 'Could not send reset code.', true);
          }
        })
        .catch(function () {
          showMsg('Network error while requesting password reset.', true);
        });
    });
  }
  var confirmResetBtn = document.getElementById('secConfirmResetBtn');
  if (confirmResetBtn) {
    confirmResetBtn.addEventListener('click', function () {
      fetch('backend/auth/index.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          action: 'reset_password_otp',
          channel: resetState.channel,
          target: resetState.target,
          otp: document.getElementById('secResetOtp').value.trim(),
          newPassword: document.getElementById('secResetNewPw').value,
          confirmPassword: document.getElementById('secResetConfPw').value
        })
      })
        .then(function (r) { return r.text(); })
        .then(function (text) {
          var d = safeParseJson(text);
          if (!d) {
            showMsg('Invalid server response.', true);
            return;
          }
          if (d.success) {
            forgotBox.style.display = 'none';
            document.getElementById('secResetStep2').style.display = 'none';
            showMsg(d.message || 'Password reset successfully.');
            loadAccount();
          } else {
            showMsg(d.error || 'Reset failed.', true);
          }
        })
        .catch(function () {
          showMsg('Network error while updating password.', true);
        });
    });
  }

  document.getElementById('maProfileForm').addEventListener('submit', function (e) {
    e.preventDefault();
    postAccount({
      action: 'update_profile',
      name: document.getElementById('profName').value.trim(),
      email: document.getElementById('profEmail').value.trim(),
      mobile: document.getElementById('profMobile').value.trim(),
      billingAddress: document.getElementById('profBilling').value.trim(),
      shippingAddress: document.getElementById('profShipping').value.trim()
    }, function (d) { showMsg(d.message || 'Profile updated successfully.'); loadAccount(); });
  });

  document.getElementById('maSecurityForm').addEventListener('submit', function (e) {
    e.preventDefault();
    postAccount({
      action: 'change_password',
      currentPassword: document.getElementById('pwCurrent').value,
      newPassword: document.getElementById('pwNew').value,
      confirmPassword: document.getElementById('pwConfirm').value
    }, function (d) { document.getElementById('maSecurityForm').reset(); showMsg(d.message || 'Password updated.'); });
  });

  document.getElementById('maAddressForm').addEventListener('submit', function (e) {
    e.preventDefault();
    postAccount({
      action: 'save_address',
      addressId: document.getElementById('addrId').value,
      fullName: document.getElementById('addrName').value.trim(),
      mobile: document.getElementById('addrMobile').value.trim(),
      street: document.getElementById('addrStreet').value.trim(),
      city: document.getElementById('addrCity').value.trim(),
      state: document.getElementById('addrState').value.trim(),
      pincode: document.getElementById('addrPin').value.trim(),
      country: document.getElementById('addrCountry').value.trim(),
      isDefault: document.getElementById('addrDefault').checked
    }, function (d) { maResetAddr(); renderAddresses(d.addresses || []); showMsg('Address saved successfully.'); });
  });

  document.getElementById('maTrackSearchForm').addEventListener('submit', function (e) {
    e.preventDefault();
    var q = document.getElementById('maTrackQueryInput').value.trim();
    if (q) runLiveTrack(q);
  });

  document.getElementById('maLogoutBtn').addEventListener('click', function () {
    fetch('api/login.php?action=logout&role=customer').then(function () {
      try { localStorage.removeItem('glowora_auth_user_v1'); } catch (e) {}
      loadAccount();
    });
  });

  loadAccount();

  // Handle post-payment redirect query parameters (e.g., ?view=orders-all&order_confirmed=GLW-...)
  try {
    var urlParams = new URLSearchParams(window.location.search);
    var requestedView = urlParams.get('view');
    var confirmedOrderId = urlParams.get('order_confirmed');
    if (requestedView) {
      var targetBtn = document.querySelector('.ma-nav-item[data-view="' + requestedView + '"]');
      switchView(requestedView, targetBtn || null);
    }
    if (confirmedOrderId) {
      showMsg('Your order (' + confirmedOrderId + ') is confirmed! Payment received successfully.');
    }
    if ((requestedView || confirmedOrderId) && window.history && typeof window.history.replaceState === 'function') {
      window.history.replaceState({}, document.title, window.location.pathname);
    }
  } catch (e) {}
})();
