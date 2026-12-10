/* 1904 Cafe: pinned delivery addresses. Map pin picker, automatic Gokada price, checkout address cards. */
(function () {
	'use strict';
	var C = window.C1904DL || {};
	var cache = {};
	var naira = function (n) { return '₦' + Number(n || 0).toLocaleString('en-NG'); };

	/* Delivery price for a pin. Cached per spot for this page; the server caches it for a few minutes too. */
	function price(lat, lng, phone, addr) {
		var key = Number(lat).toFixed(4) + ',' + Number(lng).toFixed(4);
		if (!cache[key]) {
			cache[key] = fetch(C.endpoint, { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ lat: lat, lng: lng, phone: phone || '', address: addr || '' }) })
				.then(function (r) { return r.json(); })
				.catch(function () { return { ok: false, message: 'Could not reach the price check. Check your connection.' }; })
				.then(function (j) { if (!(j && j.ok)) delete cache[key]; return j; });
		}
		return cache[key];
	}

	function whenReady(fn) { if (window.L) fn(); else window.addEventListener('load', function () { if (window.L) fn(); }); }

	/* ----- Pin pickers ----- */
	var TILES = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
	function initPin(box) {
		if (box.__dl) return; box.__dl = true;
		var form = box.closest('form'), msg = box.querySelector('[data-dl-msg]');
		var latIn = box.querySelector('[data-dl-lat]'), lngIn = box.querySelector('[data-dl-lng]');
		var withFee = box.hasAttribute('data-dl-fee');
		var cafe = [parseFloat(box.getAttribute('data-cafe-lat')) || 6.6, parseFloat(box.getAttribute('data-cafe-lng')) || 3.33];
		var map = L.map(box.querySelector('[data-dl-map]'), { zoomControl: true }).setView(cafe, 14), pin = null, seq = 0, timer = null;
		L.tileLayer(TILES, { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(map);
		L.circleMarker(cafe, { radius: 8, color: '#1B3A31', weight: 3, fillColor: '#5FD8AE', fillOpacity: 1 }).addTo(map).bindTooltip('1904 Cafe');
		function say(t, bad, kind) { msg.textContent = t; msg.classList.toggle('is-bad', !!bad); msg.classList.toggle('is-ok', kind === 'ok'); msg.classList.toggle('is-busy', kind === 'busy'); }
		function setFee(fee) {
			if (!withFee) return;
			window.C1904GK.fee = fee;
			box.dispatchEvent(new CustomEvent('dl:fee', { bubbles: true }));
		}
		function quote() {
			var my = ++seq, ll = pin.getLatLng();
			setFee(0); say('Checking the delivery price…', false, 'busy');
			var phone = form && form.querySelector('[name=phone]'), addr = form && form.querySelector('textarea[name=address]');
			price(ll.lat, ll.lng, phone ? phone.value : '', addr ? addr.value : '').then(function (j) {
				if (my !== seq) return;
				if (j && j.ok) { setFee(j.fee); say('Delivery to this spot: ' + naira(j.fee) + '. Checked again when you order.', false, 'ok'); }
				else say((j && j.message) || 'We could not price that spot. Try moving the pin.', true);
			});
		}
		function set() { var ll = pin.getLatLng(); latIn.value = ll.lat.toFixed(7); lngIn.value = ll.lng.toFixed(7); clearTimeout(timer); timer = setTimeout(quote, 350); }
		function place(ll, zoom) {
			if (!pin) { pin = L.marker(ll, { draggable: true }).addTo(map); pin.on('dragend', set); } else pin.setLatLng(ll);
			if (zoom) map.setView(ll, zoom);
			set();
		}
		map.on('click', function (e) { place(e.latlng); });
		box.querySelector('[data-dl-locate]').addEventListener('click', function () {
			if (!navigator.geolocation) { say('Your phone would not share its location. Tap the map instead.', true); return; }
			say('Finding you…', false, 'busy');
			navigator.geolocation.getCurrentPosition(function (p) { place(L.latLng(p.coords.latitude, p.coords.longitude), 17); },
				function () { say('We could not get your location. Tap the map to drop the pin.', true); }, { enableHighAccuracy: true, timeout: 12000 });
		});
		var a = parseFloat(latIn.value), b = parseFloat(lngIn.value);
		if (a && b) { var ll0 = L.latLng(a, b); pin = L.marker(ll0, { draggable: true }).addTo(map); pin.on('dragend', set); map.setView(ll0, 16); if (withFee) quote(); else price(a, b).then(function (j) { if (j && j.ok) say('Delivery to this spot: ' + naira(j.fee) + '.', false, 'ok'); }); }
		box.__dlQuote = function () { if (pin) quote(); };
		box.addEventListener('dl:show', function () { setTimeout(function () { map.invalidateSize(); }, 40); });
		if (form) form.addEventListener('change', function () { setTimeout(function () { map.invalidateSize(); }, 60); });
		setTimeout(function () { map.invalidateSize(); }, 300);
	}

	/* ----- Saved address cards (Me > Addresses) ----- */
	function initCards() {
		document.querySelectorAll('[data-dl-card]').forEach(function (c) {
			var out = c.querySelector('[data-dl-price]'); if (!out) return;
			price(c.getAttribute('data-lat'), c.getAttribute('data-lng')).then(function (j) {
				out.textContent = j && j.ok ? 'Delivery to here: ' + naira(j.fee) : 'Delivery price unavailable right now';
			});
		});
	}

	/* ----- Checkout ----- */
	function initCheckout(root) {
		var form = root.closest('form'), newBox = root.querySelector('[data-dl-new]');
		var newAddr = newBox.querySelector('textarea[name=address]'), pinBox = newBox.querySelector('[data-dl-pin]');
		var pinIn = pinBox ? pinBox.querySelectorAll('input[type=hidden]') : [];
		var sAddr = root.querySelector('[data-dl-saddr]'), sLat = root.querySelector('[data-dl-slat]'), sLng = root.querySelector('[data-dl-slng]');
		var radios = root.querySelectorAll('input[name=saved]');
		function render() {
			var f = form.querySelector('[name=fulfil]:checked') || form.querySelector('[name=fulfil][type=hidden]');
			if (f) f.dispatchEvent(new Event('change', { bubbles: true }));
		}
		function pick() {
			var r = root.querySelector('input[name=saved]:checked'), saved = r && r.value;
			if (radios.length) {
				newBox.hidden = !!saved; newAddr.disabled = !!saved;
				pinIn.forEach(function (i) { i.disabled = !!saved; });
				sAddr.disabled = sLat.disabled = sLng.disabled = !saved;
			}
			if (saved) {
				sAddr.value = r.getAttribute('data-address') || ''; sLat.value = r.getAttribute('data-lat') || ''; sLng.value = r.getAttribute('data-lng') || '';
				window.C1904GK.fee = 0; render();
				var phone = form.querySelector('[name=phone]');
				price(sLat.value, sLng.value, phone ? phone.value : '', sAddr.value).then(function (j) {
					if (r !== root.querySelector('input[name=saved]:checked')) return;
					window.C1904GK.fee = j && j.ok ? j.fee : 0; render();
				});
			} else {
				window.C1904GK.fee = 0; render();
				if (pinBox) { pinBox.dispatchEvent(new CustomEvent('dl:show')); if (pinIn[0] && pinIn[0].value && pinBox.__dlQuote) pinBox.__dlQuote(); }
			}
		}
		radios.forEach(function (r) { r.addEventListener('change', pick); });
		if (pinBox) pinBox.addEventListener('dl:fee', render);
		/* Show each saved address's price on its card. */
		root.querySelectorAll('input[name=saved][data-lat]').forEach(function (r) {
			var out = r.parentNode.querySelector('[data-dl-price]'); if (!out) return;
			price(r.getAttribute('data-lat'), r.getAttribute('data-lng')).then(function (j) { out.textContent = j && j.ok ? naira(j.fee) : 'No price'; });
		});
		var go = form.querySelector('[data-co-go]');
		form.addEventListener('submit', function (e) {
			var r = root.querySelector('input[name=saved]:checked'), del = form.querySelector('[name=fulfil]:checked');
			if (del && del.value !== 'DELIVERY') return;
			var hasPin = r && r.value ? !!sLat.value : !!(pinIn[0] && pinIn[0].value);
			if (!hasPin) { e.preventDefault(); e.stopImmediatePropagation(); var m = pinBox && pinBox.querySelector('[data-dl-msg]'); if (m) { m.textContent = 'Choose a saved address, or drop a pin for a new one.'; m.classList.add('is-bad'); } }
		}, true);
		pick();
	}

	function start() {
		document.querySelectorAll('[data-dl-pin]').forEach(initPin);
		initCards();
		var root = document.querySelector('[data-dl]'); if (root) initCheckout(root);
	}
	if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { whenReady(start); }); else whenReady(start);
})();
