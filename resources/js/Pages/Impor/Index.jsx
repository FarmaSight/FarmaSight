import { Card } from '@/Components/fs/ui';
import { Field } from '@/Components/fs/forms';
import FarmaSightLayout from '@/Layouts/FarmaSightLayout';
import { Head, useForm, usePage } from '@inertiajs/react';

const HELP = {
    obat: 'Kolom: kode, nama, satuan, kemasan, waktu_tunggu_hari, periode_tinjau_hari, kategori. Langkah 1.',
    stok: 'Kolom: kode, jumlah, no_batch, kedaluwarsa, tanggal_terima, pemasok. Langkah 2: stok awal. Jangan impor file yang sama dua kali.',
    pemakaian: 'Kolom: kode, tanggal, jumlah, hari_kosong. Riwayat kebutuhan (6–12 bulan) agar prediksi langsung akurat. Tidak mengubah stok.',
    resep: 'Kolom: id_resep, kode. Satu baris per obat dalam resep. Untuk analisis keterkaitan obat. Tanpa identitas pasien.',
};

export default function Index({ facility, isDemo, types }) {
    const { importResult } = usePage().props;
    const f = useForm({ type: 'obat', file: null });
    return (
        <FarmaSightLayout facility={facility} isDemo={isDemo}>
            <Head title="Impor data CSV" />
            <h1 className="fs-h1">Impor data CSV</h1>
            <p className="fs-lead">
                Untuk memindahkan data dari sistem stok yang ada (ekspor ke CSV/Excel). Semua baris diperiksa dulu: jika ada yang salah, tidak ada yang masuk dan Anda mendapat daftar baris bermasalah.
                Untuk sambungan otomatis, lihat <b>Pengaturan &amp; integrasi</b> (API).
            </p>
            <Card>
                <form onSubmit={(ev) => { ev.preventDefault(); f.post(route('impor.store'), { forceFormData: true, preserveScroll: true, onSuccess: () => f.reset('file') }); }}>
                    <Field label="Jenis data" htmlFor="type">
                        <select id="type" className="fs-select" value={f.data.type} onChange={(e) => f.setData('type', e.target.value)}>
                            {Object.entries(types).map(([k, v]) => <option key={k} value={k}>{v}</option>)}
                        </select>
                        <div className="fs-hint">{HELP[f.data.type]}</div>
                    </Field>
                    <p className="fs-text" style={{ marginTop: 8 }}><a className="fs-link" href={route('impor.templat', f.data.type)}>Unduh templat CSV {f.data.type}</a></p>
                    <Field label="File CSV (maks. 5 MB)" error={f.errors.file} htmlFor="file">
                        <input id="file" type="file" accept=".csv,text/csv,text/plain" onChange={(e) => f.setData('file', e.target.files[0] ?? null)} />
                    </Field>
                    {f.errors.type && <div className="fs-error">{f.errors.type}</div>}
                    <div className="fs-btns"><button className="fs-btn" type="submit" disabled={f.processing || !f.data.file}>{f.processing ? 'Memproses…' : 'Impor'}</button></div>
                </form>
            </Card>
            {importResult && (
                <div style={{ marginTop: 16 }}><Card>
                    {importResult.ok ? (
                        <>
                            <h2 style={{ marginTop: 0 }}>Berhasil: {importResult.imported.toLocaleString('id-ID')} baris/data diimpor</h2>
                            {importResult.notes.map((n) => <p className="fs-text" key={n}>{n}</p>)}
                        </>
                    ) : (
                        <>
                            <h2 style={{ marginTop: 0, color: 'var(--red)' }}>Tidak ada data yang diimpor</h2>
                            <p className="fs-text">Perbaiki file lalu unggah ulang:</p>
                            <ul className="fs-hist">{importResult.errors.map((m) => <li key={m}>{m}</li>)}</ul>
                        </>
                    )}
                </Card></div>
            )}
        </FarmaSightLayout>
    );
}
