/**
 * Exclusion Zone service worker.
 *
 * Caches the app shell (offline page, icons) and hashed static assets so the app
 * opens quickly and shows a friendly page when the signal drops. Authenticated
 * HTML pages and game POSTs are never cached: pages always come from the network
 * and fall back to the offline page only when the network fails.
 */
const VERSION = 'ez-v1';
const SHELL_CACHE = `${VERSION}-shell`;
const ASSET_CACHE = `${VERSION}-assets`;
const OFFLINE_URL = '/offline.html';

const SHELL = [
    OFFLINE_URL,
    '/manifest.webmanifest',
    '/icons/icon.svg',
    '/icons/icon-192.png',
    '/icons/icon-512.png',
    '/favicon.ico',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(SHELL_CACHE)
            .then((cache) => cache.addAll(SHELL))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches.keys()
            .then((keys) => Promise.all(
                keys.filter((key) => ! key.startsWith(VERSION)).map((key) => caches.delete(key)),
            ))
            .then(() => self.clients.claim()),
    );
});

/**
 * Hashed Vite builds, icons and images never change under the same URL, so they
 * can be served from the cache first.
 */
const isStaticAsset = (url) => url.origin === self.location.origin
    && (url.pathname.startsWith('/build/') || url.pathname.startsWith('/icons/') || url.pathname.startsWith('/images/'));

self.addEventListener('fetch', (event) => {
    const { request } = event;

    if (request.method !== 'GET') {
        return;
    }

    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(() => caches.match(OFFLINE_URL)),
        );

        return;
    }

    const url = new URL(request.url);

    if (! isStaticAsset(url)) {
        return;
    }

    event.respondWith(
        caches.match(request).then((cached) => cached || fetch(request).then((response) => {
            if (response.ok) {
                const copy = response.clone();
                caches.open(ASSET_CACHE).then((cache) => cache.put(request, copy));
            }

            return response;
        })),
    );
});
