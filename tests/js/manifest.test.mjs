import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, existsSync } from 'node:fs';
import { PAGE_PATHS } from '../../resources/js/pwa/constants.js';

const root = new URL('../../', import.meta.url);
const read = (p) => readFileSync(new URL(p, root));
const manifest = JSON.parse(read('public/manifest.webmanifest'));

// Ukuran PNG dibaca dari header (tanpa dependensi).
const pngSize = (p) => { const b = read(p); assert.equal(b.toString('ascii', 1, 4), 'PNG', `${p} bukan PNG`); return [b.readUInt32BE(16), b.readUInt32BE(20)]; };

test('manifest: field wajib agar dapat dipasang', () => {
    for (const k of ['name', 'short_name', 'start_url', 'display', 'icons', 'scope', 'id', 'theme_color', 'background_color']) assert.ok(manifest[k], k);
    assert.equal(manifest.display, 'standalone');
    assert.ok(manifest.short_name.length <= 12);
});

test('manifest: start_url berada dalam scope dan merupakan halaman aplikasi', () => {
    assert.ok(manifest.start_url.startsWith(manifest.scope));
    assert.ok(PAGE_PATHS.includes(manifest.start_url));
});

test('manifest: ikon ada, bertipe PNG, dan ukurannya sesuai deklarasi', () => {
    const purposes = new Set();
    for (const i of manifest.icons) {
        const path = `public${i.src}`;
        assert.ok(existsSync(new URL(path, root)), `${i.src} tidak ada`);
        const [w, h] = pngSize(path);
        assert.equal(`${w}x${h}`, i.sizes, i.src);
        purposes.add(i.purpose);
    }
    assert.ok(purposes.has('any') && purposes.has('maskable'));            // wajib ada ikon biasa DAN maskable
    assert.ok(manifest.icons.some((i) => i.sizes === '192x192') && manifest.icons.some((i) => i.sizes === '512x512'));
});

test('Blade: tautan manifest, ikon apple, dan theme-color konsisten dengan manifest; tanpa font eksternal', () => {
    const blade = read('resources/views/app.blade.php').toString();
    assert.ok(blade.includes('href="/manifest.webmanifest"'));
    assert.ok(blade.includes(`name="theme-color" content="${manifest.theme_color}"`));
    assert.ok(existsSync(new URL('public/icons/apple-touch-icon.png', root)) && blade.includes('/icons/apple-touch-icon.png'));
    assert.deepEqual(pngSize('public/icons/apple-touch-icon.png'), [180, 180]);
    assert.ok(!blade.includes('fonts.bunny.net'), 'font eksternal tidak boleh ada: gagal offline dan membocorkan permintaan ke pihak ketiga');
});

test('offline.html: mandiri (tanpa sumber daya eksternal) agar tampil saat offline', () => {
    const html = read('public/offline.html').toString();
    assert.ok(!/(src|href)=["']https?:/i.test(html) && !/@import|url\(http/i.test(html));
    assert.ok(html.includes('lang="id"') && html.includes('location.reload()'));
});

test('service worker: halaman yang disimpan tidak mencakup auth/profil/logout', () => {
    for (const bad of ['/login', '/register', '/logout', '/profile', '/password', '/forgot-password']) {
        assert.ok(!PAGE_PATHS.some((p) => bad === p || bad.startsWith(`${p}/`)), bad);
    }
});
