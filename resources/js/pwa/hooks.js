import { router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { isUserCache } from './sw-core.js';

export function useOnline() {
    const [online, setOnline] = useState(typeof navigator === 'undefined' ? true : navigator.onLine);
    useEffect(() => {
        const on = () => setOnline(true);
        const off = () => setOnline(false);
        window.addEventListener('online', on);
        window.addEventListener('offline', off);
        setOnline(navigator.onLine);
        return () => { window.removeEventListener('online', on); window.removeEventListener('offline', off); };
    }, []);
    return online;
}

/** Apakah halaman yang tampil adalah SALINAN TERSIMPAN? Dari props.fsOffline (permintaan Inertia yang dilayani cache)
 *  atau meta fs-cached-at (muat ulang penuh yang dilayani cache; hanya berlaku sampai navigasi berikutnya). */
export function useStaleInfo() {
    const { props } = usePage();
    const [metaAt, setMetaAt] = useState(() =>
        typeof document === 'undefined' ? null : document.querySelector('meta[name="fs-cached-at"]')?.content || null);
    useEffect(() => router.on('navigate', () => setMetaAt(null)), []);
    const fs = props.fsOffline;
    return { stale: Boolean(fs || metaAt), uncached: Boolean(fs?.uncached), cachedAt: fs ? fs.cachedAt : metaAt };
}

export function useInstallPrompt() {
    const [evt, setEvt] = useState(null);
    const [installed, setInstalled] = useState(false);
    useEffect(() => {
        const onPrompt = (e) => { e.preventDefault(); setEvt(e); };
        const onInstalled = () => { setInstalled(true); setEvt(null); };
        window.addEventListener('beforeinstallprompt', onPrompt);
        window.addEventListener('appinstalled', onInstalled);
        return () => { window.removeEventListener('beforeinstallprompt', onPrompt); window.removeEventListener('appinstalled', onInstalled); };
    }, []);
    const standalone = typeof window !== 'undefined'
        && (window.matchMedia?.('(display-mode: standalone)').matches || window.navigator.standalone === true);
    return {
        canInstall: Boolean(evt) && !installed && !standalone,
        install: async () => { if (!evt) return; evt.prompt(); try { await evt.userChoice; } finally { setEvt(null); } },
    };
}

/** Hapus cache data pengguna di perangkat ini (dipanggil saat logout; perangkat bersama tidak boleh menyimpan data stok). */
export async function clearLocalUserCaches() {
    try {
        if (typeof caches === 'undefined') return;
        await Promise.all((await caches.keys()).filter(isUserCache).map((k) => caches.delete(k)));
    } catch { /* penyimpanan tidak tersedia: abaikan */ }
}

export const fmtCached = (iso) => (iso ? new Date(iso).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) : null);

/** Muat ulang data halaman secara berkala (hanya props tertentu) agar stok/prediksi/cuaca terkini tanpa muat ulang manual.
 *  Berhenti saat tab tersembunyi atau offline; segera menyegarkan saat tab kembali aktif. */
export function useAutoRefresh(only, ms = 60000) {
    const online = useOnline();
    const [lastAt, setLastAt] = useState(() => new Date());
    useEffect(() => {
        if (!online) return undefined;
        const tick = () => {
            if (document.visibilityState !== 'visible') return;
            router.reload({ only, preserveScroll: true, preserveState: true, onSuccess: () => setLastAt(new Date()) });
        };
        const id = setInterval(tick, ms);
        document.addEventListener('visibilitychange', tick);
        return () => { clearInterval(id); document.removeEventListener('visibilitychange', tick); };
    }, [online, ms, JSON.stringify(only)]);
    return { online, lastAt };
}
