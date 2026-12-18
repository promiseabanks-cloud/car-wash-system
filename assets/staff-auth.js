/* 1904 staff: liquid log-in screen, welcome moment, idle log-out. Needs C1904SA from staff-auth module. */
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

	/* ---------- 0. Liquid backdrop: cobalt chrome drifting behind frosted glass (WebGL, one small shader) ---------- */
	var FRAG = [
		'precision highp float;',
		'uniform vec2 R;uniform float T;uniform vec3 A;uniform vec3 B;uniform float S;uniform vec2 M;uniform float E;',
		'mat2 rot(float a){float c=cos(a),s=sin(a);return mat2(c,-s,s,c);}',
		'float smin(float a,float b,float k){float h=clamp(.5+.5*(b-a)/k,0.,1.);return mix(b,a,h)-k*h*(1.-h);}',
		'float tor(vec3 p,vec2 t){vec2 q=vec2(length(p.xz)-t.x,p.y);return length(q)-t.y;}',
		'float blob(vec3 p,vec3 c,float t,float s){',
		' p-=c+vec3(sin(t*.23+s)*.35,cos(t*.19+s)*.3,0.);',
		' p/=S;p.xy*=rot(t*.16+s);p.yz*=rot(t*.13+s*1.7);',
		' float d=tor(p,vec2(.95,.36+.04*sin(t*.7+s)));',
		' float a=t*.42+s;',
		' d=smin(d,length(p-vec3(cos(a)*1.15,sin(a*1.3)*.55,sin(a)*.75))-.46,.55);',
		' d=smin(d,length(p-vec3(sin(a*.8)*.7,cos(a*.9)*1.,-.35))-.3,.5);',
		' d+=.035*sin(p.x*4.+t)*sin(p.y*4.-t*.8)*sin(p.z*4.+t*.6);',
		' return d*S;}',
		'float map(vec3 p){return min(blob(p,A,T,0.),blob(p,B,T*.92,2.4));}',
		'vec3 nrm(vec3 p){vec2 e=vec2(.002,0.);return normalize(vec3(map(p+e.xyy)-map(p-e.xyy),map(p+e.yxy)-map(p-e.yxy),map(p+e.yyx)-map(p-e.yyx)));}',
		'vec3 env(vec3 d){',
		' d.xz*=rot(M.x*.6);d.yz*=rot(M.y*.35);',
		' float y=d.y;',
		' vec3 c=mix(vec3(.004,.006,.012),vec3(.03,.04,.07),smoothstep(-.8,.8,y));',
		' c+=vec3(1.)*smoothstep(.36,.44,y)*smoothstep(.9,.6,y)*1.4;',
		' c+=vec3(.957,.945,.918)*smoothstep(.09,.0,abs(d.x+.5))*smoothstep(-.4,.2,y)*1.1;',
		' c+=vec3(.957,.945,.918)*smoothstep(.05,.0,abs(d.x-.15))*smoothstep(.0,.3,y)*.6;',
		' c+=vec3(.18,.36,.9)*smoothstep(.1,.0,abs(y+.18))*1.6;',
		' c+=vec3(.08,.16,.45)*smoothstep(-.2,-.8,y);',
		' c+=vec3(.95,.97,1.)*pow(max(0.,dot(d,normalize(vec3(.7,.4,-.6)))),40.)*3.;',
		' return c;}',
		'vec4 shade(vec3 p,vec3 rd){',
		' vec3 n=nrm(p),r=reflect(rd,n);',
		' float f=pow(1.-max(dot(n,-rd),0.),2.5);',
		' vec3 col=env(r)*mix(vec3(.9,.93,1.),vec3(1.1),f);',
		' col+=f*.18*vec3(.45,.6,1.);',
		' col*=1.+E*.25;',
		' col=col/(1.+col*.3);',
		' return vec4(pow(col,vec3(.4545)),1.);}',
		'void main(){',
		' vec2 uv=(gl_FragCoord.xy-.5*R)/R.y;',
		' vec3 ro=vec3(0.,0.,-6.),rd=normalize(vec3(uv,1.6));',
		' float px=5./R.y,t=0.,d,dm=1e3,tm=0.;',
		' for(int i=0;i<72;i++){d=map(ro+rd*t);if(d<dm){dm=d;tm=t;}if(d<.001)break;t+=d*.85;if(t>12.)break;}',
		' float a=1.-smoothstep(0.,px,dm);',
		' if(a<=0.){gl_FragColor=vec4(0.);return;}',
		' vec4 c=shade(ro+rd*tm,rd);',
		' gl_FragColor=vec4(c.rgb*a,a);}'
	].join('\n');

	function liquid(cv, opt) {
		opt = opt || {};
		var gl = null;
		try { gl = cv.getContext('webgl', { alpha: true, premultipliedAlpha: true, antialias: false, powerPreference: 'low-power' }); } catch (e) {}
		if (!gl) { return null; }
		function sh(type, src) { var s = gl.createShader(type); gl.shaderSource(s, src); gl.compileShader(s); return gl.getShaderParameter(s, gl.COMPILE_STATUS) ? s : null; }
		var vs = sh(gl.VERTEX_SHADER, 'attribute vec2 p;void main(){gl_Position=vec4(p,0.,1.);}'), fs = sh(gl.FRAGMENT_SHADER, FRAG);
		if (!vs || !fs) { return null; }
		var pr = gl.createProgram(); gl.attachShader(pr, vs); gl.attachShader(pr, fs); gl.linkProgram(pr);
		if (!gl.getProgramParameter(pr, gl.LINK_STATUS)) { return null; }
		gl.useProgram(pr);
		gl.bindBuffer(gl.ARRAY_BUFFER, gl.createBuffer());
		gl.bufferData(gl.ARRAY_BUFFER, new Float32Array([-1, -1, 3, -1, -1, 3]), gl.STATIC_DRAW);
		var loc = gl.getAttribLocation(pr, 'p'); gl.enableVertexAttribArray(loc); gl.vertexAttribPointer(loc, 2, gl.FLOAT, false, 0, 0);
		var U = {}; ['R', 'T', 'A', 'B', 'S', 'M', 'E'].forEach(function (k) { U[k] = gl.getUniformLocation(pr, k); });
		var mobile = matchMedia('(max-width: 899px)').matches;
		var q = mobile ? 0.6 : 0.7, w = 0, h = 0, t = opt.t0 || 6, last = 0, raf = 0, slow = 0, speed = 1, energy = 0, eTarget = 0, mx = 0, my = 0, tmx = 0, tmy = 0, running = false;
		function size() {
			mobile = innerWidth < 900;
			var d = Math.min(window.devicePixelRatio || 1, 2);
			w = Math.max(2, Math.round(innerWidth * d * q)); h = Math.max(2, Math.round(innerHeight * d * q));
			if (cv.width !== w || cv.height !== h) { cv.width = w; cv.height = h; gl.viewport(0, 0, w, h); }
		}
		function place() {
			/* Blob centres in world units; screen point (u,v) in R.y units maps to world (u,v)*6/1.6. */
			var k = 6 / 1.6, a = w / h, ax, ay, bx, by, s;
			if (opt.center) { ax = 0.32 * a; ay = 0.26; bx = -0.34 * a; by = -0.3; s = mobile ? 0.5 : 0.85; }
			else if (mobile) { ax = 0.52 * a; ay = 0.38; bx = -0.5 * a; by = -0.2; s = 0.58; }
			else { ax = 0.36 * a; ay = 0.3; bx = 0.02 * a; by = -0.44; s = 0.92; }
			gl.uniform3f(U.A, ax * k, ay * k, 0); gl.uniform3f(U.B, bx * k, by * k, 0.4); gl.uniform1f(U.S, s);
		}
		function draw() {
			mx += (tmx - mx) * 0.04; my += (tmy - my) * 0.04; energy += (eTarget - energy) * 0.05;
			gl.uniform2f(U.R, w, h); gl.uniform1f(U.T, t); gl.uniform2f(U.M, mx, my); gl.uniform1f(U.E, energy);
			gl.drawArrays(gl.TRIANGLES, 0, 3);
		}
		function frame(now) {
			raf = 0;
			if (!running) { return; }
			var dt = last ? Math.min((now - last) / 1000, 0.1) : 0.016; last = now;
			/* Drop resolution once if the device struggles, so phones stay smooth. */
			if (dt > 0.034) { slow++; if (slow > 40 && q > 0.34) { q -= 0.1; slow = 0; size(); place(); } } else { slow = Math.max(0, slow - 1); }
			t += dt * speed * (1 + energy * 2.2);
			draw();
			raf = requestAnimationFrame(frame);
		}
		function start() { if (running || opt.still) { return; } running = true; last = 0; raf = requestAnimationFrame(frame); }
		function stop() { running = false; if (raf) { cancelAnimationFrame(raf); raf = 0; } }
		size(); place(); draw();
		cv.classList.add('is-on');
		addEventListener('resize', function () { size(); place(); draw(); });
		document.addEventListener('visibilitychange', function () { if (document.hidden) { stop(); } else { start(); } });
		if (!mobile) { addEventListener('pointermove', function (e) { tmx = e.clientX / innerWidth - 0.5; tmy = e.clientY / innerHeight - 0.5; }, { passive: true }); }
		start();
		return {
			stop: stop,
			energy: function (v) { eTarget = v; },
			seek: function (v) { t = v; draw(); }
		};
	}

	/* ---------- 1. Log-in screen ---------- */
	function words(el, txt) {
		el.textContent = '';
		txt.split(' ').forEach(function (wd, i) {
			var s = document.createElement('span'); s.className = 'w'; s.style.animationDelay = (0.25 + i * 0.08) + 's'; s.textContent = wd;
			el.appendChild(s); el.appendChild(document.createTextNode(' '));
		});
	}
	function login() {
		var root = $('[data-sa-login]');
		if (!root) { return; }
		var email = $('[data-sa-email]', root), pass = $('[data-sa-pass]', root), form = $('[data-sa-form]', root);
		var title = $('[data-sa-title]', root), sub = $('[data-sa-sub]', root), kick = $('[data-sa-kicker]', root), who = $('[data-sa-who]', root);
		var fx = liquid($('[data-sa-liquid]', root), { still: reduce });
		if (!fx) { root.classList.add('sa-nogl'); }
		var energy = function (v) { if (fx) { fx.energy(v); } };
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
				words(title, 'Welcome in.'); sub.textContent = 'Log in to start your shift.'; email.focus();
			});
			if (!oops) { setTimeout(function () { if (pass) { pass.focus({ preventScroll: true }); } }, 900); }
		}
		if (oops) {
			head = 'Hmm, that did not match.';
			sub.textContent = 'Check your email and password and try again.';
			root.classList.add('is-oops');
			setTimeout(function () { root.classList.remove('is-oops'); }, 2600);
		}
		words(title, head);
		[email, pass].forEach(function (f) {
			f.addEventListener('focus', function () { energy(0.35); });
			f.addEventListener('blur', function () { if (!root.classList.contains('is-sending')) { energy(0); } });
		});
		var eye = $('[data-sa-eye]', root);
		eye.addEventListener('click', function () {
			var show = pass.type === 'password';
			pass.type = show ? 'text' : 'password';
			eye.classList.toggle('is-on', show);
			eye.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
			pass.focus({ preventScroll: true });
		});
		form.addEventListener('submit', function () {
			root.classList.add('is-sending'); energy(1);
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
		var resume = prev && prev.u && Date.now() - prev.t < 864e5 && prev.u !== location.pathname + location.search ? prev.u : '';
		var av = C.avatar ? '<img src="' + esc(C.avatar) + '" alt="">' : '<span>' + esc(initials(C.full || C.name).toUpperCase()) + '</span>';
		var el = document.createElement('div');
		el.className = 'sa-welcome';
		el.setAttribute('role', 'dialog'); el.setAttribute('aria-label', 'Welcome');
		el.innerHTML = '<canvas class="sa-liquid" aria-hidden="true"></canvas><div class="sa-welcome__in"><div class="sa-welcome__av"><i class="sa-welcome__ring"></i><div class="sa-welcome__pic">' + av + '</div></div>' +
			'<p class="sa-welcome__hi">' + esc(greet()) + '</p><h2>Welcome back, ' + esc(C.name) + '</h2><p class="sa-welcome__role">' + esc(C.role) + '</p>' +
			'<p class="sa-welcome__line">' + (resume ? 'Let\u2019s pick up where you left off.' : 'Glad you\u2019re here. Let\u2019s have a great shift.') + '</p>' +
			'<button type="button" class="ui-btn sa-welcome__go">' + (resume ? 'Pick up where I left off' : 'Let\u2019s go') + '</button>' +
			(resume ? '<button type="button" class="sa-welcome__skip">Start fresh</button>' : '') + '<i class="sa-welcome__bar"></i></div>';
		document.body.appendChild(el);
		var wfx = liquid($('.sa-liquid', el), { center: true, still: reduce, t0: 14 });
		if (wfx) { wfx.energy(0.6); }
		requestAnimationFrame(function () { el.classList.add('is-in'); });
		var done = false;
		function close(go) {
			if (done) { return; } done = true;
			el.classList.remove('is-in'); el.classList.add('is-out');
			setTimeout(function () { if (wfx) { wfx.stop(); } el.remove(); if (go && resume) { location.href = resume; } }, reduce ? 0 : 600);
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
