import { Card } from '@/Components/fs/ui';
import { DrugPicker, Field, TextInput } from '@/Components/fs/forms';
import FarmaSightLayout from '@/Layouts/FarmaSightLayout';
import { Head, useForm } from '@inertiajs/react';

export default function Pemakaian({ facility, isDemo, drugs, today }) {
    const f = useForm({ date: today, note: '', lines: [{ drug: '', quantity: '' }] });
    const e = f.errors;
    const setLine = (i, k, v) => f.setData('lines', f.data.lines.map((l, j) => (j === i ? { ...l, [k]: v } : l)));
    const submit = (ev) => {
        ev.preventDefault();
        f.post(route('stok.pemakaian.simpan'), { preserveScroll: true, onSuccess: () => f.reset('lines', 'note') });
    };
    return (
        <FarmaSightLayout facility={facility} isDemo={isDemo}>
            <Head title="Catat pemakaian" />
            <h1 className="fs-h1">Catat pemakaian</h1>
            <p className="fs-lead">
                Satu pengisian = satu resep/permintaan (tanpa identitas pasien). Stok berkurang otomatis dari batch yang paling dekat kedaluwarsa,
                lalu prediksi dihitung ulang. Obat dalam satu resep juga dipakai untuk analisis keterkaitan obat.
            </p>
            <Card>
                <form onSubmit={submit} noValidate>
                    <div className="fs-grid2">
                        <TextInput label="Tanggal" type="date" max={today} value={f.data.date} onChange={(v) => f.setData('date', v)} error={e.date} />
                        <TextInput label="Catatan (opsional)" value={f.data.note} onChange={(v) => f.setData('note', v)} error={e.note} />
                    </div>
                    <div className="fs-lines" style={{ marginTop: 8 }}>
                        {f.data.lines.map((l, i) => (
                            <div className="fs-line" key={i}>
                                <DrugPicker id={`d${i}`} label={i === 0 ? 'Obat' : `Obat ${i + 1}`} drugs={drugs} value={l.drug} onChange={(v) => setLine(i, 'drug', v)} error={e[`lines.${i}.drug`]} />
                                <TextInput label="Jumlah" type="number" step="any" min="0" value={l.quantity} onChange={(v) => setLine(i, 'quantity', v)} error={e[`lines.${i}.quantity`]} />
                                <div className="fs-field"><label>&nbsp;</label>
                                    {f.data.lines.length > 1 && <button type="button" className="fs-btn fs-btn--ghost" onClick={() => f.setData('lines', f.data.lines.filter((_, j) => j !== i))}>Hapus</button>}
                                </div>
                            </div>
                        ))}
                    </div>
                    {e.lines && <div className="fs-error" role="alert">{e.lines}</div>}
                    <div className="fs-btns">
                        <button type="button" className="fs-btn fs-btn--ghost" onClick={() => f.setData('lines', [...f.data.lines, { drug: '', quantity: '' }])}>+ Tambah obat</button>
                        <button className="fs-btn" type="submit" disabled={f.processing}>Simpan pemakaian</button>
                    </div>
                </form>
            </Card>
        </FarmaSightLayout>
    );
}
