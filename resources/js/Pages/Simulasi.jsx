import { Badge, Card, KpiCard, num } from '@/Components/fs/ui';
import FarmaSightLayout from '@/Layouts/FarmaSightLayout';
import { useOnline } from '@/pwa/hooks';
import { Head, router, usePage } from '@inertiajs/react';
import { useState } from 'react';

function resultText(key, r) {
    if (!r) return '—';
    const change = r.changePct === null ? '' : ` (${r.changePct >= 0 ? 'turun' : 'naik'} ${num(Math.abs(r.changePct), 1)}%)`;
    switch (key) {
        case 'stockout_days': return `${num(r.baseline, 1)} → ${num(r.farmasight, 1)} hari${change}`;
        case 'expiry_risk': return `${num(r.baseline, 1)} → ${num(r.farmasight, 1)}${change}`;
        case 'wape': return `${num(r.baseline, 1)}% → ${num(r.farmasight, 1)}%${change}`;
        case 'interval_coverage': return `${num(r.farmasight, 1)}%`;
        default: return '—';
    }
}

const dir = (v, down = 'turun', up = 'naik') => (v >= 0 ? down : up);

function MatchedCard({ m, isDemo }) {
    return (
        <div style={{ marginBottom: 16 }}>
            <Card>
                <div className="fs-card__head">
                    <h2>Perbandingan pada titik operasi yang sama</h2>
                    <Badge tone="teal">Perbandingan yang sah</Badge>
                </div>
                <p className="fs-card__sub">
                    Acuan: AMC + buffer {Math.round(m.amcBuffer * 100)}% (praktik LPLPO) • persediaan {num(m.amcCover, 2)} minggu,{' '}
                    {num(m.amcStockouts, 1)} hari kosong
                </p>
                <div className="fs-tiles fs-tiles--2">
                    <div className="fs-tile">
                        <div className="fs-tile__head">Hari obat kosong, pada persediaan yang sama</div>
                        <div className="fs-big" style={{ fontSize: 30 }}>
                            {m.stockoutReduction === null ? '—' : `${dir(m.stockoutReduction)} ${num(Math.abs(m.stockoutReduction), 1)}%`}
                        </div>
                        {m.fsStockoutsSameCover !== null && (
                            <div className="fs-stat">{num(m.amcStockouts, 1)} → {num(m.fsStockoutsSameCover, 1)} hari</div>
                        )}
                    </div>
                    <div className="fs-tile">
                        <div className="fs-tile__head">Persediaan, pada hari kosong yang sama</div>
                        <div className="fs-big" style={{ fontSize: 30 }}>
                            {m.inventoryReduction === null ? '—' : `${dir(m.inventoryReduction)} ${num(Math.abs(m.inventoryReduction), 1)}%`}
                        </div>
                        {m.fsCoverSameStockouts !== null && (
                            <div className="fs-stat">{num(m.amcCover, 2)} → {num(m.fsCoverSameStockouts, 2)} minggu</div>
                        )}
                    </div>
                </div>
                <table className="fs-mini">
                    <caption className="fs-sr">Kurva FarmaSight: tingkat layanan, persediaan, dan hari kosong</caption>
                    <thead>
                        <tr><th scope="col">Tingkat layanan FarmaSight</th><th scope="col">Persediaan (minggu)</th><th scope="col">Hari kosong</th></tr>
                    </thead>
                    <tbody>
                        {m.curve.map((p) => (
                            <tr key={p.service}><td>{Math.round(p.service * 100)}%</td><td>{num(p.cover, 2)}</td><td>{num(p.stockouts, 1)}</td></tr>
                        ))}
                    </tbody>
                </table>
                <p className="fs-card__sub" style={{ marginTop: 12 }}>
                    Satu dataset dan satu simulasi: angka dapat berubah pada data lain. {isDemo && 'Data sintetis: hanya menunjukkan mesin berjalan, bukan bukti manfaat di lapangan. '}
                    {m.note}
                </p>
            </Card>
        </div>
    );
}

