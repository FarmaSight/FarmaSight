/**
 * Inti service worker FarmaSight: murni (tanpa DOM/Workbox) dan menerima dependensi lewat argumen, sehingga dapat diuji di Node.
 *
 * Strategi: network-first dengan batas waktu untuk halaman aplikasi (GET), dua cache TERPISAH:
 *  - fs-html-<build>    : navigasi penuh (HTML)
 *  - fs-inertia-<build> : permintaan Inertia (JSON). Dipisah karena URL sama dipakai keduanya.
 * Tidak pernah menyimpan: POST, reload parsial Inertia, respons non-200, respons hasil redirect, halaman auth/profil.
 * Data yang dilayani dari cache SELALU diberi tanda (props.fsOffline / meta fs-cached-at) agar UI dapat menyatakan bahwa data usang.
 */
import { CACHE_PREFIX_HTML, CACHE_PREFIX_INERTIA, MAX_AGE_MS, NETWORK_TIMEOUT_MS, PAGE_PATHS, STAMP_HEADER } from './constants.js';

export const cacheNames = (build) => ({ html: `${CACHE_PREFIX_HTML}${build}`, inertia: `${CACHE_PREFIX_INERTIA}${build}` });
export const isUserCache = (name) => name.startsWith(CACHE_PREFIX_HTML) || name.startsWith(CACHE_PREFIX_INERTIA);

/** ID build stabil dari daftar precache (tanpa perlu variabel build-time). Cache halaman dikaitkan dengan build agar tidak
 *  menyimpan HTML yang merujuk aset berhash dari versi lama. */
export function buildId(manifest) {
    const s = manifest.map((e) => (typeof e === 'string' ? e : `${e.url}|${e.revision}`)).sort().join(',');
    let h = 5381;
    for (let i = 0; i < s.length; i++) h = (((h << 5) + h) + s.charCodeAt(i)) >>> 0;
    return h.toString(36);
}

/** 'inertia' | 'html' | null (null = service worker tidak ikut campur). */
export function classify(request, origin) {
    if (request.method !== 'GET') return null;
    let url;
    try { url = new URL(request.url); } catch { return null; }
    if (url.origin !== origin) return null;
    if (!PAGE_PATHS.some((p) => url.pathname === p || url.pathname.startsWith(`${p}/`))) return null;
    const h = request.headers;
    // Reload parsial hanya memuat sebagian props; menyimpannya akan merusak halaman tersimpan.
    if (h.get('X-Inertia-Partial-Data') || h.get('X-Inertia-Partial-Component')) return null;
    if (h.get('X-Inertia') === 'true') return 'inertia';
    if (request.mode === 'navigate' || (h.get('Accept') || '').includes('text/html')) return 'html';
    return null;
}

const keyFor = (request) => new Request(request.url, { method: 'GET' });          // tanpa header khusus: kunci stabil
const cacheable = (res) => res.status === 200 && !res.redirected && (res.type === 'basic' || res.type === 'default');

function withTimeout(promise, ms) {
    let t;
    return Promise.race([promise, new Promise((_, reject) => { t = setTimeout(() => reject(new Error('timeout')), ms); })])
        .finally(() => clearTimeout(t));
}

async function stamp(res, date) {
    const headers = new Headers(res.headers);
    headers.set(STAMP_HEADER, date.toISOString());
    return new Response(await res.arrayBuffer(), { status: 200, statusText: res.statusText, headers });
}

async function readFresh(cache, key, now) {
    const hit = await cache.match(key);
    if (!hit) return null;
    const at = Date.parse(hit.headers.get(STAMP_HEADER) || '');
    if (!Number.isFinite(at) || now().getTime() - at > MAX_AGE_MS) {
        await cache.delete(key);
        return null;
    }
    return hit;
}

const inertiaHeaders = { 'Content-Type': 'application/json', 'X-Inertia': 'true', Vary: 'X-Inertia' };

async function staleInertia(cached) {
    let page;
    try { page = await cached.clone().json(); } catch { return cached; }
    page.props = { ...(page.props || {}), fsOffline: { cachedAt: cached.headers.get(STAMP_HEADER), uncached: false } };
    return new Response(JSON.stringify(page), { status: 200, headers: inertiaHeaders });
}

async function staleHtml(cached) {
    const at = cached.headers.get(STAMP_HEADER) || '';
    const html = (await cached.text()).replace(/<head[^>]*>/i, (m) => `${m}<meta name="fs-cached-at" content="${at}">`);
    return new Response(html, { status: 200, headers: { 'Content-Type': 'text/html; charset=utf-8' } });
}

/** Halaman Inertia sintetis 'Offline' untuk URL yang belum pernah dibuka (dirender klien, memakai layout aplikasi). */
function offlineInertia(request) {
    const u = new URL(request.url);
    const path = u.pathname + u.search;
    const page = {
        component: 'Offline', url: path, version: request.headers.get('X-Inertia-Version') || '',
        props: { errors: {}, requestedUrl: path, fsOffline: { cachedAt: null, uncached: true } },
    };
    return new Response(JSON.stringify(page), { status: 200, headers: inertiaHeaders });
}

const plain503 = () => new Response('Offline', { status: 503, headers: { 'Content-Type': 'text/plain; charset=utf-8' } });

/**
 * @param deps { caches, fetchFn, build, now?, timeoutMs?, offlinePage?: () => Promise<Response|undefined> }
 * @param waitUntil fungsi untuk memperpanjang umur event (penyimpanan cache berjalan di belakang layar)
 */
export async function respond(request, kind, deps, waitUntil) {
    const { caches, fetchFn, build, now = () => new Date(), timeoutMs = NETWORK_TIMEOUT_MS, offlinePage = async () => undefined } = deps;
    const cache = await caches.open(cacheNames(build)[kind]);
    const key = keyFor(request);

    const network = Promise.resolve().then(() => fetchFn(request)).then((res) => {
        if (cacheable(res)) waitUntil(stamp(res.clone(), now()).then((s) => cache.put(key, s)).catch(() => {}));
        return res;
    });

    let res = null;
    try { res = await withTimeout(network, timeoutMs); } catch { res = null; }
    if (res && res.status < 500) return res;       // 2xx/3xx/4xx diteruskan apa adanya (401/419/422 tidak boleh disamarkan)

    const cached = await readFresh(cache, key, now);
    if (cached) return kind === 'inertia' ? staleInertia(cached) : staleHtml(cached);
    if (res) return res;                           // 5xx tanpa salinan: teruskan, jangan berpura-pura offline
    return kind === 'inertia' ? offlineInertia(request) : (await offlinePage()) || plain503();
}

/** Hapus cache halaman dari build lama. */
export async function cleanupCaches(caches, build) {
    const keep = new Set(Object.values(cacheNames(build)));
    await Promise.all((await caches.keys()).filter((k) => isUserCache(k) && !keep.has(k)).map((k) => caches.delete(k)));
}

/** Hapus SEMUA cache data pengguna (dipanggil saat logout agar perangkat bersama tidak menyimpan data stok). */
export async function clearUserCaches(caches) {
    await Promise.all((await caches.keys()).filter(isUserCache).map((k) => caches.delete(k)));
}
