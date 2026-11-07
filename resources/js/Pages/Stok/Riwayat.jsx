import { Card, EmptyCard } from '@/Components/fs/ui';
import { Pager } from '@/Components/fs/forms';
import FarmaSightLayout from '@/Layouts/FarmaSightLayout';
import { MovementTable } from '@/Pages/Obat/Show';
import { Head, router } from '@inertiajs/react';
import { useState } from 'react';

export default function Riwayat({ facility, isDemo, filters, drugs, types, rows, page }) {
    const [f, setF] = useState(filters);
    const apply = (ev) => { ev.preventDefault(); router.get(route('stok.riwayat'), { ...f, page: 1 }, { preserveState: true, replace: true }); };
    return (
        <FarmaSightLayout facility={facility} isDemo={isDemo}>
            <Head title="Riwayat transaksi" />
            <h1 className="fs-h1">Riwayat transaksi stok</h1>
            <p className="fs-lead">Buku besar semua penerimaan, pemakaian, penyesuaian, dan hapus buku. Transaksi yang salah catat bisa dibatalkan.</p>
            <form className="fs-toolbar" onSubmit={apply}>
                <select className="fs-select" aria-label="Obat" value={f.obat} onChange={(e) => setF({ ...f, obat: e.target.value })}>
                    <option value="">Semua obat</option>{drugs.map((d) => <option key={d.code} value={d.code}>{d.name}</option>)}
                </select>
                <select className="fs-select" aria-label="Jenis" value={f.jenis} onChange={(e) => setF({ ...f, jenis: e.target.value })}>
                    <option value="">Semua jenis</option>{Object.entries(types).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                </select>
                <input className="fs-input" type="date" aria-label="Dari tanggal" value={f.dari} onChange={(e) => setF({ ...f, dari: e.target.value })} />
                <input className="fs-input" type="date" aria-label="Sampai tanggal" value={f.sampai} onChange={(e) => setF({ ...f, sampai: e.target.value })} />
                <button className="fs-btn" type="submit">Terapkan</button>
            </form>
            {rows.length === 0 ? <EmptyCard title="Belum ada transaksi">Transaksi muncul di sini setelah stok diterima atau dipakai.</EmptyCard> : (
                <Card><MovementTable rows={rows} /><Pager page={page} only={['rows', 'page', 'filters']} /></Card>
            )}
        </FarmaSightLayout>
    );
}
