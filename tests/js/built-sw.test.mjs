/**
 * Uji integrasi service worker HASIL BUILD (public/sw.js) di lingkungan ServiceWorkerGlobalScope tiruan.
 * Dilewati bila belum ada build (jalankan `npm run build` dulu). Lokasi lain: SW_PATH=/jalur/sw.js
 */
import test from 'node:test';
import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import vm from 'node:vm';

const SW_PATH = process.env.SW_PATH || new URL('../../public/sw.js', import.meta.url).pathname;
const ORIGIN = 'https://app.test';
const skip = !existsSync(SW_PATH) && 'public/sw.js belum dibangun';

const k = (r) => (typeof r === 'string' ? r : r.url);
class MCache {
    constructor() { this.m = new Map(); }
    async match(r) { const e = this.m.get(k(r)); return e ? new Response(e.b.slice(0), { status: e.s, headers: e.h }) : undefined; }
    async put(r, res) { this.m.set(k(r), { b: await res.arrayBuffer(), s: res.status, h: [...res.headers] }); }
    async delete(r) { return this.m.delete(k(r)); }
    async keys() { return [...this.m.keys()].map((u) => new Request(u)); }
    async add(r) { const res = await fetch(r); await this.put(r, res); }
    async addAll(rs) { for (const r of rs) await this.add(r); }
}
class MCaches {
    constructor() { this.s = new Map(); }
    async open(n) { if (!this.s.has(n)) this.s.set(n, new MCache()); return this.s.get(n); }
    async keys() { return [...this.s.keys()]; }
    async delete(n) { return this.s.delete(n); }
    async has(n) { return this.s.has(n); }
    async match(r) { for (const c of this.s.values()) { const hit = await c.match(r); if (hit) return hit; } return undefined; }
}

// Kelas event yang tersedia di ServiceWorkerGlobalScope sungguhan (Workbox memakai instanceof terhadapnya).
class ExtendableEvent {}
class FetchEvent extends ExtendableEvent {}
class ExtendableMessageEvent extends ExtendableEvent {}
const EVENT_CLASS = { fetch: FetchEvent, message: ExtendableMessageEvent };

function boot({ online = true } = {}) {
    const listeners = {};
    const caches = new MCaches();
    const state = { skipped: false, claimed: false, online };
    const fakeFetch = async (r) => {
        if (!state.online) throw new TypeError('Failed to fetch');
        const u = new URL(k(r), ORIGIN);
        if (u.pathname === '/offline.html') return new Response('<html>OFFLINE-SHELL</html>', { headers: { 'Content-Type': 'text/html' } });
        if (u.pathname.startsWith('/build/')) return new Response('/*asset*/', { headers: { 'Content-Type': 'text/javascript' } });
        return new Response(JSON.stringify({ component: 'Ringkasan', props: { n: 1 }, url: u.pathname, version: 'v1' }), { headers: { 'Content-Type': 'application/json' } });
    };
    const sb = {
        ExtendableEvent, FetchEvent, ExtendableMessageEvent,
        console, setTimeout, clearTimeout, URL, URLSearchParams, Request, Response, Headers, Promise, Error, TypeError, Set, Map, Array,
        JSON, Date, Math, ArrayBuffer, Uint8Array, caches, fetch: (...a) => state.fetchImpl(...a), structuredClone, queueMicrotask,
        location: { href: `${ORIGIN}/sw.js`, origin: ORIGIN },
        registration: { scope: `${ORIGIN}/` },
        clients: { claim: async () => { state.claimed = true; } },
        skipWaiting: () => { state.skipped = true; },
        addEventListener: (t, fn) => (listeners[t] ||= []).push(fn),
    };
    state.fetchImpl = fakeFetch;
    sb.self = sb;
    vm.createContext(sb);
    vm.runInContext(readFileSync(SW_PATH, 'utf8'), sb, { filename: 'sw.js' });
    const dispatch = async (type, ev) => {
        const pending = [];
        const event = Object.assign(new (EVENT_CLASS[type] || ExtendableEvent)(), { type }, ev, {   // Event.type ada di browser; Workbox memakainya
            waitUntil: (p) => pending.push(Promise.resolve(p)), respondWith(p) { this.p = Promise.resolve(p); },
        });
        for (const fn of listeners[type] || []) fn(event);
        // waitUntil boleh dipanggil ASINKRON (Workbox melakukannya setelah unduhan selesai): tunggu sampai tidak ada yang baru.
        let seen = -1;
        while (pending.length !== seen) {
            seen = pending.length;
            await Promise.all(pending);
            await new Promise((r) => setTimeout(r, 5));
        }
        return event;
    };
    return { caches, state, listeners, dispatch };
}
const html = (path) => new Request(`${ORIGIN}${path}`, { headers: { Accept: 'text/html' } });
const inertia = (path) => new Request(`${ORIGIN}${path}`, { headers: { 'X-Inertia': 'true', 'X-Inertia-Version': 'v1', Accept: 'text/html' } });

