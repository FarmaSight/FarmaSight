import test from 'node:test';
import assert from 'node:assert/strict';
import { buildId, cacheNames, classify, cleanupCaches, clearUserCaches, respond } from '../../resources/js/pwa/sw-core.js';
import { MAX_AGE_MS } from '../../resources/js/pwa/constants.js';

const ORIGIN = 'https://app.test';
const URL_R = `${ORIGIN}/ringkasan`;

class MockCache {
    constructor() { this.m = new Map(); }
    async match(req) {
        const e = this.m.get(typeof req === 'string' ? req : req.url);
        return e ? new Response(e.body.slice(0), { status: e.status, statusText: e.statusText, headers: e.headers }) : undefined;
    }
    async put(req, res) {
        this.m.set(req.url, { body: await res.arrayBuffer(), status: res.status, statusText: res.statusText, headers: [...res.headers] });
    }
    async delete(req) { return this.m.delete(req.url); }
}
class MockCaches {
    constructor() { this.s = new Map(); }
    async open(n) { if (!this.s.has(n)) this.s.set(n, new MockCache()); return this.s.get(n); }
    async keys() { return [...this.s.keys()]; }
    async delete(n) { return this.s.delete(n); }
}

const inertiaReq = (url = URL_R, extra = {}) => new Request(url, { headers: { 'X-Inertia': 'true', 'X-Inertia-Version': 'v123', Accept: 'text/html, application/xhtml+xml', ...extra } });
const htmlReq = (url = URL_R) => new Request(url, { headers: { Accept: 'text/html' } });
const json = (o, status = 200) => new Response(JSON.stringify(o), { status, headers: { 'Content-Type': 'application/json' } });
const page = { component: 'Ringkasan', props: { kpis: [1, 2] }, url: '/ringkasan', version: 'v1' };
const down = () => Promise.reject(new TypeError('Failed to fetch'));

function mk(over = {}) {
    return { caches: new MockCaches(), build: 'b1', timeoutMs: 50, now: () => new Date('2026-10-30T02:00:00Z'), fetchFn: () => json(page), ...over };
}
async function go(request, deps, kind) {
    const pending = [];
    const res = await respond(request, kind ?? classify(request, ORIGIN), deps, (p) => pending.push(p));
    await Promise.all(pending);
    return { res, pending };
}

// ---------------- classify ----------------
test('classify: hanya GET halaman aplikasi same-origin', () => {
    assert.equal(classify(inertiaReq(), ORIGIN), 'inertia');
    assert.equal(classify(htmlReq(), ORIGIN), 'html');
    assert.equal(classify(htmlReq(`${ORIGIN}/ringkasan/`), ORIGIN), 'html');
    assert.equal(classify(htmlReq(`${ORIGIN}/pemesanan?obat=ors`), ORIGIN), 'html');
    assert.equal(classify(new Request(URL_R, { method: 'POST', headers: { 'X-Inertia': 'true' } }), ORIGIN), null);
    assert.equal(classify(htmlReq('https://lain.test/ringkasan'), ORIGIN), null);
    for (const p of ['/login', '/profile', '/logout', '/ringkasanx', '/build/assets/app.js', '/']) {
        assert.equal(classify(htmlReq(`${ORIGIN}${p}`), ORIGIN), null, p);
    }
});

test('classify: reload parsial Inertia tidak disentuh (agar tidak merusak halaman tersimpan)', () => {
    assert.equal(classify(inertiaReq(URL_R, { 'X-Inertia-Partial-Data': 'kpis' }), ORIGIN), null);
    assert.equal(classify(inertiaReq(URL_R, { 'X-Inertia-Partial-Component': 'Ringkasan' }), ORIGIN), null);
});

// ---------------- network-first & caching ----------------
test('online: respons diteruskan dan disimpan dengan cap waktu, tanpa header khusus pada kunci', async () => {
    const deps = mk();
    const { res } = await go(inertiaReq(), deps);
    assert.equal((await res.json()).component, 'Ringkasan');
    const cache = await deps.caches.open(cacheNames('b1').inertia);
    const stored = await cache.match(new Request(URL_R));
    assert.equal(stored.headers.get('x-fs-cached-at'), '2026-10-30T02:00:00.000Z');
});

