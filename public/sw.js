/*
 * Minimal service worker: caches STATIC assets only (built CSS/JS/fonts in /build, icons).
 * Pages and data are never cached, so nobody sees stale bookings or another user's screen.
 *
 * Browsers only run service workers on HTTPS or localhost. On plain http://192.168.x.x it is
 * simply not registered and the app works as a normal website (see README → "Phones & PWA").
 */
const CACHE = 'hotel-static-v1';
const PRECACHE = ['/icons/icon-192.png', '/icons/icon-512.png', '/favicon.svg'];

self.addEventListener('install', (event) => {
    event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(PRECACHE)).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((k) => k !== CACHE).map((k) => caches.delete(k))))
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const url = new URL(event.request.url);
    const isStatic = url.origin === self.location.origin
        && event.request.method === 'GET'
        && (url.pathname.startsWith('/build/') || url.pathname.startsWith('/icons/') || url.pathname === '/favicon.svg');

    if (!isStatic) {
        return; // network as usual
    }

    // Files in /build have a content hash in their name, so cache-first is safe.
    event.respondWith(
        caches.match(event.request).then((cached) => cached || fetch(event.request).then((response) => {
            if (response.ok) {
                const copy = response.clone();
                caches.open(CACHE).then((cache) => cache.put(event.request, copy));
            }
            return response;
        })),
    );
});
