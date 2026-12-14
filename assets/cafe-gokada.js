/* 1904 Cafe: Gokada maps. Checkout pin + live price, and the dashboard's test lab map. */
(function () {
	'use strict';
	var TILES = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
	function baseMap(el, at, zoom) {
		var m = L.map(el, { zoomControl: true }).setView(at, zoom);
		L.tileLayer(TILES, { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(m);
		return m;
	}
	function cafeMark(m, at) {
		L.circleMarker(at, { radius: 8, color: '#1B3A31', weight: 3, fillColor: '#5FD8AE', fillOpacity: 1 }).addTo(m).bindTooltip('1904 Cafe');
	}

	/* ----- Checkout ----- */
	var box = window.L && document.querySelector('[data-gk]');
	if (box) (function () {
		var form = box.closest('form'), msg = box.querySelector('[data-gk-msg]');
		var latIn = box.querySelector('[data-gk-lat-in]'), lngIn = box.querySelector('[data-gk-lng-in]');
		var cafe = [parseFloat(box.getAttribute('data-gk-lat')) || 6.6, parseFloat(box.getAttribute('data-gk-lng')) || 3.33];
		var map = baseMap(box.querySelector('[data-gk-map]'), cafe, 14), pin = null, timer = null, seq = 0;
		cafeMark(map, cafe);
		function renderForm() { var z = form.querySelector('[data-co-zone]'); if (z) z.dispatchEvent(new Event('change', { bubbles: true })); }
		function say(t, bad, kind) { msg.textContent = t; msg.classList.toggle('is-bad', !!bad); msg.classList.toggle('is-ok', kind === 'ok'); msg.classList.toggle('is-busy', kind === 'busy'); }
		function quote() {
			var my = ++seq;
			window.C1904GK.fee = 0; renderForm(); say('Checking the delivery price…', false, 'busy');
			var ll = pin.getLatLng(), phone = (form.querySelector('[name=phone]') || {}).value || '', addr = (form.querySelector('[name=address]') || {}).value || '';
			fetch(box.getAttribute('data-gk-endpoint'), { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ lat: ll.lat, lng: ll.lng, phone: phone, address: addr }) })
				.then(function (r) { return r.json(); }).then(function (j) {
					if (my !== seq) return;
					if (j && j.ok) { window.C1904GK.fee = j.fee; renderForm(); say('Delivery to this spot: ₦' + j.fee.toLocaleString('en-NG') + '. Checked again when you order.', false, 'ok'); }
					else say((j && j.message) || 'We could not price that spot. Try moving the pin.', true);
				}).catch(function () { if (my === seq) say('Could not reach the price check. Check your connection and move the pin again.', true); });
		}
		function set() { var ll = pin.getLatLng(); latIn.value = ll.lat.toFixed(7); lngIn.value = ll.lng.toFixed(7); clearTimeout(timer); timer = setTimeout(quote, 350); }
		function place(ll, zoom) {
			if (!pin) { pin = L.marker(ll, { draggable: true }).addTo(map); pin.on('dragend', set); } else pin.setLatLng(ll);
			if (zoom) map.setView(ll, zoom);
			set();
		}
		map.on('click', function (e) { place(e.latlng); });
		box.querySelector('[data-gk-locate]').addEventListener('click', function () {
			if (!navigator.geolocation) { say('Your phone would not share its location. Tap the map instead.', true); return; }
			say('Finding you…', false, 'busy');
			navigator.geolocation.getCurrentPosition(function (p) { place(L.latLng(p.coords.latitude, p.coords.longitude), 17); },
				function () { say('We could not get your location. Tap the map to drop the pin.', true); }, { enableHighAccuracy: true, timeout: 12000 });
		});
		form.addEventListener('change', function () { setTimeout(function () { map.invalidateSize(); }, 60); });
		setTimeout(function () { map.invalidateSize(); }, 300);
	})();

	/* ----- Dashboard test lab ----- */
	var lab = window.L && document.querySelector('[data-gk-lab]');
	if (lab) (function () {
		var cafe = [parseFloat(lab.getAttribute('data-gk-lat')) || 6.6, parseFloat(lab.getAttribute('data-gk-lng')) || 3.33];
		var la = lab.querySelector('[data-gk-lab-lat]'), lo = lab.querySelector('[data-gk-lab-lng]');
		var map = baseMap(lab.querySelector('[data-gk-labmap]'), cafe, 13), pin = null;
		cafeMark(map, cafe);
		function put(ll) {
			if (!pin) { pin = L.marker(ll, { draggable: true }).addTo(map); pin.on('dragend', function () { put(pin.getLatLng()); }); } else pin.setLatLng(ll);
			la.value = ll.lat.toFixed(7); lo.value = ll.lng.toFixed(7);
		}
		if (la.value && lo.value) { put(L.latLng(parseFloat(la.value), parseFloat(lo.value))); map.setView(pin.getLatLng(), 14); }
		map.on('click', function (e) { put(e.latlng); });
		[la, lo].forEach(function (i) { i.addEventListener('change', function () { var a = parseFloat(la.value), b = parseFloat(lo.value); if (a && b) { put(L.latLng(a, b)); map.panTo([a, b]); } }); });
	})();
	document.querySelectorAll('[data-gk-needpin]').forEach(function (b) {
		b.closest('form').addEventListener('submit', function (e) { var f = this; if (!f.querySelector('[name=lat]').value) { e.preventDefault(); e.stopImmediatePropagation(); alertBox(f); } }, true);
	});
	function alertBox(f) { var s = f.querySelector('.gk-help'); if (s) { s.textContent = 'Price a spot in step 2 first, then book.'; s.classList.add('is-bad'); } }

	/* Count-up on the wallet number (slow, calm). */
	document.querySelectorAll('[data-gk-count]').forEach(function (el) {
		var to = parseInt(el.getAttribute('data-gk-count'), 10) || 0, t0 = null, d = 900;
		if (to <= 0 || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
		function f(t) { if (!t0) t0 = t; var k = Math.min(1, (t - t0) / d), e = 1 - Math.pow(1 - k, 3); el.textContent = '₦' + Math.round(to * e).toLocaleString('en-NG'); if (k < 1) requestAnimationFrame(f); }
		requestAnimationFrame(f);
	});
})();
