import { clearLocalUserCaches, fmtCached, useInstallPrompt, useOnline, useStaleInfo } from '@/pwa/hooks';
import { router } from '@inertiajs/react';
import { registerSW } from 'virtual:pwa-register';
import { useEffect, useRef, useState } from 'react';

/** Mendaftarkan service worker dan menampilkan status: offline, data tersimpan (usang), versi baru, dan tombol pasang. */
export default function PwaManager() {
    const online = useOnline();
    const { stale, uncached, cachedAt } = useStaleInfo();
    const { canInstall, install } = useInstallPrompt();
    const [needRefresh, setNeedRefresh] = useState(false);
    const [offlineReady, setOfflineReady] = useState(false);
    const update = useRef(null);

    useEffect(() => {
        if (!import.meta.env.PROD || !('serviceWorker' in navigator)) return undefined;
        let timer;
        update.current = registerSW({
            immediate: true,
            onNeedRefresh: () => setNeedRefresh(true),
            onOfflineReady: () => { setOfflineReady(true); timer = setTimeout(() => setOfflineReady(false), 6000); },
        });
        return () => clearTimeout(timer);
    }, []);

    const at = fmtCached(cachedAt);
    return (
        <div className="fs-pwa" role="status" aria-live="polite">
            {!online && (
                <div className="fs-pwa__bar fs-pwa__bar--off">
                    <span>
                        <b>Anda sedang offline.</b>{' '}
                        {stale && !uncached
                            ? `Menampilkan data tersimpan${at ? ` (diperbarui ${at})` : ''}; data stok mungkin sudah berubah.`
                            : 'Halaman yang belum pernah dibuka tidak dapat ditampilkan.'}{' '}
                        Pencatatan keputusan dinonaktifkan sampai tersambung.
                    </span>
                </div>
            )}
            {online && stale && !uncached && (
                <div className="fs-pwa__bar fs-pwa__bar--off">
                    <span>Menampilkan data tersimpan{at ? ` (diperbarui ${at})` : ''} karena jaringan lambat atau gangguan server.</span>
                    <button type="button" className="fs-pwa__btn" onClick={() => router.reload()}>Muat ulang</button>
                </div>
            )}
            {needRefresh && (
                <div className="fs-pwa__bar fs-pwa__bar--update">
                    <span>Versi baru FarmaSight tersedia.</span>
                    <span>
                        <button type="button" className="fs-pwa__btn" onClick={() => update.current?.(true)}>Muat ulang</button>{' '}
                        <button type="button" className="fs-pwa__btn fs-pwa__btn--quiet" onClick={() => setNeedRefresh(false)}>Nanti</button>
                    </span>
                </div>
            )}
            {offlineReady && <div className="fs-pwa__bar fs-pwa__bar--ok">Aplikasi siap dipakai offline untuk halaman yang pernah dibuka.</div>}
            {canInstall && <button type="button" className="fs-pwa__install" onClick={install}>Pasang aplikasi</button>}
        </div>
    );
}

export { clearLocalUserCaches };
