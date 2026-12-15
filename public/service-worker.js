const CACHE_NAME = 'flashcard-pwa-v2';
const CORE_ASSETS = [
    '/manifest.webmanifest',
    '/favicon.svg',
    '/fc-logo.svg',
    '/icon-192.png',
    '/icon-512.png',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then((cache) => cache.addAll(CORE_ASSETS))
            .then(() => self.skipWaiting())
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(keys.filter((key) => key !== CACHE_NAME).map((key) => caches.delete(key))))
            .then(() => self.clients.claim())
    );
});

self.addEventListener('fetch', (event) => {
    if (event.request.method !== 'GET') {
        return;
    }

    const url = new URL(event.request.url);
    const isLocalMedia = url.origin === self.location.origin
        && (url.pathname.startsWith('/storage/flashcards/') || url.pathname.startsWith('/uploads/flashcards/'));

    if (isLocalMedia) {
        event.respondWith(fetch(event.request, { cache: 'no-store' }));
        return;
    }

    const cacheableDestinations = ['style', 'script', 'image', 'font', 'manifest'];
    const isLocalAsset = url.origin === self.location.origin && cacheableDestinations.includes(event.request.destination);

    if (!isLocalAsset) {
        event.respondWith(fetch(event.request));
        return;
    }

    event.respondWith(
        caches.match(event.request).then((cached) => cached || fetch(event.request).then((response) => {
            if (response && response.ok) {
                const copy = response.clone();
                caches.open(CACHE_NAME).then((cache) => cache.put(event.request, copy));
            }

            return response;
        }))
    );
});
