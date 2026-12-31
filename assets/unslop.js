/* Liquid Glass lens (phones): bends what scrolls behind the rim of the navigation bar, the way thick glass does.
   Chromium only (backdrop-filter takes an SVG filter there). Everywhere else the frosted glass in unslop.css stays. */
(function () {
	var bar = document.querySelector('.ui-app>.ui-tabbar,.cx-tabs'), q = function (s) { return window.matchMedia && matchMedia(s).matches; };
	if (!bar || !navigator.userAgentData || (navigator.deviceMemory && navigator.deviceMemory < 3)) { return; }
	var NS = 'http://www.w3.org/2000/svg', svg, img, last = '';
	function map(w, h, r, rim) {
		var c = document.createElement('canvas'), x = c.getContext('2d'), d, i = 0, px, py;
		c.width = w; c.height = h; d = x.createImageData(w, h);
		for (py = 0; py < h; py++) {
			for (px = 0; px < w; px++, i += 4) {
				var ax = px + 0.5 - w / 2, ay = py + 0.5 - h / 2, ox = Math.max(Math.abs(ax) - (w / 2 - r), 0), oy = Math.max(Math.abs(ay) - (h / 2 - r), 0),
					l = Math.sqrt(ox * ox + oy * oy) || 1, t = Math.min(Math.max(1 - (r - l) / rim, 0), 1), k = t * t * 127;
				d.data[i] = 128 - Math.sign(ax) * (ox / l) * k; d.data[i + 1] = 128 - Math.sign(ay) * (oy / l) * k; d.data[i + 2] = 128; d.data[i + 3] = 255;
			}
		}
		x.putImageData(d, 0, 0);
		return c.toDataURL();
	}
	function draw() {
		var w = bar.offsetWidth, h = bar.offsetHeight, on = w && h && innerWidth < 900 && !q('(prefers-reduced-transparency:reduce)');
		document.documentElement.classList.toggle('has-lens', !!on);
		if (!on || last === w + 'x' + h) { return; }
		last = w + 'x' + h;
		if (!svg) {
			svg = document.createElementNS(NS, 'svg');
			svg.setAttribute('aria-hidden', 'true'); svg.setAttribute('style', 'position:absolute;width:0;height:0');
			svg.innerHTML = '<filter id="c1904-lens" color-interpolation-filters="sRGB" filterUnits="userSpaceOnUse" primitiveUnits="userSpaceOnUse"><feImage preserveAspectRatio="none" result="m"/><feDisplacementMap in="SourceGraphic" in2="m" scale="34" xChannelSelector="R" yChannelSelector="G"/></filter>';
			document.body.appendChild(svg); img = svg.querySelector('feImage');
		}
		[svg.firstChild, img].forEach(function (e) { e.setAttribute('x', 0); e.setAttribute('y', 0); e.setAttribute('width', w); e.setAttribute('height', h); });
		img.setAttribute('href', map(w, h, Math.min(h / 2, 32), 18));
	}
	draw(); addEventListener('resize', draw);
})();
