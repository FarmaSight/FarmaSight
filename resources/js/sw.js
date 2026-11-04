/// <reference lib="webworker" />
import { clientsClaim } from 'workbox-core';
import { cleanupOutdatedCaches, matchPrecache, precacheAndRoute } from 'workbox-precaching';
import { buildId, classify, cleanupCaches, respond } from './pwa/sw-core.js';

const manifest = self.__WB_MANIFEST;          // diisi vite-plugin-pwa saat build: semua aset berhash + /offline.html
const BUILD = buildId(manifest);

clientsClaim();
precacheAndRoute(manifest);
cleanupOutdatedCaches();

// Alur "prompt": versi baru menunggu sampai pengguna memilih "Muat ulang" (tidak mengganti aplikasi di tengah pekerjaan).
self.addEventListener('message', (e) => {
    if (e.data && e.data.type === 'SKIP_WAITING') self.skipWaiting();
});

self.addEventListener('activate', (e) => e.waitUntil(cleanupCaches(self.caches, BUILD)));

self.addEventListener('fetch', (e) => {
    const kind = classify(e.request, self.location.origin);
    if (!kind) return;                        // aset, POST, auth, API lain: tidak disentuh
    e.respondWith(respond(
        e.request, kind,
        { caches: self.caches, fetchFn: (r) => fetch(r), build: BUILD, offlinePage: () => matchPrecache('/offline.html') },
        (p) => e.waitUntil(p),
    ));
});
