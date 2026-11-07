import { Badge, Card } from '@/Components/fs/ui';
import { Field, TextInput, fmtDateTime } from '@/Components/fs/forms';
import FarmaSightLayout from '@/Layouts/FarmaSightLayout';
import { Head, router, useForm } from '@inertiajs/react';
import { useState } from 'react';

const csrf = () => decodeURIComponent((document.cookie.match(/XSRF-TOKEN=([^;]+)/) || [])[1] || '');

export default function Index({ facility, isDemo, settings, drugCodes, bmkg, tokens, newToken, apiBase }) {
    const f = useForm({ ...settings });
    const e = f.errors;
    const [probe, setProbe] = useState(null);
    const tk = useForm({ name: '' });

    const test = async () => {
        setProbe({ busy: true });
        try {
            const r = await fetch(route('pengaturan.bmkg.uji'), {
                method: 'POST', credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': csrf() },
                body: JSON.stringify({ adm4: f.data.bmkg_adm4 }),
            });
            setProbe(await r.json());
        } catch { setProbe({ ok: false, message: 'Tidak dapat menghubungi server.' }); }
    };
    const curl = `curl -X POST ${apiBase}/stock/dispenses \\
  -H "Authorization: Bearer TOKEN_ANDA" -H "Content-Type: application/json" \\
  -d '{"external_ref":"RESEP-1001","date":"2026-11-06","items":[{"code":"paracetamol-500","quantity":20}]}'`;

    return (
        <FarmaSightLayout facility={facility} isDemo={isDemo}>
            <Head title="Pengaturan" />
            <h1 className="fs-h1">Pengaturan &amp; integrasi</h1>
            <p className="fs-lead">Perubahan langsung berlaku dan memicu perhitungan ulang prediksi.</p>

            <form onSubmit={(ev) => { ev.preventDefault(); f.put(route('pengaturan.simpan'), { preserveScroll: true }); }} noValidate>
                <Card>
                    <h2 style={{ marginTop: 0 }}>Fasilitas &amp; prediksi</h2>
                    <div className="fs-grid2">
                        <TextInput label="Nama fasilitas" value={f.data.facility_name} onChange={(v) => f.setData('facility_name', v)} error={e.facility_name} />
                        <TextInput label="Tingkat layanan target (%)" type="number" value={f.data.service_level} onChange={(v) => f.setData('service_level', v)} error={e.service_level}
                            hint="Makin tinggi = stok pengaman makin besar. Umum: 90–97." />
                        <TextInput label="Horizon prediksi (hari)" type="number" value={f.data.horizon_days} onChange={(v) => f.setData('horizon_days', v)} error={e.horizon_days} />
                        <TextInput label="Peringatan kedaluwarsa (hari sebelum ED)" type="number" value={f.data.expiry_warning_days} onChange={(v) => f.setData('expiry_warning_days', v)} error={e.expiry_warning_days} />
                    </div>
                </Card>
                <div style={{ marginTop: 16 }}><Card>
                    <div className="fs-card__head"><h2 style={{ marginTop: 0 }}>Cuaca BMKG</h2>
                        {bmkg.lastFetch ? <Badge tone="teal">Terakhir {fmtDateTime(bmkg.lastFetch)}</Badge> : <Badge tone="orange">Belum pernah diambil</Badge>}</div>
                    <p className="fs-card__sub">Prakiraan 3 hari per desa/kelurahan, diperbarui otomatis tiap 3 jam. Sumber: BMKG (data.bmkg.go.id).</p>
                    <div className="fs-grid2">
                        <TextInput label="Kode wilayah (adm4)" value={f.data.bmkg_adm4} onChange={(v) => f.setData('bmkg_adm4', v)} error={e.bmkg_adm4}
                            placeholder="11.73.03.2014" hint="Format NN.NN.NN.NNNN, kode desa/kelurahan fasilitas (daftar Kemendagri)" />
                        <div className="fs-field"><label>&nbsp;</label>
                            <button type="button" className="fs-btn fs-btn--ghost" onClick={test} disabled={probe?.busy}>Uji kode ke BMKG</button>
                            {bmkg.location && <span className="fs-muted" style={{ marginLeft: 10, fontSize: 12 }}>Saat ini: {bmkg.location.desa}, {bmkg.location.kecamatan}</span>}
                        </div>
                        <TextInput label="Ambang “perlu ditinjau” (mm hujan/hari)" type="number" value={f.data.bmkg_watch_mm} onChange={(v) => f.setData('bmkg_watch_mm', v)} error={e.bmkg_watch_mm} />
                        <TextInput label="Ambang “prioritas tinggi” (mm hujan/hari)" type="number" value={f.data.bmkg_alert_mm} onChange={(v) => f.setData('bmkg_alert_mm', v)} error={e.bmkg_alert_mm}
                            hint="Ambang awal berasal dari klasifikasi hujan BMKG; sesuaikan setelah diuji." />
                    </div>
                    {probe && !probe.busy && <p className={probe.ok ? 'fs-text' : 'fs-error'} role="status">{probe.ok ? '✓ ' : ''}{probe.message}</p>}
                    <Field label="Obat musiman untuk pop-up cuaca (kode, pisahkan koma)" error={e.bmkg_watchlist} htmlFor="wl">
                        <textarea id="wl" className="fs-textarea" value={f.data.bmkg_watchlist} onChange={(ev) => f.setData('bmkg_watchlist', ev.target.value)} />
                        <div className="fs-hint">Kode yang ada: {drugCodes.slice(0, 30).join(', ') || '—'}. Daftar awal adalah asumsi; validasikan dengan apoteker.</div>
                    </Field>
                    <div className="fs-btns" style={{ marginTop: 10 }}>
                        <button type="button" className="fs-btn fs-btn--ghost" onClick={() => router.post(route('pengaturan.bmkg.perbarui'), {}, { preserveScroll: true })}>Ambil prakiraan sekarang</button>
                    </div>
                </Card></div>
                <div className="fs-btns"><button className="fs-btn" type="submit" disabled={f.processing}>Simpan pengaturan</button></div>
            </form>

            <div style={{ marginTop: 24 }}><Card>
                <h2 style={{ marginTop: 0 }}>Integrasi sistem stok (API)</h2>
                <p className="fs-card__sub">Hubungkan SIMRS/sistem apotek/gudang agar stok dan pemakaian masuk otomatis, tanpa input ganda. Kirim ulang aman: <code>external_ref</code> mencegah transaksi ganda.</p>
                {newToken && (
                    <div className="fs-flash fs-flash--ok" role="status">
                        Token baru (salin sekarang, tidak akan ditampilkan lagi):
                        <div className="fs-code" style={{ marginTop: 6 }}>{newToken}</div>
                    </div>
                )}
                <form onSubmit={(ev) => { ev.preventDefault(); tk.post(route('pengaturan.token'), { preserveScroll: true, onSuccess: () => tk.reset() }); }}>
                    <div className="fs-toolbar" style={{ alignItems: 'flex-start' }}>
                        <div><input className="fs-input" placeholder="Nama integrasi, mis. SIMRS Apotek" aria-label="Nama integrasi" value={tk.data.name} onChange={(ev) => tk.setData('name', ev.target.value)} />
                            {tk.errors.name && <div className="fs-error">{tk.errors.name}</div>}</div>
                        <button className="fs-btn" type="submit" disabled={tk.processing}>Buat token</button>
                    </div>
                </form>
                {tokens.length > 0 && <div className="fs-tablewrap"><table className="fs-table">
                    <thead><tr><th>Nama</th><th>Dibuat</th><th>Terakhir dipakai</th><th /></tr></thead>
                    <tbody>{tokens.map((t) => (
                        <tr key={t.id}><td>{t.name} {t.revoked && <Badge tone="red">Dicabut</Badge>}</td><td>{fmtDateTime(t.createdAt)}</td><td>{fmtDateTime(t.lastUsedAt)}</td>
                            <td>{!t.revoked && <button type="button" className="fs-linkbtn" onClick={() => confirm('Cabut token ini? Sistem yang memakainya berhenti terhubung.') && router.delete(route('pengaturan.token.cabut', t.id), { preserveScroll: true })}>Cabut</button>}</td></tr>))}</tbody>
                </table></div>}
                <details style={{ marginTop: 12, fontSize: 13 }}>
                    <summary style={{ cursor: 'pointer', fontWeight: 600 }}>Endpoint & contoh</summary>
                    <ul className="fs-muted">
                        <li><code>GET {apiBase}/drugs</code> — daftar obat + stok</li>
                        <li><code>PUT {apiBase}/drugs/&#123;kode&#125;</code> — daftarkan/ubah obat (name, unit, pack_size, lead_time_days…)</li>
                        <li><code>POST {apiBase}/stock/receipts</code> — penerimaan (code, quantity, batch_no, expiry_date, date, external_ref)</li>
                        <li><code>POST {apiBase}/stock/dispenses</code> — satu resep (items[code, quantity], date, external_ref)</li>
                        <li><code>POST {apiBase}/stock/snapshot</code> — samakan saldo (items[code, quantity]) bila sistem asal hanya mengekspor saldo</li>
                        <li><code>GET {apiBase}/predictions</code> — prediksi terkini</li>
                    </ul>
                    <div className="fs-code">{curl}</div>
                </details>
            </Card></div>
        </FarmaSightLayout>
    );
}
