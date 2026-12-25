/* 1904 app service worker: makes the app installable and shows a friendly page when offline.
   Pages are never cached (they hold wallet balances); only the offline page and static files are. */
var CACHE = 'c1904-v4';
var OFFLINE = '<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><title>Offline</title><body style="margin:0;min-height:100vh;display:grid;place-items:center;background:#0E1B3D;color:#fff;font:16px/1.5 system-ui,sans-serif;text-align:center;padding:24px"><div><div style="font:800 28px system-ui;margin-bottom:8px">You are offline</div><p style="opacity:.75;max-width:30ch;margin:0 auto 20px">Check your data or Wi-Fi, then try again.</p><button onclick="location.reload()" style="font:700 16px system-ui;padding:14px 26px;border:0;border-radius:999px;background:#FFC531;color:#0E1B3D">Try again</button></div></body>';
self.addEventListener('install', function (e) { self.skipWaiting(); });
self.addEventListener('activate', function (e) {
  e.waitUntil(caches.keys().then(function (keys) {
    return Promise.all(keys.filter(function (k) { return k !== CACHE; }).map(function (k) { return caches.delete(k); }));
  }).then(function () { return self.clients.claim(); }));
});
self.addEventListener('fetch', function (e) {
  var r = e.request;
  if (r.method !== 'GET') return;
  if (r.mode === 'navigate') {
    e.respondWith(fetch(r).catch(function () { return new Response(OFFLINE, { headers: { 'Content-Type': 'text/html; charset=utf-8' } }); }));
    return;
  }
  var url = new URL(r.url);
  if (/\/wp-content\/plugins\/1904-core\/assets\/.+\.(css|js|png|json)$/.test(url.pathname) || url.host === 'fonts.gstatic.com') {
    e.respondWith(caches.open(CACHE).then(function (c) {
      return c.match(r).then(function (hit) {
        var net = fetch(r).then(function (res) { if (res.ok) c.put(r, res.clone()); return res; });
        return hit || net;
      });
    }));
  }
});
