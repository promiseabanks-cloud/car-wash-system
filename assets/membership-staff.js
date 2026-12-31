/* 1904 membership for staff: the one-tap member code on the customer screen, people popping up at the counter as they come and go, and the free wash on the wash log. */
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
    var ok = /^(in|back|out)$/.test(p.status), d = document.createElement('div');
    d.className = 'mq-pop' + (ok ? (p.status === 'out' ? ' is-out' : '') : ' is-no');
    d.innerHTML = '<span class="mq-pop__a">' + (ok ? (p.status === 'out' ? '<svg viewBox="0 0 24 24"><path d="M5 12h13M12.5 6l6 6-6 6"/></svg>' : '<svg viewBox="0 0 24 24"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg>') : '!') + '</span><span><b>' + esc(p.first) + ' <em>' + esc(p.code) + '</em></b><small>' +
      esc(ok ? { 'in': 'Checked in · ', back: 'Back in · ', out: 'Checked out · ' }[p.status] + p.words + ' · ' + p.washes + (p.washes === 1 ? ' free wash' : ' free washes') : p.words) + '</small></span>' +
      (ok ? '' : '<a class="ui-btn ui-btn--sm" href="' + esc(MB.members + '&c=' + p.uid) + '">' + (/^Ended/.test(p.words) ? 'Renew' : 'Sign up') + '</a>') +
      '<button type="button" class="mq-pop__x" aria-label="Close"><svg class="ui-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>';
    var gone = function () { d.classList.add('is-off'); setTimeout(function () { d.remove(); }, 350); };
    $('.mq-pop__x', d).addEventListener('click', gone);
    stack.appendChild(d);
    if (ok) setTimeout(gone, 12000);
    if (ok && !p.repeat) list(p);
  }
  /* The Members screen keeps up without a refresh. */
  function add(sel, by) { var n = $(sel); if (n) n.textContent = Math.max(0, (parseInt(n.textContent, 10) || 0) + by); }
  function list(p) {
    var box = $('[data-mq-list]'), out = p.status === 'out'; if (!box) return;
    var a = $('[data-mq-row="' + p.uid + '"]', box), e = $('.ui-empty', box); if (e) e.remove();
    if (!a) {
      a = document.createElement('a'); a.className = 'ui-item'; a.href = MB.members + '&c=' + p.uid; a.setAttribute('data-mq-row', p.uid);
      a.innerHTML = '<span class="ui-avatar">' + esc((p.first || '?').charAt(0).toUpperCase()) + '</span><span class="ui-item__body"><b>' + esc(p.first) + '</b><small>' + esc(p.code + ' · ' + p.words) + '</small></span><span class="ui-item__end"><b>Just now</b><small></small></span>';
      add('[data-mq-today]', 1);
      if (!out) add('[data-mq-here]', 1);
    } else if (a.classList.contains('mq-gone') === !out) add('[data-mq-here]', out ? -1 : 1);
    a.classList.toggle('mq-gone', out);
    $('.ui-item__end small', a).textContent = out ? 'Left just now' : 'Here now';
    a.classList.remove('mq-new'); void a.offsetWidth; a.classList.add('mq-new');
    box.insertBefore(a, box.firstChild);
    var b = $('[data-mq-in="' + p.code + '"] span'); if (b) b.textContent = out ? 'Check in' : 'Check out';
  }

  /* ---- One tap: the code goes on the customer screen, never on this one ---- */
  var btns = $$('[data-member-qr]'), seen = {}, screen = '', on = false, timer = null, sheet = null, run = 0;
  var LINK = 'c1904-cafe-screen', PICK = 'c1904-member-screen';
  function get(k) { try { return localStorage.getItem(k) || ''; } catch (e) { return ''; } }
  function put(k, v) { try { localStorage.setItem(k, v); } catch (e) {} }
  function wait(ms) { return new Promise(function (r) { setTimeout(r, ms); }); }
  function mark(v) {
    on = v;
    btns.forEach(function (b) {
      b.classList.toggle('is-on', v); b.setAttribute('aria-pressed', v ? 'true' : 'false');
      var s = $('span', b); if (!b._t) b._t = s.textContent;
      s.textContent = v ? 'Hide QR' : b._t;
    });
    if (!v) clearTimeout(timer);
  }
  /* The 1904 Desktop app has its own customer screen (window.desktopScreen). Older versions of the app cannot show the code. */
  var APP = window.desktopScreen, OLD = !APP && !!window.desktopInvoice, DESK = 'c1904-member-desk', LEFT = 'c1904-member-until';
  function desk(fresh) {
    var id = fresh ? '' : get(DESK), abc = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    if (!id) { crypto.getRandomValues(new Uint8Array(6)).forEach(function (n) { id += abc[n % abc.length]; }); put(DESK, id); }
    return id;
  }
  function keep(left) { try { if (left) sessionStorage.setItem(LEFT, Date.now() + left * 1000); else sessionStorage.removeItem(LEFT); } catch (e) {} }
  /* No internet: newer versions of the app make the code themselves, and move to their offline counter a moment later. */
  function quick(p) { return !APP.offline ? p : Promise.race([p, wait(6000).then(function () { throw TypeError('No internet.'); })]); }
  function showApp(again) {
    return quick(api('show', { desk: desk(again) })).then(function (r) {
      if (!on) return;
      return APP.member({ qr: r.qr, left: r.left }).then(function (where) {
        if (where !== 'second') { mark(false); api('hide', { screen: r.screen }).catch(function () {}); second(); return; }
        keep(r.left); live(r);
      });
    }, function (e) {
      if (e instanceof TypeError && APP.offline) return APP.offline().then(function (where) { if (where !== 'second') { mark(false); second(); return; } said('The code is on the customer screen', 'No internet. Check-ins are saved and sent later.'); timer = setTimeout(function () { mark(false); }, 120000); }, function () { throw e; });
      if (!again) return showApp(true);
      throw e;
    });
  }
  function second() {
    open('<h2>Connect the customer screen</h2><p>The member code only shows to customers, on the second display. This computer has only one right now.</p><p>Plug the customer screen in, press <b>Windows + P</b> and choose <b>Extend</b>. Then try again.</p><button type="button" class="ui-btn ui-btn--block" data-again>Try again</button>', 'Connect the customer screen');
    $('[data-again]', sheet).addEventListener('click', function () { shut(); show(); });
  }
  function update() {
    open('<h2>Update the 1904 app</h2><p>This version of the desktop app cannot show the member code on its customer screen yet.</p><p>In the menu at the top left, open <b>Counter</b>, then <b>Check for updates</b>.</p>', 'Update the 1904 app');
  }
  function shut() { run++; if (sheet) { sheet.remove(); sheet = null; } }
  function open(html, label) {
    if (sheet) sheet.remove();
    sheet = document.createElement('div'); sheet.className = 'mq-sheet';
    sheet.innerHTML = '<div class="mq-sheet__scrim"></div><div class="mq-sheet__p" role="dialog" aria-modal="true" aria-label="' + label + '"><button type="button" class="mq-pop__x" aria-label="Close"><svg class="ui-i" viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6 6 18"/></svg></button>' + html + '</div>';
    document.body.appendChild(sheet);
    $('.mq-pop__x', sheet).addEventListener('click', shut); $('.mq-sheet__scrim', sheet).addEventListener('click', shut);
  }
  /* Several customer screens are on: pick once, this counter remembers. */
  function pick(list) {
    open('<h2>Which screen?</h2><p>Pick the customer screen at this counter. You only do this once.</p>' + list.map(function (s) { return '<button type="button" class="ui-btn ui-btn--block" data-pick="' + esc(s.code) + '">' + esc(s.name) + '</button>'; }).join(''), 'Pick the customer screen');
    $$('[data-pick]', sheet).forEach(function (b) { b.addEventListener('click', function () { put(PICK, b.getAttribute('data-pick')); shut(); show(); }); });
  }
  /* No customer screen is on: open one here, link it, then the code appears on it by itself. */
  function setup(other) {
    open('<h2>' + (other ? 'Use another screen' : 'Turn on the customer screen') + '</h2><p>The member code only shows to customers.' + (other ? '' : ' No customer screen is on right now.') + '</p><button type="button" class="ui-btn ui-btn--block" data-mon>Open it on the second monitor</button><form><label class="ui-field"><span>Using a tablet? Type the code it shows</span><input type="text" name="code" maxlength="6" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="ABC123"></label><button class="ui-btn ui-btn--ghost">Link</button></form><p class="mq-sheet__s" role="status"></p><p class="mq-sheet__a">On the tablet, open <b>' + esc(MB.display.replace(/^https?:\/\//, '')) + '</b></p>', 'Turn on the customer screen');
    var mine = run, note = function (t) { if (sheet && mine === run) $('.mq-sheet__s', sheet).textContent = t; }, f = $('form', sheet), i = f.elements.code;
    i.addEventListener('input', function () { i.value = i.value.toUpperCase().replace(/[^A-Z0-9]/g, ''); });
    f.addEventListener('submit', function (e) {
      e.preventDefault(); e.stopPropagation(); note('Linking');
      link(i.value).then(function () { return until(mine, 12, note, '', other); }).catch(function (x) { note(x.message); });
    });
    $('[data-mon]', sheet).addEventListener('click', function () {
      var w = window.open('', 'c1904display', 'popup,width=1100,height=720');
      if (!w) { note('The browser blocked the window. Allow pop-ups for this site, then tap again.'); return; }
      far(w); note('Opening the customer screen');
      hub('invite', {}).then(function (r) {
        w.location.replace(MB.display + '#' + r.token); try { w.opener = null; } catch (e) {}
        return until(mine, 60, note, r.token, other);
      }).catch(function (x) { note(x.message); });
    });
  }
  /* Puts the new window on the second monitor when the browser lets us. Otherwise the cashier drags it across once. */
  function far(w) {
    if (!window.getScreenDetails || !window.screen.isExtended) return;
    window.getScreenDetails().then(function (d) {
      var o = d.screens.filter(function (s) { return s !== d.currentScreen; })[0];
      if (o) { w.moveTo(o.availLeft, o.availTop); w.resizeTo(o.availWidth, o.availHeight); }
    }).catch(function () {});
  }
  function hub(op, body) {
    return fetch(C.rest + 'cafe-screen/' + (op === 'pair' ? op : 'hub/' + op), { method: 'POST', credentials: 'same-origin', headers: { 'X-WP-Nonce': C.nonce, 'Content-Type': 'application/json' }, body: JSON.stringify(body) })
      .then(function (r) { return r.json().then(function (j) { if (!r.ok) throw Error(j.message || 'Please try again.'); return j; }); });
  }
  function link(code) { return hub('pair', { code: code }).then(function () { put(LINK, code); put(PICK, code);
      var c = $('[data-cafe-screen-chip]'), f = $('[data-cafe-screen-code]'); if (f) f.value = code; if (c) { c.classList.add('is-on'); $('span', c).textContent = 'Customer screen: linked'; } // Orders show there too.
    }); }
  function until(mine, tries, note, token, other) {
    if (mine !== run) return;
    if (!tries) { note('The screen did not come on. Check it is open, then try again.'); return; }
    return Promise.resolve(token ? hub('wait', { token: token }).then(function (r) { if (r.code) { token = ''; return link(r.code); } }, function () { token = ''; }) : 0)
      .then(function () {
        /* This browser's own customer window may already be linked: then it needs no new code. */
        return api('show', token !== undefined && token !== '' ? { screen: get('c1904-cd-code'), only: other ? 1 : 0 } : { screen: get(PICK), code: get(LINK), only: other ? 1 : 0 });
      })
      .then(function (r) {
        if (mine !== run) return;
        if (r.screen) { shut(); put(PICK, r.screen); mark(true); live(r); return; }
        if (r.on.length) { shut(); pick(r.on); return; }
        note('Waiting for the customer screen');
        return wait(1500).then(function () { return until(mine, tries - 1, note, token, other); });
      });
  }
  function hide() { mark(false); if (APP) { keep(0); APP.member(null); } api('hide', { screen: screen }).catch(function () {}); }
  function feed() {
    clearTimeout(timer);
    timer = setTimeout(function () {
      if (!on) return;
      api('feed', { screen: screen }).then(function (r) {
        var last = null;
        (r.in || []).forEach(function (p) { if (!seen[p.n]) { seen[p.n] = 1; pop(p); last = p; } });
        if (APP) { APP.member({ left: r.left, hi: last }); keep(r.left); }
        if (!r.left) mark(false); else feed();
      }, feed);
    }, 2000);
  }
  function live(r) {
    screen = r.screen; (r.seen || []).forEach(function (n) { seen[n] = 1; }); feed();
    /* Say where it went, so nobody waits in front of the wrong screen. */
    var d = said('The code is on the customer screen', r.name);
    if (!APP) $('button', d).addEventListener('click', function () { d.remove(); hide(); setup(true); });
  }
  function said(t, s) {
    var d = document.createElement('div'), old = $('.mq-on'); d.className = 'mq-on'; d.setAttribute('role', 'status');
    d.innerHTML = '<span>' + esc(t) + '<small>' + esc(s) + '</small></span><button type="button">Use another</button>';
    if (APP) $('button', d).remove();
    if (old) old.remove();
    document.body.appendChild(d); setTimeout(function () { d.remove(); }, 7000);
    return d;
  }
  function show() {
    if (OLD) { update(); return; }
    mark(true);
    if (APP) { showApp().catch(function (e) { mark(false); say(e.message); }); return; }
    api('show', { code: get(LINK), screen: get(PICK) }).then(function (r) {
      if (!on) return;
      if (r.screen) { live(r); return; }
      mark(false);
      if (r.on.length) pick(r.on); else setup();
    }, function (e) { mark(false); say(e.message); });
  }
  btns.forEach(function (b) { b.addEventListener('click', function () { if (on) hide(); else show(); }); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && sheet) shut(); });
  /* The app keeps the code up while the cashier moves between pages: carry on listening. */
  if (APP && btns.length) {
    var end = 0; try { end = +sessionStorage.getItem(LEFT) || 0; } catch (e) {}
    /* Back from the counter without internet with its code still up: put a normal one in its place. */
    if (end <= Date.now() && APP.left) APP.left().then(function (n) { if (n > 20 && !on) show(); });
    if (end > Date.now()) { screen = desk(); mark(true); api('feed', { screen: screen }).then(function (r) { (r.in || []).forEach(function (p) { if (Date.now() / 1000 - p.t > 8) seen[p.n] = 1; }); feed(); }, feed); }
  }
  function say(t) { pop({ status: 'no', first: 'Not done', code: '', words: t, uid: 0 }); var a = stack && $('.mq-pop:last-child .ui-btn', stack); if (a) a.remove(); }

  /* ---- Check someone in or out by their ID ---- */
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
