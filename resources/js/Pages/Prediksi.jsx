import { Badge, Card, EmptyCard, KpiCard, RiskPill, num } from '@/Components/fs/ui';
import FarmaSightLayout from '@/Layouts/FarmaSightLayout';
import { Head, Link } from '@inertiajs/react';
import { useMemo, useState } from 'react';

const RISKS = [
    ['semua', 'Risiko: semua'], ['tinggi', 'Risiko: tinggi'], ['sedang', 'Risiko: sedang'],
    ['pantau', 'Risiko: pantau'], ['rendah', 'Risiko: rendah'], ['tinjau_data', 'Risiko: tinjau data'],
];

function exportCsv(rows, horizon) {
    const esc = (v) => `"${String(v ?? '').replace(/"/g, '""')}"`;
    const head = ['Obat', 'Stok', 'Satuan', 'Estimasi habis', 'Peluang habis (%)', 'Risiko', 'Saran pesan'];
    const lines = rows.map((r) =>
        [r.name, r.stock ?? '', r.unit, r.daysText, r.probability ?? '', r.riskLabel, r.orderQuantity || ''].map(esc).join(','));
    const blob = new Blob(['\uFEFF' + [head.map(esc).join(','), ...lines].join('\r\n')], { type: 'text/csv;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `prediksi-obat-${horizon}-hari.csv`;
    a.click();
    URL.revokeObjectURL(url);
}

export default function Prediksi({ facility, isDemo, hasData, kpis = [], rows = [], horizonDays = 14 }) {
    const [q, setQ] = useState('');
    const [risk, setRisk] = useState('semua');
    const shown = useMemo(
        () => rows.filter((r) => (risk === 'semua' || r.risk === risk) && r.name.toLowerCase().includes(q.trim().toLowerCase())),
        [rows, q, risk],
    );

    return (
        <FarmaSightLayout facility={facility} isDemo={isDemo}>
            <Head title="Prediksi obat" />
            <h1 className="fs-h1">Prediksi obat</h1>
            <p className="fs-lead">Urutkan risiko kekosongan dan tinjau perkiraan sebelum membuat permintaan.</p>

            {!hasData ? (
                <EmptyCard title="Belum ada hasil prediksi">
                    Jalankan <code>php artisan farmasight:run-predictions</code> setelah data obat terisi.
                </EmptyCard>
            ) : (
                <>
                    <div className="fs-row fs-row--kpi3">
                        {kpis.map((k) => <KpiCard key={k.key} value={k.value} label={k.label} note={k.note} tone={k.tone} />)}
                    </div>

                    <div className="fs-toolbar">
                        <label className="fs-sr" htmlFor="cari">Cari nama obat</label>
                        <input id="cari" className="fs-input" type="search" placeholder="Cari nama obat..." value={q}
                            onChange={(e) => setQ(e.target.value)} />
                        <label className="fs-sr" htmlFor="risiko">Filter risiko</label>
                        <select id="risiko" className="fs-select" value={risk} onChange={(e) => setRisk(e.target.value)}>
                            {RISKS.map(([v, l]) => <option key={v} value={v}>{l}</option>)}
                        </select>
                        <span className="fs-chip" title="Horizon ditetapkan saat prediksi dijalankan">Horizon: {horizonDays} hari</span>
                        <button type="button" className="fs-btn" onClick={() => exportCsv(shown, horizonDays)} disabled={!shown.length}>
                            Ekspor ringkasan
                        </button>
                    </div>

                    <Card>
                        <div className="fs-card__head">
                            <h2>Daftar prediksi kekosongan</h2>
                            {isDemo && <Badge tone="blue">Data sintetis</Badge>}
                        </div>
                        <div className="fs-tablewrap">
                            <table className="fs-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Nama obat</th>
                                        <th scope="col">{isDemo ? 'Stok demo' : 'Stok'}</th>
                                        <th scope="col">Estimasi habis</th>
                                        <th scope="col">Peluang</th>
                                        <th scope="col">Risiko</th>
                                        <th scope="col">Tindakan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    {shown.map((r) => (
                                        <tr key={r.drugId}>
                                            <th scope="row" className="fs-strong" style={{ fontSize: 14, color: 'inherit' }}>{r.name}</th>
                                            <td className="fs-muted">{r.stock === null ? '—' : `${num(r.stock)} ${r.unit}`}</td>
                                            <td className="fs-muted">{r.daysText}</td>
                                            <td className="fs-muted">{r.probability === null ? '—' : `${r.probability}%`}</td>
                                            <td><RiskPill risk={r.risk}>{r.riskLabel}</RiskPill></td>
                                            <td>
                                                <Link className="fs-link" href={route('pemesanan', { obat: r.drugId })}>
                                                    Lihat<span className="fs-sr"> detail {r.name}</span> →
                                                </Link>
                                            </td>
                                        </tr>
                                    ))}
                                    {!shown.length && (
                                        <tr><td colSpan={6} className="fs-muted">Tidak ada obat yang cocok dengan filter.</td></tr>
                                    )}
                                </tbody>
                            </table>
                        </div>
                    </Card>
                    <p className="fs-foot">
                        Peluang dan estimasi pada tabel dihitung model; perlu divalidasi pada data historis yang representatif.
                    </p>
                </>
            )}
        </FarmaSightLayout>
    );
}
