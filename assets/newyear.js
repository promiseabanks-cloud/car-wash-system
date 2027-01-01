/* 1904 New Year look: confetti, fireworks, gold string lights, party hats, a glowing year and a small night scene. See includes/modules/newyear.php.
   Decoration only. It stops drawing when the tab is hidden, and holds still for people who ask for less motion. */
(function () {
	'use strict';
	var C = window.C1904NY;
	if (!C || (C.until && Date.now() > Date.parse(C.until))) { return; }
	var D = document, B = D.body;
	var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
	var phone = innerWidth < 900;
	var $ = function (s, r) { return (r || D).querySelector(s); };
	var HELLO = 'Happy New Year', YEAR = String(C.year || 2027);
	D.documentElement.classList.add('ny');

	function el(cls, html) { var e = D.createElement('i'); e.className = cls; e.setAttribute('aria-hidden', 'true'); if (html) { e.innerHTML = html; } return e; }

	/* ---------- confetti drifting down, and now and then a firework ---------- */
	var COL = ['#FFC531', '#F4F1EA', '#FF6B57', '#6F95FF', '#4CC38A', '#E7B8FF'];
	function snow(host, o) {
		o = o || {};
		var cv = D.createElement('canvas'); cv.className = 'ny-snow'; cv.setAttribute('aria-hidden', 'true');
		host.insertBefore(cv, o.before || null);
		var g = cv.getContext('2d'), w = 0, h = 0, P = [], R = [], seen = true, raf = 0, last = 0, next = 1.2;
		if (!g) { return; }
		function size() {
			var r = cv.getBoundingClientRect(), k = Math.min(devicePixelRatio || 1, 1.5);
			w = r.width; h = r.height; cv.width = w * k; cv.height = h * k; g.setTransform(k, 0, 0, k, 0, 0);
			var n = Math.min(o.max || 60, Math.round(w * h / 16000));
			while (P.length < n) { P.push({ x: Math.random() * w, y: Math.random() * h, s: Math.random() * 6.3, z: 3 + Math.random() * 4, c: COL[P.length % 6], v: 0.6 + Math.random() }); }
			P.length = n; draw();
		}
		function burst() {
			var x = w * (0.15 + Math.random() * 0.7), y = h * (0.1 + Math.random() * 0.35), c = COL[(Math.random() * 6) | 0], n = phone ? 22 : 34;
			for (var i = 0; i < n; i++) { var a = i / n * 6.283 + Math.random() * 0.2, v = 50 + Math.random() * 60; R.push({ x: x, y: y, vx: Math.cos(a) * v, vy: Math.sin(a) * v, t: 0, c: c }); }
		}
		function draw() {
			g.clearRect(0, 0, w, h);
			P.forEach(function (p) {
				g.save(); g.translate(p.x + Math.sin(p.s) * 10, p.y); g.rotate(p.s * 2); g.globalAlpha = 0.75; g.fillStyle = p.c;
				g.fillRect(-p.z / 2, -p.z / 4, p.z, p.z / 2); g.restore();
			});
			R.forEach(function (r) { g.globalAlpha = Math.max(0, 1 - r.t / 1.6); g.fillStyle = r.c; g.beginPath(); g.arc(r.x, r.y, 1.7, 0, 6.3); g.fill(); });
			g.globalAlpha = 1;
		}
		function step(t) {
			raf = requestAnimationFrame(step);
			if (t - last < 33) { return; }
			var d = Math.min(t - last, 60) / 1000; last = t;
			P.forEach(function (p) { p.s += d * 1.3; p.y += (14 + p.z * 5) * p.v * d; if (p.y > h + 8) { p.y = -8; p.x = Math.random() * w; } });
			R.forEach(function (r) { r.t += d; r.x += r.vx * d; r.y += r.vy * d; r.vx *= 0.97; r.vy = r.vy * 0.97 + 26 * d; });
			R = R.filter(function (r) { return r.t < 1.6; });
			next -= d; if (next <= 0 && !o.calm) { burst(); next = 2.6 + Math.random() * 2.6; }
			draw();
		}
		function run() { var go = seen && !D.hidden && !reduce; if (go && !raf) { last = performance.now(); raf = requestAnimationFrame(step); } if (!go && raf) { cancelAnimationFrame(raf); raf = 0; } }
		size(); run();
		addEventListener('resize', size); D.addEventListener('visibilitychange', run);
		if (window.IntersectionObserver) { new IntersectionObserver(function (e) { seen = e[e.length - 1].isIntersecting; run(); }).observe(cv); }
	}

	/* ---------- string lights ---------- */
	function lights(host, o) {
		o = o || {};
		var box = el('ny-lights' + (o.still ? ' is-still' : '')), was = 0;
		host.appendChild(box);
		function make() {
			var w = box.clientWidth; if (!w || Math.abs(w - was) < 2) { return; } was = w;
			var span = o.span || 190, sag = o.sag || 16, z = o.size || 1, n = Math.max(1, Math.round(w / span)), sw = w / n, per = o.per || 6, s = '', grp = ['', ''], k = 0;
			for (var i = 0; i < n; i++) {
				var x0 = i * sw; s += (i ? '' : 'M0 0') + 'Q' + (x0 + sw / 2) + ' ' + sag * 2 + ' ' + (x0 + sw) + ' 0';
				for (var j = 0; j < per; j++, k++) {
					var t = (j + 0.5) / per, x = x0 + sw * t, y = 4 * sag * t * (1 - t);
					grp[k % 2] += '<g transform="translate(' + x.toFixed(1) + ' ' + y.toFixed(1) + ') scale(' + z + ')">' + (o.halo ? '<circle class="ny-halo ny-c' + k % 4 + '" cy="8" r="13"/>' : '') + '<rect class="ny-cap0" x="-2" y="-1" width="4" height="4" rx="1"/><path class="ny-c' + k % 4 + '" d="M-3.4 6.6C-3.4 4 -2 3 0 3S3.4 4 3.4 6.6 1.4 12.4 0 13.4C-1.4 12.4 -3.4 9.2 -3.4 6.6Z"/></g>';
				}
			}
			box.innerHTML = '<svg width="' + w + '" height="40"><path class="ny-wire" d="' + s + '"/><g class="ny-tw">' + grp[0] + '</g><g class="ny-tw ny-tw--b">' + grp[1] + '</g></svg>';
		}
		make(); addEventListener('resize', make);
		return box;
	}

	/* ---------- Santa hat ---------- */
	function hatArt(id) {
		return '<defs><linearGradient id="' + id + 'r" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FFD866"/><stop offset=".55" stop-color="#F0A81C"/><stop offset="1" stop-color="#B8730A"/></linearGradient>' +
			'<radialGradient id="' + id + 'w" cx="40%" cy="30%" r="75%"><stop offset="0" stop-color="#fff"/><stop offset=".7" stop-color="#F1F3FA"/><stop offset="1" stop-color="#C9D0E4"/></radialGradient>' +
			'<clipPath id="' + id + 'c"><path d="M-36 4L22 -76 72 4Z"/></clipPath></defs>' +
			'<path d="M-36 4L22 -76 72 4Z" fill="url(#' + id + 'r)"/>' +
			'<g clip-path="url(#' + id + 'c)" fill="#0E1838" opacity=".85"><path d="M-40 -6L80 -34V-22L-40 6Z"/><path d="M-40 -40L60 -64V-54L-40 -28Z" opacity=".0"/><path d="M-40 -28L80 -58V-48L-40 -16Z" opacity=".0"/></g>' +
			'<g clip-path="url(#' + id + 'c)" fill="#fff" opacity=".9"><circle cx="0" cy="-12" r="2.6"/><circle cx="34" cy="-30" r="2.6"/><circle cx="14" cy="-46" r="2.4"/><circle cx="44" cy="-10" r="2.4"/></g>' +
			'<g class="ny-pom"><path d="M22 -86L25 -78 33 -77 27 -71 29 -63 22 -68 15 -63 17 -71 11 -77 19 -78Z" fill="#fff"/></g>' +
			'<rect x="-40" y="-2" width="116" height="9" rx="4.500" fill="url(#' + id + 'w)"/>';
	}
	/* a hat on a round logo picture, kept in place if the logo changes size */
	var hats = 0;
	function hatOn(img, k) {
		k = k || 1; /* k: hat size against the logo */
		if (!img || !img.parentNode) { return; }
		var h = el('ny-hat', '<svg viewBox="-68 -84 170 106">' + hatArt('nyh' + (++hats)) + '</svg>');
		img.parentNode.insertBefore(h, img.nextSibling);
		function put() {
			var w = img.offsetWidth; h.style.display = w ? '' : 'none'; if (!w) { return; }
			h.style.width = w * 0.98 * k + 'px'; h.style.height = w * 0.61 * k + 'px';
			h.style.left = img.offsetLeft + w * 0.02 * k + 'px'; h.style.top = img.offsetTop - w * (k < 1 ? 0.13 : 0.34) + 'px'; h.style.transform = 'rotate(-10deg)';
		}
		put(); if (window.ResizeObserver) { new ResizeObserver(put).observe(img); } addEventListener('load', put); addEventListener('resize', put);
	}
	/* the 1904 face wears it inside its own drawing, so it moves with every expression */
	function hatFaces() {
		D.querySelectorAll('.sa-face__body').forEach(function (b, i) {
			if ($('.ny-face-hat', b)) { return; }
			var g = D.createElementNS('http://www.w3.org/2000/svg', 'g'); g.setAttribute('class', 'ny-face-hat');
			b.appendChild(g); g.innerHTML = '<g transform="translate(96 44) rotate(-9) scale(1.12)">' + hatArt('nyf' + i) + '</g>';
		});
	}

	/* ---------- the year: the four digits light up one by one as a password is typed ---------- */
	function tree() {
		var d = YEAR.split(''), pos = [[52, 92], [148, 92], [52, 178], [148, 178]];
		return el('ny-tree', '<svg viewBox="0 0 200 220" preserveAspectRatio="xMidYMid meet">' +
			'<circle class="ny-glow" cx="100" cy="120" r="92"/>' +
			d.slice(0, 4).map(function (c, i) { return '<text class="ny-bauble" x="' + pos[i][0] + '" y="' + pos[i][1] + '" text-anchor="middle" font-family="Inter,system-ui,sans-serif" font-weight="800" font-size="92">' + c + '</text>'; }).join('') +
			'<path class="ny-star" d="M100 6l5 11 12 1.500-9 8 2.500 12L100 32l-10.500 6.500L92 26.500l-9-8 12-1.500Z"/></svg>');
	}
	/* one more digit lights for every few characters typed; the last one and the star come on when the password looks long enough */
	function wire(t, inputs) {
		var b = [].slice.call(t.querySelectorAll('.ny-bauble'));
		function set(n) { var k = n >= 8 ? b.length : Math.min(b.length - 1, Math.floor(n / 2)); b.forEach(function (x, i) { x.classList.toggle('is-lit', i < k || (i === 0)); }); t.classList.toggle('is-full', k >= b.length); }
		set(0);
		inputs.forEach(function (p) { p.addEventListener('input', function () { set(p.value.length); }); });
		var f = inputs[0] && inputs[0].form; if (f) { f.addEventListener('submit', function () { set(8); }); }
	}

	/* ---------- the night scene: snowy ground, the car wash, the cafe and a car bringing a tree home ---------- */
	function scene(warm) {
		var back = warm ? '#251F2A' : '#131F48', mid = warm ? '#332B36' : '#1B2A5C', front = warm ? '#453B45' : '#26386F', rim = warm ? '#7A6B78' : '#5470C4';
		return el('ny-scene', '<svg viewBox="0 0 1440 340" preserveAspectRatio="xMidYMax slice">' +
			'<path d="M0 200Q220 120 470 190T940 176T1440 150V340H0Z" fill="' + back + '"/>' +
			/* the wash */
			'<g class="ny-wash"><g transform="translate(1010 132)"><path d="M0 116V34Q0 18 16 18H204Q220 18 220 34V116Z" fill="#0E1838"/><path d="M42 116V74Q42 46 72 46H148Q178 46 178 74V116Z" fill="#FFC531" opacity=".85"/><path d="M58 116V80Q58 60 80 60H140Q162 60 162 80V116Z" fill="#FFE39A"/>' +
			'<text x="110" y="42" text-anchor="middle" font-family="sans-serif" font-weight="800" font-size="13" letter-spacing="3" fill="#fff">1904</text></g></g>' +
			/* the cafe */
			'<g class="ny-cafe"><g transform="translate(1290 118)"><path d="M0 92V28H128V92Z" fill="#0E1838"/><path d="M16 46H56V74H16Z" fill="#FFC531"/><path d="M36 46V74M16 60H56" stroke="#0E1838" stroke-width="3"/><path d="M80 92V50Q80 42 88 42H104Q112 42 112 50V92Z" fill="#2F6A58"/><circle cx="96" cy="60" r="7" fill="none" stroke="#FF6B57" stroke-width="3"/>' +
			'<path class="ny-steam" d="M58 -20q-8 -10 0 -20t0 -20"/><path class="ny-steam" d="M74 -18q-8 -10 0 -20t0 -20"/></g></g>' +
			'<path d="M0 246Q260 196 560 240T1100 236T1440 214V340H0Z" fill="' + mid + '"/>' +
			/* the car */
			'<g class="ny-car"><g transform="translate(0 214)"><path d="M40 6L34 -38M56 6L62 -52M70 6L92 -34" stroke="#C8D2F0" stroke-width="1.300" fill="none"/><ellipse cx="34" cy="-48" rx="10" ry="13" fill="#FFC531"/><ellipse cx="62" cy="-64" rx="10" ry="13" fill="#FF6B57"/><ellipse cx="92" cy="-46" rx="10" ry="13" fill="#6F95FF"/><path d="M8 26Q8 10 26 8L42 -6Q46 -10 54 -10H94Q102 -10 108 -4L122 10Q146 12 148 26V34H8Z" fill="#2E5BE6"/><path d="M46 8L56 -4H72V8ZM78 8V-4H94Q98 -4 101 -1L110 8Z" fill="#FFE39A"/><path d="M148 22L260 40 148 34Z" fill="#FFE39A" opacity=".16"/>' +
			[38, 118].map(function (x) { return '<g transform="translate(' + x + ' 35)"><g class="ny-wheel"><circle r="11" fill="#070B18"/><circle r="5" fill="#C8D2F0"/><path d="M0 -10V10M-10 0H10" stroke="#070B18" stroke-width="2"/></g></g>'; }).join('') + '</g></g>' +
			'<path d="M0 282Q300 236 700 272T1440 262V340H0Z" fill="' + front + '"/><path d="M0 282Q300 236 700 272T1440 262" fill="none" stroke="' + rim + '" stroke-width="2" opacity=".7"/></svg>');
	}

	/* snow lying along an edge */
	function cap(host, colour, h) {
		if (colour) { return; } /* no snow on the cards in the New Year look */
		var c = el('ny-cap'), was = 0;
		host.appendChild(c);
		function make() {
			var w = c.clientWidth; if (!w || Math.abs(w - was) < 2) { return; } was = w;
			var d = 'M0 ' + h * .35 + 'Q0 0 14 0H' + (w - 14) + 'Q' + w + ' 0 ' + w + ' ' + h * .35, x = w, i = 0, L = [26, 44, 20, 58, 34, 24, 48];
			while (x > 0) { var s = Math.min(L[i % 7], x), y = h * [.75, .45, .95, .5, .8, .4, .7][i % 7]; d += 'Q' + (x - s / 2) + ' ' + y * 1.15 + ' ' + (x - s) + ' ' + h * .36; x -= s; i++; }
			c.innerHTML = '<svg width="' + w + '" height="' + h + '"><path d="' + d + 'Z" fill="' + colour + '"/></svg>';
		}
		make(); addEventListener('resize', make);
	}

	/* big heading, word by word, the way the log-in page already does it */
	function heading(h, txt, cls) {
		h.textContent = '';
		txt.split(' ').forEach(function (wd, i) { var s = D.createElement('span'); s.className = cls; s.style.animationDelay = (0.3 + i * 0.07) + 's'; s.textContent = wd; h.appendChild(s); h.appendChild(D.createTextNode(' ')); });
		h.setAttribute('aria-label', txt);
	}

	/* ---------- which page is this ---------- */
	function staffLogin(root) {
		root.insertBefore(scene(false), root.firstChild);
		snow(root, { before: root.firstChild, max: phone ? 36 : 90 });
		lights(root, { sag: 15, per: 6, size: 1.25, halo: true });
		hatFaces();
		cap($('.sa-card', root), '#F1F4FD', 22);
		var copy = $('.sa-copy', root), t = tree();
		if (copy) { copy.insertBefore(t, copy.firstChild); wire(t, [].slice.call(root.querySelectorAll('input[type=password]'))); }
		var ti = $('[data-sa-title]', root), said = ti ? ti.textContent.replace(/\s+/g, ' ').trim() : '';
		if (/^Welcome/.test(said)) {
			var name = (said.match(/back, (.+)\.$/) || [])[1];
			heading(ti, HELLO + (name ? ', ' + name : '') + '.', 'w');
		}
	}
	function customerLogin(back) {
		back.appendChild(scene(true));
		snow(back, { max: phone ? 36 : 90 });
		lights(back, { sag: 15, per: 6, size: 1.25, halo: true });
		var hero = $('.ui-welcome__hero'), card = $('.ui-welcome__card');
		if (card) { cap(card, '#F6F1EA', 22); }
		if (hero) {
			hatOn($('img', hero));
			var t = tree(); hero.appendChild(t); wire(t, [].slice.call(D.querySelectorAll('.ui-welcome__card input[type=password]')));
			var h1 = $('h1', hero); if (h1 && B.classList.contains('ui-screen-login')) { h1.textContent = HELLO + '. Come on in.'; h1.removeAttribute('aria-label'); }
		}
	}
	function website() {
		var head = $('.t-header'); if (head) { lights(head, { sag: 13, per: 6, halo: B.classList.contains('t-hero-dark') }); }
		hatOn($('.t-brand__badge'), 0.72);
		var sky = $('.h-hero__sky');
		if (sky) {
			sky.appendChild(scene(false)); var t = tree(); sky.appendChild(t); wire(t, []);
			t.querySelectorAll('.ny-bauble').forEach(function (b) { b.classList.add('is-lit'); }); t.classList.add('is-full');
			snow(sky, { max: phone ? 34 : 90 });
			var k = $('.h-hero .h-kicker'); if (k) { k.textContent = HELLO + ' from 1904'; }
		}
		var foot = $('.t-footer'); if (foot) { cap(foot, getComputedStyle(B).backgroundColor, 28); }
	}

	function start() {
		var root = $('[data-sa-login]'), bare = $('.ui--bare:not(.ui-clock) .ui-scene--backdrop');
		if (root) { staffLogin(root); }
		else if (B.classList.contains('cd')) {
			snow(B, { max: 26, before: B.firstChild }); lights(B, { sag: 14, per: 6, size: 1.3, still: true });
			var foot = $('.cd-foot span'); if (foot) { foot.insertAdjacentHTML('afterbegin', '<b class="ny-cdmsg" style="font:inherit;font-weight:700">' + HELLO + '</b> · '); }
		} else if (bare) { customerLogin(bare); }
		else if ($('.t-main')) { website(); }
		else {
			/* working screens: only a thin line of lights and a hat, and the lights hold still at the counter */
			var top = $('.ui-top') || $('.cx-top') || $('.brand');
			if (top) { lights(top, { sag: 5, span: 130, per: 5, size: .72, still: B.classList.contains('cafe-app') }); }
			hatOn($('.ui-tabbar__brand img') || $('.cx-brand img') || $('.ck-brand img') || $('.brand img'), 0.72);
			var side = $('.ui-scene:not(.ui-scene--backdrop)'); if (side && side.offsetWidth) { snow(side, { max: 40 }); }
		}
		setTimeout(hatFaces, 400); /* the welcome moment after log-in draws its own face */
	}
	/* after the page's own scripts, which draw the face and write the headings when the page is ready */
	var booted = false;
	function boot() { if (booted) { return; } booted = true; setTimeout(function () { try { start(); } catch (e) { if (window.console) { console.warn('New Year look skipped', e); } } }, 0); }
	if (D.readyState === 'complete') { boot(); } else if (D.readyState === 'interactive') { D.addEventListener('DOMContentLoaded', boot); addEventListener('load', boot); } else { D.addEventListener('DOMContentLoaded', boot); }
})();
