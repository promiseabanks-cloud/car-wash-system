/* 1904 Clock: pick your name, take a live selfie anywhere in the facility. Installable app. */
(function () {
	var cfg = window.C1904CLOCK || {};
	var root = document.querySelector('[data-clock]');
	if (!root) return;
	var stream = null, state = {};
	var KEY = 'c1904-clock-last', DEV = 'c1904-clock-device';

	function device() {
		var d = localStorage.getItem(DEV);
		if (!d) { d = (crypto.randomUUID ? crypto.randomUUID() : String(Math.random()).slice(2) + Date.now()); localStorage.setItem(DEV, d); }
		return d;
	}
	function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
	function api(path, opts) {
		opts = Object.assign({}, opts || {});
		var ms = opts.timeout || 15000; delete opts.timeout;
		var ctl = window.AbortController ? new AbortController() : null, tm = null;
		if (ctl) { opts.signal = ctl.signal; tm = setTimeout(function () { ctl.abort(); }, ms); }
		return fetch(cfg.rest + path, Object.assign({ credentials: 'omit' }, opts)).catch(function () {
			var e = new Error('No signal.'); e.net = true; throw e;
		}).then(function (r) {
			if (tm) clearTimeout(tm);
			return r.json().catch(function () { return null; }).then(function (j) {
				if (!r.ok) { var e = new Error(j && j.message ? j.message : 'Something went wrong. Try again.'); e.status = r.status; throw e; }
				return j;
			});
		}, function (e) { if (tm) clearTimeout(tm); throw e; });
	}

	/* ---- Offline: the phone keeps clock-ins (with the selfie) until there is signal ---- */
	var PK = 'c1904-clock-people', onHome = false, flushing = null, qdb = null;
	function uuid() { return crypto.randomUUID ? crypto.randomUUID() : 'u' + Date.now() + String(Math.random()).slice(2, 10); }
	function idb() {
		if (qdb) return qdb;
		qdb = new Promise(function (res, rej) {
			if (!window.indexedDB) { rej(new Error('noidb')); return; }
			var r = indexedDB.open('c1904-clock', 1);
			r.onupgradeneeded = function () { r.result.createObjectStore('q', { keyPath: 'uid' }); };
			r.onsuccess = function () { res(r.result); };
			r.onerror = function () { rej(r.error || new Error('idb')); };
		});
		return qdb;
	}
	function qtx(mode, fn) {
		return idb().then(function (db) {
			return new Promise(function (res, rej) {
				var t = db.transaction('q', mode), st = t.objectStore('q'), out = fn(st);
				t.oncomplete = function () { res(out && out.result !== undefined ? out.result : undefined); };
				t.onerror = t.onabort = function () { rej(t.error || new Error('idb')); };
			});
		});
	}
	function qput(it) { return qtx('readwrite', function (st) { return st.put(it); }); }
	function qdel(uid) { return qtx('readwrite', function (st) { return st.delete(uid); }); }
	function qall() {
		return qtx('readonly', function (st) { return st.getAll(); }).then(function (a) { return (a || []).sort(function (x, y) { return x.claimed - y.claimed; }); }, function () { return []; });
	}
	function cachePeople(list) { try { localStorage.setItem(PK, JSON.stringify(list)); } catch (e) {} }
	function cachedPeople() { try { return JSON.parse(localStorage.getItem(PK) || 'null'); } catch (e) { return null; } }
	function fmtTime(sec) { return new Date(sec * 1000).toLocaleTimeString('en-NG', { hour: 'numeric', minute: '2-digit', hour12: true }); }
	function applyItem(list, it) {
		return list.map(function (p) {
			if (p.id !== it.person_id) return p;
			var c = Object.assign({}, p); c.state = it.kind === 'in' ? 'in' : 'out'; c.since = it.kind === 'in' ? fmtTime(it.claimed) : ''; return c;
		});
	}
	function overlay(list, q) { q.forEach(function (it) { if (!it.failed) list = applyItem(list, it); }); return list; }

	function flush() {
		if (flushing) return flushing;
		if (navigator.onLine === false) return Promise.resolve(0);
		flushing = qall().then(function (q) {
			var sent = 0, i = 0;
			function next() {
				var it = q[i++]; if (!it) return;
				if (it.failed) return next();
				var f = new FormData();
				f.append('uid', it.uid); f.append('person_id', it.person_id); f.append('kind', it.kind); f.append('claimed', it.claimed);
				f.append('gesture', it.gesture || ''); f.append('device', it.device || ''); if (it.reason) f.append('reason', it.reason);
				f.append('media', it.blob, it.fname || 'selfie.jpg');
				if (it.fallback) f.append('fallback', '1');
				if (it.geo) { f.append('lat', it.geo.lat); f.append('lng', it.geo.lng); f.append('acc', it.geo.acc); }
				return api('offline', { method: 'POST', body: f, timeout: 60000 }).then(function (res) {
					sent++; storeHt(it.person_id, res);
					var c = cachedPeople(); if (c) cachePeople(applyItem(c, it));
					return qdel(it.uid).then(next);
				}, function (e) {
					if (e.net || !e.status || e.status >= 500 || e.status === 429) return; // try again later
					it.failed = e.message; return qput(it).then(next);
				});
			}
			return Promise.resolve(next()).then(function () { return sent; });
		}).catch(function () { return 0; }).then(function (n) { flushing = null; return n; });
		return flushing;
	}
	function banner(q, off) {
		var wait = q.filter(function (x) { return !x.failed; }).length, bad = q.filter(function (x) { return x.failed; });
		var h = '';
		if (off) h += '<div class="ck-note"><b>No signal</b><span>You can still clock in or out. It will be sent by itself when you are back online.</span></div>';
		if (wait) h += '<div class="ck-note ck-note--wait"><b>' + wait + ' waiting to send</b><span>Saved on this phone with the selfie. It goes by itself when there is signal.</span><button class="ui-btn ui-btn--ghost" data-sendnow>Send now</button></div>';
		bad.forEach(function (b) { h += '<div class="ck-note ck-note--bad"><b>Could not send one entry</b><span>' + esc(b.failed) + ' Tell HR.</span><button class="ui-btn ui-btn--ghost" data-drop="' + esc(b.uid) + '">Discard</button></div>'; });
		return h;
	}
	function addBanner(q, off) {
		var h = banner(q, off); if (!h) return;
		root.insertAdjacentHTML('afterbegin', h);
		var b = root.querySelector('[data-sendnow]');
		if (b) b.onclick = function () { b.disabled = true; b.textContent = 'Sending…'; flush().then(function () { home(); }); };
		Array.prototype.forEach.call(root.querySelectorAll('[data-drop]'), function (d) { d.onclick = function () { qdel(d.getAttribute('data-drop')).then(function () { home(); }); }; });
	}
	function loadPeople() {
		return flush().then(function () { return api('people'); }).then(function (d) {
			cachePeople(d.people);
			if (d.cut) { try { localStorage.setItem('c1904-clock-cut', String(d.cut)); localStorage.setItem('c1904-clock-start', String(d.start || 0)); } catch (e) {} }
			return qall().then(function (q) { return { people: overlay(d.people, q), off: false, q: q }; });
		}).catch(function (e) {
			var c = cachedPeople();
			if (e.net && !c) { e.message = 'No signal, and this phone has not saved the name list yet. Open the app once with signal.'; }
			if (!e.net || !c) throw e;
			return qall().then(function (q) { return { people: overlay(c, q), off: true, q: q }; });
		});
	}
	/* ---- Late arrivals: after the grace period a clock-in needs a reason ---- */
	function isLate() { var c = state.cut || parseInt(localStorage.getItem('c1904-clock-cut') || '0', 10), n = new Date(); return !!c && n.getHours() * 60 + n.getMinutes() > c; }
	var REASONS = ['Traffic', 'Transport', 'Sick', 'Family', 'Power or network', 'Other'];
	function lateInfo() {
		var st = state.start || parseInt(localStorage.getItem('c1904-clock-start') || '0', 10), n = new Date(), m = n.getHours() * 60 + n.getMinutes() - st;
		if (!st || m <= 0) return null;
		var h = Math.floor(st / 60), mm = st % 60, ap = h >= 12 ? 'pm' : 'am', h12 = h % 12 || 12;
		return { mins: m, start: h12 + ':' + (mm < 10 ? '0' : '') + mm + ' ' + ap };
	}
	var RICON = { 'Traffic': '<path d="M5 17h14M6 17V9l2-4h8l2 4v8M8 13h.01M16 13h.01"/>', 'Transport': '<circle cx="7" cy="17" r="2.5"/><circle cx="17" cy="17" r="2.5"/><path d="M4 17V8h9l5 5v4M13 8v5h5"/>', 'Sick': '<path d="M12 21s-7-4.6-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 11c0 5.4-7 10-7 10z"/>', 'Family': '<circle cx="9" cy="8" r="3"/><circle cx="17" cy="9" r="2.4"/><path d="M3 20c.4-3.5 3-5.5 6-5.5s5.6 2 6 5.5M15 15.2c2.4-.4 5 .9 6 4.3"/>', 'Power or network': '<path d="M13 3L5 14h6l-1 7 8-11h-6z"/>', 'Other': '<path d="M5 12h.01M12 12h.01M19 12h.01"/>' };
	function reasonHtml() {
		var li = lateInfo(), t = li ? 'You are ' + (li.mins >= 60 ? Math.floor(li.mins / 60) + ' h ' + (li.mins % 60) + ' min' : li.mins + ' min') + ' late' : 'You were late';
		return '<div class="ck-late"><div class="ck-late__head"><span class="ck-late__ico">' + icon('<circle cx="12" cy="13" r="8"/><path d="M12 9v4l2.5 2M9 3h6"/>') + '</span><div><b>' + esc(t) + '</b><small>' + (li ? 'Work starts at ' + esc(li.start) + '.' : 'You clocked in after the grace period.') + '</small></div></div>' +
			'<p class="ck-late__ask">Why were you late?</p><div class="ck-tiles">' + REASONS.map(function (r) { return '<button type="button" class="ck-tile" data-reason="' + esc(r) + '">' + icon(RICON[r] || '') + '<span>' + esc(r) + '</span></button>'; }).join('') + '</div>' +
			'<textarea class="ck-reason" data-reasontext rows="2" maxlength="200" placeholder="Write your reason" autocapitalize="sentences" hidden></textarea></div>';
	}
	function reasonWire(el, onChange) {
		var txt = el.querySelector('[data-reasontext]'), pick = '';
		function val() { return pick === 'Other' ? txt.value.trim() : pick; }
		Array.prototype.forEach.call(el.querySelectorAll('[data-reason]'), function (b) {
			b.onclick = function () {
				pick = b.getAttribute('data-reason');
				Array.prototype.forEach.call(el.querySelectorAll('[data-reason]'), function (x) { x.classList.toggle('is-on', x === b); });
				txt.hidden = pick !== 'Other'; if (pick === 'Other') txt.focus();
				onChange(val());
			};
		});
		txt.addEventListener('input', function () { onChange(val()); });
		return val;
	}
	function enqueue(blob, ext) {
		var it = { uid: state.uid || uuid(), person_id: state.pid, kind: state.kind, claimed: state.shotAt || Math.floor(Date.now() / 1000), gesture: state.gesture, reason: state.reason || '', device: device(), blob: blob,
			fname: 'selfie.' + (ext === 'video' ? (blob.type.indexOf('mp4') > -1 ? 'mp4' : 'webm') : 'jpg'), fallback: !!state.fallback, geo: geo, name: state.name };
		return qput(it).then(function () { return it; });
	}
	window.addEventListener('online', function () { flush().then(function (n) { if (n && onHome) home(); }); });
	setInterval(function () { if (navigator.onLine === false) return; flush().then(function (n) { if (n && onHome) home(); }); }, 30000);
	function stop() { if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; } }
	function icon(p) { return '<svg class="ui-i" viewBox="0 0 24 24" aria-hidden="true">' + p + '</svg>'; }
	var PIN = icon('<path d="M12 21s6-5.6 6-10.5A6 6 0 0 0 6 10.5C6 15.4 12 21 12 21z"/><circle cx="12" cy="10.5" r="2.2"/>');
	var CHECK = icon('<path d="m5 12.5 4.5 4.5L19 7.5"/>');
	var deferredInstall = null;
	var standalone = function () { return (window.matchMedia && matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone === true; };
	window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); deferredInstall = e; paintInstall(); });
	window.addEventListener('appinstalled', function () { deferredInstall = null; paintInstall(); });
	function paintInstall() {
		var box = root.querySelector('[data-install]'); if (!box) return;
		if (standalone()) { box.innerHTML = ''; return; }
		var ua = navigator.userAgent || '', ios = /iPhone|iPad|iPod/.test(ua);
		if (deferredInstall) {
			box.innerHTML = '<section class="ui-card ck-card ck-install"><b>Install the 1904 Clock app</b><p class="ui-fine" style="margin:0">Put it on your home screen so you can open it like any other app.</p><button class="ui-btn ui-btn--block ui-btn--ghost" data-install-btn>Install app</button></section>';
			box.querySelector('[data-install-btn]').onclick = function () { var d = deferredInstall; deferredInstall = null; d.prompt(); d.userChoice.then(paintInstall, paintInstall); };
		} else {
			box.innerHTML = '<section class="ui-card ck-card ck-install"><b>Install the 1904 Clock app</b><p class="ui-fine" style="margin:0">' + (ios ? 'In Safari, tap the Share button, then <b>Add to Home Screen</b>.' : 'In Chrome, tap the menu (three dots), then <b>Install app</b> or <b>Add to Home screen</b>.') + '</p></section>';
		}
	}
	function inAppBrowser() { return /FBAN|FBAV|Instagram|WhatsApp|Line\/|MicroMessenger|Snapchat|TikTok|GSA\//i.test(navigator.userAgent || ''); }
	/* Each phone keeps a private key per worker, handed out after that worker clocks in here. It opens "My hours". */
	var HT = 'c1904-clock-ht';
	function htMap() { try { return JSON.parse(localStorage.getItem(HT) || '{}') || {}; } catch (e) { return {}; } }
	function storeHt(pid, res) { if (!pid || !res || !res.ht) return; var m = htMap(); m[pid] = res.ht; try { localStorage.setItem(HT, JSON.stringify(m)); } catch (e) {} }
	function hasHt(pid) { return !!htMap()[pid]; }
	function fmtMins(m) { var h = Math.floor(m / 60), r = m % 60; return h ? h + 'h ' + (r < 10 ? '0' : '') + r + 'm' : r + 'm'; }

	function hours(pid, range, offset, back) {
		range = range || 'week'; offset = offset || 0;
		root.innerHTML = '<div class="ck-hero ck-hero--sm"><small>My hours</small></div><section class="ui-card ck-card ck-up"><p class="ui-fine">Loading…</p></section>';
		var ck = 'c1904-clock-hist-' + pid + '-' + range + '-' + offset;
		api('history?ht=' + encodeURIComponent(htMap()[pid] || '') + '&range=' + range + '&offset=' + offset, { timeout: 12000 }).then(function (d) {
			try { localStorage.setItem(ck, JSON.stringify(d)); } catch (e) {}
			paintHours(pid, d, false);
		}).catch(function (e) {
			var c = null; try { c = JSON.parse(localStorage.getItem(ck) || 'null'); } catch (x) {}
			if (e.net && c) { paintHours(pid, c, true); return; }
			root.innerHTML = '<div class="ck-hero ck-hero--sm"><small>My hours</small></div><section class="ui-card ck-card ck-up">' + err(e.net ? 'No signal. Your hours need a connection.' : e.message) + '<button class="ui-btn ui-btn--block ui-btn--ghost" data-back>Back</button></section>';
			root.querySelector('[data-back]').onclick = function () { home(); };
		});
	}
	function paintHours(pid, d, cached) {
		var rows = d.days.length ? d.days.map(function (x) {
			var tags = (x.late ? '<span class="ck-tag ck-tag--late">Late</span>' : '') + (x.forgot ? '<span class="ck-tag ck-tag--warn">No clock out</span>' : '') + (x.pending ? '<span class="ck-tag">Waiting for HR</span>' : '');
			return '<div class="ck-day"><div><b>' + esc(x.label) + '</b><small>' + (x.in ? esc(x.in) : '') + (x.out ? ' to ' + esc(x.out) : (x.open ? ' to now' : '')) + '</small>' + (tags ? '<div class="ck-tags">' + tags + '</div>' : '') + '</div><span class="ck-hrs">' + (x.mins ? fmtMins(x.mins) : (x.open ? 'Still in' : '-')) + '</span></div>';
		}).join('') : '<p class="ui-fine" style="margin:0">No clock-ins in this ' + (d.range === 'month' ? 'month' : 'week') + '.</p>';
		root.innerHTML = '<div class="ck-hero ck-hero--sm"><small>My hours</small><b class="ck-hero__name">' + esc(d.name.split(' ')[0]) + '</b></div>' +
			'<section class="ui-card ck-card ck-up">' + (cached ? '<div class="ck-note"><b>No signal</b><span>Showing what this phone saved last time.</span></div>' : '') +
			'<div class="ck-seg"><button data-r="week" class="' + (d.range === 'week' ? 'is-on' : '') + '">Week</button><button data-r="month" class="' + (d.range === 'month' ? 'is-on' : '') + '">Month</button></div>' +
			'<div class="ck-nav"><button data-prev ' + (d.older ? '' : 'disabled') + ' aria-label="Earlier">&#8249;</button><b>' + esc(d.label) + '</b><button data-next ' + (d.offset < 0 ? '' : 'disabled') + ' aria-label="Later">&#8250;</button></div>' +
			'<div class="ck-sum"><div><b>' + d.totals.days + '</b><small>days</small></div><div><b>' + fmtMins(d.totals.mins) + '</b><small>worked</small></div><div><b>' + d.totals.late + '</b><small>late</small></div></div>' +
			'<div class="ck-days">' + rows + '</div>' +
			'<p class="ui-fine" style="margin:0">Hours count from your clock-in to your clock-out. HR may adjust them after checking.</p>' +
			'<button class="ui-btn ui-btn--block ui-btn--ghost" data-back>Back</button></section>';
		Array.prototype.forEach.call(root.querySelectorAll('[data-r]'), function (b) { b.onclick = function () { hours(pid, b.getAttribute('data-r'), 0); }; });
		var pv = root.querySelector('[data-prev]'), nx = root.querySelector('[data-next]');
		pv.onclick = function () { hours(pid, d.range, d.offset - 1); };
		nx.onclick = function () { hours(pid, d.range, d.offset + 1); };
		root.querySelector('[data-back]').onclick = function () { home(); };
	}

	/* ---- Plan: workers with a weekly minimum say which days they are coming ---- */
	function minOf(pid) { var c = cachedPeople() || [], m = 0; c.forEach(function (p) { if (p.id === pid) m = p.min || 0; }); return m; }
	function canPlan(pid) { return minOf(pid) > 0 && hasHt(pid); }
	function planBox(pid, el) {
		el.innerHTML = '<p class="ui-fine" style="margin:0">Loading your days…</p>';
		api('plan?ht=' + encodeURIComponent(htMap()[pid] || ''), { timeout: 12000 }).then(function (d) {
			var left = Math.max(0, d.min - d.done - d.planned);
			el.innerHTML = '<div class="ck-plan"><b>When are you coming next?</b><p class="ui-fine" style="margin:0">Your minimum is ' + d.min + ' days a week. This week: ' + d.done + ' worked, ' + d.planned + ' planned' + (left ? ', ' + left + ' still to plan' : '') + '. Tap the days you will be in.</p>' +
				'<div class="ck-chips">' + d.days.map(function (x) { return '<button type="button" class="ck-chip' + (x.picked ? ' is-on' : '') + '" data-d="' + esc(x.d) + '">' + esc(x.label) + '</button>'; }).join('') + '</div>' +
				'<button class="ui-btn ui-btn--block" data-plansave>Tell HR my days</button><div data-planmsg></div></div>';
			Array.prototype.forEach.call(el.querySelectorAll('.ck-chip'), function (b) { b.onclick = function () { b.classList.toggle('is-on'); }; });
			el.querySelector('[data-plansave]').onclick = function () {
				var btn = this, f = new FormData(), n = 0;
				f.append('ht', htMap()[pid] || '');
				Array.prototype.forEach.call(el.querySelectorAll('.ck-chip.is-on'), function (b) { f.append('dates[]', b.getAttribute('data-d')); n++; });
				btn.disabled = true; btn.textContent = 'Saving…';
				api('plan', { method: 'POST', body: f, timeout: 12000 }).then(function () {
					btn.disabled = false; btn.textContent = 'Tell HR my days';
					el.querySelector('[data-planmsg]').innerHTML = '<div class="ck-note"><b>Saved</b><span>' + (n ? 'HR can see you are coming on ' + n + ' day' + (n > 1 ? 's' : '') + '.' : 'No days planned yet.') + '</span></div>';
				}).catch(function (e) {
					btn.disabled = false; btn.textContent = 'Tell HR my days';
					el.querySelector('[data-planmsg]').innerHTML = err(e.net ? 'No signal. Try again when you have network.' : e.message);
				});
			};
		}).catch(function (e) {
			el.innerHTML = '<p class="ui-fine" style="margin:0">' + esc(e.net ? 'No signal. Plan your days from My days when you are online.' : e.message) + '</p>';
		});
	}
	function planScreen(pid) {
		root.innerHTML = '<div class="ck-hero ck-hero--sm"><small>My days</small></div><section class="ui-card ck-card ck-up"><div data-plan></div><button class="ui-btn ui-btn--block ui-btn--ghost" data-back>Back</button></section>';
		planBox(pid, root.querySelector('[data-plan]'));
		root.querySelector('[data-back]').onclick = function () { home(); };
	}
	function greet() { var h = new Date().getHours(); return h < 12 ? 'Good morning' : (h < 17 ? 'Good afternoon' : 'Good evening'); }
	function initials(n) { return String(n).trim().split(/\s+/).slice(0, 2).map(function (w) { return w.charAt(0).toUpperCase(); }).join(''); }
	function hero(who) { return '<div class="ck-hero"><small>' + esc(greet()) + (who ? ', ' + esc(who) : '') + '</small><b data-now></b><small data-date></small></div>'; }
	function err(m) { return m ? '<div class="ck-err" role="alert">' + esc(m) + '</div>' : ''; }

	function home(msg, forceList) {
		stop(); onHome = true;
		root.innerHTML = '<p class="ui-fine">Loading…</p>';
		loadPeople().then(function (d) {
			var q = d.q, off = d.off;
			var last = parseInt(localStorage.getItem(KEY) || '0', 10);
			var me = d.people.filter(function (p) { return p.id === last; })[0];
			if (me && me.state === 'in' && !forceList) { quick(me, msg); addBanner(q, off); return; }
			if (!d.people.length) { root.innerHTML = '<section class="ui-card ck-card">' + err('No one is on the list yet. Ask HR to add you.') + '</section>'; return; }
			var opts = '<option value="">Pick your name</option>' + d.people.map(function (p) {
				return '<option value="' + p.id + '" data-state="' + p.state + '"' + (p.id === last ? ' selected' : '') + '>' + esc(p.name) + (p.job ? ', ' + esc(p.job) : '') + '</option>';
			}).join('');
			root.innerHTML = hero('') + '<section class="ui-card ck-card ck-up">' + err(msg) +
				'<div class="ck-state"><span class="ck-dot" data-dot></span><span data-status>Pick your name to begin</span></div>' +
				'<label class="ui-field"><span>Who are you?</span><select data-person>' + opts + '</select></label>' +
				'<button class="ui-btn ui-btn--block ck-go" data-go disabled>Clock in</button><button class="ui-btn ui-btn--block ui-btn--ghost" data-myhours hidden>My hours</button>' +
				'<p class="ui-fine">You will take a quick live selfie, anywhere in the facility.</p></section><div data-install></div>';
			var sel = root.querySelector('[data-person]'), go = root.querySelector('[data-go]');
			function tick() { var n = new Date(), e = root.querySelector('[data-now]'); if (!e) return; e.textContent = n.toLocaleTimeString('en-NG', { hour: 'numeric', minute: '2-digit', hour12: true }); root.querySelector('[data-date]').textContent = n.toLocaleDateString('en-NG', { weekday: 'long', day: 'numeric', month: 'long' }); }
			tick(); clearInterval(window.__ckt); window.__ckt = setInterval(tick, 20000);
			function upd() {
				var o = sel.options[sel.selectedIndex], st = o && o.dataset.state;
				go.disabled = !sel.value;
				var mhb = root.querySelector('[data-myhours]'); if (mhb) { mhb.hidden = !(sel.value && hasHt(parseInt(sel.value, 10))); mhb.onclick = function () { hours(parseInt(sel.value, 10), 'week', 0); }; }
				go.textContent = st === 'in' ? 'Clock out' : 'Clock in'; go.setAttribute('data-kind', st === 'in' ? 'out' : 'in');
				root.querySelector('[data-status]').textContent = !sel.value ? 'Pick your name to begin' : (st === 'in' ? 'You are clocked in' : 'You are not clocked in');
				root.querySelector('[data-dot]').className = 'ck-dot' + (st === 'in' ? ' is-in' : '');
			}
			sel.addEventListener('change', upd); upd(); paintInstall(); addBanner(q, off);
			go.addEventListener('click', function () { begin(sel.value, go, false); });
		}).catch(function (e) { root.innerHTML = '<section class="ui-card ck-card">' + err(e.message) + '<button class="ui-btn ui-btn--block" data-retry>Try again</button></section>'; var b = root.querySelector('[data-retry]'); if (b) b.onclick = function () { home(); }; });
	}

	function begin(id, btn, again) {
		btn.disabled = true; btn.textContent = 'One moment…';
		var f = new FormData(); f.append('person_id', id);
		api('start', { method: 'POST', body: f, timeout: 8000 })
			.then(function (s) { localStorage.setItem(KEY, id); s.pid = parseInt(id, 10); var pp = (cachedPeople() || []).filter(function (x) { return x.id === s.pid; })[0]; if (pp) { s.cut = pp.cut || 0; s.start = pp.start || 0; } state = s; spot(); })
			.catch(function (e) {
				if (!e.net) { home(e.message, again); return; }
				/* No signal: work from the saved list. */
				qall().then(function (q) {
					var c = cachedPeople(), p = c && overlay(c, q).filter(function (x) { return x.id === parseInt(id, 10); })[0];
					if (!p) { home('No signal, and this phone has not saved the name list yet. Open the app once with signal.', again); return; }
					var g = cfg.gesture || {}, list = Object.keys(g).map(function (k) { return g[k]; });
					localStorage.setItem(KEY, id);
					state = { offline: true, uid: uuid(), pid: p.id, kind: p.state === 'in' ? 'out' : 'in', gesture: list.length ? list[Math.floor(Math.random() * list.length)] : 'point at the camera', video: !!p.video, enrol: !!p.enrol && !p.video, name: p.name, cut: p.cut || 0, start: p.start || 0 };
					spot();
				});
			});
	}

	/* This phone remembers who clocked in, so coming back is one tap to clock out. */
	function quick(me, msg) {
		root.innerHTML = hero(me.name.split(' ')[0]) + '<section class="ui-card ck-card ck-up">' + err(msg) +
			'<div class="ck-me"><span class="ck-av">' + esc(initials(me.name)) + '</span><div><div class="ck-state"><span class="ck-dot is-in"></span><span>You are clocked in</span></div>' +
			(me.since ? '<p class="ui-fine" style="margin:2px 0 0">Since ' + esc(me.since) + '</p>' : '') + '</div></div>' +
			'<button class="ui-btn ui-btn--block ck-go" data-kind="out" data-out>Clock out</button>' +
			(hasHt(me.id) ? '<button class="ui-btn ui-btn--block ui-btn--ghost" data-myhours>My hours</button>' : '') + (canPlan(me.id) ? '<button class="ui-btn ui-btn--block ui-btn--ghost" data-myplan>My days</button>' : '') + '<button class="ui-btn ui-btn--block ui-btn--ghost" data-other>Not ' + esc(me.name.split(' ')[0]) + '? Pick another name</button></section><div data-install></div>';
		function tick() { var n = new Date(), e = root.querySelector('[data-now]'); if (!e) return; e.textContent = n.toLocaleTimeString('en-NG', { hour: 'numeric', minute: '2-digit', hour12: true }); root.querySelector('[data-date]').textContent = n.toLocaleDateString('en-NG', { weekday: 'long', day: 'numeric', month: 'long' }); }
		tick(); clearInterval(window.__ckt); window.__ckt = setInterval(tick, 20000);
		root.querySelector('[data-out]').onclick = function () { begin(me.id, this, false); };
		root.querySelector('[data-other]').onclick = function () { home('', true); };
		var mh = root.querySelector('[data-myhours]'); if (mh) mh.onclick = function () { hours(me.id, 'week', 0); };
		var mp = root.querySelector('[data-myplan]'); if (mp) mp.onclick = function () { planScreen(me.id); };
		paintInstall();
	}

	function spot(msg) {
		onHome = false;
		root.innerHTML = '<section class="ui-card ck-card">' + err(msg) +
			'<h2 style="margin:0">' + (state.kind === 'in' ? 'Clock in' : 'Clock out') + ', ' + esc(state.name.split(' ')[0]) + '</h2>' +
			'<div class="ck-spot">' + PIN + '<span>Take a quick selfie anywhere in the facility. Please <b>' + esc(state.gesture) + '</b>.' + (state.video ? ' This time we need a short video, about 4 seconds.' : '') + '</span></div>' +
			(state.enrol ? '<div class="ck-note"><b>First time here</b><span>This selfie is saved as your face reference, so please look straight at the camera in good light.</span></div>' : '') +
			'<p class="ui-fine" style="margin:0">Your phone will ask to use the camera. Tap <b>Allow</b>.</p>' +
			'<button class="ui-btn ui-btn--block" data-open>Open camera</button>' +
			'<button class="ui-btn ui-btn--block ui-btn--ghost" data-cancel>Cancel</button></section>';
		root.querySelector('[data-cancel]').onclick = function () { home(); };
		root.querySelector('[data-open]').onclick = camera;
	}

	var geo = null;
	function getGeo() {
		geo = null;
		if (!cfg.geo || !navigator.geolocation) return;
		navigator.geolocation.getCurrentPosition(function (p) { geo = { lat: p.coords.latitude, lng: p.coords.longitude, acc: Math.round(p.coords.accuracy) }; }, function () {}, { enableHighAccuracy: true, timeout: 8000, maximumAge: 30000 });
	}

	function openStream() {
		var tries = [
			{ video: { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 960 } }, audio: false },
			{ video: { facingMode: 'user' }, audio: false },
			{ video: true, audio: false }
		];
		return new Promise(function (res, rej) {
			var i = 0;
			(function next() {
				navigator.mediaDevices.getUserMedia(tries[i]).then(res).catch(function (e) {
					var blocked = e && (e.name === 'NotAllowedError' || e.name === 'SecurityError' || e.name === 'NotReadableError');
					i++;
					if (blocked || i >= tries.length) { rej(e); } else { next(); }
				});
			})();
		});
	}

	function help(e) {
		var n = e && e.name, ua = navigator.userAgent || '', ios = /iPhone|iPad|iPod/.test(ua);
		var where = ios ? 'Go to Settings, then Safari, then Camera, and choose Allow.' : 'Tap the lock icon next to the address (or the app settings), then Permissions, then turn Camera on.';
		if (n === 'NotAllowedError' || n === 'SecurityError') return 'The camera is blocked for this app. ' + where + ' Then come back and tap Try again.';
		if (n === 'NotReadableError') return 'Another app is using the camera. Close it, then tap Try again.';
		if (n === 'NotFoundError' || n === 'OverconstrainedError') return 'This phone has no front camera that the app can use.';
		return 'The camera did not open. Tap Try again.';
	}

	/* Last resort: the phone's own camera app. Flagged for HR because it is not a live capture. */
	function fallbackPick(msg) {
		stop();
		var vid = !!state.video;
		root.innerHTML = '<section class="ui-card ck-card">' + err(msg) +
			'<p class="ui-fine" style="margin:0">If the camera still will not open here, use your phone\'s camera app instead. HR will see that it was sent this way.</p>' +
			'<label class="ui-btn ui-btn--block">' + (vid ? 'Record a short video' : 'Take a selfie with the camera app') + '<input type="file" accept="' + (vid ? 'video/*' : 'image/*') + '" capture="user" hidden data-pick></label>' +
			'<button class="ui-btn ui-btn--block ui-btn--ghost" data-retry>Try again</button>' +
			'<button class="ui-btn ui-btn--block ui-btn--ghost" data-cancel>Cancel</button></section>';
		root.querySelector('[data-retry]').onclick = camera;
		root.querySelector('[data-cancel]').onclick = function () { home(); };
		root.querySelector('[data-pick]').onchange = function (ev) {
			var f = ev.target.files && ev.target.files[0]; if (!f) return;
			state.fallback = true;
			confirmShot(f, URL.createObjectURL(f), /^video\//.test(f.type) ? 'video' : 'jpg');
		};
	}

	function camera() {
		state.fallback = false; state.shotAt = 0;
		if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
			fallbackPick(inAppBrowser() ? 'This app was opened inside another app (like WhatsApp), which blocks the camera. Open the link in Chrome or Safari instead, or use the camera app below.' : 'This browser cannot open the camera here. Use Chrome or Safari, or the camera app below.');
			return;
		}
		openStream().then(function (s) {
			stream = s;
			getGeo();
			root.innerHTML = '<section class="ui-card ck-card"><div class="ck-cam"><video autoplay playsinline muted></video>' + (state.video ? '<span class="ck-cam__rec" data-rec hidden>Recording</span>' : '') + '<div class="ck-cam__tip">Please ' + esc(state.gesture) + '.</div><div class="ck-count" data-count></div></div>' +
				'<p class="ui-fine ck-auto" style="margin:0;text-align:center" data-auto>Get ready. The ' + (state.video ? 'recording' : 'photo') + ' starts by itself.</p>' +
				'<button class="ui-btn ui-btn--block" data-shoot>' + (state.video ? 'Record now' : 'Take photo now') + '</button>' +
				'<button class="ui-btn ui-btn--block ui-btn--ghost" data-back>Back</button></section>';
			var v = root.querySelector('video'); v.srcObject = s; v.play().catch(function () {});
			var cnt = 3, ct = null, cel = root.querySelector('[data-count]');
			function fire() { clearInterval(ct); cel.textContent = ''; state.video ? record(v) : photo(v); }
			function tickc() {
				if (!root.contains(cel)) { clearInterval(ct); return; }
				if (cnt <= 0) { fire(); return; }
				cel.textContent = cnt; cnt--;
			}
			ct = setInterval(tickc, 1000); tickc();
			root.querySelector('[data-back]').onclick = function () { clearInterval(ct); stop(); spot(); };
			root.querySelector('[data-shoot]').onclick = function () { clearInterval(ct); fire(); };
		}).catch(function (e) { fallbackPick(help(e)); });
	}

	function photo(v) {
		var w = v.videoWidth || 960, h = v.videoHeight || 1280, max = 1280, k = Math.min(1, max / Math.max(w, h));
		var c = document.createElement('canvas'); c.width = Math.round(w * k); c.height = Math.round(h * k);
		c.getContext('2d').drawImage(v, 0, 0, c.width, c.height);
		c.toBlob(function (b) { stop(); confirmShot(b, URL.createObjectURL(b), 'jpg'); }, 'image/jpeg', 0.82);
	}

	function record(v) {
		if (!window.MediaRecorder) { spot('This phone cannot record video here.'); return; }
		var chunks = [], types = ['video/mp4', 'video/webm;codecs=vp9', 'video/webm'], mt = '';
		types.some(function (t) { if (MediaRecorder.isTypeSupported(t)) { mt = t; return true; } });
		var rec = new MediaRecorder(stream, mt ? { mimeType: mt, videoBitsPerSecond: 900000 } : { videoBitsPerSecond: 900000 });
		rec.ondataavailable = function (e) { if (e.data && e.data.size) chunks.push(e.data); };
		rec.onstop = function () { var b = new Blob(chunks, { type: rec.mimeType || 'video/webm' }); stop(); confirmShot(b, URL.createObjectURL(b), 'video'); };
		root.querySelector('[data-rec]').hidden = false; root.querySelector('[data-shoot]').disabled = true;
		rec.start(); setTimeout(function () { if (rec.state !== 'inactive') rec.stop(); }, 4000);
	}

	function confirmShot(blob, url, ext) {
		var late = state.kind === 'in' && isLate();
		if (!state.shotAt) state.shotAt = Math.floor(Date.now() / 1000);
		var media = ext === 'video' ? '<video class="ck-preview" src="' + url + '" controls playsinline muted></video>' : '<img class="ck-preview" src="' + url + '" alt="Your selfie">';
		root.innerHTML = '<section class="ui-card ck-card ck-confirm"><div class="ck-confirm__head"><b>Check your ' + (ext === 'video' ? 'video' : 'photo') + '</b><small>Is your face clear?</small></div><div class="ck-confirm__media">' + media + '</div>' + (late ? reasonHtml() : '') +
			'<button class="ui-btn ui-btn--block ck-go" data-kind="' + state.kind + '" data-send' + (late ? ' disabled' : '') + '>Send and ' + (state.kind === 'in' ? 'clock in' : 'clock out') + '</button>' +
			'<button class="ck-textbtn" data-again>Retake</button></section>';
		root.querySelector('[data-again]').onclick = camera;
		var send = root.querySelector('[data-send]'), getReason = null;
		state.reason = '';
		if (late) { getReason = reasonWire(root.querySelector('.ck-late'), function (v) { send.disabled = !v; }); }
		send.onclick = function () {
			if (getReason) { state.reason = getReason(); if (!state.reason) return; }
			send.disabled = true; send.textContent = 'Sending…';
			if (state.offline) { saveLater(blob, url, ext); return; }
			var f = new FormData();
			f.append('token', state.token); f.append('device', device()); if (state.reason) f.append('reason', state.reason);
			f.append('media', blob, 'selfie.' + (ext === 'video' ? (blob.type.indexOf('mp4') > -1 ? 'mp4' : 'webm') : 'jpg'));
			if (state.fallback) { f.append('fallback', '1'); }
			if (geo) { f.append('lat', geo.lat); f.append('lng', geo.lng); f.append('acc', geo.acc); }
			api('submit', { method: 'POST', body: f, timeout: 60000 }).then(done).catch(function (e) {
				if (e.net && state.pid) { saveLater(blob, url, ext); return; }
				if (/ran out|already|changed/i.test(e.message)) { home(e.message); } else { confirmShot(blob, url, ext); root.querySelector('.ck-card').insertAdjacentHTML('afterbegin', err(e.message)); }
			});
		};
	}

	function saveLater(blob, url, ext) {
		enqueue(blob, ext).then(function (it) {
			root.innerHTML = '<section class="ui-card ck-card ck-center"><div class="ck-check">' + CHECK + '</div><div class="ck-big">' + esc(fmtTime(it.claimed)) + '</div><b>Saved: ' + (it.kind === 'in' ? 'clock in' : 'clock out') + ', ' + esc(it.name.split(' ')[0]) + '</b>' +
				'<span class="ck-pill">Waiting for signal</span>' +
				'<p class="ui-fine" style="margin:0">No signal right now. Your selfie and time are saved on this phone and will be sent by themselves. Keep this app on your phone.</p>' +
				'<button class="ui-btn ui-btn--block" data-done>Done</button></section>';
			root.querySelector('[data-done]').onclick = function () { home(); };
			flush();
		}, function () { confirmShot(blob, url, ext); root.querySelector('.ck-card').insertAdjacentHTML('afterbegin', err('Could not save on this phone. Free some space or get signal, then try again.')); });
	}

	function done(r) {
		storeHt(state.pid, r);
		root.innerHTML = '<section class="ui-card ck-card ck-center"><div class="ck-check">' + CHECK + '</div><div class="ck-big">' + esc(r.time) + '</div><b>' + (r.kind === 'in' ? 'You are clocked in' : 'You are clocked out') + ', ' + esc(r.name.split(' ')[0]) + '</b>' +
			'<span class="ck-pill">Waiting for HR to check your selfie</span>' + (r.late ? '<p class="ui-fine" style="margin:0">Noted as late.</p>' : '') + (r.late && r.rt ? '<div data-latebox></div>' : '') +
			'<p class="ui-fine" style="margin:0">' + (r.kind === 'in' ? 'Remember to clock out when you leave.' : 'See you next time.') + '</p>' +
			(r.kind === 'out' && canPlan(state.pid) ? '<div data-plan class="ck-plan-wrap"></div>' : '') +
			(hasHt(state.pid) ? '<button class="ui-btn ui-btn--block ui-btn--ghost" data-myhours>See my hours</button>' : '') +
			'<button class="ui-btn ui-btn--block" data-done>Done</button></section>';
		root.querySelector('[data-done]').onclick = function () { home(); };
		var mh = root.querySelector('[data-myhours]'); if (mh) mh.onclick = function () { hours(state.pid, 'week', 0); };
		var pb = root.querySelector('[data-plan]'); if (pb) planBox(state.pid, pb);
		var lb = root.querySelector('[data-latebox]');
		if (lb) {
			lb.innerHTML = reasonHtml() + '<button class="ui-btn ui-btn--block" data-sendreason disabled>Send my reason</button><div data-reasonmsg></div>';
			var sb = lb.querySelector('[data-sendreason]'), gr = reasonWire(lb, function (v) { sb.disabled = !v; });
			sb.onclick = function () {
				var f = new FormData(); f.append('rt', r.rt); f.append('reason', gr()); sb.disabled = true; sb.textContent = 'Sending…';
				api('reason', { method: 'POST', body: f, timeout: 12000 }).then(function () { lb.innerHTML = '<div class="ck-note"><b>Thanks</b><span>HR can see your reason.</span></div>'; }).catch(function (e) { sb.disabled = false; sb.textContent = 'Send my reason'; lb.querySelector('[data-reasonmsg]').innerHTML = err(e.net ? 'No signal. Tell HR in person.' : e.message); });
			};
		}
	}

	if ('serviceWorker' in navigator && cfg.sw) { navigator.serviceWorker.register(cfg.sw, { scope: '/' }).catch(function () {}); }
	home();
})();
