import { Card } from '@/Components/fs/ui';
import FarmaSightLayout from '@/Layouts/FarmaSightLayout';
import { useOnline } from '@/pwa/hooks';
import { Head, Link, router } from '@inertiajs/react';

/** Ditampilkan oleh service worker untuk halaman yang belum pernah dibuka saat offline (komponen Inertia sintetis). */
export default function Offline({ requestedUrl }) {
    const online = useOnline();
    return (
        <FarmaSightLayout facility="FarmaSight" isDemo={false}>
            <Head title="Offline" />
            <h1 className="fs-h1">Halaman belum tersimpan</h1>
            <p className="fs-lead">Halaman ini belum pernah dibuka di perangkat ini, jadi belum ada salinan yang bisa ditampilkan.</p>
            <Card className="fs-empty">
                <h2>{online ? 'Koneksi kembali' : 'Anda sedang offline'}</h2>
                <p className="fs-text">
                    {online ? 'Silakan muat ulang halaman ini.' : 'Sambungkan ke internet lalu coba lagi. Halaman yang pernah Anda buka tetap tersedia sebagai data tersimpan.'}
                </p>
                <div className="fs-btns" style={{ justifyContent: 'center' }}>
                    <button type="button" className="fs-btn" disabled={!online} onClick={() => router.visit(requestedUrl || '/ringkasan')}>Coba lagi</button>
                    <Link className="fs-btn fs-btn--ghost" href={route('ringkasan')}>Ke Ringkasan</Link>
                </div>
            </Card>
        </FarmaSightLayout>
    );
}
