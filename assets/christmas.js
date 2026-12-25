/* 1904 Christmas look: snow, string lights, hats, a tree and a small night scene. See includes/modules/christmas.php.
   Decoration only. It stops drawing when the tab is hidden, and holds still for people who ask for less motion. */
(function () {
	'use strict';
	var C = window.C1904XM;
	if (!C || (C.until && Date.now() > Date.parse(C.until))) { return; }
	var D = document, B = D.body;
	var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
	var phone = innerWidth < 900;
	var $ = function (s, r) { return (r || D).querySelector(s); };
	var HELLO = { christmas: 'Merry Christmas', season: 'Happy holidays', newyear: 'Happy New Year' }[C.phase] || 'Merry Christmas';
	D.documentElement.classList.add('xm');

	function el(cls, html) { var e = D.createElement('i'); e.className = cls; e.setAttribute('aria-hidden', 'true'); if (html) { e.innerHTML = html; } return e; }

	/* ---------- snow, with a few soap bubbles because this is a car wash ---------- */
	function snow(host, o) {
		o = o || {};
		var cv = D.createElement('canvas'); cv.className = 'xm-snow'; cv.setAttribute('aria-hidden', 'true');
		host.insertBefore(cv, o.before || null);
		var g = cv.getContext('2d'), w = 0, h = 0, P = [], seen = true, raf = 0, last = 0;
		if (!g) { return; }
		function size() {
			var r = cv.getBoundingClientRect(), k = Math.min(devicePixelRatio || 1, 1.5);
			w = r.width; h = r.height; cv.width = w * k; cv.height = h * k; g.setTransform(k, 0, 0, k, 0, 0);
			var n = Math.min(o.max || 80, Math.round(w * h / 13000));
			while (P.length < n) { P.push({ x: Math.random() * w, y: Math.random() * h, r: 0.8 + Math.pow(Math.random(), 2) * 3, s: Math.random() * 6.3, b: P.length % 11 === 5 }); }
			P.length = n; draw();
		}
		function draw() {
			g.clearRect(0, 0, w, h);
			P.forEach(function (p) {
				var x = p.x + Math.sin(p.s) * 12;
				g.beginPath(); g.arc(x, p.y, p.b ? p.r + 5 : p.r, 0, 6.3);
				if (p.b) { g.strokeStyle = 'rgba(190,210,255,.45)'; g.lineWidth = 1.2; g.stroke(); g.beginPath(); g.arc(x - 2, p.y - 2, 1.4, 0, 6.3); g.fillStyle = 'rgba(255,255,255,.6)'; g.fill(); }
				else { g.fillStyle = 'rgba(255,255,255,' + (0.3 + p.r * 0.17) + ')'; g.fill(); }
			});
		}
		function step(t) {
			raf = requestAnimationFrame(step);
			if (t - last < 33) { return; }
			var d = Math.min(t - last, 60) / 1000; last = t;
			P.forEach(function (p) {
				p.s += d * 0.7; p.y += (p.b ? -16 : 16 + p.r * 13) * d;
				if (p.y > h + 8) { p.y = -8; p.x = Math.random() * w; }
				if (p.y < -12) { p.y = h + 8; p.x = Math.random() * w; }
			});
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
		var box = el('xm-lights' + (o.still ? ' is-still' : '')), was = 0;
		host.appendChild(box);
		function make() {
			var w = box.clientWidth; if (!w || Math.abs(w - was) < 2) { return; } was = w;
			var span = o.span || 190, sag = o.sag || 16, z = o.size || 1, n = Math.max(1, Math.round(w / span)), sw = w / n, per = o.per || 6, s = '', grp = ['', ''], k = 0;
			for (var i = 0; i < n; i++) {
				var x0 = i * sw; s += (i ? '' : 'M0 0') + 'Q' + (x0 + sw / 2) + ' ' + sag * 2 + ' ' + (x0 + sw) + ' 0';
				for (var j = 0; j < per; j++, k++) {
					var t = (j + 0.5) / per, x = x0 + sw * t, y = 4 * sag * t * (1 - t);
					grp[k % 2] += '<g transform="translate(' + x.toFixed(1) + ' ' + y.toFixed(1) + ') scale(' + z + ')">' + (o.halo ? '<circle class="xm-halo xm-c' + k % 4 + '" cy="8" r="13"/>' : '') + '<rect class="xm-cap0" x="-2" y="-1" width="4" height="4" rx="1"/><path class="xm-c' + k % 4 + '" d="M-3.4 6.6C-3.4 4 -2 3 0 3S3.4 4 3.4 6.6 1.4 12.4 0 13.4C-1.4 12.4 -3.4 9.2 -3.4 6.6Z"/></g>';
				}
			}
			box.innerHTML = '<svg width="' + w + '" height="40"><path class="xm-wire" d="' + s + '"/><g class="xm-tw">' + grp[0] + '</g><g class="xm-tw xm-tw--b">' + grp[1] + '</g></svg>';
		}
		make(); addEventListener('resize', make);
		return box;
	}

	/* ---------- Santa hat ---------- */
	function hatArt(id) {
		return '<defs><linearGradient id="' + id + 'r" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#FF6A5E"/><stop offset=".5" stop-color="#DB3434"/><stop offset="1" stop-color="#9E1B25"/></linearGradient>' +
			'<radialGradient id="' + id + 'w" cx="40%" cy="30%" r="75%"><stop offset="0" stop-color="#fff"/><stop offset=".7" stop-color="#F1F3FA"/><stop offset="1" stop-color="#C9D0E4"/></radialGradient></defs>' +
			'<path d="M-50 2C-44 -44 -14 -82 28 -72 62 -64 80 -36 84 -4 70 -24 58 -26 51 2Z" fill="url(#' + id + 'r)"/>' +
			'<path d="M30 -46C44 -44 54 -34 56 -18" fill="none" stroke="#8E1620" stroke-width="3" stroke-linecap="round" opacity=".45"/>' +
			'<g class="xm-pom"><circle cx="84" cy="2" r="14" fill="url(#' + id + 'w)"/></g>' +
			'<g fill="url(#' + id + 'w)">' + [[-52, 7, 13], [-36, 2, 14], [-18, -1, 14.5], [0, -2, 15], [18, -1, 14.5], [36, 2, 14], [52, 7, 13]].map(function (c) { return '<circle cx="' + c[0] + '" cy="' + c[1] + '" r="' + c[2] + '"/>'; }).join('') + '</g>';
	}
	/* a hat on a round logo picture, kept in place if the logo changes size */
	var hats = 0;
	function hatOn(img, k) {
		k = k || 1; /* k: hat size against the logo */
		if (!img || !img.parentNode) { return; }
		var h = el('xm-hat', '<svg viewBox="-68 -84 170 106">' + hatArt('xmh' + (++hats)) + '</svg>');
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
			if ($('.xm-face-hat', b)) { return; }
			var g = D.createElementNS('http://www.w3.org/2000/svg', 'g'); g.setAttribute('class', 'xm-face-hat');
			b.appendChild(g); g.innerHTML = '<g transform="translate(96 44) rotate(-9) scale(1.12)">' + hatArt('xmf' + i) + '</g>';
		});
	}

	/* ---------- the tree ---------- */
	var BAUBLES = [[100, 72, 0], [82, 100, 1], [118, 112, 2], [92, 136, 3], [66, 152, 0], [128, 158, 1], [104, 176, 2], [54, 204, 3], [84, 212, 1], [122, 206, 0], [150, 214, 2], [38, 246, 1], [72, 250, 2], [106, 248, 3], [138, 252, 0], [166, 246, 1]];
	function tree() {
		var tier = function (y, w, h, c, s) { return '<path d="M100 ' + (y - h) + 'C' + (100 + w * .3) + ' ' + (y - h * .5) + ' ' + (100 + w * .7) + ' ' + (y - h * .12) + ' ' + (100 + w) + ' ' + y + 'Q' + (100 + w * .5) + ' ' + (y + 15) + ' 100 ' + (y + 15) + 'T' + (100 - w) + ' ' + y + 'C' + (100 - w * .7) + ' ' + (y - h * .12) + ' ' + (100 - w * .3) + ' ' + (y - h * .5) + ' 100 ' + (y - h) + 'Z" fill="' + c + '"/><path d="M' + (100 - w) + ' ' + y + 'C' + (100 - w * .8) + ' ' + (y - h * .1) + ' ' + (100 - w * .62) + ' ' + (y - h * .26) + ' ' + (100 - w * .5) + ' ' + (y - h * .4) + 'Q' + (100 - w * .42) + ' ' + (y - h * .1) + ' ' + (100 - w) + ' ' + y + 'Z" fill="#E8EEFC" opacity="' + s + '"/>'; };
		return el('xm-tree', '<svg viewBox="0 0 200 300" preserveAspectRatio="xMidYMax meet"><ellipse cx="100" cy="290" rx="84" ry="9" fill="#0A1230" opacity=".55"/><rect x="88" y="256" width="24" height="34" rx="4" fill="#5B3A29"/>' +
			tier(258, 90, 104, '#1E5B48', .85) + tier(212, 72, 96, '#256B55', .85) + tier(164, 55, 86, '#2D7C63', .85) + tier(116, 38, 74, '#358D71', .85) +
			BAUBLES.map(function (b) { return '<g class="xm-bauble"><circle class="xm-halo xm-c' + b[2] + '" cx="' + b[0] + '" cy="' + b[1] + '" r="12"/><circle class="xm-c' + b[2] + '" cx="' + b[0] + '" cy="' + b[1] + '" r="5.4"/><circle cx="' + (b[0] - 1.8) + '" cy="' + (b[1] - 2) + '" r="1.5" fill="#fff" opacity=".8"/></g>'; }).join('') +
			'<circle class="xm-star-ray" cx="100" cy="36" r="34" fill="#FFC531"/><path class="xm-star" d="M100 14l6.6 14.2 15.4 1.9-11.4 10.6 3 15.3L100 48.4 86.400 56l3-15.300L78 30.100l15.400-1.900Z"/></svg>');
	}
	/* one more light for every character typed; the star comes on when the password looks long enough */
	function wire(t, inputs) {
		var b = [].slice.call(t.querySelectorAll('.xm-bauble')), order = b.map(function (_, i) { return (i * 7) % b.length; });
		function set(n) { order.forEach(function (o, i) { b[o].classList.toggle('is-lit', i < n); }); t.classList.toggle('is-full', n >= b.length); }
		set(6);
		inputs.forEach(function (p) { p.addEventListener('input', function () { var n = p.value.length; set(n >= 8 ? b.length : Math.max(6, 6 + n)); }); });
		var f = inputs[0] && inputs[0].form; if (f) { f.addEventListener('submit', function () { set(b.length); }); }
	}

	/* ---------- the night scene: snowy ground, the car wash, the cafe and a car bringing a tree home ---------- */
	function scene(warm) {
		var back = warm ? '#251F2A' : '#131F48', mid = warm ? '#332B36' : '#1B2A5C', front = warm ? '#453B45' : '#26386F', rim = warm ? '#7A6B78' : '#5470C4';
		return el('xm-scene', '<svg viewBox="0 0 1440 340" preserveAspectRatio="xMidYMax slice">' +
			'<path d="M0 200Q220 120 470 190T940 176T1440 150V340H0Z" fill="' + back + '"/>' +
			/* the wash */
			'<g class="xm-wash"><g transform="translate(1010 132)"><path d="M0 116V34Q0 18 16 18H204Q220 18 220 34V116Z" fill="#0E1838"/><path d="M42 116V74Q42 46 72 46H148Q178 46 178 74V116Z" fill="#FFC531" opacity=".85"/><path d="M58 116V80Q58 60 80 60H140Q162 60 162 80V116Z" fill="#FFE39A"/>' +
			'<path d="M-6 26Q-4 6 18 8Q110 -4 202 8Q224 6 226 26Q200 34 186 25Q160 38 138 26Q108 38 84 26Q56 38 36 26Q14 36 -6 26Z" fill="#E8EEFC"/>' +
			'<text x="110" y="42" text-anchor="middle" font-family="sans-serif" font-weight="800" font-size="13" letter-spacing="3" fill="#fff">1904</text></g></g>' +
			/* the cafe */
			'<g class="xm-cafe"><g transform="translate(1290 118)"><path d="M0 92V28H128V92Z" fill="#0E1838"/><path d="M16 46H56V74H16Z" fill="#FFC531"/><path d="M36 46V74M16 60H56" stroke="#0E1838" stroke-width="3"/><path d="M80 92V50Q80 42 88 42H104Q112 42 112 50V92Z" fill="#2F6A58"/><circle cx="96" cy="60" r="7" fill="none" stroke="#FF6B57" stroke-width="3"/>' +
			'<path d="M-12 32Q8 -8 64 -10Q120 -8 140 32Q122 40 106 31Q84 42 62 31Q38 42 20 31Q2 40 -12 32Z" fill="#E8EEFC"/><path class="xm-steam" d="M58 -20q-8 -10 0 -20t0 -20"/><path class="xm-steam" d="M74 -18q-8 -10 0 -20t0 -20"/></g></g>' +
			'<path d="M0 246Q260 196 560 240T1100 236T1440 214V340H0Z" fill="' + mid + '"/>' +
			/* the car */
			'<g class="xm-car"><g transform="translate(0 214)"><path d="M28 -14L112 -20 118 -8 30 -4Z" fill="#256B55"/><path d="M26 -10Q8 -16 -4 -9Q8 -2 26 -8Z" fill="#5B3A29"/><path d="M8 26Q8 10 26 8L42 -6Q46 -10 54 -10H94Q102 -10 108 -4L122 10Q146 12 148 26V34H8Z" fill="#2E5BE6"/><path d="M46 8L56 -4H72V8ZM78 8V-4H94Q98 -4 101 -1L110 8Z" fill="#FFE39A"/><path d="M148 22L260 40 148 34Z" fill="#FFE39A" opacity=".16"/>' +
			[38, 118].map(function (x) { return '<g transform="translate(' + x + ' 35)"><g class="xm-wheel"><circle r="11" fill="#070B18"/><circle r="5" fill="#C8D2F0"/><path d="M0 -10V10M-10 0H10" stroke="#070B18" stroke-width="2"/></g></g>'; }).join('') + '</g></g>' +
			'<path d="M0 282Q300 236 700 272T1440 262V340H0Z" fill="' + front + '"/><path d="M0 282Q300 236 700 272T1440 262" fill="none" stroke="' + rim + '" stroke-width="2" opacity=".7"/></svg>');
	}

	/* snow lying along an edge */
	function cap(host, colour, h) {
		var c = el('xm-cap'), was = 0;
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
			t.querySelectorAll('.xm-bauble').forEach(function (b) { b.classList.add('is-lit'); }); t.classList.add('is-full');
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
			var foot = $('.cd-foot span'); if (foot) { foot.insertAdjacentHTML('afterbegin', '<b class="xm-cdmsg" style="font:inherit;font-weight:700">' + HELLO + '</b> · '); }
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
	function boot() { if (booted) { return; } booted = true; setTimeout(function () { try { start(); } catch (e) { if (window.console) { console.warn('Christmas look skipped', e); } } }, 0); }
	if (D.readyState === 'complete') { boot(); } else if (D.readyState === 'interactive') { D.addEventListener('DOMContentLoaded', boot); addEventListener('load', boot); } else { D.addEventListener('DOMContentLoaded', boot); }
})();
