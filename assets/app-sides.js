/* 1904 app, two sides: pop-in on scroll, menu chips that follow the page, the log-in headline reveal and the picker's tilt and colour wipe. No libraries. */
(function () {
	'use strict';
	var root = document.documentElement;
	var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
	var fine = window.matchMedia && matchMedia('(hover: hover) and (pointer: fine)').matches;

	/* Pop-in: cards and tiles rise in as they scroll into view. */
	var pops = document.querySelectorAll('.sd-pop');
	if (pops.length && !reduce && 'IntersectionObserver' in window) {
		root.classList.add('sd-anim');
		var io = new IntersectionObserver(function (es) {
			es.forEach(function (en) {
				if (en.isIntersecting) { en.target.classList.add('is-in'); io.unobserve(en.target); }
			});
		}, { rootMargin: '0px 0px -6% 0px', threshold: 0.08 });
		pops.forEach(function (el) { io.observe(el); });
	}

	/* Menu: the chip for the section on screen lights up and slides into view. */
	var bar = document.querySelector('[data-menu-cats]');
	if (bar) {
		var chips = Array.prototype.slice.call(bar.querySelectorAll('a'));
		var secs = Array.prototype.slice.call(document.querySelectorAll('[data-menu-sec]'));
		var lock = 0;
		var setOn = function (id) {
			chips.forEach(function (a) {
				var on = a.getAttribute('href') === '#' + id;
				a.classList.toggle('is-on', on);
				if (on) {
					var x = a.offsetLeft - (bar.clientWidth - a.offsetWidth) / 2;
					bar.scrollTo({ left: Math.max(0, x), behavior: reduce ? 'auto' : 'smooth' });
				}
			});
		};
		chips.forEach(function (a) {
			a.addEventListener('click', function (e) {
				var t = document.getElementById(a.getAttribute('href').slice(1));
				if (!t) return;
				e.preventDefault();
				lock = Date.now() + 900;
				setOn(t.id);
				t.scrollIntoView({ behavior: reduce ? 'auto' : 'smooth', block: 'start' });
				if (history.replaceState) history.replaceState(null, '', '#' + t.id);
			});
		});
		var spy = function () {
			if (Date.now() < lock) return;
			var line = bar.getBoundingClientRect().bottom + 40, cur = secs[0];
			secs.forEach(function (s) { if (s.getBoundingClientRect().top <= line) cur = s; });
			if (cur) {
				var on = bar.querySelector('a.is-on');
				if (!on || on.getAttribute('href') !== '#' + cur.id) setOn(cur.id);
			}
		};
		var tick = false;
		window.addEventListener('scroll', function () {
			if (tick) return;
			tick = true;
			requestAnimationFrame(function () { tick = false; spy(); });
		}, { passive: true });
		/* Arriving at #c12 or #i34 from the cafe home: land there, below the sticky chips. */
		if (location.hash.length > 1) {
			var t0 = document.getElementById(location.hash.slice(1));
			if (t0) {
				setTimeout(function () {
					var sec = t0.closest('[data-menu-sec]');
					if (sec) setOn(sec.id);
					t0.scrollIntoView({ block: 'center' });
					t0.classList.add('is-in');
				}, 60);
			}
		}
	}

	/* Log in: the headline rises in word by word. */
	var h1 = document.querySelector('.sd-welcome .ui-welcome__hero h1');
	if (h1 && !reduce && !h1.querySelector('.sd-w')) {
		var words = h1.textContent.trim().split(/\s+/);
		h1.textContent = '';
		words.forEach(function (w, i) {
			var outer = document.createElement('span'), inner = document.createElement('span');
			outer.className = 'sd-w';
			inner.style.setProperty('--i', i);
			inner.textContent = w;
			outer.appendChild(inner);
			h1.appendChild(outer);
			if (i < words.length - 1) h1.appendChild(document.createTextNode(' '));
		});
		h1.setAttribute('aria-label', words.join(' '));
	}

	/* Picker: doors lean toward the pointer, then a wipe in the side's colour carries you in. */
	document.querySelectorAll('.sd-door').forEach(function (door) {
		if (fine && !reduce) {
			door.addEventListener('pointermove', function (e) {
				var r = door.getBoundingClientRect();
				var px = (e.clientX - r.left) / r.width, py = (e.clientY - r.top) / r.height;
				door.classList.add('is-tilt');
				door.style.setProperty('--ry', ((px - 0.5) * 7).toFixed(2) + 'deg');
				door.style.setProperty('--rx', ((0.5 - py) * 6).toFixed(2) + 'deg');
				door.style.setProperty('--mx', (px * 100).toFixed(1) + '%');
				door.style.setProperty('--my', (py * 100).toFixed(1) + '%');
			});
			door.addEventListener('pointerleave', function () {
				door.classList.remove('is-tilt');
				door.style.setProperty('--rx', '0deg');
				door.style.setProperty('--ry', '0deg');
			});
		}
		door.addEventListener('click', function (e) {
			if (reduce || e.metaKey || e.ctrlKey || e.shiftKey || e.button) return;
			e.preventDefault();
			var href = door.href;
			var w = document.createElement('div');
			w.className = 'sd-wipe sd-wipe--' + (door.classList.contains('sd-door--cafe') ? 'cafe' : 'carwash');
			w.style.setProperty('--x', (e.clientX || innerWidth / 2) + 'px');
			w.style.setProperty('--y', (e.clientY || innerHeight / 2) + 'px');
			document.body.appendChild(w);
			void w.offsetWidth; // Start the wipe from nothing.
			w.classList.add('is-on');
			var gone = false, go = function () { if (!gone) { gone = true; location.href = href; } };
			w.addEventListener('transitionend', go);
			setTimeout(go, 750);
		});
	});
	/* Coming back with the browser's Back button: clear any leftover wipe. */
	window.addEventListener('pageshow', function () {
		document.querySelectorAll('.sd-wipe').forEach(function (w) { w.remove(); });
	});
})();

/* Desktop cafe banner: keep the clock ticking. */
(function () {
	var c = document.querySelector('[data-cf-clock]');
	if (!c) { return; }
	var tick = function () {
		try {
			c.textContent = new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', hour12: false, timeZone: 'Africa/Lagos' }).format(new Date());
		} catch (e) {}
	};
	tick();
	setInterval(tick, 15000);
})();
