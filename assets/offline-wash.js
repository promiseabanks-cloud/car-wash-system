/* Offline wash log: saves the log form without a page load, keeps washes on the device when the internet is down,
   and sends them when it is back. Server side: includes/modules/offline-wash.php. */
(function () {
  'use strict';
  var C = window.C1904OW, UI = window.C1904UI;
  if (!C || !UI || !window.indexedDB) return;
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
  var LOG = '/?tab=log', CACHE = 'wash19', PAGE = '/?ow19=page';
  var form = $('#c1904-log'); if (form && form.elements.wash_id) form = null; // Editing a wash needs the internet.
  var state = { off: !navigator.onLine, busy: false, signin: false, open: false, items: [], live: !C.copy };
  var nonce = C.nonce || '';
  if (C.copy) document.documentElement.classList.add('ow-copy');
  if (/[?&]ow19=/.test(location.search)) history.replaceState(null, '', LOG);

  /* ---------- Storage on the device ---------- */
  var dbp = null;
  function store(mode, run) {
    dbp = dbp || new Promise(function (ok, no) {
      var r = indexedDB.open('1904Wash', 1);
      r.onupgradeneeded = function () { r.result.createObjectStore('q', { keyPath: 'key' }); };
      r.onsuccess = function () { ok(r.result); }; r.onerror = function () { dbp = null; no(r.error); };
    });
    return dbp.then(function (db) {
      return new Promise(function (ok, no) {
        var t = db.transaction('q', mode), q = run(t.objectStore('q'));
        t.oncomplete = function () { ok(q && q.result); }; t.onerror = t.onabort = function () { no(t.error); };
      });
    });
  }
  function all() { return store('readonly', function (s) { return s.getAll(); }).then(function (l) { return l.sort(function (a, b) { return a.at - b.at; }); }); }
  function put(item) { return store('readwrite', function (s) { return s.put(item); }); }
  function drop(key) { return store('readwrite', function (s) { return s.delete(key); }); }
  function newKey() {
    var a = crypto.getRandomValues(new Uint8Array(18)), s = '';
    for (var i = 0; i < a.length; i++) s += (a[i] + 256).toString(16).slice(1);
    return s;
  }

  /* ---------- Talking to the server ---------- */
  function ask(url, opt, ms) {
    var ctl = new AbortController(), t = setTimeout(function () { ctl.abort(); }, ms);
    opt = opt || {}; opt.credentials = 'same-origin'; opt.cache = 'no-store'; opt.signal = ctl.signal;
    return fetch(url, opt).then(function (r) {
      return r.text().then(function (x) { var j = null; try { j = JSON.parse(x); } catch (e) {} return { status: r.status, moved: r.redirected, j: j }; });
    }).finally(function () { clearTimeout(t); });
  }
  /* Resolves: 'ok' (this person is signed in), 'signin', or 'off' (no answer). */
  function me() {
    return ask('/?ow19=me', {}, 10000).then(function (r) {
      if (r.j && 'uid' in r.j) { nonce = r.j.nonce; return r.j.can && String(r.j.uid) === C.uid ? 'ok' : 'signin'; }
      return r.moved && r.status === 200 ? 'signin' : 'off';
    }, function () { return 'off'; });
  }
  /* Resolves: {id, go}, {error}, {signin} or {off}. */
  function send(item, again) {
    var body = JSON.stringify({ key: item.key, uid: item.uid, at: item.at, now: Date.now(), post: item.post });
    return ask('/?ow19=save', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-OW19': nonce }, body: body }, 25000).then(function (r) {
      if (r.status === 200 && r.j && r.j.id) return r.j;
      if (r.status === 409 && r.j && r.j.error) return { error: r.j.error };
      if ((r.j && r.j.auth === false) || (r.moved && r.status === 200)) {
        if (again) return { signin: true };
        return me().then(function (m) { return m === 'ok' ? send(item, true) : m === 'signin' ? { signin: true } : { off: true }; });
      }
      return { off: true };
    }, function () { return { off: true }; });
  }

  /* ---------- The strip ---------- */
  var box = null, naira = function (n) { return '₦' + Number(n || 0).toLocaleString('en-NG'); };
  var washes = function (n) { return n + (n === 1 ? ' wash' : ' washes'); };
  function when(ms) {
    var d = new Date(ms), t = d.toLocaleTimeString('en-GB', { hour: 'numeric', minute: '2-digit', hour12: true });
    return d.toDateString() === new Date().toDateString() ? t : d.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' }) + ', ' + t;
  }
  function draw() {
    var login = $('[data-sa-form]'), host = $('#main'); if (!host) return;
    var mine = state.items.filter(function (i) { return i.uid === C.uid; }), others = state.items.filter(function (i) { return i.uid !== C.uid; });
    var fix = mine.filter(function (i) { return i.error; }), wait = mine.length - fix.length, head = '', sub = '';
    var showOff = state.off && !!form;
    if (state.busy && wait) { head = 'Sending ' + washes(wait) + '…'; }
    else if (state.signin && (mine.length || C.copy)) { head = mine.length ? washes(mine.length) + ' waiting on this device' : 'You have been signed out'; sub = 'Sign in as ' + C.name + (mine.length ? ' to send.' : ' to carry on.'); }
    else if (showOff) { head = 'No internet. You can keep logging.'; sub = (wait ? washes(wait) + ' saved on this device. ' : 'Washes are saved on this device. ') + (wait === 1 ? 'It is sent' : 'They are sent') + ' when the internet is back and this app is open.'; }
    else if (wait) { head = washes(wait) + ' waiting to be sent'; sub = 'Saved on this device. We will send as soon as the internet is back.'; }
    else if (fix.length) { head = washes(fix.length) + (fix.length === 1 ? ' needs' : ' need') + ' your attention'; sub = 'The internet is back, but the app could not accept ' + (fix.length === 1 ? 'it' : 'them') + ' as logged.'; }
    else if (others.length) {
      var names = others.map(function (i) { return i.by; }).filter(function (n, k, a) { return a.indexOf(n) === k; }).join(' and ');
      head = washes(others.length) + ' by ' + names + ' waiting on this device'; sub = names + ' must sign in here to send.';
    } else if (C.copy && state.live) { head = 'The internet is back'; sub = 'You can finish this wash. It will be sent straight away.'; }
    if (head && fix.length && wait) sub += ' ' + fix.length + ' more need' + (fix.length === 1 ? 's' : '') + ' your attention.';
    if (!head) { if (box) { box.remove(); box = null; } return; }
    if (!box) { box = document.createElement('section'); box.setAttribute('aria-live', 'polite'); if (login) login.before(box); else host.prepend(box); }
    box.className = 'ow no-print' + (login ? ' ow--login' : '') + (fix.length ? ' is-fix' : '') + (state.busy ? ' is-busy' : '') + (state.live && !state.off && !state.items.length ? ' is-on' : '');
    box.innerHTML = '<div class="ow__head"><i class="ow__dot" aria-hidden="true"></i><div class="ow__text"><b>' + esc(head) + '</b>' + (sub ? '<small>' + esc(sub) + '</small>' : '') + '</div>' +
      (state.signin && C.uid !== '0' ? '<a class="ui-btn ui-btn--sm" href="/">Sign in</a>' : mine.length ? '<button type="button" class="ow__more" data-ow-more aria-expanded="' + state.open + '">' + (state.open ? 'Hide' : 'View') + '</button>' : '') + '</div>' +
      (state.open && mine.length ? '<ul class="ow__list">' + mine.map(function (i) {
        return '<li class="ow__row"><div class="ow__line"><b>' + esc(i.label.plate + ' · ' + i.label.car) + '</b><span>' + esc(naira(i.label.sum)) + '</span></div><small>' + esc([i.label.client, i.label.pay, when(i.at)].join(' · ')) + '</small>' +
          (i.error ? '<p>' + esc(i.error) + '</p><div class="ow__acts"><button type="button" class="ui-btn ui-btn--sm" data-ow-fix="' + i.key + '">Correct it</button><button type="button" class="ui-btn ui-btn--sm ui-btn--ghost" data-ow-drop="' + i.key + '">Remove it</button></div>' : '') + '</li>';
      }).join('') + '</ul>' : '');
  }
  function refresh() { return all().then(function (l) { state.items = l; draw(); return l; }, function () {}); }
  function toast(text) {
    var t = document.createElement('div'); t.className = 'ui-toast'; t.setAttribute('role', 'status');
    t.innerHTML = '<svg class="ui-i" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg><span>' + esc(text) + '</span>';
    document.body.appendChild(t); setTimeout(function () { t.classList.add('is-out'); setTimeout(function () { t.remove(); }, 400); }, 4200);
  }

  /* ---------- Sending what is waiting ---------- */
  var running = false;
  function sync() {
    if (running || C.uid === '0') return Promise.resolve();
    running = true;
    var sent = 0;
    return all().then(function (l) {
      state.items = l;
      var due = l.filter(function (i) { return i.uid === C.uid && !i.error; });
      if (!due.length && !C.copy && !state.off) return;
      if (!navigator.onLine) { state.off = true; return; }
      return me().then(function (m) {
        state.off = m === 'off'; state.signin = m === 'signin'; if (m !== 'off') state.live = true;
        if (m !== 'ok' || !due.length) return;
        state.busy = true; draw();
        return due.reduce(function (p, item) {
          return p.then(function (go) {
            if (go === false) return false;
            return send(item).then(function (r) {
              if (r.id) { sent++; return drop(item.key); }
              if (r.error) { item.error = r.error; return put(item); }
              state.off = !!r.off; state.signin = !!r.signin; return false;
            });
          });
        }, Promise.resolve());
      });
    }).catch(function () {}).then(function () {
      running = false; state.busy = false;
      if (sent) toast(washes(sent) + ' sent.');
      return refresh();
    }).then(function () {
      // The real page again, unless someone is in the middle of a wash.
      if (C.copy && state.live && !state.off && !state.signin && !touched && !document.hidden) location.replace(LOG);
    });
  }

  /* ---------- The log form ---------- */
  var touched = false, fixing = null;
  function pairs() {
    var p = new URLSearchParams();
    new FormData(form).forEach(function (v, k) { if (typeof v === 'string' && k.charAt(0) !== '_' && k !== 'c1904_staff_action') p.append(k, v); });
    return p;
  }
  function label(p) {
    var pay = $('input[name=payment_method]:checked', form), sum = $('[data-sum]', form);
    return { plate: (p.get('plate') || '').toUpperCase(), car: [p.get('make'), p.get('model')].filter(Boolean).join(' '), client: p.get('client_name') || '', pay: pay ? pay.parentNode.textContent.trim() : '', sum: sum ? parseInt(sum.textContent.replace(/[^0-9]/g, ''), 10) || 0 : 0 };
  }
  function fill(post) {
    var p = new URLSearchParams(post), car = {};
    ['make', 'model', 'year', 'color', 'plate'].forEach(function (k) { car[k] = p.get(k) || ''; }); car.type = p.get('vehicle_type') || '';
    var wrap = $('[data-carfields]', form); if (wrap && wrap.c1904Fill) wrap.c1904Fill(car);
    ['client_name', 'client_phone', 'customer_id', 'booking_id', 'washer_id', 'remark'].forEach(function (k) { if (form.elements[k] && p.get(k) !== null) form.elements[k].value = p.get(k); });
    var ids = p.getAll('wash_type_ids[]'), svc = $('[data-services]', form);
    svc.querySelectorAll('input[type=checkbox]').forEach(function (c) { c.checked = !c.disabled && ids.indexOf(c.value) > -1; });
    p.forEach(function (v, k) { if (/^amounts\[/.test(k) && form.elements[k]) form.elements[k].value = v; });
    ['time_of_day', 'payment_method'].forEach(function (k) { var r = $('input[name=' + k + '][value="' + p.get(k) + '"]', form); if (r) { r.disabled = false; r.checked = true; } });
    if (svc.c1904Total) svc.c1904Total();
    touched = true;
  }
  function idle(b) { if (b) { b.classList.remove('is-busy'); b.disabled = false; } form.classList.remove('is-sending'); var p = $('.ui-progress'); if (p) p.classList.remove('is-on'); }
  function keep(item, r, b) {
    // No answer from the server. The key makes it safe to send again even if the first try did get through.
    if (item.wallet) {
      idle(b); state.off = !!r.off; draw();
      return UI.alert(r.signin ? 'You have been signed out. Sign in, then log this wash.' : 'Wallet payments need the internet, because the balance must be checked. Choose Cash, POS or Transfer, or try again when the internet is back.', 'Wallet needs internet');
    }
    delete item.wallet; delete item.error;
    var bare = item.label.plate.replace(/[^A-Z0-9]/g, '');
    return all().then(function (l) {
      var twin = /\d/.test(bare) && l.find(function (i) { return i.key !== item.key && i.label.plate.replace(/[^A-Z0-9]/g, '') === bare && new Date(i.at).toDateString() === new Date(item.at).toDateString(); });
      if (twin) { idle(b); return UI.alert(item.label.plate + ' is already saved on this device, waiting to be sent. One log per car: add every service to that log.', 'Already logged'); }
      return put(item).then(function () {
        if (navigator.storage && navigator.storage.persist) navigator.storage.persist().catch(function () {});
        try { sessionStorage.setItem('ow19-said', item.label.plate + ' saved on this device.'); } catch (x) {}
        location.href = LOG + '&ow19=off'; // A clean form, from the saved copy.
      });
    }).catch(function () { idle(b); UI.alert('This device could not store the wash. Write it down and log it when the internet is back.', 'Not saved'); });
  }
  if (form) {
    form.addEventListener('input', function () { touched = true; });
    form.addEventListener('change', function () { touched = true; });
    form.addEventListener('submit', function (e) {
      if (e.defaultPrevented) return; // Something is still missing.
      e.preventDefault();
      if (form.classList.contains('is-sending')) return;
      var b = e.submitter || $('button[type=submit]', form), p = pairs();
      form._ow = form._ow || newKey();
      var item = { key: fixing ? fixing.key : form._ow, uid: C.uid, by: C.name, at: fixing ? fixing.at : Date.now(), post: p.toString(), label: label(p), wallet: p.get('payment_method') === 'WALLET' };
      UI.working(form, b);
      if (!navigator.onLine) return keep(item, { off: true }, b);
      var ready = nonce ? Promise.resolve() : me();
      ready.then(function () { return send(item); }).then(function (r) {
        if (r.id) return (fixing ? drop(item.key) : Promise.resolve()).then(function () { location.href = r.go; });
        if (r.error) { idle(b); return UI.alert(r.error, 'Not saved yet'); }
        return keep(item, r, b);
      });
    });
    if (C.copy) { // The copy was made earlier: set the time of day for now.
      var h = new Date().getHours(), tod = $('input[name=time_of_day][value=' + (h < 12 ? 'MORNING' : h < 17 ? 'AFTERNOON' : 'EVENING') + ']', form);
      if (tod) tod.checked = true;
    }
    try {
      var fk = sessionStorage.getItem('ow19-fix'); sessionStorage.removeItem('ow19-fix');
      if (fk) all().then(function (l) { var it = l.find(function (i) { return i.key === fk && i.uid === C.uid; }); if (it) { fixing = it; fill(it.post); toast('Correct the wash, then save it again.'); } });
      var said = sessionStorage.getItem('ow19-said'); sessionStorage.removeItem('ow19-said'); if (said) toast(said);
    } catch (x) {}
  }
  document.addEventListener('click', function (e) {
    var t = e.target.closest && e.target.closest('[data-ow-more],[data-ow-fix],[data-ow-drop]'); if (!t) return;
    if (t.hasAttribute('data-ow-more')) { state.open = !state.open; draw(); var m = $('[data-ow-more]'); if (m) m.focus(); return; }
    var key = t.getAttribute('data-ow-fix');
    if (key) { try { sessionStorage.setItem('ow19-fix', key); } catch (x) {} location.href = LOG; return; }
    key = t.getAttribute('data-ow-drop');
    UI.dialog({ title: 'Remove this wash?', text: 'It has not been sent and will be deleted from this device. Do this only if the wash is already logged or was a mistake.', ok: 'Remove it', cancel: 'Keep it', tone: 'danger' }).then(function (ok) { if (ok) drop(key).then(refresh); });
  });

  /* ---------- A copy of the blank form for when there is no internet ---------- */
  function saveCopy() {
    if (!window.caches || C.copy || C.uid === '0' || !navigator.onLine) return;
    var sigKey = 'ow19-sig', mark = C.sig + '|' + new Date().toDateString();
    var tag = function (u) { return u + (u.indexOf('?') > -1 ? '&' : '?') + 'ow19=1'; };
    var fresh = ''; try { fresh = localStorage.getItem(sigKey); } catch (x) {}
    caches.open(CACHE).then(function (c) { return c.match(PAGE); }).then(function (have) { if (!have || fresh !== mark) makeCopy(mark, sigKey, tag); }).catch(function () {});
  }
  function makeCopy(mark, sigKey, tag) {
    fetch(LOG + '&ow19=copy', { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.ok && !r.redirected ? r.text() : ''; }).then(function (html) {
      if (html.indexOf('id="c1904-log"') < 0 || html.indexOf('C1904OW') < 0) return;
      var doc = new DOMParser().parseFromString(html, 'text/html'), files = [], jobs = [];
      doc.querySelectorAll('link[rel=stylesheet][href],script[src],img[src]').forEach(function (el) {
        var a = el.hasAttribute('src') ? 'src' : 'href', u = new URL(el.getAttribute(a), location.origin);
        if (u.origin !== location.origin) { el.remove(); return; }
        if (/fonts\.css/.test(u.pathname)) { // Fonts: the style goes into the page, the files into the store.
          jobs.push(fetch(u.href).then(function (r) { return r.text(); }).then(function (css) {
            var st = doc.createElement('style');
            st.textContent = css.replace(/url\(([^)]+)\)/g, function (m, f) { var x = tag(new URL(f, u.href).pathname); if (files.indexOf(x) < 0) files.push(x); return 'url(' + x + ')'; });
            el.replaceWith(st);
          }));
          return;
        }
        var t = tag(u.pathname + u.search); el.setAttribute(a, t); if (files.indexOf(t) < 0) files.push(t);
      });
      return Promise.all(jobs).then(function () { return caches.open(CACHE); }).then(function (c) {
        return Promise.all(files.map(function (f) { return c.match(f, { ignoreVary: true }).then(function (hit) { return hit ? null : c.add(f); }); }))
          .then(function () { return c.put(PAGE, new Response('<!doctype html>' + doc.documentElement.outerHTML, { headers: { 'Content-Type': 'text/html; charset=utf-8' } })); })
          .then(function () { return c.keys(); })
          .then(function (keys) { return Promise.all(keys.map(function (k) { var u = new URL(k.url), p = u.pathname + u.search; return p === PAGE || files.indexOf(p) > -1 ? null : c.delete(k); })); })
          .then(function () { localStorage.setItem(sigKey, mark); });
      });
    }).catch(function () {});
  }

  window.addEventListener('offline', function () { state.off = true; draw(); });
  window.addEventListener('online', function () { sync(); });
  document.addEventListener('visibilitychange', function () { if (!document.hidden) sync(); });
  setInterval(function () { if (!document.hidden) sync(); }, 20000);
  refresh().then(sync);
  if (document.readyState === 'complete') setTimeout(saveCopy, 2500); else window.addEventListener('load', function () { setTimeout(saveCopy, 2500); });
})();
