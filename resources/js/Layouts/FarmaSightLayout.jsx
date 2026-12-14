import '../../css/farmasight.css';
import PwaManager from '@/Components/fs/PwaManager';
import { Badge } from '@/Components/fs/ui';
import { clearLocalUserCaches } from '@/pwa/hooks';
import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

const GROUPS = [
    ['ANALITIK', [
        ['ringkasan', 'Ringkasan'],
        ['prediksi', 'Prediksi obat'],
        ['cuaca', 'Peringatan cuaca'],
        ['pemesanan', 'Saran pemesanan'],
        ['keterkaitan', 'Keterkaitan obat'],
        ['simulasi', 'Simulasi dampak'],
    ]],
    ['STOK', [
        ['obat.index', 'Daftar obat', 'obat*'],
        ['stok.pemakaian', 'Catat pemakaian'],
        ['stok.terima', 'Terima stok'],
        ['stok.penyesuaian', 'Opname / penyesuaian'],
        ['pesanan.index', 'Pesanan berjalan'],
        ['stok.riwayat', 'Riwayat transaksi'],
    ]],
    ['ADMIN', [
        ['impor.index', 'Impor data CSV'],
        ['pengaturan', 'Pengaturan & integrasi'],
        ['pengguna.index', 'Pengguna'],
    ], true],
];

export default function FarmaSightLayout({ facility = 'Fasilitas kesehatan', isDemo = false, children }) {
    const { auth, flash, isAdmin, publicDemo } = usePage().props;
    const [open, setOpen] = useState(false);
    const [msg, setMsg] = useState(null);

    useEffect(() => {
        const onKey = (e) => e.key === 'Escape' && setOpen(false);
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, []);
    useEffect(() => {
        if (flash?.success || flash?.error) {
            setMsg(flash);
            const t = setTimeout(() => setMsg(null), 8000);
            return () => clearTimeout(t);
        }
        return undefined;
    }, [flash?.success, flash?.error]);

    let n = 0;
    return (
        <div className="fs-app">
            <aside className={`fs-side${open ? ' is-open' : ''}`} id="fs-sidebar">
                <div className="fs-brand">
                    <div className="fs-brand__mark" aria-hidden="true">F</div>
                    <div>
                        <div className="fs-brand__name">FarmaSight</div>
                        <div className="fs-brand__tag">AI STOCK INTELLIGENCE</div>
                    </div>
                </div>

                <nav className="fs-nav fs-nav--tight" aria-label="Menu utama" style={{ overflowY: 'auto' }}>
                    {GROUPS.filter(([, , adminOnly]) => !adminOnly || isAdmin).map(([title, items]) => (
                        <div key={title}>
                            <div className="fs-nav__group">{title}</div>
                            {items.map(([name, label, pattern]) => {
                                n += 1;
                                return (
                                    <Link key={name} href={route(name)} onClick={() => setOpen(false)}
                                        aria-current={route().current(pattern || name) ? 'page' : undefined}>
                                        <span className="fs-nav__no">{String(n).padStart(2, '0')}</span>
                                        {label}
                                    </Link>
                                );
                            })}
                        </div>
                    ))}
                </nav>

                <div className="fs-side__foot">
                    {isDemo && <span className="fs-pill">DATA CONTOH</span>}
                    <div>Tanpa identitas pasien</div>
                    {publicDemo && (
                        <div className="fs-user">
                            <span>Petugas demo</span>
                            <button type="button" onClick={() => router.post(route('demo.reset'))}>Ulangi demo</button>
                        </div>
                    )}
                    {!publicDemo && auth?.user && (
                        <div className="fs-user">
                            <Link href={route('profile.edit')} style={{ color: '#fff', textDecoration: 'none' }}>{auth.user.name}</Link>
                            <button type="button" onClick={async () => { await clearLocalUserCaches(); router.post(route('logout')); }}>Keluar</button>
                        </div>
                    )}
                </div>
            </aside>
            {open && <div className="fs-scrim" onClick={() => setOpen(false)} aria-hidden="true" />}

            <div className="fs-main">
                <header className="fs-top">
                    <button type="button" className="fs-menu-btn" aria-expanded={open} aria-controls="fs-sidebar" onClick={() => setOpen((v) => !v)}>
                        Menu
                    </button>
                    <div style={{ flex: 1 }}>
                        <div className="fs-top__name">{facility}</div>
                        {publicDemo && <div className="fs-top__sub">Perubahan bersifat sementara. Gunakan data contoh saja.</div>}
                        {!publicDemo && isDemo && <div className="fs-top__sub">Berisi data contoh • hapus dengan <code>php artisan farmasight:clear-demo</code> sebelum memakai data asli</div>}
                    </div>
                    {isDemo && <Badge tone="orange">Data contoh</Badge>}
                </header>
                <main className="fs-content">
                    {msg?.success && <div className="fs-flash fs-flash--ok" role="status">{msg.success}</div>}
                    {msg?.error && <div className="fs-flash fs-flash--err" role="alert">{msg.error}</div>}
                    {children}
                </main>
            </div>
            {!publicDemo && <PwaManager />}
        </div>
    );
}
