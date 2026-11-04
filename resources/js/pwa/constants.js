// Halaman aplikasi yang boleh disimpan untuk pemakaian offline (hanya GET). Halaman auth/profil sengaja TIDAK termasuk.
export const PAGE_PATHS = ['/ringkasan', '/prediksi', '/cuaca', '/pemesanan', '/keterkaitan', '/simulasi'];

export const CACHE_PREFIX_HTML = 'fs-html-';
export const CACHE_PREFIX_INERTIA = 'fs-inertia-';
export const STAMP_HEADER = 'x-fs-cached-at';

// Data stok lebih tua dari ini dianggap usang dan tidak ditampilkan lagi saat offline.
export const MAX_AGE_MS = 7 * 24 * 60 * 60 * 1000;
// Jaringan lambat ("lie-fi"): setelah ini pakai salinan tersimpan, tetapi unduhan tetap berjalan untuk memperbarui cache.
export const NETWORK_TIMEOUT_MS = 4000;
