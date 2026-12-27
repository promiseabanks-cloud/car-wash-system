/* 1904 staff: log-in screen with the 1904 face, welcome moment, idle log-out. Needs C1904SA from staff-auth module. */
(function () {
	'use strict';
	var C = window.C1904SA || {};
	var $ = function (s, r) { return (r || document).querySelector(s); };
	var LS = (function () { try { localStorage.setItem('t', '1'); localStorage.removeItem('t'); return localStorage; } catch (e) { return { getItem: function () { return null; }, setItem: function () {}, removeItem: function () {} }; } })();
	var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
	function getJSON(k) { try { return JSON.parse(LS.getItem(k) || 'null'); } catch (e) { return null; } }
	function esc(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; }
	function initials(n) { var p = String(n || '').trim().split(/\s+/); return ((p[0] || '')[0] || '') + ((p.length > 1 ? p[p.length - 1][0] : '') || ''); }
	function hour() { return new Date().getHours(); }
	function greet() { var h = hour(); return h < 12 ? 'Good morning' : h < 17 ? 'Good afternoon' : 'Good evening'; }

	/* ---------- 0. The 1904 face: one glossy 3D-style emoji that reacts quietly ---------- */
	var FACE = '<div class="sa-face__tilt"><svg viewBox="0 0 200 200" class="sa-face__svg">' +
		'<defs>' +
		'<radialGradient id="saB" cx="36%" cy="28%" r="78%"><stop offset="0" stop-color="#FFF6CF"/><stop offset=".22" stop-color="#FFE071"/><stop offset=".55" stop-color="#FFC531"/><stop offset=".85" stop-color="#EFA20C"/><stop offset="1" stop-color="#C77D00"/></radialGradient>' +
		'<radialGradient id="saR" cx="62%" cy="78%" r="62%"><stop offset=".72" stop-color="#FFE9A0" stop-opacity="0"/><stop offset="1" stop-color="#FFF1C2" stop-opacity=".6"/></radialGradient>' +
		'<radialGradient id="saS" cx="50%" cy="50%" r="50%"><stop offset="0" stop-color="#000" stop-opacity=".5"/><stop offset="1" stop-color="#000" stop-opacity="0"/></radialGradient>' +
		'<radialGradient id="saC" cx="50%" cy="50%" r="50%"><stop offset="0" stop-color="#FF8A7A" stop-opacity=".55"/><stop offset="1" stop-color="#FF8A7A" stop-opacity="0"/></radialGradient>' +
		'<linearGradient id="saE" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="#16214A"/><stop offset="1" stop-color="#050A1C"/></linearGradient>' +
		'<filter id="saBl" x="-50%" y="-50%" width="200%" height="200%"><feGaussianBlur stdDeviation="5"/></filter>' +
		'</defs>' +
		'<ellipse class="sa-face__shadow" cx="100" cy="190" rx="54" ry="7" fill="url(#saS)"/>' +
		'<g class="sa-face__body">' +
		'<g class="sa-face__ball">' +
		'<circle cx="100" cy="96" r="80" fill="url(#saB)"/>' +
		'<circle cx="100" cy="96" r="80" fill="url(#saR)"/>' +
		'<ellipse cx="70" cy="56" rx="26" ry="14" transform="rotate(-32 70 56)" fill="#fff" opacity=".55" filter="url(#saBl)"/>' +
		'<ellipse cx="64" cy="50" rx="7" ry="4" transform="rotate(-32 64 50)" fill="#fff" opacity=".85"/>' +
		'</g>' +
		'<g class="sa-face__feat">' +
		'<ellipse class="sa-cheek" cx="58" cy="118" rx="15" ry="10" fill="url(#saC)"/><ellipse class="sa-cheek" cx="142" cy="118" rx="15" ry="10" fill="url(#saC)"/>' +
		'<g class="sa-brows"><path d="M60 70 Q70 62 82 60"/><path d="M140 70 Q130 62 118 60"/></g>' +
		'<g class="sa-eye sa-eye--l" transform="translate(74 92)"><g class="sa-eye__open"><ellipse rx="9.5" ry="13.5" fill="url(#saE)"/><circle class="sa-glint" cx="-3" cy="-6" r="3.2" fill="#fff"/></g><path class="sa-eye__shut" d="M-11 1 Q0 8 11 1"/><path class="sa-eye__joy" d="M-11 4 Q0 -9 11 4"/><path class="sa-eye__star" d="M0 -13 L3.6 -4.2 L12.4 -4 L5.6 1.8 L8 10.6 L0 5.4 L-8 10.6 L-5.6 1.8 L-12.4 -4 L-3.6 -4.2Z"/></g>' +
		'<g class="sa-eye sa-eye--r" transform="translate(126 92)"><g class="sa-eye__open"><ellipse rx="9.5" ry="13.5" fill="url(#saE)"/><circle class="sa-glint" cx="-3" cy="-6" r="3.2" fill="#fff"/></g><path class="sa-eye__shut" d="M-11 1 Q0 8 11 1"/><path class="sa-eye__joy" d="M-11 4 Q0 -9 11 4"/><path class="sa-eye__star" d="M0 -13 L3.6 -4.2 L12.4 -4 L5.6 1.8 L8 10.6 L0 5.4 L-8 10.6 L-5.6 1.8 L-12.4 -4 L-3.6 -4.2Z"/></g>' +
		'<path class="sa-mouth sa-mouth--smile" d="M80 124 Q100 140 120 124"/>' +
		'<path class="sa-mouth sa-mouth--grin" d="M76 120 Q100 150 124 120 Q100 128 76 120Z"/>' +
		'<path class="sa-mouth sa-mouth--o" d="M93 128 a7 8 0 1 0 14 0 a7 8 0 1 0 -14 0"/>' +
		'<path class="sa-mouth sa-mouth--flat" d="M86 130 Q93 126 100 130 Q107 134 114 130"/>' +
		'<path class="sa-mouth sa-mouth--side" d="M88 130 Q102 132 114 124"/>' +
		'</g>' +
		'<path class="sa-sweat" d="M160 52 C160 52 152 64 152 70 a8 8 0 0 0 16 0 C168 64 160 52 160 52Z"/>' +
		'</g>' +
		'<g class="sa-sparks"><path class="sa-spark" style="--d:0s" d="M28 40 l3 9 9 3 -9 3 -3 9 -3 -9 -9 -3 9 -3Z"/><path class="sa-spark" style="--d:.15s" d="M176 28 l2.4 7 7 2.4 -7 2.4 -2.4 7 -2.4 -7 -7 -2.4 7 -2.4Z"/><path class="sa-spark" style="--d:.3s" d="M182 140 l2 6 6 2 -6 2 -2 6 -2 -6 -6 -2 6 -2Z"/></g>' +
		'<g class="sa-zz"><text x="150" y="44">z</text><text x="166" y="26">z</text></g>' +
		'</svg></div>';

	function face(el) {
		if (!el) { return null; }
		el.innerHTML = FACE;
		var tilt = $('.sa-face__tilt', el), feat = $('.sa-face__feat', el), eyes = el.querySelectorAll('.sa-eye__open');
		var rx = 0, ry = 0, tx = 0, ty = 0, ex = 0, ey = 0, tex = 0, tey = 0, raf = 0, hold = 0;
		function loop() {
			rx += (tx - rx) * 0.06; ry += (ty - ry) * 0.06; ex += (tex - ex) * 0.12; ey += (tey - ey) * 0.12;
			tilt.style.transform = 'rotateX(' + (-ry * 10).toFixed(2) + 'deg) rotateY(' + (rx * 14).toFixed(2) + 'deg)';
			feat.style.transform = 'translate(' + (rx * 9).toFixed(2) + 'px,' + (ry * 6).toFixed(2) + 'px)';
			eyes.forEach(function (e) { e.style.transform = 'translate(' + (ex * 3.5).toFixed(2) + 'px,' + (ey * 3).toFixed(2) + 'px)'; });
			raf = (Math.abs(tx - rx) + Math.abs(ty - ry) + Math.abs(tex - ex) + Math.abs(tey - ey) > 0.002) ? requestAnimationFrame(loop) : 0;
		}
		function kick() { if (!raf && !reduce) { raf = requestAnimationFrame(loop); } }
		var api = {
			set: function (s) { el.setAttribute('data-state', s); },
			get: function () { return el.getAttribute('data-state'); },
			/* x,y in -1..1: where the face turns and looks */
			look: function (x, y) { tx = x; ty = y; tex = x; tey = y; kick(); },
			eyes: function (x, y) { tex = x; tey = y; kick(); },
			/* play a little story: [['shock',500],['worried',1600],['idle',0]] */
			seq: function (steps) { clearTimeout(hold); var i = 0; (function next() { var st = steps[i++]; if (!st) { return; } api.set(st[0]); if (st[1]) { hold = setTimeout(next, st[1]); } })(); },
			flash: function (s, ms) { var was = api.get(); api.set(s); clearTimeout(hold); hold = setTimeout(function () { if (api.get() === s) { api.set(was === s ? 'idle' : was); } }, ms); }
		};
		if (!matchMedia('(hover: none)').matches) {
			addEventListener('pointermove', function (e) {
				var r = el.getBoundingClientRect(), cx = r.left + r.width / 2, cy = r.top + r.height / 2;
				var x = Math.max(-1, Math.min(1, (e.clientX - cx) / (innerWidth / 2))), y = Math.max(-1, Math.min(1, (e.clientY - cy) / (innerHeight / 2)));
				if (api.get() === 'idle') { api.look(x * 0.6, y * 0.6); }
			}, { passive: true });
		}
		return api;
	}

	/* ---------- 1. Log-in screen ---------- */
	function words(el, txt) {
		el.textContent = '';
		txt.split(' ').forEach(function (wd, i) {
			var s = document.createElement('span'); s.className = 'w'; s.style.animationDelay = (0.3 + i * 0.07) + 's'; s.textContent = wd;
			el.appendChild(s); el.appendChild(document.createTextNode(' '));
		});
	}
	function login() {
		var root = $('[data-sa-login]');
		if (!root) { return; }
		var email = $('[data-sa-email]', root), pass = $('[data-sa-pass]', root), form = $('[data-sa-form]', root);
		var title = $('[data-sa-title]', root), sub = $('[data-sa-sub]', root), kick = $('[data-sa-kicker]', root), who = $('[data-sa-who]', root);
		var f = face($('[data-sa-face]', root));
		var clock = $('[data-sa-clock]', root);
		var tick = function () { var d = new Date(); clock.textContent = ('0' + d.getHours()).slice(-2) + ':' + ('0' + d.getMinutes()).slice(-2); };
		if (clock) { tick(); setInterval(tick, 15000); }
		var oops = !!document.querySelector('.ui-toast.is-error');
		var last = getJSON('c1904-sa-last');
		kick.textContent = greet();
		var head = 'Welcome in.';
		if (last && last.name) {
			head = 'Welcome back, ' + last.name + '.';
			sub.textContent = 'Pop in your password and we will pick up where you left off.';
			$('[data-sa-name]', who).textContent = last.full || last.name;
			$('[data-sa-role]', who).textContent = last.role || 'Team';
			$('[data-sa-av]', who).innerHTML = last.avatar ? '<img src="' + esc(last.avatar) + '" alt="">' : esc(initials(last.full || last.name).toUpperCase());
			who.hidden = false;
			if (last.email && email && !email.value) { email.value = last.email; }
			$('[data-sa-not]', root).addEventListener('click', function () {
				LS.removeItem('c1904-sa-last'); email.value = ''; who.hidden = true;
				words(title, 'Welcome in.'); sub.textContent = 'Log in to start your shift.';
				f.seq([['puzzled', 1500], ['idle', 0]]); f.look(-0.6, 0.1); setTimeout(function () { email.focus(); }, 900);
			});
		}
		words(title, oops ? 'Hmm, that did not match.' : head);
		var out = (location.search.match(/[?&]out=(idle|eod)/) || [])[1];
		if (oops) {
			/* wrong password: a startled blink, a worried little head shake with a bead of sweat, then a kind "try again" */
			sub.textContent = 'Check your email and password and try again.';
			root.classList.add('is-oops');
			f.look(0, 0);
			f.seq([['shock', 650], ['oops', 2100], ['kind', 0]]);
			setTimeout(function () { root.classList.remove('is-oops'); }, 2800);
			setTimeout(function () { if (pass && !pass.value) { pass.classList.add('is-wrong'); } }, 650);
			pass.addEventListener('input', function () { pass.classList.remove('is-wrong'); }, { once: true });
		} else if (out) {
			/* logged out for being away: it was dozing too, then wakes up pleased to see you */
			f.seq([['sleepy', 1700], ['shock', 350], ['happy', 1400], ['idle', 0]]);
		} else {
			/* a small hello once the page settles; a warmer one for someone we know */
			setTimeout(function () { if (f.get() === 'idle') { f.flash('happy', last && last.name ? 1800 : 1300); } }, 900);
			if (last && last.name) { setTimeout(function () { if (pass && document.activeElement === document.body) { pass.focus({ preventScroll: true }); } }, 2900); }
		}
		/* email: the eyes follow what you type */
		var follow = function () { var n = Math.min(email.value.length / 26, 1); f.eyes(n * 1.6 - 0.8, 0.9); };
		email.addEventListener('focus', function () { f.set('look'); f.look(0, 0.35); follow(); });
		/* nobody around for a while: it dozes off; any touch wakes it */
		var dozeT, doze = function () { clearTimeout(dozeT); dozeT = setTimeout(function () { if (f.get() === 'idle' || f.get() === 'kind') { f.set('sleepy'); } }, 45000); };
		['pointerdown', 'keydown', 'pointermove'].forEach(function (ev) { addEventListener(ev, function () { if (f.get() === 'sleepy') { f.seq([['shock', 300], ['happy', 900], ['idle', 0]]); } doze(); }, { passive: true }); });
		doze();
		email.addEventListener('input', follow);
		/* password: it closes its eyes (or peeks if you show it) */
		var eye = $('[data-sa-eye]', root);
		var passFace = function () { f.set(pass.type === 'text' ? 'peek' : 'shy'); f.look(0, 0.15); };
		pass.addEventListener('focus', passFace);
		[email, pass].forEach(function (x) {
			x.addEventListener('blur', function () { setTimeout(function () { var a = document.activeElement; if (a !== email && a !== pass && f.get() !== 'happy' && !root.classList.contains('is-sending')) { f.set('idle'); f.look(0, 0); } }, 0); });
		});
		eye.addEventListener('click', function () {
			var show = pass.type === 'password';
			pass.type = show ? 'text' : 'password';
			eye.classList.toggle('is-on', show);
			eye.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
			pass.focus({ preventScroll: true }); passFace();
		});
		form.addEventListener('submit', function () {
			/* fingers crossed: it looks up hopefully while we check */
			root.classList.add('is-sending'); f.set('hope'); f.look(0, -0.7);
			LS.setItem('c1904-sa-pending', JSON.stringify({ email: email.value, t: Date.now() }));
			var b = $('[data-sa-go]', root); if (b) { b.textContent = 'Opening up\u2026'; }
		});
	}

	/* ---------- 2. Welcome moment after log-in ---------- */
	function hasCookie(n) { return document.cookie.split('; ').some(function (c) { return c.indexOf(n + '=') === 0; }); }
	function lastKey() { return 'c1904-sa-url-' + C.uid; }
	function welcome() {
		if (!C.in || !hasCookie('c1904_welcome')) { return; }
		document.cookie = 'c1904_welcome=; Max-Age=0; path=/';
		var pend = getJSON('c1904-sa-pending');
		LS.setItem('c1904-sa-last', JSON.stringify({ name: C.name, full: C.full, role: C.role, email: C.email, avatar: C.avatar || '' }));
		LS.removeItem('c1904-sa-pending');
		var prev = getJSON(lastKey());
		var resume = C.resume && prev && prev.u && Date.now() - prev.t < 864e5 && prev.u !== location.pathname + location.search ? prev.u : '';
		var av = C.avatar ? '<img src="' + esc(C.avatar) + '" alt="">' : '<span>' + esc(initials(C.full || C.name).toUpperCase()) + '</span>';
		var el = document.createElement('div');
		el.className = 'sa-welcome';
		el.setAttribute('role', 'dialog'); el.setAttribute('aria-label', 'Welcome');
		el.innerHTML = '<div class="sa-welcome__in"><div class="sa-welcome__duo"><div class="sa-face sa-face--sm" data-state="happy" aria-hidden="true"></div><div class="sa-welcome__pic">' + av + '</div></div>' +
			'<p class="sa-welcome__hi">' + esc(greet()) + '</p><h2>Welcome back, ' + esc(C.name) + '</h2><p class="sa-welcome__role">' + esc(C.role) + '</p>' +
			'<p class="sa-welcome__line">' + (resume ? 'Let\u2019s pick up where you left off.' : 'Glad you\u2019re here. Let\u2019s have a great shift.') + '</p>' +
			'<button type="button" class="ui-btn sa-welcome__go">' + (resume ? 'Pick up where I left off' : 'Let\u2019s go') + '</button>' +
			(resume ? '<button type="button" class="sa-welcome__skip">Start fresh</button>' : '') + '<i class="sa-welcome__bar"></i></div>';
		document.body.appendChild(el);
		var wf = face($('.sa-face', el));
		/* approved: a little jump with star eyes and sparkles, then a happy wink */
		if (wf) { wf.seq([['hope', 250], ['yay', 1500], ['happy', 800], ['wink', 700], ['happy', 0]]); }
		requestAnimationFrame(function () { el.classList.add('is-in'); });
		var done = false;
		function close(go) {
			if (done) { return; } done = true;
			el.classList.remove('is-in'); el.classList.add('is-out');
			setTimeout(function () { el.remove(); if (go && resume) { location.href = resume; } }, reduce ? 0 : 600);
		}
		$('.sa-welcome__go', el).addEventListener('click', function () { close(true); });
		var sk = $('.sa-welcome__skip', el); if (sk) { sk.addEventListener('click', function () { close(false); }); }
		setTimeout(function () { close(true); }, 4200);
	}

	/* ---------- 3. Remember where they were ---------- */
	function remember() {
		if (!C.in) { return; }
		var save = function () { LS.setItem(lastKey(), JSON.stringify({ u: location.pathname + location.search, t: Date.now() })); };
		save();
		document.addEventListener('visibilitychange', function () { if (document.hidden) { save(); } });
	}

	/* ---------- 4. Idle log-out and counter end-of-day ---------- */
	function idle() {
		if (!C.in) { return; }
		var KEY = 'c1904-sa-active';
		var stamp = function () { LS.setItem(KEY, String(Date.now())); };
		var lastPing = 0, warn = null, tick;
		var sinceActive = function () { return Date.now() - (parseInt(LS.getItem(KEY), 10) || Date.now()); };
		function ping(active) {
			lastPing = Date.now();
			fetch(C.ping, { method: 'POST', credentials: 'same-origin', headers: { 'X-WP-Nonce': C.nonce, 'Content-Type': 'application/json' }, body: JSON.stringify({ active: active ? 1 : 0, counter: C.counter ? 1 : 0 }) })
				.then(function (r) { if (r.status === 401) { out(); } }).catch(function () {});
		}
		function out() { location.href = C.logout; }
		stamp();
		if (!C.counter) {
			['pointerdown', 'keydown', 'touchstart', 'scroll', 'input'].forEach(function (ev) {
				addEventListener(ev, function () { if (!warn) { stamp(); if (Date.now() - lastPing > 300000) { ping(true); } } }, { passive: true, capture: true });
			});
		}
		function showWarn() {
			if (warn) { return; }
			warn = document.createElement('div');
			warn.className = 'sa-idle';
			warn.innerHTML = '<div class="sa-idle__box" role="alertdialog" aria-label="Still there?"><b class="sa-idle__em">&#128564;</b><h3>Still there?</h3><p>You have been away a while. For safety we will log you out in <strong data-n>2:00</strong>.</p><button type="button" class="ui-btn ui-btn--block">I\u2019m here</button><a href="' + esc(C.logout) + '">Log out now</a></div>';
			document.body.appendChild(warn);
			requestAnimationFrame(function () { warn.classList.add('is-in'); });
			$('button', warn).addEventListener('click', function () { warn.remove(); warn = null; stamp(); ping(true); });
		}
		tick = setInterval(check, 1000);
		document.addEventListener('visibilitychange', check);
		addEventListener('pageshow', check);
		function check() {
			if (C.counter) {
				if (Date.now() - lastPing > 600000) { ping(false); }
				if (C.cutoff && Date.now() >= C.cutoff) { clearInterval(tick); out(); }
				else if (C.cutoff && C.cutoff - Date.now() < 300000) { banner('The counter logs out at ' + (C.cutHour % 12 || 12) + (C.cutHour < 12 ? ' am' : ' pm') + '. Finish up your last orders.'); }
				return;
			}
			var idleFor = sinceActive();
			if (idleFor >= C.idleMs) { clearInterval(tick); out(); return; }
			if (idleFor >= C.idleMs - C.warnMs) {
				showWarn();
				var left = Math.max(0, Math.ceil((C.idleMs - idleFor) / 1000)), n = warn && $('[data-n]', warn);
				if (n) { n.textContent = Math.floor(left / 60) + ':' + ('0' + (left % 60)).slice(-2); }
			} else if (warn) { warn.remove(); warn = null; }
		}
		function banner(t) {
			if ($('.sa-eod')) { return; }
			var b = document.createElement('div'); b.className = 'sa-eod'; b.textContent = t; document.body.appendChild(b);
		}
		if (C.counter) { ping(false); }
	}

	function boot() { login(); welcome(); remember(); idle(); }
	if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', boot); } else { boot(); }
})();
