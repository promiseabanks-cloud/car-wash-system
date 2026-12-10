/* 1904 Cafe: delivery pin + live Gokada price on the checkout (draft). */
(function () {
	'use strict';
	var box = document.querySelector('[data-gk]');
	if (!box || !window.L) return;
	var form = box.closest('form'), msg = box.querySelector('[data-gk-msg]');
	var latIn = box.querySelector('[data-gk-lat-in]'), lngIn = box.querySelector('[data-gk-lng-in]');
	var cafe = [parseFloat(box.getAttribute('data-gk-lat')) || 6.6, parseFloat(box.getAttribute('data-gk-lng')) || 3.33];
	var map = L.map(box.querySelector('[data-gk-map]'), { zoomControl: true, attributionControl: true }).setView(cafe, 14);
	L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19, attribution: '&copy; OpenStreetMap' }).addTo(map);
	var pin = null, timer = null, seq = 0;

	function renderForm() {
		var z = form.querySelector('[data-co-zone]'); // The basket script re-reads the fee on any change.
		if (z) z.dispatchEvent(new Event('change', { bubbles: true }));
	}
	function say(t, bad, kind) { msg.textContent = t; msg.classList.toggle('is-bad', !!bad); msg.classList.toggle('is-ok', kind === 'ok'); msg.classList.toggle('is-busy', kind === 'busy'); }
	function quote() {
		var my = ++seq;
		window.C1904GK.fee = 0; renderForm(); say('Checking the delivery price…', false, 'busy');
		var ll = pin.getLatLng(), phone = (form.querySelector('[name=phone]') || {}).value || '', addr = (form.querySelector('[name=address]') || {}).value || '';
		fetch(box.getAttribute('data-gk-endpoint'), {
			method: 'POST', headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({ lat: ll.lat, lng: ll.lng, phone: phone, address: addr })
		}).then(function (r) { return r.json(); }).then(function (j) {
			if (my !== seq) return;
			if (j && j.ok) {
				window.C1904GK.fee = j.fee; renderForm();
				say('Delivery to this spot: ₦' + j.fee.toLocaleString('en-NG') + '. The price is checked again when you order.', false, 'ok');
			} else {
				say((j && j.message) || 'We could not price that spot. Try moving the pin.', true);
			}
		}).catch(function () { if (my === seq) say('Could not reach the price check. Check your connection and move the pin again.', true); });
	}
	function place(latlng, zoom) {
		if (!pin) {
			pin = L.marker(latlng, { draggable: true }).addTo(map);
			pin.on('dragend', function () { set(); });
		} else pin.setLatLng(latlng);
		if (zoom) map.setView(latlng, zoom);
		set();
	}
	function set() {
		var ll = pin.getLatLng();
		latIn.value = ll.lat.toFixed(7); lngIn.value = ll.lng.toFixed(7);
		clearTimeout(timer); timer = setTimeout(quote, 350);
	}
	map.on('click', function (e) { place(e.latlng); });
	box.querySelector('[data-gk-locate]').addEventListener('click', function () {
		if (!navigator.geolocation) { say('Your phone would not share its location. Tap the map instead.', true); return; }
		say('Finding you…', false, 'busy');
		navigator.geolocation.getCurrentPosition(function (p) { place(L.latLng(p.coords.latitude, p.coords.longitude), 17); },
			function () { say('We could not get your location. Tap the map to drop the pin.', true); }, { enableHighAccuracy: true, timeout: 12000 });
	});
	// The map was built while hidden (pickup is the default), so size it when delivery is chosen.
	form.addEventListener('change', function () { setTimeout(function () { map.invalidateSize(); }, 60); });
	setTimeout(function () { map.invalidateSize(); }, 300);
})();
