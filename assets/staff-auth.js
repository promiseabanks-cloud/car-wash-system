/* 1904 staff: log-in screen character, welcome moment, idle log-out. Needs C1904SA from staff-auth module. */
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

	/* ---------- 1. Log-in screen ---------- */
	function login() {
		var root = $('[data-sa-login]');
		if (!root) { return; }
		var bot = $('[data-sa-bot]', root), email = $('[data-sa-email]', root), pass = $('[data-sa-pass]', root), form = $('[data-sa-form]', root);
		var title = $('[data-sa-title]', root), sub = $('[data-sa-sub]', root), kick = $('[data-sa-kicker]', root), who = $('[data-sa-who]', root);
		var pupils = root.querySelectorAll('.sa-pupil');
		var set = function (s) { bot.setAttribute('data-state', s); };
		var look = function (x, y) { pupils.forEach(function (p) { p.style.transform = 'translate(' + x + 'px,' + y + 'px)'; }); };
		var last = getJSON('c1904-sa-last');
		kick.textContent = greet();
		if (last && last.name) {
			title.textContent = 'Welcome back, ' + last.name + '.';
			sub.textContent = 'Pop in your password and we will pick up where you left off.';
			$('[data-sa-role]', root).textContent = last.role || 'Team';
			who.hidden = false;
			if (last.email && email && !email.value) { email.value = last.email; }
			$('[data-sa-not]', root).addEventListener('click', function () {
				LS.removeItem('c1904-sa-last'); email.value = ''; who.hidden = true;
				title.textContent = 'Welcome in.'; sub.textContent = 'Log in to start your shift.'; email.focus();
			});
			if (!document.querySelector('.ui-toast.is-error')) { setTimeout(function () { pass && pass.focus({ preventScroll: true }); }, 600); }
		}
		email.addEventListener('focus', function () { set('email'); });
		email.addEventListener('input', function () { var f = Math.min(email.value.length / 28, 1); look((f - 0.5) * 7, 3); });
		pass.addEventListener('focus', function () { set(pass.type === 'text' ? 'peek' : 'pass'); look(0, 0); });
		pass.addEventListener('blur', function () { if (bot.getAttribute('data-state') !== 'ok') { set('idle'); } });
		root.addEventListener('click', function (e) {
			if (e.target.closest && e.target.closest('[data-reveal-pass]')) {
				setTimeout(function () { set(pass.type === 'text' ? 'peek' : 'pass'); }, 0);
			}
		});
		form.addEventListener('submit', function () {
			set('ok'); look(0, 0);
			LS.setItem('c1904-sa-pending', JSON.stringify({ email: email.value, t: Date.now() }));
			var b = $('.sa-go span', root); if (b) { b.textContent = 'Opening up\u2026'; }
		});
		if (document.querySelector('.ui-toast.is-error')) {
			set('oops'); title.textContent = 'Hmm, that did not match.'; sub.textContent = 'Check your email and password and try again.';
			setTimeout(function () { if (bot.getAttribute('data-state') === 'oops') { set('idle'); } }, 2600);
		} else {
			setTimeout(function () { if (bot.getAttribute('data-state') === 'idle') { set('hi'); setTimeout(function () { if (bot.getAttribute('data-state') === 'hi') { set('idle'); } }, 1400); } }, 500);
		}
	}

	/* ---------- 2. Welcome moment after log-in ---------- */
	function hasCookie(n) { return document.cookie.split('; ').some(function (c) { return c.indexOf(n + '=') === 0; }); }
	function lastKey() { return 'c1904-sa-url-' + C.uid; }
	function welcome() {
		if (!C.in || !hasCookie('c1904_welcome')) { return; }
		document.cookie = 'c1904_welcome=; Max-Age=0; path=/';
		var pend = getJSON('c1904-sa-pending');
		LS.setItem('c1904-sa-last', JSON.stringify({ name: C.name, role: C.role, email: C.email }));
		LS.removeItem('c1904-sa-pending');
		var prev = getJSON(lastKey());
		var resume = prev && prev.u && Date.now() - prev.t < 864e5 && prev.u !== location.pathname + location.search ? prev.u : '';
		var av = C.avatar ? '<img src="' + esc(C.avatar) + '" alt="">' : '<span>' + esc(initials(C.full || C.name).toUpperCase()) + '</span>';
		var el = document.createElement('div');
		el.className = 'sa-welcome';
		el.setAttribute('role', 'dialog'); el.setAttribute('aria-label', 'Welcome');
		var dots = ''; for (var i = 0; i < 14; i++) { dots += '<i style="--a:' + (i * 25.7) + 'deg;--d:' + (90 + (i % 3) * 22) + 'px;--c:' + ['#FFC531', '#FF6B57', '#2FBF8F', '#fff'][i % 4] + ';--w:' + (i * 30) + 'ms"></i>'; }
		el.innerHTML = '<div class="sa-welcome__in"><div class="sa-welcome__av"><div class="sa-burst">' + dots + '</div><div class="sa-welcome__pic">' + av + '</div><b class="sa-welcome__thumb">&#128077;</b></div>' +
			'<p class="sa-welcome__hi">' + esc(greet()) + '</p><h2>Welcome back, ' + esc(C.name) + '</h2><p class="sa-welcome__role">' + esc(C.role) + '</p>' +
			'<p class="sa-welcome__line">' + (resume ? 'Let\u2019s pick up where you left off.' : 'Glad you\u2019re here. Let\u2019s have a great shift.') + '</p>' +
			'<button type="button" class="ui-btn sa-welcome__go">' + (resume ? 'Pick up where I left' : 'Let\u2019s go') + '</button>' +
			(resume ? '<button type="button" class="sa-welcome__skip">Start fresh</button>' : '') + '<i class="sa-welcome__bar"></i></div>';
		document.body.appendChild(el);
		requestAnimationFrame(function () { el.classList.add('is-in'); });
		var done = false;
		function close(go) {
			if (done) { return; } done = true;
			el.classList.remove('is-in'); el.classList.add('is-out');
			setTimeout(function () { el.remove(); if (go && resume) { location.href = resume; } }, reduce ? 0 : 450);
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