export default function Simulasi({
    facility, isDemo, targets = [], rows = [], hasRun, testWeeks, assumptions = [], skipped = [], generatedAt, matched = null,
}) {
    const { errors } = usePage().props;
    const [busy, setBusy] = useState(false);
    const online = useOnline();
    const run = () => router.post(route('simulasi.jalankan'), {}, { onStart: () => setBusy(true), onFinish: () => setBusy(false) });

    return (
        <FarmaSightLayout facility={facility} isDemo={isDemo}>
            <Head title="Simulasi dampak" />
            <h1 className="fs-h1">Simulasi dampak</h1>
            <p className="fs-lead">Target proposal bukan hasil aktual; bandingkan dengan baseline AMC setelah backtest dijalankan.</p>

            <div className="fs-row fs-row--kpi">
                {targets.map((t) => <KpiCard key={t.label} {...{ value: t.value, label: t.label, note: t.note, tone: t.tone }} />)}
            </div>

            {errors?.backtest && <div className="fs-banner" role="alert">{errors.backtest}</div>}

            {hasRun && matched && <MatchedCard m={matched} isDemo={isDemo} />}

            <div className="fs-row fs-row--main">
                <Card>
                    <div className="fs-card__head">
                        <h2>Rencana evaluasi</h2>
                        {hasRun ? <Badge tone="teal">Hasil backtest</Badge> : <Badge tone="orange">Belum diuji</Badge>}
                    </div>
                    {hasRun && (
                        <p className="fs-card__sub">
                            {testWeeks} minggu uji
                            {generatedAt && ` • dijalankan ${new Date(generatedAt).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' })}`}
                        </p>
                    )}
                    <div className="fs-tablewrap">
                        <table className="fs-table">
                            <thead>
                                <tr>
                                    <th scope="col">Indikator</th>
                                    <th scope="col">Target proposal</th>
                                    <th scope="col">Validasi</th>
                                    {hasRun && <th scope="col">Hasil (AMC → FarmaSight)</th>}
                                    {hasRun && <th scope="col">Status</th>}
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((r) => (
                                    <tr key={r.key}>
                                        <th scope="row" className="fs-strong" style={{ fontSize: 13, color: 'inherit' }}>{r.label}</th>
                                        <td style={{ color: 'var(--teal)', fontWeight: 700 }}>{r.target}</td>
                                        <td className="fs-muted">{r.validation}</td>
                                        {hasRun && <td>{resultText(r.key, r.result)}</td>}
                                        {hasRun && (
                                            <td>
                                                {r.result?.met === true && <Badge tone="teal">Tercapai</Badge>}
                                                {r.result?.met === false && <Badge tone="orange">Belum tercapai</Badge>}
                                                {(!r.result || r.result.met === null) && <span className="fs-muted">—</span>}
                                            </td>
                                        )}
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    {hasRun && matched && (
                        <p className="fs-card__sub" style={{ marginTop: 10 }}>
                            Tabel ini membandingkan dua titik operasi yang berbeda (layanan FarmaSight vs buffer AMC), sehingga tidak boleh
                            dipakai sebagai klaim dampak. Gunakan perbandingan pada persediaan yang sama di atas.
                        </p>
                    )}
                    <div className="fs-btns">
                        <button type="button" className="fs-btn" onClick={run} disabled={busy || !online} title={online ? undefined : 'Butuh koneksi internet'}>
                            {busy ? 'Menjalankan backtest…' : hasRun ? 'Jalankan ulang backtest' : 'Jalankan backtest'}
                        </button>
                    </div>
                    {hasRun && isDemo && (
                        <p className="fs-card__sub" style={{ marginTop: 12 }}>
                            Data sintetis: hasil ini hanya menunjukkan mesin berjalan, bukan bukti manfaat di lapangan.
                        </p>
                    )}
                    {hasRun && (assumptions.length > 0 || skipped.length > 0) && (
                        <details style={{ marginTop: 10, fontSize: 13 }}>
                            <summary style={{ cursor: 'pointer', fontWeight: 600 }}>Asumsi simulasi</summary>
                            <ul className="fs-muted">
                                {assumptions.map((a) => <li key={a}>{a}</li>)}
                                {skipped.map((a) => <li key={a}>Dilewati: {a}</li>)}
                            </ul>
                        </details>
                    )}
                </Card>

                <Card>
                    <h2 style={{ marginTop: 0 }}>Alur backtest</h2>
                    <p className="fs-card__sub">Data historis 6–12 bulan • target 10–20 obat dalam prototyping</p>
                    <ol className="fs-steps">
                        <li><span className="fs-steps__no">1</span><div><b>Baseline</b><span className="fs-muted">Perhitungan AMC saat ini</span></div></li>
                        <li><span className="fs-steps__no">2</span><div><b>Prediksi</b><span className="fs-muted">Rentang kebutuhan dan risiko</span></div></li>
                        <li><span className="fs-steps__no">3</span><div><b>Saran</b><span className="fs-muted">Titik pesan ulang dan kuantitas</span></div></li>
                        <li><span className="fs-steps__no">4</span><div><b>Evaluasi</b><span className="fs-muted">Bandingkan pada data yang sama</span></div></li>
                    </ol>
                </Card>
            </div>

            <section className="fs-warn">
                <h2>Target proposal ≠ hasil yang sudah terbukti</h2>
                <p>Model, pengaruh cuaca, dan manfaat operasional harus diuji melalui backtest. Klaim hasil baru dibuat setelah validasi data representatif.</p>
            </section>
            <p className="fs-foot">Rencana proposal: konsep memakai data sintetis/publik, lalu validasi dengan data mitra jika akses disetujui.</p>
        </FarmaSightLayout>
    );
}