test('sw.js hasil build memasang listener install/activate/fetch/message', { skip }, () => {
    const { listeners } = boot();
    for (const t of ['install', 'activate', 'fetch', 'message']) assert.ok(listeners[t]?.length >= 1, t);
});

test('install: semua aset precache + /offline.html tersimpan di cache precache', { skip }, async () => {
    const { dispatch, caches } = boot();
    await dispatch('install', {});
    const names = await caches.keys();
    const pre = names.find((n) => n.startsWith('workbox-precache'));
    assert.ok(pre, 'cache precache tidak terbentuk');
    const urls = (await (await caches.open(pre)).keys()).map((r) => new URL(r.url).pathname);
    assert.ok(urls.includes('/offline.html'));
    assert.ok(urls.some((u) => u.startsWith('/build/assets/') && u.endsWith('.js')));
    assert.ok(urls.every((u) => u === '/offline.html' || u.startsWith('/build/')), `entri di luar /build/: ${urls}`);
});

test('fetch: aset /build/ dilayani dari precache saat OFFLINE (cache-first)', { skip }, async () => {
    const { dispatch, state, caches } = boot();
    await dispatch('install', {});
    const pre = (await caches.keys()).find((n) => n.startsWith('workbox-precache'));
    const asset = (await (await caches.open(pre)).keys()).map((r) => new URL(r.url).pathname).find((u) => u.startsWith('/build/assets/') && u.endsWith('.js'));
    assert.ok(asset, 'tidak ada aset .js di precache');
    state.online = false;                                          // jaringan mati total
    const ev = await dispatch('fetch', { request: new Request(`${ORIGIN}${asset}`) });
    assert.ok(ev.p, 'aset precache harus dilayani walau offline');
    assert.equal(await (await ev.p).text(), '/*asset*/');
});

test('fetch: POST, auth, profil, dan API lain TIDAK dicegat', { skip }, async () => {
    const { dispatch } = boot();
    await dispatch('install', {});
    for (const req of [new Request(`${ORIGIN}/pemesanan/ors/keputusan`, { method: 'POST' }), html('/login'), html('/profile'), html('/'),
        new Request('https://lain.test/ringkasan', { headers: { Accept: 'text/html' } })]) {
        const ev = await dispatch('fetch', { request: req });
        assert.equal(ev.p, undefined, `${req.method} ${req.url} seharusnya tidak dicegat`);
    }
});

test('offline + belum pernah dibuka: navigasi HTML -> /offline.html dari precache; Inertia -> halaman Offline', { skip }, async () => {
    const { dispatch, state } = boot();
    await dispatch('install', {});
    state.online = false;
    const nav = await dispatch('fetch', { request: html('/prediksi') });
    assert.ok((await (await nav.p).text()).includes('OFFLINE-SHELL'));
    const xhr = await dispatch('fetch', { request: inertia('/prediksi') });
    const page = await (await xhr.p).json();
    assert.equal(page.component, 'Offline');
    assert.equal(page.version, 'v1');
});

test('online lalu offline: halaman yang pernah dibuka dilayani dan ditandai usang', { skip }, async () => {
    const { dispatch, state } = boot();
    await dispatch('install', {});
    const first = await dispatch('fetch', { request: inertia('/ringkasan') });
    assert.equal((await (await first.p).json()).props.fsOffline, undefined);          // online: bersih
    await dispatch('noop', {});
    state.online = false;
    const second = await dispatch('fetch', { request: inertia('/ringkasan') });
    const page = await (await second.p).json();
    assert.equal(page.component, 'Ringkasan');
    assert.equal(page.props.fsOffline.uncached, false);
    assert.ok(Date.parse(page.props.fsOffline.cachedAt) > 0);
});

test('activate: cache halaman build lama dibuang, cache build berjalan dan precache tetap', { skip }, async () => {
    const { dispatch, caches } = boot();
    await dispatch('install', {});
    await dispatch('fetch', { request: inertia('/ringkasan') });                      // membuat cache build berjalan
    const current = (await caches.keys()).filter((n) => n.startsWith('fs-'));
    await caches.open('fs-inertia-buildlama'); await caches.open('fs-html-buildlama');
    await dispatch('activate', {});
    const after = await caches.keys();
    assert.ok(!after.includes('fs-inertia-buildlama') && !after.includes('fs-html-buildlama'));
    for (const c of current) assert.ok(after.includes(c), `${c} seharusnya dipertahankan`);
    assert.ok(after.some((n) => n.startsWith('workbox-precache')));
});

test('message SKIP_WAITING mengaktifkan versi baru; pesan lain diabaikan', { skip }, async () => {
    const { dispatch, state } = boot();
    await dispatch('message', { data: { type: 'APA_SAJA' } });
    assert.equal(state.skipped, false);
    await dispatch('message', { data: { type: 'SKIP_WAITING' } });
    assert.equal(state.skipped, true);
});
