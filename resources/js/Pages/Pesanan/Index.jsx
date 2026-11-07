import { Badge, Card, num } from '@/Components/fs/ui';
import { DrugPicker, TextInput, fmtDate } from '@/Components/fs/forms';
import FarmaSightLayout from '@/Layouts/FarmaSightLayout';
import { Head, Link, router, useForm } from '@inertiajs/react';

export default function Index({ facility, isDemo, open, recent, drugs, prefill, today }) {
    const f = useForm({ drug: prefill.drug, quantity: prefill.quantity, ordered_on: today, expected_on: '', supplier: '', note: '' });
    const e = f.errors;
    const cancel = (id) => confirm('Batalkan pesanan ini?') && router.post(route('pesanan.batal', id), {}, { preserveScroll: true });
    const Row = ({ o, actions }) => (
        <tr>
            <td>{o.drug}<div className="fs-muted" style={{ fontSize: 12 }}>#{o.id}{o.supplier && ` • ${o.supplier}`}</div></td>
            <td className="fs-num">{num(o.received)} / {num(o.quantity)} {o.unit}</td>
            <td>{fmtDate(o.orderedOn)}</td>
            <td>{fmtDate(o.expectedOn)} {o.late && <Badge tone="red">Terlambat</Badge>}</td>
            <td>{actions ? <><Link className="fs-link" href={route('stok.terima', { pesanan: o.id })}>Terima</Link>{' • '}<button type="button" className="fs-linkbtn" onClick={() => cancel(o.id)}>Batalkan</button></> : o.statusLabel}</td>
        </tr>
    );
    const Head_ = () => <thead><tr><th>Obat</th><th className="fs-num">Diterima / dipesan</th><th>Dipesan</th><th>Perkiraan tiba</th><th /></tr></thead>;
    return (
        <FarmaSightLayout facility={facility} isDemo={isDemo}>
            <Head title="Pesanan berjalan" />
            <h1 className="fs-h1">Pesanan berjalan</h1>
            <p className="fs-lead">Catatan pesanan yang sudah Anda buat ke pemasok. Aplikasi tidak memesan sendiri; pencatatan ini membuat prediksi memperhitungkan barang yang akan tiba.</p>
            <Card>
                <h2 style={{ marginTop: 0 }}>Catat pesanan baru</h2>
                <form onSubmit={(ev) => { ev.preventDefault(); f.post(route('pesanan.store'), { onSuccess: () => f.reset('quantity', 'note') }); }} noValidate>
                    <div className="fs-grid2">
                        <DrugPicker drugs={drugs} value={f.data.drug} onChange={(v) => f.setData('drug', v)} error={e.drug} />
                        <TextInput label="Jumlah dipesan" type="number" step="any" min="0" value={f.data.quantity} onChange={(v) => f.setData('quantity', v)} error={e.quantity} />
                        <TextInput label="Tanggal pesan" type="date" max={today} value={f.data.ordered_on} onChange={(v) => f.setData('ordered_on', v)} error={e.ordered_on} />
                        <TextInput label="Perkiraan tiba (opsional)" type="date" value={f.data.expected_on} onChange={(v) => f.setData('expected_on', v)} error={e.expected_on} hint="Kosong = tanggal pesan + waktu tunggu obat" />
                        <TextInput label="Pemasok (opsional)" value={f.data.supplier} onChange={(v) => f.setData('supplier', v)} error={e.supplier} />
                        <TextInput label="Catatan (opsional)" value={f.data.note} onChange={(v) => f.setData('note', v)} error={e.note} />
                    </div>
                    <div className="fs-btns"><button className="fs-btn" type="submit" disabled={f.processing}>Catat pesanan</button></div>
                </form>
            </Card>
            <div style={{ marginTop: 16 }}><Card>
                <h2 style={{ marginTop: 0 }}>Menunggu barang ({open.length})</h2>
                {open.length === 0 ? <p className="fs-text">Tidak ada pesanan berjalan.</p> : <div className="fs-tablewrap"><table className="fs-table"><Head_ /><tbody>{open.map((o) => <Row key={o.id} o={o} actions />)}</tbody></table></div>}
            </Card></div>
            {recent.length > 0 && <div style={{ marginTop: 16 }}><Card>
                <h2 style={{ marginTop: 0 }}>Selesai / dibatalkan</h2>
                <div className="fs-tablewrap"><table className="fs-table"><Head_ /><tbody>{recent.map((o) => <Row key={o.id} o={o} />)}</tbody></table></div>
            </Card></div>}
        </FarmaSightLayout>
    );
}
