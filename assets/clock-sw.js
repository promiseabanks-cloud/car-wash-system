/* 1904 Clock service worker: the app opens with no signal. The page and its files are kept on the phone;
   clock data (people, selfies) is never cached here, the app keeps its own queue. */
var CACHE = 'c1904-clock-v1';
self.addEventListener('install', function () { self.skipWaiting(); });
self.addEventListener('activate', function (e) {
  e.waitUntil(caches.keys().then(function (keys) {
    return Promise.all(keys.filter(function (k) { return k !== CACHE; }).map(function (k) { return caches.delete(k); }));
  }).then(function () { return self.clients.claim(); }));
});
function timeout(ms) { return new Promise(function (_, rej) { setTimeout(function () { rej(new Error('slow')); }, ms); }); }
self.addEventListener('fetch', function (e) {
  var r = e.request;
  if (r.method !== 'GET') return;
  var url = new URL(r.url);
  if (r.mode === 'navigate') {
    e.respondWith(caches.open(CACHE).then(function (c) {
      return Promise.race([fetch(r), timeout(4000)]).then(function (res) {
        if (res && res.ok) c.put('/clock-shell', res.clone());
        return res;
      }).catch(function () {
        return c.match('/clock-shell').then(function (hit) {
          return hit || new Response('<!doctype html><meta name="viewport" content="width=device-width,initial-scale=1"><title>Offline</title><body style="font:16px system-ui;padding:32px;text-align:center"><h2>No signal</h2><p>Open the app once with signal so it can save itself to this phone.</p>', { headers: { 'Content-Type': 'text/html; charset=utf-8' } });
        });
      });
    }));
    return;
  }
  if (url.pathname.indexOf('/wp-json/') === 0 || url.search.indexOf('rest_route') > -1) return;
  if (/\/assets\/.+\.(css|js|png|json)$/.test(url.pathname) || url.host === 'fonts.gstatic.com' || url.host === 'fonts.googleapis.com') {
    e.respondWith(caches.open(CACHE).then(function (c) {
      return c.match(r).then(function (hit) {
        var net = fetch(r).then(function (res) { if (res && (res.ok || res.type === 'opaque')) c.put(r, res.clone()); return res; });
        return hit || net;
      });
    }));
  }
});
