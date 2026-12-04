/* 1904 Cafe counter: tap items, review the order, take payment, print or share the receipt. */
(function () {
  'use strict';
  var C = window.C1904 || {};
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var naira = function (n) { return '₦' + Number(n || 0).toLocaleString('en-NG'); };
  var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
  var vibrate = function () { if (navigator.vibrate) { try { navigator.vibrate(8); } catch (e) {} } };
  var KEY = 'c1904-cafe-cart';
  var store = {
    get: function () { try { return JSON.parse(sessionStorage.getItem(KEY) || '{}') || {}; } catch (e) { return {}; } },
    set: function (v) { try { sessionStorage.setItem(KEY, JSON.stringify(v)); } catch (e) {} },
    clear: function () { try { sessionStorage.removeItem(KEY); } catch (e) {} }
  };

  /* ---------- Receipt screen ---------- */
  var rec = $('#cafe-receipt');
  if (rec) {
    store.clear();
    var pbtn = $('[data-cafe-print]');
    if (pbtn) pbtn.addEventListener('click', function () { window.print(); });
    var wa = $('[data-cafe-wa]'), ph = $('[data-cafe-wa-phone]');
    if (wa && ph) {
      ph.addEventListener('input', function () {
        var d = ph.value.replace(/\D/g, '');
        if (d.charAt(0) === '0') d = '234' + d.slice(1);
        wa.href = 'https://wa.me/' + d + '?text=' + wa.getAttribute('data-wa-text');
      });
    }
    return;
  }

  /* ---------- Counter ---------- */
  var form = $('form[data-cafe]');
  if (!form) return;
  var tiles = $$('[data-cafe-item]', form);
  var meta = {};
  tiles.forEach(function (t) { meta[t.getAttribute('data-cafe-item')] = { name: t.getAttribute('data-name'), price: +t.getAttribute('data-price'), el: t, out: t.disabled }; });
  var cart = {};
  var saved = store.get();
  Object.keys(saved).forEach(function (id) { if (meta[id] && !meta[id].out) cart[id] = Math.min(99, Math.max(1, +saved[id] || 0)); });

  var cartField = $('[data-cafe-cart]', form), dock = $('[data-cafe-dock]', form);
  var countEl = $('[data-cafe-count]', form), totalEl = $('[data-cafe-total]', form), total2 = $('[data-cafe-total2]', form);
  var openBtn = $('[data-cafe-open]', form), sheet = $('[data-cafe-sheet]', form), linesEl = $('[data-cafe-lines]', form);
  var charge = $('[data-cafe-charge]', form);
  var walletBox = $('[data-cafe-wallet]', form), cashBox = $('[data-cafe-cash-box]', form);
  var lookup = $('[data-cafe-lookup]', form), chosen = $('[data-cafe-chosen]', form), custId = $('[data-cafe-customer-id]', form);
  var walletHint = $('[data-cafe-wallet-hint]', form);
  var given = $('[data-cafe-given]', form), change = $('[data-cafe-change]', form);
  var balance = null;

  function sum() {
    var n = 0, t = 0;
    Object.keys(cart).forEach(function (id) { n += cart[id]; t += cart[id] * meta[id].price; });
    return { n: n, t: t };
  }
  function method() { var r = $('input[name=payment_method]:checked', form); return r ? r.value : ''; }

  function paint() {
    var s = sum();
    cartField.value = JSON.stringify(cart);
    store.set(cart);
    countEl.textContent = s.n ? s.n + (s.n === 1 ? ' item' : ' items') : 'Tap items to start';
    if (totalEl.textContent !== naira(s.t)) { totalEl.textContent = naira(s.t); totalEl.classList.remove('is-bump'); void totalEl.offsetWidth; totalEl.classList.add('is-bump'); }
    total2.textContent = naira(s.t);
    openBtn.disabled = !s.n;
    tiles.forEach(function (t) {
      var id = t.getAttribute('data-cafe-item'), q = cart[id] || 0, b = $('[data-qty]', t);
      t.classList.toggle('is-in', q > 0);
      if (b) { b.hidden = !q; b.textContent = q; }
    });
    renderLines();
    gate();
    cashChange();
    if (!s.n && !sheet.hidden) closeSheet();
  }

  function renderLines() {
    var ids = Object.keys(cart);
    linesEl.innerHTML = ids.map(function (id) {
      var m = meta[id];
      return '<div class="cafe-line" data-id="' + id + '"><span class="cafe-line__name"><b>' + esc(m.name) + '</b><small>' + naira(m.price) + ' each</small></span>' +
        '<span class="cafe-qty"><button type="button" data-act="dec" aria-label="One less ' + esc(m.name) + '">−</button><b>' + cart[id] + '</b><button type="button" data-act="inc" aria-label="One more ' + esc(m.name) + '">+</button></span>' +
        '<b class="cafe-line__sum">' + naira(cart[id] * m.price) + '</b></div>';
    }).join('');
  }

  function add(id, d) {
    var q = (cart[id] || 0) + d;
    if (q <= 0) delete cart[id]; else cart[id] = Math.min(99, q);
    vibrate(); paint();
  }

  tiles.forEach(function (t) { t.addEventListener('click', function () { if (!t.disabled) add(t.getAttribute('data-cafe-item'), 1); }); });
  linesEl.addEventListener('click', function (e) {
    var b = e.target.closest('[data-act]'); if (!b) return;
    var id = b.closest('.cafe-line').getAttribute('data-id');
    add(id, b.getAttribute('data-act') === 'inc' ? 1 : -1);
  });

  /* Sheet */
  function openSheet() { if (!sum().n) return; sheet.hidden = false; document.body.style.overflow = 'hidden'; }
  function closeSheet() { sheet.hidden = true; document.body.style.overflow = ''; }
  openBtn.addEventListener('click', openSheet);
  $$('[data-cafe-close]', form).forEach(function (b) { b.addEventListener('click', closeSheet); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !sheet.hidden && !document.querySelector('.ui-dlg')) closeSheet(); });
  $('[data-cafe-clear]', form).addEventListener('click', function () {
    C1904UI.dialog({ title: 'Clear this order?', text: 'All items are taken off the order.', ok: 'Clear', tone: 'danger' }).then(function (ok) { if (ok) { cart = {}; paint(); closeSheet(); } });
  });

  /* Search and categories */
  var search = $('[data-cafe-search]', form), chips = $$('[data-cafe-cat]', form), groups = $$('[data-cafe-group]', form), none = $('[data-cafe-none]', form);
  var cat = '0';
  function filter() {
    var q = (search.value || '').trim().toLowerCase(), any = false;
    groups.forEach(function (g) {
      var inCat = cat === '0' || g.getAttribute('data-cafe-group') === cat, shown = 0;
      $$('.cafe-tile', g).forEach(function (t) {
        var ok = inCat && (!q || t.getAttribute('data-name').toLowerCase().indexOf(q) > -1);
        t.hidden = !ok; if (ok) shown++;
      });
      g.hidden = !shown; if (shown) any = true;
    });
    none.hidden = any;
  }
  chips.forEach(function (c) { c.addEventListener('click', function () { cat = c.getAttribute('data-cafe-cat'); chips.forEach(function (x) { x.classList.toggle('is-on', x === c); }); filter(); }); });
  search.addEventListener('input', filter);
  search.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });

  /* Payment: cash change, wallet customer */
  function cashChange() {
    var s = sum(), g = +given.value || 0;
    if (method() === 'CASH' && g && s.t) {
      change.hidden = false;
      change.className = 'cafe-change' + (g < s.t ? ' is-short' : '');
      change.textContent = g < s.t ? 'Short by ' + naira(s.t - g) : 'Change to give: ' + naira(g - s.t);
    } else { change.hidden = true; }
  }
  function gate() {
    var s = sum(), m = method(), ok = s.n > 0;
    cashBox.hidden = m !== 'CASH';
    walletBox.hidden = m !== 'WALLET';
    if (m === 'WALLET') {
      if (!custId.value || custId.value === '0') { ok = false; walletHint.textContent = 'Search for the customer to charge their wallet.'; walletHint.classList.remove('is-bad'); }
      else if (balance !== null && s.t > balance) { ok = false; walletHint.textContent = 'Wallet has ' + naira(balance) + ', not enough for ' + naira(s.t) + '. Top up first or pick another way to pay.'; walletHint.classList.add('is-bad'); }
      else { walletHint.textContent = 'Wallet balance: ' + naira(balance); walletHint.classList.remove('is-bad'); }
    }
    charge.disabled = !ok;
    charge.textContent = s.t ? 'Take ' + naira(s.t) : 'Take payment';
  }
  $$('input[name=payment_method]', form).forEach(function (r) { r.addEventListener('change', function () { gate(); cashChange(); }); });
  given.addEventListener('input', cashChange);

  function pickCustomer(it) {
    custId.value = it.id; balance = it.balance;
    chosen.hidden = false; lookup.closest('.ui-search').hidden = true;
    chosen.innerHTML = '<span class="ui-avatar">' + esc((it.name || '?').charAt(0).toUpperCase()) + '</span><span><b>' + esc(it.name) + '</b><small>' + esc(it.code) + ' · Wallet ' + naira(it.balance) + '</small></span><button type="button" class="ui-iconbtn" data-cafe-unpick aria-label="Not this customer"><svg class="ui-i" viewBox="0 0 24 24"><path d="M6 6l12 12M18 6 6 18"/></svg></button>';
    gate();
  }
  if (lookup) {
    lookup.addEventListener('c1904:pick', function (e) {
      var it = e.detail; e.preventDefault();
      if (it.kind !== 'customer') return;
      lookup.value = ''; pickCustomer(it);
    });
    chosen.addEventListener('click', function (e) {
      if (!e.target.closest('[data-cafe-unpick]')) return;
      custId.value = '0'; balance = null; chosen.hidden = true; chosen.innerHTML = '';
      lookup.closest('.ui-search').hidden = false; lookup.focus(); gate();
    });
  }

  /* Take payment: confirm the total and the way it was paid, then submit once. */
  var okToSend = false;
  form.addEventListener('submit', function (e) {
    if (okToSend) { store.clear(); return; }
    e.preventDefault();
    var s = sum(); if (!s.n) return;
    var m = method(), label = { CASH: 'cash', POS: 'POS', TRANSFER: 'bank transfer', WALLET: 'wallet' }[m] || m;
    C1904UI.dialog({ title: 'Take payment', text: 'Receive ' + naira(s.t) + ' by ' + label + '?', ok: 'Yes, ' + naira(s.t) + ' received', tone: 'money', busy: true }).then(function (ok) {
      if (!ok) return;
      okToSend = true;
      if (form.requestSubmit) form.requestSubmit(); else HTMLFormElement.prototype.submit.call(form);
    });
  });
  window.addEventListener('pageshow', function (e) { if (e.persisted) okToSend = false; });

  paint();
  filter();
})();
