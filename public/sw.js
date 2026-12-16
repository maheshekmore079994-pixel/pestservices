/*
 * Nature Pest Services service worker.
 *
 * Scope of this worker is deliberately narrow:
 *  - the app shell assets under /build/ are cached after first use so the
 *    installed app opens without a network;
 *  - navigations are network-first and fall back to /offline.html;
 *  - nothing under /sync, /visit-attachments, /reports/exports or any
 *    non-GET request is ever cached, so evidence and ledger writes are
 *    always served by Laravel.
 * Offline command queuing itself lives in the page (resources/js/lib/outbox.ts),
 * not here, so an unregistered or updated worker never loses queued work.
 */
const VERSION = 'np-shell-v1';
const SHELL = [
    '/offline.html',
    '/manifest.webmanifest',
    '/icons/icon-192.png',
    '/icons/icon-512.png',
    '/favicon.svg',
];
const NEVER_CACHE = [
    '/sync',
    '/visit-attachments/',
    '/reports/exports/',
    '/admin/login',
    '/logout',
];

self.addEventListener('install', (event) => {
    event.waitUntil(
        caches
            .open(VERSION)
            .then((cache) => cache.addAll(SHELL))
            .then(() => self.skipWaiting()),
    );
});

self.addEventListener('activate', (event) => {
    event.waitUntil(
        caches
            .keys()
            .then((keys) =>
                Promise.all(
                    keys
                        .filter((key) => key !== VERSION)
                        .map((key) => caches.delete(key)),
                ),
            )
            .then(() => self.clients.claim()),
    );
});

self.addEventListener('fetch', (event) => {
    const { request } = event;
    if (request.method !== 'GET') return;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin) return;
    if (NEVER_CACHE.some((prefix) => url.pathname.startsWith(prefix))) return;

    if (request.mode === 'navigate') {
        event.respondWith(
            fetch(request).catch(() =>
                caches
                    .match('/offline.html')
                    .then((cached) => cached ?? Response.error()),
            ),
        );
        return;
    }

    if (
        url.pathname.startsWith('/build/') ||
        url.pathname.startsWith('/icons/') ||
        url.pathname.startsWith('/fonts/')
    ) {
        event.respondWith(
            caches.match(request).then((cached) => {
                if (cached) return cached;
                return fetch(request).then((response) => {
                    if (response.ok) {
                        const copy = response.clone();
                        caches
                            .open(VERSION)
                            .then((cache) => cache.put(request, copy));
                    }
                    return response;
                });
            }),
        );
    }
});

self.addEventListener('message', (event) => {
    if (event.data === 'skip-waiting') self.skipWaiting();
});
