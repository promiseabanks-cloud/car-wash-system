/* Expense form: a tray for extra proof photos and videos. Photos are shrunk before upload. */
(function () {
  'use strict';
  var box = document.querySelector('[data-xp-more]');
  if (!box) return;
  var max = parseInt(box.getAttribute('data-max'), 10) || 8;
  var store = box.querySelector('[data-xp-store]');
  var cam = box.querySelector('[data-xp-cam]');
  var pick = box.querySelector('[data-xp-pick]');
  var tray = box.querySelector('[data-xp-tray]');
  var list = [];
  var canStore = !!window.DataTransfer;

  /* Old phones cannot rebuild a file list: the picker itself is sent, one go only. */
  if (!canStore) {
    pick.name = 'proof_more[]';
    if (cam.parentNode) cam.parentNode.hidden = true;
    return;
  }

  var mb = function (b) { return b > 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; };

  var shrink = function (f) {
    return new Promise(function (ok) {
      if (!/^image\/(jpeg|png|webp)$/.test(f.type) || f.size < 1200000) return ok(f);
      var img = new Image(), url = URL.createObjectURL(f);
      img.onload = function () {
        var k = Math.min(1, 2000 / Math.max(img.naturalWidth, img.naturalHeight));
        var cv = document.createElement('canvas');
        cv.width = Math.round(img.naturalWidth * k); cv.height = Math.round(img.naturalHeight * k);
        cv.getContext('2d').drawImage(img, 0, 0, cv.width, cv.height); URL.revokeObjectURL(url);
        cv.toBlob(function (b) {
          ok(b && b.size < f.size ? new File([b], f.name.replace(/\.\w+$/, '') + '.jpg', { type: 'image/jpeg' }) : f);
        }, 'image/jpeg', 0.82);
      };
      img.onerror = function () { URL.revokeObjectURL(url); ok(f); };
      img.src = url;
    });
  };

  var sync = function () {
    var dt = new DataTransfer();
    list.forEach(function (f) { dt.items.add(f); });
    store.files = dt.files;
  };

  var draw = function () {
    tray.innerHTML = '';
    list.forEach(function (f, i) {
      var vid = /^video\//.test(f.type), url = URL.createObjectURL(f);
      var t = document.createElement('div'); t.className = 'xp-thumb';
      t.innerHTML = (vid ? '<video muted playsinline preload="metadata" src="' + url + '#t=0.1"></video>' : '<img alt="" src="' + url + '">') +
        '<small>' + (vid ? 'Video · ' : '') + mb(f.size) + '</small>' +
        '<button type="button" class="xp-x" aria-label="Remove this file">&times;</button>';
      t.querySelector('.xp-x').addEventListener('click', function () { list.splice(i, 1); sync(); draw(); });
      tray.appendChild(t);
    });
    var full = list.length >= max;
    cam.disabled = full; pick.disabled = full;
    box.classList.toggle('is-full', full);
    box.classList.toggle('has-files', list.length > 0);
  };

  var add = function (files) {
    var items = Array.prototype.slice.call(files || []);
    var room = max - list.length;
    if (items.length > room && typeof window.uiAlert === 'function') window.uiAlert('You can add up to ' + max + ' extra photos or videos.');
    items = items.slice(0, Math.max(0, room));
    Promise.all(items.map(function (f) {
      var vid = /^video\//.test(f.type);
      if (f.size > (vid ? 100 : 20) * 1048576) {
        if (typeof window.uiAlert === 'function') window.uiAlert(vid ? 'That video is over 100 MB. Record a shorter clip.' : 'That photo is over 20 MB.');
        return null;
      }
      return shrink(f);
    })).then(function (done) {
      done.forEach(function (f) { if (f) list.push(f); });
      sync(); draw();
    });
  };

  [cam, pick].forEach(function (inp) {
    inp.addEventListener('change', function () { add(inp.files); inp.value = ''; });
  });
  draw();
})();

/* Fuel belongs to Car Wash or Cafe, never both: hide "Both" once the category is Fuel. */
(function () {
  var cat = document.querySelector('[data-exp-cat]');
  var both = document.querySelector('input[name="unit"][value="both"]');
  if (!cat || !both) return;
  var opt = both.closest('label');
  setInterval(function () {
    var sel = document.querySelector('[data-exp-item-id]'), nm = sel && sel.selectedIndex > 0 ? sel.options[sel.selectedIndex].text : '', ti = document.querySelector('[data-exp-item]');
    var fuel = String(cat.value || '').trim().toLowerCase() === 'fuel' || /\b(fuel|petrol|diesel|pms)\b/i.test(nm || (ti ? ti.value : ''));
    if (opt) opt.hidden = fuel;
    both.disabled = fuel;
    if (fuel && both.checked) both.checked = false;
  }, 250);
})();
/* Pump meter photo: shown for Fuel only, with a confirmation once a photo is chosen. */
(function () {
  var cat = document.querySelector('[data-exp-cat]');
  var box = document.querySelector('[data-xp-meter]');
  if (!cat || !box) return;
  var inp = box.querySelector('[data-xp-meter-in]');
  var txt = box.querySelector('[data-xp-meter-txt]');
  inp.addEventListener('change', function () {
    txt.textContent = inp.files && inp.files.length ? 'Meter photo added (tap to change)' : 'Take or choose meter photo';
  });
  var tick = function () {
    var fuel = String(cat.value || '').trim().toLowerCase() === 'fuel';
    box.hidden = !fuel;
    if (!fuel && inp.value) { inp.value = ''; inp.dispatchEvent(new Event('change')); }
  };
  setInterval(tick, 250); tick();
})();
