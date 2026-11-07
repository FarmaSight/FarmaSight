import { Card } from '@/Components/fs/ui';
import { DrugPicker, TextInput, fmtDate } from '@/Components/fs/forms';
import { num } from '@/Components/fs/ui';
import FarmaSightLayout from '@/Layouts/FarmaSightLayout';
import { Head, router, useForm } from '@inertiajs/react';

export default function Penyesuaian({ facility, isDemo, drugs, prefill, expired, today }) {
    const f = useForm({ drug: prefill || '', counted: '', date: today, reason: 'Opname fisik' });
    const e = f.errors;
    const writeOff = (b) => router.post(route('stok.hapusbuku', b.id), { reason: 'Kedaluwarsa' }, { preserveScroll: true });
    return (
        <FarmaSightLayout facility={facility} isDemo={isDemo}>
            <Head title="Opname / penyesuaian" />
            <h1 className="fs-h1">Opname / penyesuaian stok</h1>
            <p className="fs-lead">Samakan stok di aplikasi dengan hasil hitung fisik. Selisih dicatat beserta alasannya dan bukan dihitung sebagai pemakaian.</p>
            <Card>
                <form onSubmit={(ev) => { ev.preventDefault(); f.post(route('stok.penyesuaian.simpan')); }} noValidate>
                    <div className="fs-grid2">
                        <DrugPicker drugs={drugs} value={f.data.drug} onChange={(v) => f.setData('drug', v)} error={e.drug} />
                        <TextInput label="Hasil hitung fisik (total)" type="number" step="any" min="0" value={f.data.counted} onChange={(v) => f.setData('counted', v)} error={e.counted} />
                        <TextInput label="Tanggal" type="date" max={today} value={f.data.date} onChange={(v) => f.setData('date', v)} error={e.date} />
                        <TextInput label="Alasan" value={f.data.reason} onChange={(v) => f.setData('reason', v)} error={e.reason} hint="Mis. opname bulanan, barang rusak, salah catat" />
                    </div>
                    <div className="fs-btns"><button className="fs-btn" type="submit" disabled={f.processing}>Simpan penyesuaian</button></div>
                </form>
            </Card>
            {expired.length > 0 && (
                <div style={{ marginTop: 16 }}><Card>
                    <h2 style={{ marginTop: 0 }}>Batch kedaluwarsa masih tercatat</h2>
                    <p className="fs-card__sub">Batch ini tidak ikut dipakai pada pemakaian. Hapus buku setelah barang dimusnahkan.</p>
                    <div className="fs-tablewrap"><table className="fs-table">
                        <thead><tr><th>Obat</th><th>Batch</th><th>ED</th><th className="fs-num">Sisa</th><th /></tr></thead>
                        <tbody>{expired.map((b) => (
                            <tr key={b.id}><td>{b.drug}</td><td>{b.batchNo ?? '—'}</td><td>{fmtDate(b.expiry)}</td><td className="fs-num">{num(b.remaining, 2)} {b.unit}</td>
                                <td><button type="button" className="fs-linkbtn" onClick={() => writeOff(b)}>Hapus buku</button></td></tr>))}</tbody>
                    </table></div>
                </Card></div>
            )}
        </FarmaSightLayout>
    );
}