test('offline + tersimpan (Inertia): halaman lama dilayani dan DIBERI TANDA usang', async () => {
    const caches = new MockCaches();
    await go(inertiaReq(), mk({ caches }));
    const { res } = await go(inertiaReq(), mk({ caches, fetchFn: down }));
    const p = await res.json();
    assert.equal(res.headers.get('X-Inertia'), 'true');
    assert.equal(p.component, 'Ringkasan');
    assert.deepEqual(p.props.kpis, [1, 2]);
    assert.deepEqual(p.props.fsOffline, { cachedAt: '2026-10-30T02:00:00.000Z', uncached: false });
});

test('offline + belum pernah dibuka (Inertia): halaman sintetis "Offline" memakai versi klien', async () => {
    const { res } = await go(inertiaReq(`${ORIGIN}/prediksi?x=1`), mk({ fetchFn: down }));
    const p = await res.json();
    assert.equal(p.component, 'Offline');
    assert.equal(p.url, '/prediksi?x=1');
    assert.equal(p.version, 'v123');                          // versi klien dipantulkan: tidak memicu muat ulang paksa
    assert.equal(p.props.fsOffline.uncached, true);
    assert.equal(p.props.requestedUrl, '/prediksi?x=1');
});

test('offline (HTML): salinan diberi meta fs-cached-at tepat sekali; tanpa salinan pakai /offline.html', async () => {
    const caches = new MockCaches();
    const htmlPage = () => new Response('<!doctype html><html><head><title>x</title></head><body>ok</body></html>', { headers: { 'Content-Type': 'text/html' } });
    await go(htmlReq(), mk({ caches, fetchFn: htmlPage }));
    const { res } = await go(htmlReq(), mk({ caches, fetchFn: down }));
    const t = await res.text();
    assert.equal((t.match(/fs-cached-at/g) || []).length, 1);
    assert.ok(t.includes('content="2026-10-30T02:00:00.000Z"') && t.includes('<body>ok</body>'));

    const off = await go(htmlReq(`${ORIGIN}/cuaca`), mk({ fetchFn: down, offlinePage: async () => new Response('OFFLINE-SHELL') }));
    assert.equal(await off.res.text(), 'OFFLINE-SHELL');
    const bare = await go(htmlReq(`${ORIGIN}/cuaca`), mk({ fetchFn: down }));
    assert.equal(bare.res.status, 503);
});

test('cache HTML dan Inertia untuk URL yang sama TIDAK bercampur', async () => {
    const caches = new MockCaches();
    await go(htmlReq(), mk({ caches, fetchFn: () => new Response('<html><head></head>HTML</html>') }));
    await go(inertiaReq(), mk({ caches }));
    const h = await go(htmlReq(), mk({ caches, fetchFn: down }));
    const i = await go(inertiaReq(), mk({ caches, fetchFn: down }));
    assert.ok((await h.res.text()).includes('HTML'));
    assert.equal((await i.res.json()).component, 'Ringkasan');
});

// ---------------- status & keamanan ----------------
test('4xx (401/403/404/419/422) diteruskan apa adanya dan TIDAK disimpan', async () => {
    for (const status of [401, 403, 404, 419, 422]) {
        const deps = mk({ fetchFn: () => json({ message: 'x' }, status) });
        const { res } = await go(inertiaReq(), deps);
        assert.equal(res.status, status);
        const c = await deps.caches.open(cacheNames('b1').inertia);
        assert.equal(await c.match(new Request(URL_R)), undefined);
    }
});

test('4xx saat ADA salinan lama: tetap diteruskan (sesi habis 401/419 tidak boleh disamarkan halaman usang)', async () => {
    const caches = new MockCaches();
    await go(inertiaReq(), mk({ caches }));                                   // salinan lama tersimpan
    for (const status of [401, 403, 404, 419]) {
        const { res } = await go(inertiaReq(), mk({ caches, fetchFn: () => json({ message: 'sesi habis' }, status) }));
        assert.equal(res.status, status);
        assert.equal((await res.json()).message, 'sesi habis');
    }
    const c = await caches.open(cacheNames('b1').inertia);                   // dan salinan lama tidak ditimpa respons galat
    assert.equal((await (await c.match(new Request(URL_R))).json()).component, 'Ringkasan');
});

