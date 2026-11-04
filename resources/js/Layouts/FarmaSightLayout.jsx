import '../../css/farmasight.css';
import { Badge } from '@/Components/fs/ui';
import PwaManager from '@/Components/fs/PwaManager';
import { clearLocalUserCaches } from '@/pwa/hooks';
import { Link, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';

const NAV = [
    ['ringkasan', 'Ringkasan'],
    ['prediksi', 'Prediksi obat'],
    ['cuaca', 'Peringatan cuaca'],
    ['pemesanan', 'Saran pemesanan'],
    ['keterkaitan', 'Keterkaitan obat'],
    ['simulasi', 'Simulasi dampak'],
];

export default function FarmaSightLayout({ facility = 'Fasilitas kesehatan', isDemo = true, children }) {
    const { auth } = usePage().props;
    const [open, setOpen] = useState(false);

    useEffect(() => {
        const onKey = (e) => e.key === 'Escape' && setOpen(false);
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, []);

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

                <div className="fs-side__label">WORKSPACE</div>
                <nav className="fs-nav" aria-label="Menu utama">
                    {NAV.map(([name, label], i) => (
                        <Link
                            key={name}
                            href={route(name)}
                            aria-current={route().current(name) ? 'page' : undefined}
                            onClick={() => setOpen(false)}
                        >
                            <span className="fs-nav__no">{String(i + 1).padStart(2, '0')}</span>
                            {label}
                        </Link>
                    ))}
                </nav>

                <div className="fs-side__foot">
                    {isDemo && <span className="fs-pill">MODE DEMO</span>}
                    <div>Tanpa identitas pasien</div>
                    {isDemo && <div>Contoh data sintetis</div>}
                    {auth?.user && (
                        <div className="fs-user">
                            <span>{auth.user.name}</span>
                            <button type="button" onClick={async () => { await clearLocalUserCaches(); router.post(route('logout')); }}>Keluar</button>
                        </div>
                    )}
                </div>
            </aside>
            {open && <div className="fs-scrim" onClick={() => setOpen(false)} aria-hidden="true" />}

            <div className="fs-main">
                <header className="fs-top">
                    <button
                        type="button" className="fs-menu-btn" aria-expanded={open} aria-controls="fs-sidebar"
                        onClick={() => setOpen((v) => !v)}
                    >
                        Menu
                    </button>
                    <div style={{ flex: 1 }}>
                        <div className="fs-top__name">{facility}</div>
                        {isDemo && <div className="fs-top__sub">Prototipe • belum terhubung ke sistem stok atau BMKG</div>}
                    </div>
                    {isDemo && <Badge tone="teal">Prototipe • data simulasi</Badge>}
                </header>
                <main className="fs-content">{children}</main>
            </div>
            <PwaManager />
        </div>
    );
}
