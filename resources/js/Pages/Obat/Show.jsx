import { Badge, BarChart, Card, RiskPill, num } from '@/Components/fs/ui';
import { fmtDate, fmtDateTime } from '@/Components/fs/forms';
import FarmaSightLayout from '@/Layouts/FarmaSightLayout';
import { useAutoRefresh } from '@/pwa/hooks';
import { Head, Link, router } from '@inertiajs/react';

const EXP = { expired: ['red', 'Kedaluwarsa'], soon: ['orange', 'Segera ED'], ok: ['teal', 'Aman'], unknown: ['blue', 'Tanpa ED'] };

export function MovementTable({ rows, canVoid = true }) {
    const cancel = (g) => confirm('Batalkan transaksi ini? Stok dan pemakaian akan dikembalikan.')
        && router.post(route('stok.batal', g), {}, { preserveScroll: true });
    return (
        <div className="fs-tablewrap">
            <table className="fs-table">
                <thead><tr><th>Tanggal</th><th>Jenis</th>{rows[0]?.drug && <th>Obat</th>}<th className="fs-num">Jumlah</th><th className="fs-num">Saldo</th><th>Oleh / catatan</th><th /></tr></thead>
                <tbody>
                    {rows.map((m) => (
                        <tr key={m.id} style={m.voided ? { opacity: 0.5, textDecoration: 'line-through' } : undefined}>
                            <td>{fmtDate(m.date)}</td><td>{m.typeLabel}</td>
                            {m.drug && <td>{m.drug.name}</td>}
                            <td className="fs-num" style={{ color: m.quantity < 0 ? 'var(--red)' : 'var(--teal)' }}>{m.quantity > 0 ? '+' : ''}{num(m.quantity, 2)}</td>
                            <td className="fs-num">{num(m.balanceAfter, 2)}</td>
                            <td className="fs-muted">{m.user ?? (m.source === 'api' ? 'API' : m.source === 'import' ? 'Impor' : '—')}{m.note && ` • ${m.note}`}</td>
                            <td>{canVoid && !m.voided && m.type !== 'writeoff' && <button type="button" className="fs-linkbtn" onClick={() => cancel(m.group)}>Batalkan</button>}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}

export default function Show({ facility, isDemo, drug, batches, movements, orders, usage, prediction }) {
    useAutoRefresh(['drug', 'batches', 'movements', 'orders', 'usage', 'prediction']);
    const writeOff = (b) => {
        const reason = prompt('Alasan hapus buku batch ini (mis. kedaluwarsa, rusak):', 'Kedaluwarsa');
        if (reason !== null) router.post(route('stok.hapusbuku', b.id), { reason }, { preserveScroll: true });
    };
    return (
        <FarmaSightLayout facility={facility} isDemo={isDemo}>
            <Head title={drug.name} />
            <div className="fs-crumb"><span><Link href={route('obat.index')}>DAFTAR OBAT</Link> / {drug.code.toUpperCase()}</span>
                {prediction && <RiskPill risk={prediction.risk}>Risiko {prediction.riskLabel.toLowerCase()}</RiskPill>}</div>
            <div className="fs-card__head">
                <div>
                    <h1 className="fs-h1">{drug.name}</h1>
                    <p className="fs-lead">
                        Stok <b>{num(drug.stock)} {drug.unit}</b>{drug.onOrder > 0 && ` • dipesan ${num(drug.onOrder)}`}
                        {!drug.active && ' • nonaktif'} • waktu tunggu {drug.lead_time_days} hari • kemasan {drug.pack_size}
                    </p>
                </div>
                <div className="fs-btns" style={{ marginTop: 0 }}>
                    <Link className="fs-btn" href={route('stok.terima', { obat: drug.code })}>Terima stok</Link>
                    <Link className="fs-btn fs-btn--ghost" href={route('stok.penyesuaian', { obat: drug.code })}>Opname</Link>
                    <Link className="fs-btn fs-btn--ghost" href={route('obat.edit', drug.id)}>Ubah data</Link>
                </div>
            </div>

            <div className="fs-row fs-row--main">
                <Card>
                    <h2 style={{ marginTop: 0 }}>Batch di gudang</h2>
                    <p className="fs-card__sub">Pemakaian mengambil batch dengan kedaluwarsa terdekat lebih dulu (FEFO).</p>
                    {batches.length === 0 ? <p className="fs-text">Belum ada stok. Catat lewat “Terima stok”.</p> : (
                        <div className="fs-tablewrap"><table className="fs-table">
                            <thead><tr><th>No. batch</th><th>Kedaluwarsa</th><th className="fs-num">Sisa</th><th>Diterima</th><th /></tr></thead>
                            <tbody>{batches.map((b) => (
                                <tr key={b.id}>
                                    <td>{b.batchNo ?? '—'}</td>
                                    <td>{fmtDate(b.expiry)} <Badge tone={EXP[b.status][0]}>{EXP[b.status][1]}</Badge></td>
                                    <td className="fs-num">{num(b.remaining, 2)}</td>
                                    <td className="fs-muted">{fmtDate(b.receivedOn)}{b.supplier && ` • ${b.supplier}`}</td>
                                    <td>{b.status === 'expired' && <button type="button" className="fs-linkbtn" onClick={() => writeOff(b)}>Hapus buku</button>}</td>
                                </tr>))}</tbody>
                        </table></div>
                    )}
                </Card>
                <Card>
                    <h2 style={{ marginTop: 0 }}>Prediksi</h2>
                    {prediction ? (
                        <>
                            <div className="fs-fact">Perkiraan habis: {prediction.daysText}</div>
                            <p className="fs-text">Peluang habis {prediction.probability}% dalam horizon prediksi.
                                {prediction.orderQuantity > 0 && ` Saran pesan ${num(prediction.orderQuantity)} ${drug.unit}.`}</p>
                            <Link className="fs-btn" href={route('pemesanan', { obat: drug.code })}>Lihat saran pemesanan →</Link>
                        </>
                    ) : <p className="fs-text">Belum cukup riwayat pemakaian (minimal 8 minggu) untuk prediksi obat ini.</p>}
                    {orders.length > 0 && (<><hr className="fs-rule" /><p className="fs-text">Pesanan berjalan:</p>
                        <ul className="fs-hist">{orders.map((o) => (
                            <li key={o.id}>{num(o.remaining)} {drug.unit}{o.expectedOn && ` • perkiraan tiba ${fmtDate(o.expectedOn)}`}
                                {' '}<Link className="fs-link" href={route('stok.terima', { pesanan: o.id })}>Terima</Link></li>))}</ul></>)}
                </Card>
            </div>

            {usage.length > 0 && (
                <div style={{ marginBottom: 16 }}><Card>
                    <h2 style={{ marginTop: 0 }}>Pemakaian mingguan</h2>
                    <p className="fs-card__sub">12 minggu terakhir yang sudah lengkap ({drug.unit})</p>
                    <BarChart weeks={usage} label={`Pemakaian mingguan ${drug.name}`} />
                </Card></div>
            )}

            <Card>
                <div className="fs-card__head"><h2 style={{ marginTop: 0 }}>Transaksi terakhir</h2>
                    <Link className="fs-link" href={route('stok.riwayat', { obat: drug.code })}>Semua riwayat →</Link></div>
                {movements.length === 0 ? <p className="fs-text">Belum ada transaksi.</p> : <MovementTable rows={movements} />}
                <p className="fs-foot">Saldo menunjukkan nilai saat transaksi dicatat. Waktu terakhir dicatat: {fmtDateTime(movements[0]?.at)}</p>
            </Card>
        </FarmaSightLayout>
    );
}
