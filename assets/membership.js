/* 1904 membership in the customer app: the pay form, the ID box and the check-in camera. */
(function () {
  'use strict';
  var $ = function (s, r) { return (r || document).querySelector(s); };
  var $$ = function (s, r) { return Array.prototype.slice.call((r || document).querySelectorAll(s)); };
  var MB = window.C1904MB || {};

  /* 1 or 3 months: show the pay button, or the top-up button when the wallet is short. */
  $$('[data-mb-pay]').forEach(function (f) {
    var note = $('[data-mb-note]', f), go = $('[data-mb-go]', f), top = $('[data-mb-top]', f);
    function show() {
      var r = $('input[name=months]:checked', f); if (!r) return;
      var need = +r.getAttribute('data-top');
      note.textContent = need ? 'You need ' + r.getAttribute('data-short') + ' more' : r.getAttribute('data-after') + ' left after this';
      f.setAttribute('data-confirm', $('b', r.parentNode).textContent + ' for ' + $('.mb-term__name', r.parentNode).textContent + ' of membership comes out of your wallet.');
      go.hidden = !!need; top.hidden = !need;
      top.href = top.getAttribute('data-href') + '&amount=' + need;
    }
    f.addEventListener('change', show); show();
  });

  /* The ID box: capitals, a space after the letters, and this phone remembers the last ID that worked. */
  function neat(v) { v = v.toUpperCase().replace(/[^A-Z0-9]/g, '').slice(0, 5); return v.length > 2 ? v.slice(0, 2) + ' ' + v.slice(2) : v; }
  var id = $('[data-mb-id]');
  if (id) {
    if (!id.value) { try { id.value = localStorage.getItem('c1904-id') || ''; } catch (e) {} }
    id.addEventListener('input', function () { id.value = neat(id.value); });
    if (!id.value) id.focus();
  }
  var ok = $('[data-mb-ok]');
  if (ok) {
    try { localStorage.setItem('c1904-id', ok.getAttribute('data-mb-ok')); } catch (e) {}
    if (navigator.vibrate) { try { navigator.vibrate(30); } catch (e) {} }
    /* Typed an ID: a refresh must not send it again and check them back out. */
    try { if (/[?&]k=/.test(location.search)) history.replaceState(null, '', MB.link); } catch (e) {}
  }

  /* Camera. The built-in reader where the phone has one, a small script (jsQR) where it does not (iPhone). */
  var cam = $('[data-mb-cam]'), btn = $('[data-mb-scan]'), err = $('[data-mb-camerr]');
  if (!cam || !btn) return;
  var video = $('video', cam), stream = null, live = false;
  function say(t) { err.textContent = t; err.hidden = !t; }
  function stop() {
    live = false;
    if (stream) stream.getTracks().forEach(function (t) { t.stop(); });
    stream = null; cam.hidden = true; btn.hidden = false; btn.disabled = false; btn.classList.remove('is-busy');
  }
  function found(text) {
    var m = /[?&]k=([A-Z0-9]{8})(?:&|$)/i.exec(text || '');
    if (!m || text.indexOf('tab=checkin') < 0) { say('That is not the member code. Point at the code on the customer screen.'); return false; }
    stop(); btn.disabled = true; btn.classList.add('is-busy');
    location.href = MB.link + '&k=' + m[1].toUpperCase();
    return true;
  }
  function reader() {
    if ('BarcodeDetector' in window) {
      return window.BarcodeDetector.getSupportedFormats().then(function (f) {
        if (f.indexOf('qr_code') < 0) return script();
        var d = new window.BarcodeDetector({ formats: ['qr_code'] });
        return function () { return d.detect(video).then(function (r) { return r[0] && r[0].rawValue; }); };
      }).catch(script);
    }
    return script();
  }
  function script() {
    return new Promise(function (res, rej) {
      var ready = function () {
        var c = document.createElement('canvas'), x = c.getContext('2d', { willReadFrequently: true });
        res(function () {
          var k = Math.min(1, 640 / Math.max(video.videoWidth, video.videoHeight));
          c.width = Math.round(video.videoWidth * k); c.height = Math.round(video.videoHeight * k);
          x.drawImage(video, 0, 0, c.width, c.height);
          var r = window.jsQR(x.getImageData(0, 0, c.width, c.height).data, c.width, c.height);
          return Promise.resolve(r && r.data);
        });
      };
      if (window.jsQR) return ready();
      var s = document.createElement('script'); s.src = MB.jsqr; s.onload = ready; s.onerror = rej; document.head.appendChild(s);
    });
  }
  btn.addEventListener('click', function () {
    say('');
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) { say('This browser cannot open the camera here. Use your phone camera app on the code instead.'); return; }
    btn.disabled = true; btn.classList.add('is-busy');
    Promise.all([navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' }, audio: false }), reader()]).then(function (a) {
      stream = a[0]; video.srcObject = stream; cam.hidden = false; btn.hidden = true; live = true;
      return video.play().then(function () {
        (function look() {
          if (!live) return;
          if (!video.videoWidth) return setTimeout(look, 120);
          a[1]().then(function (t) { if (t && found(t)) return; setTimeout(look, 160); }, function () { setTimeout(look, 300); });
        })();
      });
    }).catch(function (e) {
      stop();
      say(e && e.name === 'NotAllowedError' ? 'The camera is blocked. Allow it for this app in your phone settings, or give the cashier your ID.' : 'The camera did not open. Give the cashier your ID instead.');
    });
  });
  $('[data-mb-stop]', cam).addEventListener('click', stop);
  document.addEventListener('visibilitychange', function () { if (document.hidden && live) stop(); });
})();
