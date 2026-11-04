import react from '@vitejs/plugin-react';
import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';
import { VitePWA } from 'vite-plugin-pwa';

// Revisi /offline.html (berkas statis di public/, bukan hasil build) untuk precache.
const offlineRevision = createHash('md5').update(readFileSync('public/offline.html')).digest('hex');

export default defineConfig({
    plugins: [
        laravel({
            input: 'resources/js/app.jsx',
            refresh: true,
        }),
        react(),
        VitePWA({
            // Service worker ditulis sendiri (resources/js/sw.js); Workbox hanya menyuntikkan daftar precache.
            strategies: 'injectManifest',
            srcDir: 'resources/js',
            filename: 'sw.js',
            registerType: 'prompt',        // versi baru menunggu pengguna memilih "Muat ulang"
            injectRegister: false,         // didaftarkan dari komponen PwaManager
            // PENTING: Laravel membangun ke public/build (base "/build/"), tetapi service worker harus di
            // AKAR situs agar scope-nya "/" (mencakup /ringkasan, dst.). Karena itu outDir/base/scope ditetapkan eksplisit.
            outDir: 'public',
            base: '/',
            scope: '/',
            // Manifest sengaja BUKAN dibuat plugin: pada Laravel ia jatuh ke public/build/ (bukan akar), sehingga /manifest.webmanifest
            // akan 404 dan aplikasi tidak dapat dipasang. Manifest statis ada di public/manifest.webmanifest.
            manifest: false,
            injectManifest: {
                // Hanya aset hasil build (di public/build) yang di-precache; URL diberi awalan /build/.
                globDirectory: 'public/build',
                globPatterns: ['**/*.{js,css,woff2,svg,png}'],
                globIgnores: ['**/manifest.json', '**/.vite/**'],
                modifyURLPrefix: { '': '/build/' },
                additionalManifestEntries: [{ url: '/offline.html', revision: offlineRevision }],
                maximumFileSizeToCacheInBytes: 3 * 1024 * 1024,
            },
            devOptions: { enabled: false },
        }),
    ],
});
