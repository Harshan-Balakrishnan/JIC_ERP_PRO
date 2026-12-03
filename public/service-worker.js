/* JIC ERP PRO PWA service worker.
   Security rule: never cache PHP responses, API data, authenticated HTML, or business records. */
const CACHE_NAME = 'jic-erp-static-v5-auditfix';
const scopeUrl = self.registration.scope;
const asset = (path) => new URL(path, scopeUrl).href;
const STATIC_ASSETS = [
  asset('offline.html'),
  asset('assets/css/style.css'),
  asset('assets/js/pwa.js'),
  asset('assets/vendor/bootstrap/bootstrap.min.css'),
  asset('assets/vendor/bootstrap/bootstrap.bundle.min.js'),
  asset('assets/vendor/jquery/jquery.min.js'),
  asset('assets/icons/icon-192.png'),
  asset('assets/icons/icon-512.png'),
  asset('assets/icons/jic-logo.jpg')
];
self.addEventListener('install', event => {
  event.waitUntil(caches.open(CACHE_NAME).then(cache => cache.addAll(STATIC_ASSETS)));
  self.skipWaiting();
});
self.addEventListener('activate', event => {
  event.waitUntil(caches.keys().then(keys => Promise.all(keys.filter(k => k !== CACHE_NAME).map(k => caches.delete(k)))));
  self.clients.claim();
});
self.addEventListener('fetch', event => {
  const request = event.request;
  if (request.method !== 'GET') return;
  const url = new URL(request.url);
  if (url.origin !== self.location.origin) return;
  // Never cache APIs or dynamic PHP pages.
  if (url.pathname.includes('/api/') || url.pathname.endsWith('.php')) {
    if (request.mode === 'navigate') {
      event.respondWith(fetch(request).catch(() => caches.match(asset('offline.html'))));
    }
    return;
  }
  if (url.pathname.includes('/assets/') || url.pathname.endsWith('manifest.webmanifest') || url.pathname.endsWith('offline.html')) {
    event.respondWith(caches.match(request).then(cached => cached || fetch(request).then(response => {
      if (response && response.ok) {
        const copy = response.clone();
        caches.open(CACHE_NAME).then(cache => cache.put(request, copy));
      }
      return response;
    })));
    return;
  }
  if (request.mode === 'navigate') {
    event.respondWith(fetch(request).catch(() => caches.match(asset('offline.html'))));
  }
});
