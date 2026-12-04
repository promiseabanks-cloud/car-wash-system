/* 1904 Cafe customer screen: asks for a code, then shows the order as it is rung up. */
(function () {
  'use strict';
  var API = (window.C1904_DISPLAY || {}).rest || '/wp-json/c1904/v1/';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var naira = function (n) { return '₦' + Number(n || 0).toLocaleString('en-NG'); };
  var esc = function (s) { var d = document.createElement('div'); d.textContent = s == null ? '' : String(s); return d.innerHTML; };
  var KEY = 'c1904-cd-code';
  var cup = '<svg viewBox="0 0 24 24"><path d="M5 8h11v6a5 5 0 0 1-5 5H10a5 5 0 0 1-5-5z"/><path d="M16 9.5h1.5a2.5 2.5 0 0 1 0 5H16"/><path d="M8 3.5c-.8 1 .8 1.6 0 2.8M12 3.5c-.8 1 .8 1.6 0 2.8"/></svg>';
  var code = '', mv = '', menu = [], promos = [], shown = '', slideIdx = 0, slideTimer = null, last = {};
  var panes = {};
  ['pair', 'idle', 'order', 'thanks'].forEach(function (k) { panes[k] = $('[data-pane=' + k + ']'); });

  function store(v) { try { if (v == null) localStorage.removeItem(KEY); else localStorage.setItem(KEY, v); } catch (e) {} }
  function saved() { try { return localStorage.getItem(KEY) || ''; } catch (e) { return ''; } }
  function post(path, body) {
    return fetch(API + path, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body || {}) }).then(function (r) { return r.json(); });
  }

  function show(name) {
    if (shown === name) return;
    shown = name;
    Object.keys(panes).forEach(function (k) { var p = panes[k]; p.hidden = k !== name; if (k === name) { p.classList.remove('is-in'); void p.offsetWidth; p.classList.add('is-in'); } });
    if (name === 'idle') startSlides(); else stopSlides();
  }

  /* ---- Idle: menu slides and messages ---- */
  function slides() {
    var out = [], msgs = promos.map(function (m) { return { msg: m }; }), mi = 0;
    var cols = window.innerWidth > window.innerHeight ? 3 : 2, per = cols * 3;
    menu.forEach(function (g, i) {
      for (var a = 0; a < g.items.length; a += per) out.push({ cat: g.cat, items: g.items.slice(a, a + per), cols: cols });
      if (msgs.length && i % 2 === 1) out.push(msgs[mi++ % msgs.length]);
    });
    msgs.forEach(function (m, i) { if (i >= mi) out.push(m); });
    if (!out.length) out.push({ msg: 'Welcome to 1904 Cafe' });
    return out;
  }
  function slideHtml(s) {
    if (s.msg) return '<div class="cd-msg"><div><b>' + esc(s.msg) + '</b><small>1904 Cafe</small></div></div>';
    return '<h2>' + esc(s.cat) + '</h2><div class="cd-menu" style="--cols:' + s.cols + '">' + s.items.map(function (it) {
      return '<div class="cd-card' + (it.out ? ' is-out' : '') + '"><span class="cd-thumb">' + (it.photo ? '<img src="' + esc(it.photo) + '" alt="">' : cup) + '</span><span class="cd-card__t"><b>' + esc(it.name) + '</b><span>' + (it.out ? 'Sold out' : naira(it.price)) + '</span>' + (it.desc ? '<small>' + esc(it.desc) + '</small>' : '') + '</span></div>';
    }).join('') + '</div>';
  }
  function nextSlide() {
    var list = slides(), s = list[slideIdx % list.length]; slideIdx++;
    var el = $('[data-slide]'); el.style.animation = 'none'; void el.offsetWidth; el.style.animation = '';
    el.innerHTML = slideHtml(s);
  }
  function startSlides() { stopSlides(); slideIdx = 0; nextSlide(); slideTimer = setInterval(nextSlide, 9000); }
  function stopSlides() { if (slideTimer) { clearInterval(slideTimer); slideTimer = null; } }

  /* ---- Order and thank-you ---- */
  function renderOrder(o) {
    var key = JSON.stringify(o); if (last.order === key) return; last.order = key;
    var box = $('[data-lines]');
    box.innerHTML = o.lines.map(function (l) {
      return '<div class="cd-line"><span class="cd-thumb">' + (l.photo ? '<img src="' + esc(l.photo) + '" alt="">' : cup) + '</span><span class="cd-line__n"><b>' + esc(l.name) + '</b><small>' + l.qty + ' × ' + naira(l.price) + '</small></span><span class="cd-line__p">' + naira(l.line) + '</span></div>';
    }).join('');
    var t = $('[data-total]'), nt = naira(o.total);
    if (t.textContent !== nt) { t.textContent = nt; t.classList.remove('is-bump'); void t.offsetWidth; t.classList.add('is-bump'); }
    $('[data-count]').textContent = o.count + (o.count === 1 ? ' item' : ' items');
  }
  function renderThanks(t) {
    var key = JSON.stringify(t); if (last.thanks === key) return; last.thanks = key;
    $('[data-thanks-paid]').textContent = naira(t.total) + ' paid · ' + t.method;
    $('[data-thanks-receipt]').innerHTML = '<div><span>Receipt</span><span>' + esc(t.no) + '</span></div>' + t.lines.map(function (l) { return '<div><span>' + l.qty + ' × ' + esc(l.name) + '</span><span>' + naira(l.line) + '</span></div>'; }).join('') + '<div class="t"><span>TOTAL</span><span>' + naira(t.total) + '</span></div>';
  }

  /* ---- Talking to the server ---- */
  function register() {
    return post('cafe-screen/register', { code: code }).then(function (r) { if (r && r.code) { code = r.code; store(code); $('[data-code]').textContent = code; } });
  }
  function tick() {
    if (!code) return register().then(schedule, schedule);
    fetch(API + 'cafe-screen/state?code=' + encodeURIComponent(code) + '&mv=' + encodeURIComponent(mv), { cache: 'no-store' })
      .then(function (r) { return r.json(); })
      .then(function (s) {
        if (!s || !s.known) { code = ''; store(null); shown = ''; last = {}; return register(); }
        if (s.menu) { menu = s.menu; promos = s.promos || []; mv = s.mv; if (shown === 'idle') startSlides(); } else { mv = s.mv; }
        $('[data-code]').textContent = code;
        if (!s.paired) show('pair');
        else if (s.state === 'order' && s.order) { renderOrder(s.order); show('order'); }
        else if (s.state === 'thanks' && s.thanks) { renderThanks(s.thanks); show('thanks'); }
        else show('idle');
      })
      .catch(function () {})
      .then(schedule);
  }
  function schedule() { setTimeout(tick, 1500); }

  /* ---- Small things ---- */
  function clock() { var d = new Date(), h = String(d.getHours()).padStart(2, '0'), m = String(d.getMinutes()).padStart(2, '0'); document.querySelectorAll('[data-clock]').forEach(function (e) { e.textContent = h + ':' + m; }); }
  setInterval(clock, 15000); clock();
  document.addEventListener('click', function () { var d = document.documentElement; if (!document.fullscreenElement && d.requestFullscreen) d.requestFullscreen().catch(function () {}); });
  var ct; document.addEventListener('mousemove', function () { document.body.classList.add('show-cursor'); clearTimeout(ct); ct = setTimeout(function () { document.body.classList.remove('show-cursor'); }, 3000); });
  if ('wakeLock' in navigator) { try { navigator.wakeLock.request('screen').catch(function () {}); } catch (e) {} }

  code = saved();
  tick();
})();
