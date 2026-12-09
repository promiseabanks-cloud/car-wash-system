/* 1904 Clock: pick your name, take a live selfie anywhere in the facility. Installable app. */
(function () {
	var cfg = window.C1904CLOCK || {};
	var root = document.querySelector('[data-clock]');
	if (!root) return;
	var stream = null, state = {};
	var KEY = 'c1904-clock-last', DEV = 'c1904-clock-device';

	function device() {
		var d = localStorage.getItem(DEV);
		if (!d) { d = (crypto.randomUUID ? crypto.randomUUID() : String(Math.random()).slice(2) + Date.now()); localStorage.setItem(DEV, d); }
		return d;
	}
	function esc(s) { return String(s).replace(/[&<>"']/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]; }); }
	function api(path, opts) {
		return fetch(cfg.rest + path, Object.assign({ credentials: 'omit' }, opts || {})).then(function (r) {
			return r.json().then(function (j) { if (!r.ok) { throw new Error(j && j.message ? j.message : 'Something went wrong. Try again.'); } return j; });
		});
	}
	function stop() { if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; } }
	function icon(p) { return '<svg class="ui-i" viewBox="0 0 24 24" aria-hidden="true">' + p + '</svg>'; }
	var PIN = icon('<path d="M12 21s6-5.6 6-10.5A6 6 0 0 0 6 10.5C6 15.4 12 21 12 21z"/><circle cx="12" cy="10.5" r="2.2"/>');
	var CHECK = icon('<path d="m5 12.5 4.5 4.5L19 7.5"/>');
	var deferredInstall = null;
	var standalone = function () { return (window.matchMedia && matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone === true; };
	window.addEventListener('beforeinstallprompt', function (e) { e.preventDefault(); deferredInstall = e; paintInstall(); });
	window.addEventListener('appinstalled', function () { deferredInstall = null; paintInstall(); });
	function paintInstall() {
		var box = root.querySelector('[data-install]'); if (!box) return;
		if (standalone()) { box.innerHTML = ''; return; }
		var ua = navigator.userAgent || '', ios = /iPhone|iPad|iPod/.test(ua);
		if (deferredInstall) {
			box.innerHTML = '<section class="ui-card ck-card ck-install"><b>Install the 1904 Clock app</b><p class="ui-fine" style="margin:0">Put it on your home screen so you can open it like any other app.</p><button class="ui-btn ui-btn--block ui-btn--ghost" data-install-btn>Install app</button></section>';
			box.querySelector('[data-install-btn]').onclick = function () { var d = deferredInstall; deferredInstall = null; d.prompt(); d.userChoice.then(paintInstall, paintInstall); };
		} else {
			box.innerHTML = '<section class="ui-card ck-card ck-install"><b>Install the 1904 Clock app</b><p class="ui-fine" style="margin:0">' + (ios ? 'In Safari, tap the Share button, then <b>Add to Home Screen</b>.' : 'In Chrome, tap the menu (three dots), then <b>Install app</b> or <b>Add to Home screen</b>.') + '</p></section>';
		}
	}
	function inAppBrowser() { return /FBAN|FBAV|Instagram|WhatsApp|Line\/|MicroMessenger|Snapchat|TikTok|GSA\//i.test(navigator.userAgent || ''); }
	function err(m) { return m ? '<div class="ck-err" role="alert">' + esc(m) + '</div>' : ''; }

	function home(msg, forceList) {
		stop();
		root.innerHTML = '<p class="ui-fine">Loading…</p>';
		api('people').then(function (d) {
			var last = parseInt(localStorage.getItem(KEY) || '0', 10);
			var me = d.people.filter(function (p) { return p.id === last; })[0];
			if (me && me.state === 'in' && !forceList) { quick(me, msg); return; }
			if (!d.people.length) { root.innerHTML = '<section class="ui-card ck-card">' + err('No one is on the list yet. Ask HR to add you.') + '</section>'; return; }
			var opts = '<option value="">Pick your name</option>' + d.people.map(function (p) {
				return '<option value="' + p.id + '" data-state="' + p.state + '"' + (p.id === last ? ' selected' : '') + '>' + esc(p.name) + (p.job ? ', ' + esc(p.job) : '') + '</option>';
			}).join('');
			root.innerHTML = '<div class="ck-time"><b data-now></b><small data-date></small></div><section class="ui-card ck-card">' + err(msg) +
				'<div class="ck-state"><span class="ck-dot" data-dot></span><span data-status>Pick your name to begin</span></div>' +
				'<label class="ui-field"><span>Who are you?</span><select data-person>' + opts + '</select></label>' +
				'<button class="ui-btn ui-btn--block" data-go disabled>Clock in</button>' +
				'<p class="ui-fine">You will take a quick live selfie, anywhere in the facility.</p></section><div data-install></div>';
			var sel = root.querySelector('[data-person]'), go = root.querySelector('[data-go]');
			function tick() { var n = new Date(), e = root.querySelector('[data-now]'); if (!e) return; e.textContent = n.toLocaleTimeString('en-NG', { hour: 'numeric', minute: '2-digit', hour12: true }); root.querySelector('[data-date]').textContent = n.toLocaleDateString('en-NG', { weekday: 'long', day: 'numeric', month: 'long' }); }
			tick(); clearInterval(window.__ckt); window.__ckt = setInterval(tick, 20000);
			function upd() {
				var o = sel.options[sel.selectedIndex], st = o && o.dataset.state;
				go.disabled = !sel.value;
				go.textContent = st === 'in' ? 'Clock out' : 'Clock in';
				root.querySelector('[data-status]').textContent = !sel.value ? 'Pick your name to begin' : (st === 'in' ? 'You are clocked in' : 'You are not clocked in');
				root.querySelector('[data-dot]').className = 'ck-dot' + (st === 'in' ? ' is-in' : '');
			}
			sel.addEventListener('change', upd); upd(); paintInstall();
			go.addEventListener('click', function () {
				go.disabled = true; go.textContent = 'One moment…';
				api('start', { method: 'POST', body: (function () { var f = new FormData(); f.append('person_id', sel.value); return f; })() })
					.then(function (s) { localStorage.setItem(KEY, sel.value); state = s; spot(); })
					.catch(function (e) { home(e.message); });
			});
		}).catch(function (e) { root.innerHTML = '<section class="ui-card ck-card">' + err(e.message) + '<button class="ui-btn ui-btn--block" data-retry>Try again</button></section>'; var b = root.querySelector('[data-retry]'); if (b) b.onclick = function () { home(); }; });
	}

	function begin(id, btn, again) {
		btn.disabled = true; btn.textContent = 'One moment…';
		var f = new FormData(); f.append('person_id', id);
		api('start', { method: 'POST', body: f })
			.then(function (s) { localStorage.setItem(KEY, id); state = s; spot(); })
			.catch(function (e) { home(e.message, again); });
	}

	/* This phone remembers who clocked in, so coming back is one tap to clock out. */
	function quick(me, msg) {
		root.innerHTML = '<div class="ck-time"><b data-now></b><small data-date></small></div><section class="ui-card ck-card">' + err(msg) +
			'<div class="ck-state"><span class="ck-dot is-in"></span><span>You are clocked in</span></div>' +
			'<h2 style="margin:0">Hi ' + esc(me.name.split(' ')[0]) + '</h2>' +
			(me.since ? '<p class="ui-fine" style="margin:0">Since ' + esc(me.since) + '.</p>' : '') +
			'<button class="ui-btn ui-btn--block" data-out>Clock out</button>' +
			'<button class="ui-btn ui-btn--block ui-btn--ghost" data-other>Not ' + esc(me.name.split(' ')[0]) + '? Pick another name</button></section><div data-install></div>';
		function tick() { var n = new Date(), e = root.querySelector('[data-now]'); if (!e) return; e.textContent = n.toLocaleTimeString('en-NG', { hour: 'numeric', minute: '2-digit', hour12: true }); root.querySelector('[data-date]').textContent = n.toLocaleDateString('en-NG', { weekday: 'long', day: 'numeric', month: 'long' }); }
		tick(); clearInterval(window.__ckt); window.__ckt = setInterval(tick, 20000);
		root.querySelector('[data-out]').onclick = function () { begin(me.id, this, false); };
		root.querySelector('[data-other]').onclick = function () { home('', true); };
		paintInstall();
	}

	function spot(msg) {
		root.innerHTML = '<section class="ui-card ck-card">' + err(msg) +
			'<h2 style="margin:0">' + (state.kind === 'in' ? 'Clock in' : 'Clock out') + ', ' + esc(state.name.split(' ')[0]) + '</h2>' +
			'<div class="ck-spot">' + PIN + '<span>Take a quick selfie anywhere in the facility. Please <b>' + esc(state.gesture) + '</b>.' + (state.video ? ' This time we need a short video, about 4 seconds.' : '') + '</span></div>' +
			'<p class="ui-fine" style="margin:0">Your phone will ask to use the camera. Tap <b>Allow</b>.</p>' +
			'<button class="ui-btn ui-btn--block" data-open>Open camera</button>' +
			'<button class="ui-btn ui-btn--block ui-btn--ghost" data-cancel>Cancel</button></section>';
		root.querySelector('[data-cancel]').onclick = function () { home(); };
		root.querySelector('[data-open]').onclick = camera;
	}

	var geo = null;
	function getGeo() {
		geo = null;
		if (!cfg.geo || !navigator.geolocation) return;
		navigator.geolocation.getCurrentPosition(function (p) { geo = { lat: p.coords.latitude, lng: p.coords.longitude, acc: Math.round(p.coords.accuracy) }; }, function () {}, { enableHighAccuracy: true, timeout: 8000, maximumAge: 30000 });
	}

	function openStream() {
		var tries = [
			{ video: { facingMode: 'user', width: { ideal: 1280 }, height: { ideal: 960 } }, audio: false },
			{ video: { facingMode: 'user' }, audio: false },
			{ video: true, audio: false }
		];
		return new Promise(function (res, rej) {
			var i = 0;
			(function next() {
				navigator.mediaDevices.getUserMedia(tries[i]).then(res).catch(function (e) {
					var blocked = e && (e.name === 'NotAllowedError' || e.name === 'SecurityError' || e.name === 'NotReadableError');
					i++;
					if (blocked || i >= tries.length) { rej(e); } else { next(); }
				});
			})();
		});
	}

	function help(e) {
		var n = e && e.name, ua = navigator.userAgent || '', ios = /iPhone|iPad|iPod/.test(ua);
		var where = ios ? 'Go to Settings, then Safari, then Camera, and choose Allow.' : 'Tap the lock icon next to the address (or the app settings), then Permissions, then turn Camera on.';
		if (n === 'NotAllowedError' || n === 'SecurityError') return 'The camera is blocked for this app. ' + where + ' Then come back and tap Try again.';
		if (n === 'NotReadableError') return 'Another app is using the camera. Close it, then tap Try again.';
		if (n === 'NotFoundError' || n === 'OverconstrainedError') return 'This phone has no front camera that the app can use.';
		return 'The camera did not open. Tap Try again.';
	}

	/* Last resort: the phone's own camera app. Flagged for HR because it is not a live capture. */
	function fallbackPick(msg) {
		stop();
		var vid = !!state.video;
		root.innerHTML = '<section class="ui-card ck-card">' + err(msg) +
			'<p class="ui-fine" style="margin:0">If the camera still will not open here, use your phone\'s camera app instead. HR will see that it was sent this way.</p>' +
			'<label class="ui-btn ui-btn--block">' + (vid ? 'Record a short video' : 'Take a selfie with the camera app') + '<input type="file" accept="' + (vid ? 'video/*' : 'image/*') + '" capture="user" hidden data-pick></label>' +
			'<button class="ui-btn ui-btn--block ui-btn--ghost" data-retry>Try again</button>' +
			'<button class="ui-btn ui-btn--block ui-btn--ghost" data-cancel>Cancel</button></section>';
		root.querySelector('[data-retry]').onclick = camera;
		root.querySelector('[data-cancel]').onclick = function () { home(); };
		root.querySelector('[data-pick]').onchange = function (ev) {
			var f = ev.target.files && ev.target.files[0]; if (!f) return;
			state.fallback = true;
			confirmShot(f, URL.createObjectURL(f), /^video\//.test(f.type) ? 'video' : 'jpg');
		};
	}

	function camera() {
		state.fallback = false;
		if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
			fallbackPick(inAppBrowser() ? 'This app was opened inside another app (like WhatsApp), which blocks the camera. Open the link in Chrome or Safari instead, or use the camera app below.' : 'This browser cannot open the camera here. Use Chrome or Safari, or the camera app below.');
			return;
		}
		openStream().then(function (s) {
			stream = s;
			getGeo();
			root.innerHTML = '<section class="ui-card ck-card"><div class="ck-cam"><video autoplay playsinline muted></video>' + (state.video ? '<span class="ck-cam__rec" data-rec hidden>Recording</span>' : '') + '<div class="ck-cam__tip">Please ' + esc(state.gesture) + '.</div></div>' +
				'<button class="ui-btn ui-btn--block" data-shoot>' + (state.video ? 'Record 4 seconds' : 'Take photo') + '</button>' +
				'<button class="ui-btn ui-btn--block ui-btn--ghost" data-back>Back</button></section>';
			var v = root.querySelector('video'); v.srcObject = s; v.play().catch(function () {});
			root.querySelector('[data-back]').onclick = function () { stop(); spot(); };
			root.querySelector('[data-shoot]').onclick = function () { state.video ? record(v) : photo(v); };
		}).catch(function (e) { fallbackPick(help(e)); });
	}

	function photo(v) {
		var w = v.videoWidth || 960, h = v.videoHeight || 1280, max = 1280, k = Math.min(1, max / Math.max(w, h));
		var c = document.createElement('canvas'); c.width = Math.round(w * k); c.height = Math.round(h * k);
		c.getContext('2d').drawImage(v, 0, 0, c.width, c.height);
		c.toBlob(function (b) { stop(); confirmShot(b, URL.createObjectURL(b), 'jpg'); }, 'image/jpeg', 0.82);
	}

	function record(v) {
		if (!window.MediaRecorder) { spot('This phone cannot record video here.'); return; }
		var chunks = [], types = ['video/mp4', 'video/webm;codecs=vp9', 'video/webm'], mt = '';
		types.some(function (t) { if (MediaRecorder.isTypeSupported(t)) { mt = t; return true; } });
		var rec = new MediaRecorder(stream, mt ? { mimeType: mt, videoBitsPerSecond: 900000 } : { videoBitsPerSecond: 900000 });
		rec.ondataavailable = function (e) { if (e.data && e.data.size) chunks.push(e.data); };
		rec.onstop = function () { var b = new Blob(chunks, { type: rec.mimeType || 'video/webm' }); stop(); confirmShot(b, URL.createObjectURL(b), 'video'); };
		root.querySelector('[data-rec]').hidden = false; root.querySelector('[data-shoot]').disabled = true;
		rec.start(); setTimeout(function () { if (rec.state !== 'inactive') rec.stop(); }, 4000);
	}

	function confirmShot(blob, url, ext) {
		var media = ext === 'video' ? '<video class="ck-preview" src="' + url + '" controls playsinline muted></video>' : '<img class="ck-preview" src="' + url + '" alt="Your selfie">';
		root.innerHTML = '<section class="ui-card ck-card">' + media + '<p class="ui-fine" style="margin:0">Is your face clear in the picture?</p>' +
			'<button class="ui-btn ui-btn--block" data-send>Send and ' + (state.kind === 'in' ? 'clock in' : 'clock out') + '</button>' +
			'<button class="ui-btn ui-btn--block ui-btn--ghost" data-again>Retake</button></section>';
		root.querySelector('[data-again]').onclick = camera;
		var send = root.querySelector('[data-send]');
		send.onclick = function () {
			send.disabled = true; send.textContent = 'Sending…';
			var f = new FormData();
			f.append('token', state.token); f.append('device', device());
			f.append('media', blob, 'selfie.' + (ext === 'video' ? (blob.type.indexOf('mp4') > -1 ? 'mp4' : 'webm') : 'jpg'));
			if (state.fallback) { f.append('fallback', '1'); }
			if (geo) { f.append('lat', geo.lat); f.append('lng', geo.lng); f.append('acc', geo.acc); }
			api('submit', { method: 'POST', body: f }).then(done).catch(function (e) {
				if (/ran out|already|changed/i.test(e.message)) { home(e.message); } else { confirmShot(blob, url, ext); root.querySelector('.ck-card').insertAdjacentHTML('afterbegin', err(e.message)); }
			});
		};
	}

	function done(r) {
		root.innerHTML = '<section class="ui-card ck-card ck-center"><div class="ck-check">' + CHECK + '</div><div class="ck-big">' + esc(r.time) + '</div><b>' + (r.kind === 'in' ? 'You are clocked in' : 'You are clocked out') + ', ' + esc(r.name.split(' ')[0]) + '</b>' +
			'<span class="ck-pill">Waiting for HR to check your selfie</span>' + (r.late ? '<p class="ui-fine" style="margin:0">Noted as late.</p>' : '') +
			'<p class="ui-fine" style="margin:0">' + (r.kind === 'in' ? 'Remember to clock out when you leave.' : 'See you next time.') + '</p>' +
			'<button class="ui-btn ui-btn--block" data-done>Done</button></section>';
		root.querySelector('[data-done]').onclick = function () { home(); };
	}

	if ('serviceWorker' in navigator && cfg.sw) { navigator.serviceWorker.register(cfg.sw, { scope: '/' }).catch(function () {}); }
	home();
})();