test('5xx: pakai salinan bila ada (diberi tanda), bila tidak ada diteruskan (bukan berpura-pura offline)', async () => {
    const caches = new MockCaches();
    await go(inertiaReq(), mk({ caches }));
    const a = await go(inertiaReq(), mk({ caches, fetchFn: () => json({}, 503) }));
    assert.equal((await a.res.json()).props.fsOffline.uncached, false);
    const b = await go(inertiaReq(`${ORIGIN}/simulasi`), mk({ fetchFn: () => json({ e: 1 }, 500) }));
    assert.equal(b.res.status, 500);
});

test('respons hasil redirect dan non-200 tidak disimpan', async () => {
    const redirected = new Response('{}', { status: 200 });
    Object.defineProperty(redirected, 'redirected', { value: true });
    const deps = mk({ fetchFn: () => redirected });
    await go(inertiaReq(), deps);
    assert.equal(await (await deps.caches.open(cacheNames('b1').inertia)).match(new Request(URL_R)), undefined);
});

test('salinan lebih tua dari batas usia tidak ditampilkan dan dihapus', async () => {
    const caches = new MockCaches();
    await go(inertiaReq(), mk({ caches }));
    const later = () => new Date(new Date('2026-10-30T02:00:00Z').getTime() + MAX_AGE_MS + 1000);
    const { res } = await go(inertiaReq(), mk({ caches, fetchFn: down, now: later }));
    assert.equal((await res.json()).component, 'Offline');
    assert.equal(await (await caches.open(cacheNames('b1').inertia)).match(new Request(URL_R)), undefined);
});

test('jaringan lambat: lewat batas waktu pakai salinan, unduhan susulan memperbarui cache', async () => {
    const caches = new MockCaches();
    await go(inertiaReq(), mk({ caches }));
    const fresh = { ...page, props: { kpis: [9] } };
    const pending = [];
    const slow = () => new Promise((r) => setTimeout(() => r(json(fresh)), 150));
    const res = await respond(inertiaReq(), 'inertia', mk({ caches, fetchFn: slow, timeoutMs: 20, now: () => new Date('2026-10-30T03:00:00Z') }), (p) => pending.push(p));
    assert.deepEqual((await res.json()).props.kpis, [1, 2]);            // sementara: salinan lama (bertanda)
    await new Promise((r) => setTimeout(r, 250));
    await Promise.all(pending);
    const stored = await (await caches.open(cacheNames('b1').inertia)).match(new Request(URL_R));
    assert.deepEqual((await stored.json()).props.kpis, [9]);            // sesudahnya: cache sudah segar
});

test('unduhan yang kalah dari batas waktu lalu GAGAL tidak menjadi unhandled rejection', async () => {
    let unhandled = 0;
    const h = () => { unhandled++; };
    process.on('unhandledRejection', h);
    const late = () => new Promise((_, rej) => setTimeout(() => rej(new Error('putus')), 80));
    await go(inertiaReq(), mk({ fetchFn: late, timeoutMs: 10 }));
    await new Promise((r) => setTimeout(r, 150));
    process.off('unhandledRejection', h);
    assert.equal(unhandled, 0);
});

// ---------------- siklus cache ----------------
test('buildId stabil, tidak bergantung urutan, dan berubah bila revisi berubah', () => {
    const a = [{ url: '/build/a.js', revision: null }, { url: '/offline.html', revision: 'r1' }];
    assert.equal(buildId(a), buildId([...a].reverse()));
    assert.notEqual(buildId(a), buildId([a[0], { url: '/offline.html', revision: 'r2' }]));
    assert.equal(buildId(['/x.js', '/y.js']), buildId(['/y.js', '/x.js']));
});

test('cleanupCaches membuang cache build lama saja; clearUserCaches membuang semua cache data pengguna', async () => {
    const caches = new MockCaches();
    for (const n of ['fs-html-old', 'fs-inertia-old', 'fs-html-b1', 'fs-inertia-b1', 'workbox-precache-v2-https://app.test/']) await caches.open(n);
    await cleanupCaches(caches, 'b1');
    assert.deepEqual((await caches.keys()).sort(), ['fs-html-b1', 'fs-inertia-b1', 'workbox-precache-v2-https://app.test/']);
    await clearUserCaches(caches);
    assert.deepEqual(await caches.keys(), ['workbox-precache-v2-https://app.test/']);   // precache aset tidak ikut terhapus
});
