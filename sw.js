/**
 * ==============================================================
 *  News Portal | نيوز بورتال
 * --------------------------------------------------------------
 *  File        : sw.js
 *  Description : Service Worker (تخزين مؤقت للأصول)
 *  Version     : 2.3.2 (Hooks API 1)
 *  Author      : خضر الحليفي — https://alrase.site
 *  Copyright   : © alrase.site — جميع الحقوق محفوظة
 * ==============================================================
 */
var CACHE = 'newsportal-v2.3.2';
var OFFLINE = new URL('offline.html', self.registration.scope).href;
self.addEventListener('install', function (e) {
  e.waitUntil(caches.open(CACHE).then(function (c) { return c.add(OFFLINE); }).catch(function () {}));
  self.skipWaiting();
});
self.addEventListener('activate', function (e) {
  e.waitUntil(
    caches.keys().then(function (keys) {
      return Promise.all(keys.filter(function (k) { return k !== CACHE; }).map(function (k) { return caches.delete(k); }));
    })
  );
  self.clients.claim();
  if (self.registration.navigationPreload) e.waitUntil(self.registration.navigationPreload.enable());
});
self.addEventListener('fetch', function (e) {
  var req = e.request;
  if (req.method !== 'GET') return;
  var url = req.url;
  /* صفحات الموقع: من الشبكة دائماً، وعند انقطاعها صفحة «لا يوجد اتصال» */
  if (req.mode === 'navigate') {
    e.respondWith(Promise.resolve(e.preloadResponse).then(function (pre) { return pre || fetch(req); }).catch(function () {
      return caches.match(OFFLINE).then(function (hit) { return hit || Response.error(); });
    }));
    return;
  }
  if (url.indexOf('/assets/') !== -1 || url.indexOf('favicon.svg') !== -1) {
    e.respondWith(
      caches.match(req).then(function (hit) {
        return hit || fetch(req).then(function (res) {
          if (res && res.status === 200) {
            var copy = res.clone();
            caches.open(CACHE).then(function (c) { c.put(req, copy); });
          }
          return res;
        });
      })
    );
  }
});