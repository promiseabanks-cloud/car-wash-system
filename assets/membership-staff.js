/* 1904 membership for staff: the one-tap member code, check-ins popping up at the counter, and the free wash on the wash log. */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
  var C = window.C1904 || {}, MB = window.C1904MB || {};
  function api(op, body) {
    return fetch(C.rest + 'member/' + op, { method: 'POST', credentials: 'same-origin', headers: { 'X-WP-Nonce': C.nonce, 'Content-Type': 'application/json' }, body: JSON.stringify(body || {}) })
      .then(function (r) { return r.json().then(function (j) { if (!r.ok) throw Error(j.message || 'Please try again.'); return j; }); });
  }

  /* ---- Cards that pop up when someone checks in ---- */
  var stack = null;
  function pop(p) {
    if (!stack) { stack = document.createElement('div'); stack.className = 'mq-stack'; stack.setAttribute('role', 'status'); document.body.appendChild(stack); }
    var ok = p.status === 'in' || p.status === 'again', d = document.createElement('div');
    d.className = 'mq-pop' + (ok ? '' : ' is-no');
    d.innerHTML = '<span class="mq-pop__a">' + (ok ? '<svg viewBox="0 0 24 24"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>' : '!') + '</span><span><b>' + esc(p.first) + ' <em>' + esc(p.code) + '</em></b><small>' +
      esc(ok ? (p.status === 'again' ? 'Already in today · ' : 'Checked in · ') + p.words + ' · ' + p.washes + (p.washes === 1 ? ' free wash' : ' free washes') : p.words) + '</small></span>' +
      (ok ? '' : '<a class="ui-btn ui-btn--sm" href="' + esc(MB.members + '&c=' + p.uid) + '">' + (/^Ended/.test(p.words) ? 'Renew' : 'Sign up') + '</a>') +
      '<button type="button" class="mq-pop__x" aria-label="Close">✕</button>';
    var gone = function () { d.classList.add('is-out'); setTimeout(function () { d.remove(); }, 350); };
    $('.mq-pop__x', d).addEventListener('click', gone);
    stack.appendChild(d);
    if (ok) setTimeout(gone, 12000);
    if (ok && p.status === 'in') listIn(p);
  }
  function listIn(p) {
    var list = $('[data-mq-list]'), n = $('[data-mq-today]'); if (!list) return;
    var e = $('.ui-empty', list); if (e) e.remove();
    var a = document.createElement('a'); a.className = 'ui-item mq-new'; a.href = MB.members + '&c=' + p.uid;
    a.innerHTML = '<span class="ui-avatar">' + esc((p.first || '?').charAt(0).toUpperCase()) + '</span><span class="ui-item__body"><b>' + esc(p.first) + '</b><small>' + esc(p.code + ' · ' + p.words) + '</small></span><span class="ui-item__end"><b>Just now</b></span>';
    list.insertBefore(a, list.firstChild);
    if (n) n.textContent = (parseInt(n.textContent, 10) || 0) + 1;
  }

  /* ---- One tap: the code goes on the customer screen (or opens here when no screen is linked) ---- */
  var btns = $$('[data-member-qr]'), seen = {}, screen = '', on = false, timer = null, sheet = null;
  function code() { try { return localStorage.getItem('c1904-cafe-screen') || ''; } catch (e) { return ''; } }
  function mark(v) {
    on = v;
    btns.forEach(function (b) {
      b.classList.toggle('is-on', v); b.setAttribute('aria-pressed', v ? 'true' : 'false');
      var s = $('span', b); if (!b._t) b._t = s.textContent;
      s.textContent = v ? 'Hide QR' : b._t;
    });
    if (!v) { clearTimeout(timer); if (sheet) { sheet.remove(); sheet = null; } }
  }
  function here(qr, asleep) {
    if (sheet) sheet.remove();
    sheet = document.createElement('div'); sheet.className = 'mq-sheet';
    sheet.innerHTML = '<div class="mq-sheet__scrim"></div><div class="mq-sheet__p" role="dialog" aria-modal="true" aria-label="Member check-in code"><button type="button" class="mq-pop__x" aria-label="Close">✕</button><h2>Scan to check in</h2><svg viewBox="-3 -3 39 39" role="img" aria-label="Member check-in code"><path d="' + qr + '"/></svg><p>' + (asleep ? 'The customer screen is not answering, so the code is here. Turn the screen towards the member.' : 'Turn this screen towards the member. Link a customer screen and it will show there instead.') + '</p></div>';
    document.body.appendChild(sheet);
    var c = $('.mq-pop__x', sheet); c.addEventListener('click', hide); $('.mq-sheet__scrim', sheet).addEventListener('click', hide); c.focus();
  }
  function hide() { mark(false); api('hide', { screen: screen }).catch(function () {}); }
  function feed() {
    clearTimeout(timer);
    timer = setTimeout(function () {
      if (!on) return;
      api('feed', { screen: screen }).then(function (r) {
        (r.in || []).forEach(function (p) { if (!seen[p.n]) { seen[p.n] = 1; pop(p); } });
        if (!r.left) mark(false); else feed();
      }, feed);
    }, 2000);
  }
  function show() {
    mark(true);
    api('show', { code: code() }).then(function (r) {
      if (!on) return;
      screen = r.screen; (r.seen || []).forEach(function (n) { seen[n] = 1; });
      if (!r.linked) here(r.qr, r.asleep);
      feed();
    }, function (e) { mark(false); say(e.message); });
  }
  btns.forEach(function (b) { b.addEventListener('click', function () { if (on) hide(); else show(); }); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && sheet) hide(); });
  function say(t) { pop({ status: 'no', first: 'Not done', code: '', words: t, uid: 0 }); var a = stack && $('.mq-pop:last-child .ui-btn', stack); if (a) a.remove(); }

  /* ---- Check someone in by their ID ---- */
  function checkin(id, b) {
    if (b) b.disabled = true;
    return api('checkin', { id: id }).then(function (p) { pop(p); return true; }, function (e) { say(e.message); return false; }).then(function (ok) { if (b) b.disabled = false; return ok; });
  }
  var f = $('[data-mq-id]');
  if (f) {
    f.addEventListener('submit', function (e) { e.preventDefault(); checkin(f.elements.id.value, $('button', f)).then(function (ok) { var b = $('button', f); b.classList.remove('is-busy'); b.disabled = false; if (ok) f.reset(); f.elements.id.focus(); }); });
  }
  $$('[data-mq-in]').forEach(function (b) { b.addEventListener('click', function () { checkin(b.getAttribute('data-mq-in'), b); }); });
  var find = $('[data-mq-find]');
  if (find) find.addEventListener('c1904:pick', function (e) { if (e.detail.kind !== 'customer') return; e.preventDefault(); location.href = MB.members + '&c=' + e.detail.id; });

  /* ---- Wash log: a member's free wash ---- */
  var log = $('form[data-log]'), box = $('[data-mq-free]');
  if (!log || !box) return;
  var tick = $('input', box), t = $('[data-mq-t]', box), s = $('[data-mq-s]', box), pay = $('.ui-pay', log), hint = $('[data-wallet-hint]', log), memberPay = $('[data-mq-paid] input');
  var m = null, auto = box.getAttribute('data-auto') === '1', touched = false, svc = $('[data-services]', log), was = '', busy = false;
  function covered() {
    var v = svc && svc.getAttribute('data-vehicle'), r = null;
    if (!v || MB.vehicles.indexOf(v) < 0) return null;
    $$('.ui-service', svc).forEach(function (x) {
      var c = $('input[type=checkbox]', x), n = $('.ui-service__name', x);
      if (c.checked && !c.disabled && n && n.firstChild && n.firstChild.textContent.trim().toLowerCase() === MB.wash.toLowerCase()) r = x;
    });
    return r;
  }
  function can() { return m && (m.can || box.getAttribute('data-used') === '1'); }
  log.c1904Off = function () { var x = tick.checked && can() && covered(); return x ? +x.getAttribute('data-price') : 0; };
  function draw() {
    box.hidden = !m;
    if (!m) { tick.checked = false; free(false); return; }
    var c = covered();
    tick.disabled = !can() || !c;
    if (tick.disabled) tick.checked = false; else if (auto && !touched) tick.checked = true;
    box.classList.toggle('is-off', tick.disabled);
    t.textContent = !m.active ? 'Membership ' + m.words.toLowerCase() : (!can() ? 'No free wash right now' : (tick.checked ? 'Free member wash' : 'Use a free member wash'));
    s.textContent = !m.active ? 'They can renew at the cafe counter or in the app.' :
      (!can() ? (m.next ? 'The next one is ready from ' + m.next + '.' : 'All ' + m.of + ' are used until they renew.') :
        (!c ? 'Pick ' + MB.wash + ' for a ' + MB.vehicles.join(', ') + ' to use it.' : m.washes + ' of ' + m.of + ' left · member, ' + m.words));
  }
  /* Nothing left to pay: no payment choice to make. */
  function free(v) {
    pay.hidden = v; if (hint) hint.hidden = v;
    if (v && !memberPay.checked) { var p = $('input[name=payment_method]:checked', log); was = p ? p.value : ''; memberPay.checked = true; }
    if (!v && memberPay.checked) { memberPay.checked = false; var o = was && $('input[name=payment_method][value=' + was + ']', log); if (o && !o.disabled) o.checked = true; }
  }
  function again() { if (busy || !svc.c1904Total) return; busy = true; draw(); svc.c1904Total(); busy = false; }
  log.addEventListener('c1904:customer', function (e) { m = e.detail && e.detail.member; touched = false; again(); });
  log.addEventListener('c1904:total', function (e) {
    if (!busy) { again(); return; }
    free(!!(tick.checked && log.c1904Off() && !e.detail.sum));
  });
  tick.addEventListener('change', function () { touched = true; again(); });
  var pre = $('[data-customer-json]', log);
  if (pre) { try { m = JSON.parse(pre.textContent).member; } catch (e) {} }
  again();
})();
