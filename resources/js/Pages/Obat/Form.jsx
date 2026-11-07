import { Card } from '@/Components/fs/ui';
import { Field, TextInput } from '@/Components/fs/forms';
import FarmaSightLayout from '@/Layouts/FarmaSightLayout';
import { Head, Link, useForm } from '@inertiajs/react';

export default function Form({ facility, isDemo, drug }) {
    const edit = !!drug;
    const f = useForm({
        code: drug?.code ?? '', name: drug?.name ?? '', unit: drug?.unit ?? 'tablet', category: drug?.category ?? '',
        pack_size: drug?.pack_size ?? 1, lead_time_days: drug?.lead_time_days ?? 7, review_period_days: drug?.review_period_days ?? 7,
        active: drug?.active ?? true,
    });
    const submit = (e) => {
        e.preventDefault();
        edit ? f.put(route('obat.update', drug.id)) : f.post(route('obat.store'));
    };
    const e = f.errors;
    return (
        <FarmaSightLayout facility={facility} isDemo={isDemo}>
            <Head title={edit ? 'Ubah obat' : 'Tambah obat'} />
            <h1 className="fs-h1">{edit ? 'Ubah data obat' : 'Tambah obat'}</h1>
            <p className="fs-lead">Stok tidak diisi di sini: catat lewat <b>Terima stok</b> agar punya batch dan tanggal kedaluwarsa.</p>
            <Card>
                <form onSubmit={submit} noValidate>
                    <div className="fs-grid2">
                        <TextInput label="Kode obat" value={f.data.code} onChange={(v) => f.setData('code', v)} error={e.code}
                            hint="Unik, tanpa spasi. Mis. paracetamol-500" disabled={edit} />
                        <TextInput label="Nama obat" value={f.data.name} onChange={(v) => f.setData('name', v)} error={e.name} />
                        <TextInput label="Satuan" value={f.data.unit} onChange={(v) => f.setData('unit', v)} error={e.unit} hint="tablet, kapsul, botol, sachet…" />
                        <TextInput label="Kategori (opsional)" value={f.data.category} onChange={(v) => f.setData('category', v)} error={e.category} />
                        <TextInput label="Isi kemasan" type="number" min="1" value={f.data.pack_size} onChange={(v) => f.setData('pack_size', v)} error={e.pack_size}
                            hint="Saran pemesanan dibulatkan ke kelipatan ini" />
                        <TextInput label="Waktu tunggu pemesanan (hari)" type="number" min="1" value={f.data.lead_time_days}
                            onChange={(v) => f.setData('lead_time_days', v)} error={e.lead_time_days} hint="Sejak memesan sampai barang tiba" />
                        <TextInput label="Periode tinjau (hari)" type="number" min="1" value={f.data.review_period_days}
                            onChange={(v) => f.setData('review_period_days', v)} error={e.review_period_days} hint="Seberapa sering stok ditinjau/dipesan" />
                    </div>
                    {edit && (
                        <Field label="Status">
                            <label style={{ fontWeight: 400, fontSize: 14 }}>
                                <input type="checkbox" checked={f.data.active} onChange={(ev) => f.setData('active', ev.target.checked)} /> Aktif (dipantau dan diprediksi)
                            </label>
                        </Field>
                    )}
                    <div className="fs-btns">
                        <button className="fs-btn" type="submit" disabled={f.processing}>Simpan</button>
                        <Link className="fs-btn fs-btn--ghost" href={edit ? route('obat.show', drug.id) : route('obat.index')}>Batal</Link>
                    </div>
                </form>
            </Card>
        </FarmaSightLayout>
    );
}
