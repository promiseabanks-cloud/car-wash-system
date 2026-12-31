/* 1904 app shell behaviour: pickers, price tiers, totals, customer lookup, install. */
(function () {
  'use strict';
  var C = window.C1904 || {};
  var makes = (C.cars && C.cars.makes) || {};
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var naira = function (n) { n = Number(n || 0); return '₦' + n.toLocaleString('en-NG', { minimumFractionDigits: n % 1 ? 2 : 0, maximumFractionDigits: 2 }); };
  var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
  var avatar = function (name, url, extra) {
    var cls = 'ui-avatar' + (extra ? ' ' + extra : '') + (url ? ' ui-avatar--img' : '');
    return '<span class="' + cls + '">' + (url ? '<img src="' + esc(url) + '" alt="" loading="lazy">' : esc((name || '?').charAt(0).toUpperCase())) + '</span>';
  };
  var vibrate = function () { if (navigator.vibrate) { try { navigator.vibrate(8); } catch (e) {} } };

  /* In-app dialog (0.9.2): replaces the browser's confirm and alert boxes.
     o: title, text, ok, cancel (false = no cancel button), tone (danger, money, role, warn), busy (keep open with a spinner after OK). Resolves true or false. */
  var dlgIcons = { danger: 'M4.5 7h15M9 7V4.5h6V7M6.5 7l1 13h9l1-13', money: 'M3 6.5h18v13H3zM3 10.5h18M15.5 15h2.5', role: 'M12 4.5a3.8 3.8 0 1 1 0 7.6 3.8 3.8 0 0 1 0-7.6M4.5 20c1.4-3.8 4.2-5.6 7.5-5.6s6.1 1.8 7.5 5.6', warn: 'M12 7.5v6M12 17h.01', ask: 'M9.5 9a2.5 2.5 0 1 1 3.5 2.3c-.6.3-1 .9-1 1.6v.6M12 17h.01' };
  function uiDialog(o) {
    return new Promise(function (resolve) {
      var tone = dlgIcons[o.tone] ? o.tone : 'ask';
      var last = document.activeElement;
      var d = document.createElement('div');
      d.className = 'ui-dlg ui-dlg--' + tone;
      d.innerHTML = '<div class="ui-dlg__scrim" data-no></div><div class="ui-dlg__card" role="alertdialog" aria-modal="true" aria-labelledby="ui-dlg-t" aria-describedby="ui-dlg-x">' +
        '<span class="ui-dlg__icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="' + dlgIcons[tone] + '"/></svg></span>' +
        '<b class="ui-dlg__title" id="ui-dlg-t">' + esc(o.title || 'Are you sure?') + '</b><p id="ui-dlg-x">' + esc(o.text || '') + '</p>' +
        '<div class="ui-dlg__btns">' + (o.cancel === false ? '' : '<button type="button" class="ui-btn ui-btn--ghost" data-no>' + esc(o.cancel || 'Cancel') + '</button>') +
        '<button type="button" class="ui-btn' + (tone === 'danger' ? ' ui-btn--danger' : '') + '" data-yes>' + esc(o.ok || 'OK') + '</button></div></div>';
      document.body.appendChild(d);
      document.body.classList.add('ui-dlg-open');
      var yes = d.querySelector('[data-yes]');
      var closed = false;
      var done = function (v) {
        if (closed) return; closed = true;
        document.removeEventListener('keydown', key, true);
        if (v && o.busy) { // Stay open and show that the task is running until the page moves on.
          d.classList.add('is-working'); $$('button', d).forEach(function (b) { b.disabled = true; }); yes.classList.add('is-busy');
          resolve(true); return;
        }
        d.classList.add('is-out');
        setTimeout(function () { d.remove(); if (!document.querySelector('.ui-dlg')) document.body.classList.remove('ui-dlg-open'); if (last && last.focus) { try { last.focus({ preventScroll: true }); } catch (x) {} } }, 220);
        resolve(v);
      };
      var key = function (e) {
        if (e.key === 'Escape') { e.preventDefault(); done(false); }
        else if (e.key === 'Tab') { var bs = $$('button', d); var i = bs.indexOf(document.activeElement); e.preventDefault(); bs[(i + (e.shiftKey ? bs.length - 1 : 1)) % bs.length].focus(); }
      };
      document.addEventListener('keydown', key, true);
      $$('[data-no]', d).forEach(function (n) { n.addEventListener('click', function () { done(false); }); });
      yes.addEventListener('click', function () { vibrate(); done(true); });
      setTimeout(function () { yes.focus({ preventScroll: true }); }, 40);
    });
  }
  function uiAlert(text, title) { return uiDialog({ title: title || 'Just a moment', text: text, ok: 'OK', cancel: false, tone: 'warn' }); }
  window.C1904UI = { dialog: uiDialog, alert: uiAlert, working: working };

  /* Fill {field} placeholders in a confirm message from the form: option text, ticked choice, or a naira amount. */
  function fillFromForm(f, s) {
    return String(s || '').replace(/\{(\w+)\}/g, function (m, k) {
      var el = f.querySelector('[name="' + k + '"]:checked') || f.querySelector('[name="' + k + '"]');
      if (!el) return m;
      if (el.tagName === 'SELECT') return el.options[el.selectedIndex] ? el.options[el.selectedIndex].text : '';
      if (el.type === 'radio' || el.type === 'checkbox') { var sp = el.parentNode.querySelector('span'); return sp ? sp.textContent.trim() : el.value; }
      if (k === 'amount') return naira(el.value);
      return el.value;
    });
  }

  /* Working state: spinner on the button, a soft pulse on the form and a thin progress line at the top. */
  var progress = null;
  function working(f, b) {
    if (b) { b.classList.add('is-busy'); b.disabled = true; }
    if (f) f.classList.add('is-sending');
    if (!progress) { progress = document.createElement('div'); progress.className = 'ui-progress'; progress.setAttribute('aria-hidden', 'true'); document.body.appendChild(progress); }
    progress.classList.remove('is-on'); void progress.offsetWidth; progress.classList.add('is-on');
  }
  window.addEventListener('pageshow', function (e) {
    if (!e.persisted) return; // Back button: clear spinners and dialogs left from before.
    $$('.is-busy').forEach(function (b) { b.classList.remove('is-busy'); b.disabled = false; });
    $$('.is-sending').forEach(function (f) { f.classList.remove('is-sending'); });
    $$('.ui-dlg').forEach(function (d) { d.remove(); }); document.body.classList.remove('ui-dlg-open');
    if (progress) progress.classList.remove('is-on');
  });

  /* Installable app: service worker and "add to home screen". */
  if ('serviceWorker' in navigator && C.sw) {
    window.addEventListener('load', function () { navigator.serviceWorker.register(C.sw, { scope: '/' }).catch(function () {}); });
  }
  var deferred = null;
  var gate = $('[data-install-gate]'), bar = $('[data-install-bar]');
  var standalone = (window.matchMedia && matchMedia('(display-mode: standalone)').matches) || navigator.standalone === true || /[?&]source=pwa/.test(location.search);
  var ua = navigator.userAgent;
  var ios = /iPhone|iPad|iPod/.test(ua) || (/Macintosh/.test(ua) && navigator.maxTouchPoints > 1);
  var phone = ios || /Android|Mobi/.test(ua);
  var showGo = function () { $$('[data-install-go]').forEach(function (b) { b.hidden = false; }); $$('[data-install-manual]').forEach(function (m) { m.hidden = true; }); };
  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault(); deferred = e;
    $$('[data-install]').forEach(function (b) { b.hidden = false; });
    showGo();
    if (bar && !phone && !standalone) {
      var later = 0; try { later = +localStorage.getItem('c1904-install-later') || 0; } catch (x) {}
      if (Date.now() - later > 864e5) bar.hidden = false;
    }
  });
  var install = function () {
    if (!deferred) return;
    deferred.prompt();
    deferred.userChoice.then(function (c) {
      if (c && c.outcome === 'accepted') { $$('[data-install-go]').forEach(function (b) { b.hidden = true; }); var d = $('[data-install-done]'); if (d) d.hidden = false; if (bar) bar.hidden = true; }
    });
    deferred = null;
  };
  $$('[data-install], [data-install-go]').forEach(function (b) { b.addEventListener('click', install); });
  window.addEventListener('appinstalled', function () { var d = $('[data-install-done]'); if (d) d.hidden = false; if (bar) bar.hidden = true; });
  var later = $('[data-install-later]');
  if (later) later.addEventListener('click', function () { bar.hidden = true; try { localStorage.setItem('c1904-install-later', Date.now()); } catch (x) {} });
  if (C.staff && standalone) {
    /* Opened from the home screen: let the manager see this person has the app. */
    fetch(C.rest + 'installed', { method: 'POST', headers: { 'X-WP-Nonce': C.nonce, 'Content-Type': 'application/json' }, credentials: 'same-origin', body: JSON.stringify({ platform: ios ? 'ios' : (/Android/.test(ua) ? 'android' : 'desktop') }) }).catch(function () {});
  }
  if (gate && phone && !standalone) {
    /* Staff phones: the app must be installed before it can be used in the browser. */
    $$('[data-install-os]', gate).forEach(function (b) { b.hidden = b.getAttribute('data-install-os') !== (ios ? 'ios' : 'android'); });
    if (ios && /CriOS|FxiOS|EdgiOS/.test(ua)) { var o = $('[data-install-ios-other]', gate); if (o) o.hidden = false; }
    gate.hidden = false;
    document.documentElement.classList.add('is-gated');
  }

  /* Staff desktop scene: bubbles and raindrops drift past, and the clock keeps time. */
  var scene = $('.ui-scene');
  if (scene && scene.offsetParent !== null) { // scene is display:none on phones — skip the work there
    var bub = $('[data-scene-bubbles]', scene);
    for (var bi = 0; bi < 11; bi++) {
      var bb = document.createElement('i'), sz = 8 + Math.random() * 40;
      bb.style.cssText = '--s:' + sz + 'px;--x:' + (Math.random() * 100) + '%;--d:' + (26 + Math.random() * 18) + 's;--delay:' + (-Math.random() * 44) + 's;--dx:' + ((Math.random() - 0.5) * 80) + 'px';
      bub.appendChild(bb);
    }
    $$('.ui-scene__drops i', scene).forEach(function (d) {
      d.style.cssText = 'left:' + (Math.random() * 100) + '%;--d:' + (6 + Math.random() * 4) + 's;--delay:' + (-Math.random() * 10) + 's';
    });
    var clock = $('[data-clock]', scene);
    var tick = function () { var n = new Date(); clock.textContent = String(n.getHours()).padStart(2, '0') + ':' + String(n.getMinutes()).padStart(2, '0'); };
    if (clock) { tick(); setInterval(tick, 10000); }
  }

  /* Greeting follows the visitor's own clock: morning, afternoon or evening. */
  var hello = $('.ui-hello');
  if (hello) {
    var hr = new Date().getHours();
    var part = hr < 12 ? 'morning' : hr < 17 ? 'afternoon' : 'evening';
    var gt = $('[data-greet-text]', hello); if (gt) gt.textContent = 'Good ' + part + ',';
    $$('[data-greet-icon]', hello).forEach(function (i) { i.hidden = i.getAttribute('data-greet-icon') !== part; });
    hello.classList.add('is-' + part);
  }

  /* Light / dark: the round toggle flips it, the Appearance row also offers Auto. */
  var syncTheme = function () {
    var pref = document.documentElement.getAttribute('data-theme-pref') || 'auto';
    $$('[data-theme-set]').forEach(function (b) { b.classList.toggle('is-on', b.getAttribute('data-theme-set') === pref); b.setAttribute('aria-checked', b.getAttribute('data-theme-set') === pref); });
    $$('[data-theme-toggle]').forEach(function (b) { b.setAttribute('aria-checked', document.documentElement.getAttribute('data-theme') === 'dark'); });
  };
  var setTheme = function (v) {
    var root = document.documentElement;
    root.classList.add('is-theming');
    if (window.c1904Theme) window.c1904Theme(v);
    syncTheme();
    setTimeout(function () { root.classList.remove('is-theming'); }, 420);
  };
  $$('[data-theme-toggle]').forEach(function (b) {
    b.addEventListener('click', function () { setTheme(document.documentElement.getAttribute('data-theme') === 'dark' ? 'light' : 'dark'); });
  });
  $$('[data-theme-set]').forEach(function (b) { b.addEventListener('click', function () { setTheme(b.getAttribute('data-theme-set')); }); });
  syncTheme();

  /* Wallet balance counts up once. */
  $$('[data-count]').forEach(function (el) {
    var to = +el.getAttribute('data-count'); if (!to || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    var t0 = null, end = el.textContent, money = end.indexOf('₦') > -1; // Counts (items, products) stay plain numbers.
    function step(t) { if (!t0) t0 = t; var p = Math.min(1, (t - t0) / 900), n = Math.round(to * (1 - Math.pow(1 - p, 3))); el.textContent = p < 1 ? (money ? naira(n) : n.toLocaleString('en-NG')) : end; if (p < 1) requestAnimationFrame(step); }
    requestAnimationFrame(step);
  });

  /* Ripple where a button is pressed. */
  document.addEventListener('pointerdown', function (e) {
    var b = e.target.closest && e.target.closest('.ui-btn, .ui-fab'); if (!b || b.disabled) return;
    var r = b.getBoundingClientRect(), d = Math.max(r.width, r.height) * 2.2, s = document.createElement('span');
    s.className = 'ui-ripple'; s.style.cssText = 'width:' + d + 'px;height:' + d + 'px;left:' + (e.clientX - r.left - d / 2) + 'px;top:' + (e.clientY - r.top - d / 2) + 'px';
    b.appendChild(s); setTimeout(function () { s.remove(); }, 650);
  });

  /* Top bar gets a soft shadow once the page scrolls; cards below the fold rise in as they arrive. */
  var onScroll = function () { document.body.classList.toggle('is-scrolled', window.scrollY > 4); };
  window.addEventListener('scroll', onScroll, { passive: true }); onScroll();
  if ('IntersectionObserver' in window && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
    var io = new IntersectionObserver(function (es) {
      es.forEach(function (en) { if (en.isIntersecting) { en.target.classList.add('is-in'); io.unobserve(en.target); } });
    }, { rootMargin: '0px 0px -6% 0px' });
    document.documentElement.classList.add('js-reveal');
    $$('.ui-main .ui-sec, .ui-main .ui-item, .ui-main .ui-booking, .ui-main .ui-car, .ui-main .ui-wash, .ui-main .ui-cust, .ui-main .ui-step').forEach(function (el, i) {
      if (el.getBoundingClientRect().top < window.innerHeight) return;
      el.classList.add('ui-reveal'); io.observe(el);
    });
  }

  /* Toasts fade away; the message is removed from the address bar so a refresh does not repeat it. */
  $$('[data-toast]').forEach(function (t) {
    setTimeout(function () { t.classList.add('is-out'); setTimeout(function () { t.remove(); }, 400); }, 4200);
    t.addEventListener('click', function () { t.remove(); });
  });
  if (/c1904_msg=/.test(location.search) && history.replaceState) {
    history.replaceState(null, '', location.href.replace(/([?&])c1904_(msg|err)=[^&]*/g, '$1').replace(/[?&]+$/, '').replace(/\?&/, '?'));
  }

  /* Forms: ask in the app (not the browser), then show the working state and block double taps (0.9.2). */
  $$('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      if (f._c1904ok) { f._c1904ok = false; return; }
      e.preventDefault();
      var sub = e.submitter || f.querySelector('button[type=submit], button:not([type])');
      uiDialog({ title: f.getAttribute('data-confirm-title'), text: fillFromForm(f, f.getAttribute('data-confirm')), ok: f.getAttribute('data-confirm-ok') || 'Yes, go ahead', cancel: f.getAttribute('data-confirm-cancel'), tone: f.getAttribute('data-tone'), busy: true }).then(function (ok) {
        if (!ok) return;
        f._c1904ok = true;
        if (f.requestSubmit) { f.requestSubmit(sub && sub.form === f ? sub : undefined); } else { working(f, sub); HTMLFormElement.prototype.submit.call(f); }
      });
    });
  });
  $$('form').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      var b = e.submitter || f.querySelector('button[type=submit], button:not([type])');
      // Other listeners may still cancel this submit, so wait for them before showing the working state.
      setTimeout(function () { if (!e.defaultPrevented) working(f, b); }, 0);
    });
  });
  $$('[data-reveal-pass]').forEach(function (b) {
    b.addEventListener('click', function () {
      var i = b.parentNode.querySelector('input');
      var show = i.type === 'password';
      i.type = show ? 'text' : 'password'; b.textContent = show ? 'Hide' : 'Show';
    });
  });

  /* Bottom sheet used by the make and model pickers. */
  var sheet = $('[data-sheet]');
  var sheetList = sheet && $('[data-sheet-list]', sheet);
  var sheetSearch = sheet && $('[data-sheet-search]', sheet);
  var sheetState = null;
  function closeSheet() {
    if (!sheet) return;
    sheet.hidden = true; document.body.style.overflow = ''; sheetState = null;
  }
  function renderSheet() {
    var st = sheetState; if (!st) return;
    var q = sheetSearch.value.trim().toLowerCase();
    var html = ''; var letter = ''; var exact = false; var n = 0;
    st.options.forEach(function (o) {
      var label = o[0];
      if (q && label.toLowerCase().indexOf(q) === -1) return;
      if (label.toLowerCase() === q) exact = true;
      if (st.letters && !q) {
        var L = label.charAt(0).toUpperCase();
        if (L !== letter) { letter = L; html += '<div class="ui-opt__letter">' + esc(L) + '</div>'; }
      }
      n++;
      html += '<button type="button" class="ui-opt' + (label === st.current ? ' is-on' : '') + '" data-v="' + esc(label) + '">' + esc(label) + (o[1] ? '<small>' + esc(o[1]) + '</small>' : '') + '</button>';
    });
    if (q && !exact) {
      html += '<button type="button" class="ui-opt ui-opt--free" data-v="' + esc(sheetSearch.value.trim()) + '">Use “' + esc(sheetSearch.value.trim()) + '”</button>';
    }
    if (!n && !q) html = '<p class="ui-sheet__none">' + esc(st.empty || 'Nothing to pick yet.') + '</p>';
    sheetList.innerHTML = html;
  }
  function openSheet(st) {
    if (!sheet) return;
    sheetState = st;
    $('[data-sheet-title]', sheet).textContent = st.title;
    sheetSearch.value = ''; sheetSearch.placeholder = st.placeholder || 'Search';
    renderSheet();
    sheet.hidden = false; document.body.style.overflow = 'hidden';
    var on = $('.ui-opt.is-on', sheetList);
    if (on) on.scrollIntoView({ block: 'center' }); else sheetList.scrollTop = 0;
    if (window.matchMedia('(min-width: 900px)').matches) sheetSearch.focus();
  }
  if (sheet) {
    $$('[data-sheet-close]', sheet).forEach(function (b) { b.addEventListener('click', closeSheet); });
    sheetSearch.addEventListener('input', renderSheet);
    sheetSearch.addEventListener('keydown', function (e) {
      if (e.key === 'Enter') { e.preventDefault(); var first = $('.ui-opt', sheetList); if (first) first.click(); }
    });
    sheetList.addEventListener('click', function (e) {
      var b = e.target.closest('.ui-opt'); if (!b || !sheetState) return;
      var cb = sheetState.onPick; var v = b.getAttribute('data-v');
      closeSheet(); vibrate(); cb(v);
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !sheet.hidden) closeSheet(); });
  }

  /* Price tiers: show the services for one vehicle type and keep a running total. */
  function initServices(box) {
    var form = box.closest('form');
    var dock = form && $('[data-dock]', form);
    function total() {
      var sum = 0, count = 0, from = false;
      $$('.ui-service', box).forEach(function (s) {
        var cb = $('input[type=checkbox]', s);
        if (!cb.checked || cb.disabled) return;
        count++;
        var price = +s.getAttribute('data-price'), max = +s.getAttribute('data-max');
        if (max) {
          var a = $('.ui-service__agree input', s);
          var v = a ? parseInt(a.value, 10) : NaN;
          if (v) sum += v; else { sum += price; from = true; }
        } else sum += price;
      });
      if (form && form.c1904Off) sum = Math.max(0, sum - form.c1904Off()); // A member's free wash comes off first (membership-staff.js).
      if (dock) {
        var b = $('[data-sum]', dock);
        b.textContent = (from ? 'from ' : '') + naira(sum);
        b.classList.remove('is-bump'); void b.offsetWidth; b.classList.add('is-bump');
        $('[data-sum-count]', dock).textContent = count ? count + (count === 1 ? ' service' : ' services') : 'Pick a service';
      }
      box.dispatchEvent(new CustomEvent('c1904:total', { detail: { sum: sum, count: count, from: from }, bubbles: true }));
      return sum;
    }
    box.c1904Total = total;
    box.c1904Tier = function (veh) {
      if (!veh) return;
      box.setAttribute('data-vehicle', veh);
      $('[data-tier]', box).textContent = veh + ' prices';
      var rh = $('[data-rugs-head]', box); if (rh) rh.hidden = ['Maruwa', 'Scooter', 'Bike'].indexOf(veh) > -1;
      $$('[data-tier-icon]', box).forEach(function (i) { i.hidden = i.getAttribute('data-tier-icon') !== veh; });
      $$('.ui-service', box).forEach(function (s) {
        var fits = s.getAttribute('data-fits'); var ok = fits === 'all' || (' ' + fits + ' ').indexOf(' ' + veh.replace(/ /g, '_') + ' ') > -1;
        var cb = $('input[type=checkbox]', s);
        s.hidden = !ok; cb.disabled = !ok; if (!ok) cb.checked = false;
      });
      total();
    };
    // Carry a picked service across tiers: "Normal wash" on Sedan stays picked on SUV.
    $$('.ui-service', box).forEach(function (s) { s.setAttribute('data-name', $('.ui-service__name', s).firstChild.textContent.trim()); });
    var origTier = box.c1904Tier;
    box.c1904Tier = function (veh) {
      var keep = $$('.ui-service', box).filter(function (s) { return !s.hidden && $('input', s).checked && s.getAttribute('data-fits') !== 'all'; }).map(function (s) { return s.getAttribute('data-name'); });
      origTier(veh);
      $$('.ui-service', box).forEach(function (s) { if (!s.hidden && keep.indexOf(s.getAttribute('data-name')) > -1) $('input', s).checked = true; });
      total();
    };
    box.addEventListener('change', function (e) {
      if (e.target.matches('input[type=checkbox]')) {
        vibrate();
        var agree = e.target.closest('.ui-service').querySelector('.ui-service__agree input');
        if (agree) { agree.required = e.target.checked; if (e.target.checked) setTimeout(function () { agree.focus(); }, 50); }
      }
      total();
    });
    box.addEventListener('input', function (e) { if (e.target.matches('.ui-service__agree input')) total(); });
    $$('.ui-service__agree input', box).forEach(function (a) { a.required = $('input[type=checkbox]', a.closest('.ui-service')).checked; });
    total();
  }
  $$('[data-services]').forEach(initServices);
  function servicesIn(form) { var b = form && $('[data-services]', form); return b && b.c1904Tier ? b : null; }

  /* Car details: make and model sheets, model fills in the vehicle type. */
  function modelsFor(make) {
    var key = Object.keys(makes).find(function (m) { return m.toLowerCase() === String(make || '').trim().toLowerCase(); });
    return key ? { key: key, list: makes[key] } : null;
  }
  function setType(wrap, type, auto) {
    var r = $('input[name=vehicle_type][value="' + type + '"]', wrap);
    if (!r || r.checked) return;
    r.checked = true;
    r.dispatchEvent(new Event('change', { bubbles: true }));
    if (auto) {
      var tile = r.closest('.ui-type'); tile.classList.remove('is-auto'); void tile.offsetWidth; tile.classList.add('is-auto');
    }
  }
  function initCarFields(wrap) {
    var make = $('input[data-pick=make]', wrap), model = $('input[data-pick=model]', wrap);
    var hint = $('[data-type-hint]', wrap);
    var form = wrap.closest('form');
    [make, model].forEach(function (i) { i.readOnly = true; i.setAttribute('inputmode', 'none'); i.removeAttribute('list'); });
    function guessType() {
      var m = modelsFor(make.value); if (!m) return;
      var row = m.list.find(function (r) { return r[0].toLowerCase() === model.value.trim().toLowerCase(); });
      if (row) {
        setType(wrap, row[1], true);
        if (hint) hint.textContent = model.value + ' is priced as ' + (row[1] === 'SUV' ? 'an SUV' : 'a ' + row[1].toLowerCase()) + '. Change it if needed.';
      }
    }
    function pickMake(e) {
      e.preventDefault();
      openSheet({
        title: 'Car make', placeholder: 'Search makes, e.g. Toyota', letters: true, current: make.value,
        options: Object.keys(makes).map(function (k) { return [k, '']; }),
        onPick: function (v) {
          var m = modelsFor(v); var changed = make.value !== (m ? m.key : v);
          make.value = m ? m.key : v;
          if (changed) { model.value = ''; }
          make.dispatchEvent(new Event('change', { bubbles: true }));
          if (changed) setTimeout(function () { model.click(); }, 280);
        }
      });
    }
    function pickModel(e) {
      e.preventDefault();
      var m = modelsFor(make.value);
      openSheet({
        title: m ? m.key + ' models' : 'Model', placeholder: 'Search models', current: model.value,
        empty: 'Pick the make first, or type the model in the search box.',
        options: m ? m.list.map(function (r) { return [r[0], r[1]]; }) : [],
        onPick: function (v) { model.value = v; model.dispatchEvent(new Event('change', { bubbles: true })); guessType(); }
      });
    }
    // Read-only fields skip the browser's "required" check, so check the make ourselves.
    if (form) form.addEventListener('submit', function (e) {
      if (!make.value.trim()) { e.preventDefault(); make.scrollIntoView({ block: 'center' }); pickMake(e); }
    });
    make.addEventListener('click', pickMake);
    model.addEventListener('click', pickModel);
    [make, model].forEach(function (i) { i.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown') (i === make ? pickMake : pickModel)(e); }); });
    wrap.addEventListener('change', function (e) {
      if (e.target.name === 'vehicle_type') {
        var svc = servicesIn(form); if (svc) svc.c1904Tier(e.target.value);
      }
    });
    wrap.c1904Fill = function (car) {
      make.value = car.make || ''; model.value = car.model || '';
      var y = $('select[name=year]', wrap); if (y) y.value = car.year || '';
      $('input[name=plate]', wrap).value = car.plate || '';
      if (car.color) {
        var c = $('input[name=color][value="' + car.color.replace(/"/g, '') + '"]', wrap);
        if (c) c.checked = true;
      }
      if (car.type) setType(wrap, car.type, true); else guessType();
    };
  }
  $$('[data-carfields]').forEach(initCarFields);

  /* Booking: the chosen car sets the price tier. */
  $$('form[data-book]').forEach(function (f) {
    var svc = servicesIn(f);
    f.addEventListener('change', function (e) {
      if (e.target.name === 'car_id' && svc) { vibrate(); svc.c1904Tier(e.target.getAttribute('data-vehicle')); }
    });
    f.addEventListener('submit', function (e) {
      if (!$$('input[name="wash_type_ids[]"]:checked', f).length) {
        e.preventDefault(); uiAlert('Pick at least one service.');
      }
    });
    var on = $('input[name=car_id]:checked', f);
    if (on) on.closest('.ui-carcard').scrollIntoView({ block: 'nearest', inline: 'center' });
  });

  /* Wallet top-up amount chips. */
  $$('[data-amount]').forEach(function (b) {
    b.addEventListener('click', function () {
      var i = $('[data-amount-input]'); if (i) i.value = b.getAttribute('data-amount');
      $$('[data-amount]').forEach(function (x) { x.classList.toggle('is-on', x === b); });
    });
  });

  /* Price list tabs. */
  $$('[data-price-tab]').forEach(function (b) {
    b.addEventListener('click', function () {
      var t = b.getAttribute('data-price-tab');
      $$('[data-price-tab]').forEach(function (x) { x.classList.toggle('is-on', x === b); });
      $$('[data-price-list]').forEach(function (l) { l.hidden = l.getAttribute('data-price-list') !== t; });
    });
  });

  /* Staff: suggestions while typing. Any input with data-suggest="customer|name|phone|plate|reason"
     shows matches from the database under it; picking one fires "c1904:pick" with the match. */
  function initSuggest(input) {
    var field = input.getAttribute('data-suggest');
    var wrap = input.closest('.ui-field, .ui-search') || input.parentNode;
    wrap.classList.add('ui-suggest-wrap');
    var box = document.createElement('div');
    box.className = 'ui-suggest'; box.hidden = true; box.setAttribute('role', 'listbox');
    box.id = 'sg-' + Math.random().toString(36).slice(2, 8);
    wrap.appendChild(box);
    input.setAttribute('autocomplete', 'off'); input.setAttribute('aria-autocomplete', 'list'); input.setAttribute('aria-controls', box.id);
    var timer, items = [], active = -1, seq = 0, lastQ = null;
    function mark(text, q) {
      text = String(text || ''); var i = text.toLowerCase().indexOf(q.toLowerCase());
      if (!q || i < 0) return esc(text);
      return esc(text.slice(0, i)) + '<mark>' + esc(text.slice(i, i + q.length)) + '</mark>' + esc(text.slice(i + q.length));
    }
    function carLine(c) { return c ? [[c.make, c.model].filter(Boolean).join(' '), c.plate].filter(Boolean).join(' · ') : ''; }
    function row(it, q) {
      if (it.kind === 'text') return '<span class="ui-suggest__body"><b>' + mark(it.name, q) + '</b></span>';
      var main = field === 'phone' ? (it.phone || it.name) : it.name;
      var bits = [];
      if (it.kind === 'customer') {
        bits.push(esc(it.code));
        if (field === 'phone' || field === 'customer') bits.push(mark(it.phone, q)); else if (it.phone) bits.push(esc(it.phone));
        if (field === 'plate' || field === 'customer') {
          var plate = q.replace(/[\s-]/g, '').toUpperCase();
          var car = (it.cars || []).find(function (c) { return c.plate.replace(/[\s-]/g, '').toUpperCase().indexOf(plate) > -1; }) || (it.cars || [])[0];
          if (car) bits.push(mark(carLine(car), q));
        }
        bits.push(naira(it.balance));
      } else {
        bits.push('Walk-in');
        if (field === 'phone') bits.push(esc(it.name)); else if (it.phone) bits.push(mark(it.phone, q));
        if (it.car && it.car.plate) bits.push(mark(carLine(it.car), q));
      }
      return avatar(it.name, it.avatar, it.kind === 'walkin' ? 'ui-avatar--soft' : '') + '<span class="ui-suggest__body"><b>' + mark(main, q) + '</b><small>' + bits.filter(Boolean).join(' · ') + '</small></span>';
    }
    function close() { box.hidden = true; active = -1; input.setAttribute('aria-expanded', 'false'); }
    function render(q) {
      if (!items.length) {
        var none = input.getAttribute('data-suggest-empty');
        if (!none || q.length < 2) { close(); return; }
        box.innerHTML = '<p class="ui-suggest__none">' + esc(none) + '</p>';
      } else {
        box.innerHTML = items.map(function (it, i) { return '<button type="button" role="option" class="ui-suggest__item" data-i="' + i + '">' + row(it, q) + '</button>'; }).join('');
      }
      box.hidden = false; input.setAttribute('aria-expanded', 'true'); active = -1;
    }
    function highlight(i) {
      var opts = $$('.ui-suggest__item', box); if (!opts.length) return;
      active = (i + opts.length) % opts.length;
      opts.forEach(function (o, k) { o.classList.toggle('is-on', k === active); });
      opts[active].scrollIntoView({ block: 'nearest' });
    }
    function pick(i) {
      var it = items[i]; if (!it) return;
      close(); vibrate();
      var ev = new CustomEvent('c1904:pick', { detail: it, bubbles: true, cancelable: true });
      if (input.dispatchEvent(ev)) {
        input.value = field === 'phone' ? (it.phone || '') : field === 'plate' ? ((it.car && it.car.plate) || input.value) : it.name;
      }
      lastQ = input.value.trim();
    }
    function load() {
      var q = input.value.trim();
      if (q === lastQ) return;
      lastQ = q;
      if (!q) { items = []; close(); return; }
      var mine = ++seq;
      fetch(C.rest + 'suggest?field=' + field + '&q=' + encodeURIComponent(q), { headers: { 'X-WP-Nonce': C.nonce }, credentials: 'same-origin' })
        .then(function (r) { return r.ok ? r.json() : []; })
        .then(function (list) { if (mine !== seq || document.activeElement !== input) return; items = Array.isArray(list) ? list : []; render(q); })
        .catch(function () { items = []; close(); });
    }
    input.addEventListener('input', function () { clearTimeout(timer); timer = setTimeout(load, 160); });
    input.addEventListener('focus', function () { if (items.length && input.value.trim()) render(input.value.trim()); });
    input.addEventListener('keydown', function (e) {
      if (box.hidden) return;
      if (e.key === 'ArrowDown') { e.preventDefault(); highlight(active + 1); }
      else if (e.key === 'ArrowUp') { e.preventDefault(); highlight(active - 1); }
      else if (e.key === 'Enter' && active > -1) { e.preventDefault(); pick(active); }
      else if (e.key === 'Escape') { close(); }
    });
    // mousedown keeps focus in the input, so blur does not close the list before the tap lands.
    box.addEventListener('mousedown', function (e) { e.preventDefault(); });
    box.addEventListener('click', function (e) { var b = e.target.closest('.ui-suggest__item'); if (b) pick(+b.getAttribute('data-i')); });
    input.addEventListener('blur', function () { setTimeout(close, 120); });
  }

  /* Staff: log a wash. */
  var log = $('form[data-log]');
  if (log && C.staff) {
    // Only the Name field recalls existing customers (0.9.5). The plate and phone fields are plain
    // text so typing a plate never pulls up customer records. The dedicated customer search box above
    // still finds customers by name, phone or plate.
    log.elements.client_name.setAttribute('data-suggest', 'name');
  }
  if (C.staff) $$('input[data-suggest]').forEach(initSuggest);

  /* Staff: picking a customer on the Customers screen opens them. */
  $$('[data-suggest-open]').forEach(function (i) {
    i.addEventListener('c1904:pick', function (e) {
      var it = e.detail; e.preventDefault();
      i.value = it.kind === 'customer' ? it.code : it.name;
      i.form.submit();
    });
  });

  if (log) {
    var lookup = $('[data-lookup]', log), results = $('[data-results]', log), chosen = $('[data-chosen]', log);
    var idField = $('[data-customer-id]', log), hint = $('[data-wallet-hint]', log), carsBox = $('[data-customer-cars]', log);
    var saveCar = $('[data-save-car]', log), fields = $('[data-carfields]', log), svc = servicesIn(log);
    var walletRadio = $('input[name=payment_method][value=WALLET]', log);
    var balance = null, timer, lastSum = 0;
    var pre = $('[data-customer-json]', log);
    var preCustomer = pre ? JSON.parse(pre.textContent) : null;
    if (preCustomer) balance = preCustomer.balance;

    function checkWallet() {
      if (!walletRadio) return;
      var has = idField.value && idField.value !== '0';
      var price = lastSum;
      var credit = +log.getAttribute('data-credit') || 0; // Edit mode: what this wash already took from the wallet.
      if (!has) { walletRadio.disabled = true; walletRadio.checked = false; hint.textContent = 'Wallet works once you pick a registered customer above.'; return; }
      if (price && balance !== null && price > balance + credit) {
        walletRadio.checked = false; walletRadio.disabled = true;
        hint.textContent = 'Wallet has ' + naira(balance + credit) + ', not enough for ' + naira(price) + '. Top up first or pick another payment.';
      } else { walletRadio.disabled = false; hint.textContent = 'Wallet balance: ' + naira(balance) + (credit ? ' (plus ' + naira(credit) + ' already taken for this wash)' : ''); }
    }
    log.addEventListener('c1904:total', function (e) { lastSum = e.detail.sum; checkWallet(); });

    function showCars(c) {
      carsBox.innerHTML = '';
      (c.cars || []).forEach(function (car, i) {
        var l = document.createElement('label'); l.className = 'ui-carcard';
        l.innerHTML = '<input type="radio" name="_pickcar"><span><b>' + esc([car.make, car.model].filter(Boolean).join(' ')) + '</b><small>' + esc(car.plate) + '</small><em>' + esc(car.type || '') + '</em></span>';
        $('input', l).addEventListener('change', function () { vibrate(); fields.c1904Fill(car); });
        carsBox.appendChild(l);
        if (c.cars.length === 1 && i === 0) { $('input', l).checked = true; fields.c1904Fill(car); }
      });
    }
    function choose(c) {
      idField.value = c.id; balance = c.balance;
      var n = log.elements.client_name, p = log.elements.client_phone;
      if (c.name) n.value = c.name; if (c.phone) p.value = c.phone;
      chosen.hidden = false;
      chosen.innerHTML = avatar(c.name, c.avatar) + '<span><b>' + esc(c.name) + '</b><small>' + esc(c.code) + ' · Wallet ' + naira(c.balance) + '</small></span><button type="button" class="ui-iconbtn" data-clear aria-label="Not this customer">✕</button>';
      results.innerHTML = ''; lookup.value = '';
      saveCar.hidden = false;
      showCars(c); checkWallet(); vibrate();
      log.dispatchEvent(new CustomEvent('c1904:customer', { detail: c }));
    }
    if (preCustomer) { saveCar.hidden = false; showCars(preCustomer); }
    chosen.addEventListener('click', function (e) {
      if (!e.target.closest('[data-clear]')) return;
      idField.value = '0'; balance = null; chosen.hidden = true; chosen.innerHTML = ''; carsBox.innerHTML = ''; saveCar.hidden = true; checkWallet();
      log.dispatchEvent(new CustomEvent('c1904:customer', { detail: null }));
    });
    // A walk-in from an earlier visit: fill in what we know about them and their car.
    function fillWalkin(w) {
      log.elements.client_name.value = w.name || '';
      if (w.phone) log.elements.client_phone.value = w.phone;
      if (w.car && w.car.plate) fields.c1904Fill(w.car);
    }
    function onPick(e) {
      var it = e.detail; if (it.kind === 'text') return;
      e.preventDefault();
      if (it.kind === 'customer') {
        choose(it);
        // Picked by plate: select that car, not just the customer.
        if (e.target.name === 'plate') {
          var want = e.target.value.replace(/[\s-]/g, '').toUpperCase();
          var k = (it.cars || []).findIndex(function (c) { return c.plate.replace(/[\s-]/g, '').toUpperCase().indexOf(want) > -1; });
          var card = $$('.ui-carcard input', carsBox)[k];
          if (card) { card.checked = true; fields.c1904Fill(it.cars[k]); }
        }
      } else fillWalkin(it);
      if (e.target === lookup) lookup.value = '';
    }
    [lookup, log.elements.client_name, log.elements.client_phone, $('input[name=plate]', log)].forEach(function (i) { if (i) i.addEventListener('c1904:pick', onPick); });
    log.addEventListener('submit', function (e) {
      if (!$$('input[name="wash_type_ids[]"]:checked', log).length) { e.preventDefault(); uiAlert('Pick at least one service.'); }
    });
    if (svc) svc.c1904Total(); else checkWallet();
  }

  /* Expenses: category search, fuel litres, proof photo or video (photos are shrunk before upload). */
  var exp = $('[data-expense]');
  if (exp) {
    var catIn = $('[data-exp-cat]', exp), catLabel = $('[data-exp-cat-label]', exp);
    var other = $('[data-exp-other]', exp), fuelBox = $('[data-exp-fuel]', exp), items = $('[data-exp-items]', exp);
    var litres = $('[data-exp-litres]', exp), amount = $('[data-exp-amount]', exp), rate = $('[data-exp-rate]', exp);
    var fileIn = $('[data-exp-file]', exp), sum = $('[data-exp-sum]', exp), sumLabel = $('[data-exp-sumlabel]', exp);
    var hint = $('[data-exp-proof-hint]', exp), otherIn = $('input', other);
    var cats = []; try { cats = JSON.parse($('[data-exp-cats]', exp).textContent) || []; } catch (x) {}
    var meas = {}; try { meas = JSON.parse($('[data-exp-measures]', exp).textContent) || {}; } catch (x) {}
    var mLabel = $('[data-exp-mlabel]', exp), mUnit = $('[data-exp-munit]', exp);
    var num = function (v) { return parseFloat(String(v || '').replace(/[^0-9.]/g, '')) || 0; };
    var refresh = function () {
      var c = catIn.value, m = meas[c.trim().toLowerCase()], f = !!m, o = c.toLowerCase() === 'other';
      if (m) { mLabel.textContent = m.field; mUnit.textContent = m.short; }
      catLabel.textContent = c || 'Search or pick a category';
      catLabel.parentNode.classList.toggle('is-set', !!c);
      other.hidden = !o; otherIn.required = o;
      fuelBox.hidden = !f; litres.required = f; items.hidden = f;
      hint.textContent = f ? m.hint : 'Snap the receipt, the payment alert or the items bought. A short video works too.';
      $$('[data-exp-quick]', exp).forEach(function (b) { b.classList.toggle('is-on', b.getAttribute('data-exp-quick').toLowerCase() === c.toLowerCase()); });
      var a = num(amount.value), l = num(litres.value);
      sum.textContent = naira(a);
      sumLabel.textContent = o ? (otherIn.value.trim() || 'Other') : (c || 'New expense');
      rate.hidden = !(f && a && l);
      if (f && a && l) rate.textContent = naira(Math.round(a / l)) + ' per ' + m.one;
    };
    var setCat = function (v) {
      var known = cats.find(function (o) { return o[0].toLowerCase() === String(v).toLowerCase(); });
      catIn.value = known ? known[0] : v; refresh();
      if (catIn.value.toLowerCase() === 'other') setTimeout(function () { otherIn.focus(); }, 60);
    };
    $('[data-exp-cat-btn]', exp).addEventListener('click', function () {
      openSheet({ title: 'Expense category', placeholder: 'Search, e.g. fuel', current: catIn.value, options: cats, onPick: setCat });
    });
    $$('[data-exp-quick]', exp).forEach(function (b) { b.addEventListener('click', function () { vibrate(); setCat(b.getAttribute('data-exp-quick')); }); });
    amount.addEventListener('input', function () {
      var raw = amount.value.replace(/[^0-9.,]/g, '');
      if (raw.indexOf('.') < 0 && /^\d{1,3}(,\d{3})+,\d{1,2}$/.test(raw)) raw = raw.replace(/,(\d{1,2})$/, '.$1');
      var dot = raw.indexOf('.'), ip = (dot < 0 ? raw : raw.slice(0, dot)).replace(/[^0-9]/g, ''), dp = dot < 0 ? null : raw.slice(dot + 1).replace(/[^0-9]/g, '').slice(0, 2);
      amount.value = (ip ? Number(ip).toLocaleString('en-NG') : (dp !== null ? '0' : '')) + (dp !== null ? '.' + dp : ''); refresh();
    });
    [litres, otherIn].forEach(function (i) { i.addEventListener('input', refresh); });

    var drop = $('[data-exp-drop]', exp), prev = $('[data-exp-preview]', exp);
    var mb = function (b) { return b > 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; };
    var show = function (f) {
      var url = URL.createObjectURL(f), vid = /^video\//.test(f.type);
      prev.innerHTML = vid ? '<video muted playsinline preload="metadata" src="' + url + '#t=0.1"></video>' : '<img alt="" src="' + url + '">';
      $('[data-exp-name]', exp).textContent = vid ? 'Video added' : 'Photo added';
      $('[data-exp-size]', exp).textContent = mb(f.size);
      $('.ui-upload__empty', drop).hidden = true; $('.ui-upload__full', drop).hidden = false; drop.classList.add('is-full');
    };
    var shrink = function (f) {
      return new Promise(function (ok) {
        if (!/^image\/(jpeg|png|webp)$/.test(f.type) || f.size < 1200000 || !window.DataTransfer) return ok(f);
        var img = new Image(), url = URL.createObjectURL(f);
        img.onload = function () {
          var k = Math.min(1, 2000 / Math.max(img.naturalWidth, img.naturalHeight));
          var cv = document.createElement('canvas'); cv.width = Math.round(img.naturalWidth * k); cv.height = Math.round(img.naturalHeight * k);
          cv.getContext('2d').drawImage(img, 0, 0, cv.width, cv.height); URL.revokeObjectURL(url);
          cv.toBlob(function (b) { ok(b && b.size < f.size ? new File([b], f.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : f); }, 'image/jpeg', 0.82);
        };
        img.onerror = function () { ok(f); };
        img.src = url;
      });
    };
    var cams = $$('[data-exp-cam]', exp);
    var tooBig = function (f, input) {
      var vid = /^video\//.test(f.type);
      if (f.size <= (vid ? 100 : 20) * 1048576) return false;
      uiAlert(vid ? 'That video is over 100 MB. Record a shorter clip or take a photo.' : 'That photo is over 20 MB.'); input.value = ''; return true;
    };
    var put = function (f) { try { var dt = new DataTransfer(); dt.items.add(f); fileIn.files = dt.files; return true; } catch (x) { return false; } };
    fileIn.addEventListener('change', function () {
      var f = fileIn.files && fileIn.files[0]; if (!f || tooBig(f, fileIn)) return;
      cams.forEach(function (c) { c.value = ''; }); fileIn.required = true;
      shrink(f).then(function (g) { if (g !== f && !put(g)) g = f; show(g); });
    });
    /* Camera buttons: the shot goes into the main proof field; old phones that cannot do that upload it from its own field. */
    cams.forEach(function (cam) {
      cam.addEventListener('change', function () {
        var f = cam.files && cam.files[0]; if (!f || tooBig(f, cam)) return;
        cams.forEach(function (c) { if (c !== cam) c.value = ''; });
        shrink(f).then(function (g) {
          if (put(g)) { cam.value = ''; fileIn.required = true; } else { fileIn.value = ''; fileIn.required = false; g = f; }
          show(g);
        });
      });
    });
    exp.addEventListener('submit', function (e) {
      if (!catIn.value) { e.preventDefault(); uiAlert('Pick a category first.'); return; }
      var has = function (i) { return i.files && i.files.length; };
      if (!has(fileIn) && !cams.some(has)) { e.preventDefault(); uiAlert('Add a photo or video as proof.'); drop.scrollIntoView({ block: 'center' }); }
    });
    refresh();
  }

  /* Dashboard tooltips: hover on desktop, tap on phones. */
  var tipEls = $$('[data-tip]');
  if (tipEls.length) {
    var tip = document.createElement('div'); tip.className = 'ui-tip'; tip.setAttribute('role', 'status'); document.body.appendChild(tip);
    var showTip = function (el) {
      var r = el.getBoundingClientRect();
      tip.textContent = el.getAttribute('data-tip');
      tip.style.left = Math.min(window.innerWidth - 90, Math.max(90, r.left + r.width / 2)) + 'px';
      tip.style.top = Math.max(44, r.top) + 'px';
      tip.classList.add('is-on');
    };
    var hideTip = function () { tip.classList.remove('is-on'); };
    tipEls.forEach(function (el) {
      el.addEventListener('mouseenter', function () { showTip(el); });
      el.addEventListener('mouseleave', hideTip);
      el.addEventListener('focus', function () { showTip(el); });
      el.addEventListener('blur', hideTip);
      el.addEventListener('click', function () { showTip(el); });
    });
    window.addEventListener('scroll', hideTip, { passive: true });
  }
  /* Shared: put a file into a file input (false on phones that cannot). */
  var putFile = function (input, f) { try { var dt = new DataTransfer(); dt.items.add(f); input.files = dt.files; return true; } catch (x) { return false; } };
  var sizeText = function (b) { return b > 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; };

  /* Profile photo: crop to a centred square (max 1024px) on the phone, preview it in the circle. Max 5 MB. */
  var prof = $('[data-profile]');
  if (prof) {
    var pv = $('[data-photo-preview]', prof), main = $('[data-photo-main]', prof), ins = $$('[data-photo-input]', prof);
    var rmBtn = $('[data-photo-remove]', prof), rmField = $('[data-photo-remove-field]', prof), note = $('[data-photo-note]', prof);
    var noteText = note.textContent, MAX = 5 * 1048576;
    var square = function (f) {
      return new Promise(function (ok) {
        if (!/^image\/(jpeg|png|webp|heic|heif)$/.test(f.type) || !window.DataTransfer) return ok(f);
        var img = new Image(), url = URL.createObjectURL(f);
        img.onload = function () {
          var w = img.naturalWidth, h = img.naturalHeight, side = Math.min(w, h), out = Math.min(side, 1024);
          var cv = document.createElement('canvas'); cv.width = cv.height = out;
          cv.getContext('2d').drawImage(img, (w - side) / 2, (h - side) / 2, side, side, 0, 0, out, out); URL.revokeObjectURL(url);
          cv.toBlob(function (b) { ok(b ? new File([b], 'photo.jpg', { type: 'image/jpeg' }) : f); }, 'image/jpeg', 0.9);
        };
        img.onerror = function () { URL.revokeObjectURL(url); ok(f); };
        img.src = url;
      });
    };
    var showPic = function (f) {
      pv.innerHTML = '<span class="ui-avatar ui-avatar--xl ui-avatar--img"><img alt="" src="' + URL.createObjectURL(f) + '"></span>';
      note.textContent = 'New photo ready. Tap Save changes to keep it.';
      rmBtn.hidden = false; rmField.value = '';
    };
    ins.forEach(function (input) {
      input.addEventListener('change', function () {
        var f = input.files && input.files[0]; if (!f) return;
        if (!/^image\//.test(f.type) && !/\.(heic|heif)$/i.test(f.name)) { uiAlert('Please choose a photo (JPG or PNG).'); input.value = ''; return; }
        ins.forEach(function (o) { if (o !== input) o.value = ''; });
        square(f).then(function (g) {
          if (putFile(main, g)) { if (input !== main) input.value = ''; }
          else g = f; // Older phones: the original goes up from the field it was picked in.
          if (g.size > MAX) { uiAlert('Photos can be up to 5 MB. Please choose a smaller one.'); ins.forEach(function (o) { o.value = ''; }); return; }
          showPic(g);
        });
      });
    });
    rmBtn.addEventListener('click', function () {
      ins.forEach(function (o) { o.value = ''; });
      rmField.value = '1';
      pv.innerHTML = '<span class="ui-avatar ui-avatar--xl">' + esc(pv.getAttribute('data-initial') || '?') + '</span>';
      note.textContent = 'Photo will be removed when you tap Save changes.';
      rmBtn.hidden = true;
    });
    var em = $('[data-email]', prof), passBox = $('[data-email-pass]', prof), passIn = $('input', passBox);
    var emailCheck = function () {
      var changed = em.value.trim().toLowerCase() !== (em.getAttribute('data-was') || '').toLowerCase();
      passBox.hidden = !changed; passIn.required = changed;
    };
    em.addEventListener('input', emailCheck); emailCheck();
    note.textContent = noteText;
  }

  /* Staff reports: who it is about, topic set, optional evidence photo or video. */
  var con = $('[data-concern]');
  if (con) {
    var people = []; try { people = JSON.parse($('[data-concern-people]', con).textContent) || []; } catch (x) {}
    var personBox = $('[data-concern-person]', con), subj = $('[data-concern-subject]', con), who = $('[data-concern-who]', con);
    var kindNow = function () { var k = $('[data-concern-kind]:checked', con); return k ? k.value : 'person'; };
    var syncKind = function () {
      var k = kindNow();
      personBox.hidden = k !== 'person';
      $$('[data-concern-topics]', con).forEach(function (box) {
        var on = box.getAttribute('data-concern-topics') === k;
        box.hidden = !on;
        $$('input', box).forEach(function (r) { r.disabled = !on; if (!on) r.checked = false; });
      });
    };
    $$('[data-concern-kind]', con).forEach(function (r) { r.addEventListener('change', function () { vibrate(); syncKind(); }); });
    $('[data-concern-pick]', con).addEventListener('click', function () {
      var cur = people.find(function (p) { return String(p[2]) === subj.value; });
      openSheet({
        title: 'Who is it about?', placeholder: 'Search staff by name', current: cur ? cur[0] : '', letters: true,
        options: people.map(function (p) { return [p[0], p[1]]; }), empty: 'No other staff yet.',
        onPick: function (v) {
          var p = people.find(function (x) { return x[0] === v; });
          if (!p) return;
          subj.value = p[2]; who.textContent = p[0]; who.parentNode.classList.add('is-set');
        }
      });
    });
    var evMain = $('[data-ev-file]', con), evCams = $$('[data-ev-cam]', con), evDrop = $('[data-ev-drop]', con);
    var evShow = function (f) {
      var url = URL.createObjectURL(f), vid = /^video\//.test(f.type);
      $('[data-ev-preview]', con).innerHTML = vid ? '<video muted playsinline preload="metadata" src="' + url + '#t=0.1"></video>' : '<img alt="" src="' + url + '">';
      $('[data-ev-name]', con).textContent = vid ? 'Video added' : 'Photo added';
      $('[data-ev-size]', con).textContent = sizeText(f.size);
      $('.ui-upload__empty', evDrop).hidden = true; $('.ui-upload__full', evDrop).hidden = false; evDrop.classList.add('is-full');
    };
    var evBig = function (f, input) {
      var vid = /^video\//.test(f.type);
      if (f.size <= (vid ? 100 : 20) * 1048576) return false;
      uiAlert(vid ? 'That video is over 100 MB. Record a shorter clip.' : 'That photo is over 20 MB.'); input.value = ''; return true;
    };
    evMain.addEventListener('change', function () {
      var f = evMain.files && evMain.files[0]; if (!f || evBig(f, evMain)) return;
      evCams.forEach(function (c) { c.value = ''; }); evShow(f);
    });
    evCams.forEach(function (cam) {
      cam.addEventListener('change', function () {
        var f = cam.files && cam.files[0]; if (!f || evBig(f, cam)) return;
        evCams.forEach(function (c) { if (c !== cam) c.value = ''; });
        if (putFile(evMain, f)) cam.value = ''; else evMain.value = '';
        evShow(f);
      });
    });
    con.addEventListener('submit', function (e) {
      if (kindNow() === 'person' && !subj.value) { e.preventDefault(); uiAlert('Pick the person this report is about.'); return; }
      if (!$('input[name=topic]:checked', con)) { e.preventDefault(); uiAlert('Pick what the report is about.'); return; }
    });
    syncKind();
  }

  /* Staff reports inbox: opening a report tells the sender it was seen. */
  $$('[data-concern-seen]').forEach(function (d) {
    d.addEventListener('toggle', function () {
      if (!d.open || !d.hasAttribute('data-concern-seen') || !window.C1904 || !C1904.rest) return;
      var id = d.getAttribute('data-concern-seen'); d.removeAttribute('data-concern-seen');
      fetch(C1904.rest + 'concerns/' + id + '/seen', { method: 'POST', credentials: 'same-origin', headers: { 'X-WP-Nonce': C1904.nonce } }).catch(function () {});
    });
  });
})();

/* 1904 pass 3: sliding segmented pill. Standalone, additive, reversible. */
(function () {
  'use strict';
  if (!document.querySelectorAll || !Element.prototype.getBoundingClientRect) return;
  var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  var slice = function (l) { return Array.prototype.slice.call(l); };

  slice(document.querySelectorAll('.ui-seg')).forEach(function (seg) {
    var items = slice(seg.children).filter(function (el) {
      var t = el.tagName;
      return t === 'A' || t === 'BUTTON' || t === 'LABEL';
    });
    if (items.length < 2) return;
    // skip segments whose items wrap onto more than one row
    var top0 = items[0].offsetTop, multi = false;
    items.forEach(function (it) { if (Math.abs(it.offsetTop - top0) > 2) multi = true; });
    if (multi) return;

    var ind = document.createElement('i');
    ind.className = 'ui-seg__ind';
    seg.insertBefore(ind, seg.firstChild);
    seg.classList.add('has-ind');

    function box(it) {
      if (it.tagName === 'LABEL') { var s = it.querySelector('span'); if (s) return s; }
      return it;
    }
    function active() {
      for (var i = 0; i < items.length; i++) {
        var it = items[i];
        if (it.classList.contains('is-on')) return it;
        var inp = it.querySelector && it.querySelector('input');
        if (inp && inp.checked) return it;
      }
      return null;
    }
    function place(animate) {
      var it = active();
      if (!it) { ind.style.opacity = '0'; return; }
      var sr = seg.getBoundingClientRect(), br = box(it).getBoundingClientRect();
      if (!br.width || !sr.width) { ind.style.opacity = '0'; return; }
      if (!animate || reduce) ind.style.transition = 'none';
      ind.style.opacity = '1';
      ind.style.left = (br.left - sr.left) + 'px';
      ind.style.top = (br.top - sr.top) + 'px';
      ind.style.width = br.width + 'px';
      ind.style.height = br.height + 'px';
      if (!animate || reduce) { void ind.offsetWidth; ind.style.transition = ''; }
    }

    place(false);
    seg.addEventListener('change', function () { place(true); });
    items.forEach(function (it) {
      it.addEventListener('click', function () { setTimeout(function () { place(true); }, 0); });
    });
    var rt;
    window.addEventListener('resize', function () { clearTimeout(rt); rt = setTimeout(function () { place(false); }, 120); });
  });
})();
