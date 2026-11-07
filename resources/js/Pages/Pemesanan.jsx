import { Badge, Card, EmptyCard, ForecastChart, RiskPill, Tile, num } from '@/Components/fs/ui';
import FarmaSightLayout from '@/Layouts/FarmaSightLayout';
import { useOnline, useStaleInfo } from '@/pwa/hooks';
import { Head, Link, useForm } from '@inertiajs/react';
import { useState } from 'react';

const fmtDate = (iso) => new Date(iso).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' });

function DecisionPanel({ drug, suggestion }) {
    const online = useOnline();
    const { stale } = useStaleInfo();
    // Keputusan atas data usang atau tanpa koneksi tidak boleh dicatat: stok bisa sudah berubah.
    const blocked = !online || stale;
    const [mode, setMode] = useState('idle'); // idle | adjust | dismiss
    const form = useForm({ action: '', final_quantity: '', reason: '', record_order: true });

    const send = (action) => {
        form.transform((d) => ({
            action,
            final_quantity: action === 'adjusted' ? d.final_quantity : null,
            reason: action === 'approved' ? null : d.reason,
            record_order: action !== 'dismissed' && d.record_order,
        }));
        form.post(route('pemesanan.keputusan', drug.drugId), {
            preserveScroll: true,
            onSuccess: () => { form.reset(); setMode('idle'); },
        });
    };
    const cancel = () => { form.clearErrors(); form.reset(); setMode('idle'); };

    return (
        <>
            {mode !== 'dismiss' && (
                <label style={{ display: 'block', fontSize: 13, margin: '10px 0 0' }}>
                    <input type="checkbox" checked={form.data.record_order} onChange={(e) => form.setData('record_order', e.target.checked)} />{' '}
                    Catat juga sebagai pesanan berjalan <span className="fs-muted">(aplikasi tidak memesan ke pemasok)</span>
                </label>
            )}
            {mode === 'idle' && (
                <div className="fs-btns">
                    <button type="button" className="fs-btn" disabled={blocked || form.processing || !suggestion.shouldReorder}
                        onClick={() => send('approved')}>Setujui saran</button>
                    <button type="button" className="fs-btn fs-btn--ghost" disabled={blocked} onClick={() => setMode('adjust')}>Ubah jumlah</button>
                    <button type="button" className="fs-btn fs-btn--ghost" disabled={blocked} onClick={() => setMode('dismiss')}>Abaikan</button>
                </div>
            )}
            {blocked && (
                <p className="fs-warnline" role="status">
                    {!online ? 'Anda offline: keputusan tidak dapat dicatat. Sambungkan lalu coba lagi.'
                        : 'Data yang tampil adalah salinan tersimpan. Muat ulang dulu sebelum mencatat keputusan.'}
                </p>
            )}
            {form.errors.action && <div className="fs-error" role="alert">{form.errors.action}</div>}

            {mode !== 'idle' && (
                <div>
                    {mode === 'adjust' && (
                        <div className="fs-field">
                            <label htmlFor="qty">Jumlah pesan ({drug.unit}){drug.packSize > 1 && `, kelipatan ${drug.packSize}`}</label>
                            <input id="qty" className="fs-input" type="number" min="0" step={drug.packSize || 1} style={{ width: '100%' }}
                                value={form.data.final_quantity} onChange={(e) => form.setData('final_quantity', e.target.value)}
                                aria-invalid={!!form.errors.final_quantity} />
                            {form.errors.final_quantity && <div className="fs-error" role="alert">{form.errors.final_quantity}</div>}
                        </div>
                    )}
                    <div className="fs-field">
                        <label htmlFor="alasan">Alasan</label>
                        <textarea id="alasan" className="fs-textarea" value={form.data.reason}
                            onChange={(e) => form.setData('reason', e.target.value)} aria-invalid={!!form.errors.reason} />
                        {form.errors.reason && <div className="fs-error" role="alert">{form.errors.reason}</div>}
                    </div>
                    <div className="fs-btns">
                        <button type="button" className="fs-btn" disabled={blocked || form.processing}
                            onClick={() => send(mode === 'adjust' ? 'adjusted' : 'dismissed')}>
                            {mode === 'adjust' ? 'Simpan perubahan' : 'Simpan keputusan'}
                        </button>
                        <button type="button" className="fs-btn fs-btn--ghost" onClick={cancel}>Batal</button>
                    </div>
                </div>
            )}
        </>
    );
}

export default function Pemesanan({
    facility, isDemo, hasData, drug, status, suggestion, chart, reasons = [], notes = [], decisions = [], horizonDays = 14,
}) {
    return (
        <FarmaSightLayout facility={facility} isDemo={isDemo}>
            <Head title="Saran pemesanan" />
            <h1 className="fs-h1">Detail prediksi</h1>
            <p className="fs-lead">Tinjau alasan dan jumlah pesan sebelum menyetujui rekomendasi AI.</p>

            {!hasData ? (
                <EmptyCard title="Belum ada hasil prediksi">
                    Prediksi dihitung otomatis setelah obat, stok, dan minimal 8 minggu riwayat pemakaian terisi.
                </EmptyCard>
            ) : (
                <>
                    <div className="fs-crumb">
                        <span>
                            <Link href={route('prediksi')}>PREDIKSI OBAT</Link> / <span style={{ textTransform: 'uppercase' }}>{drug.name}</span>
                        </span>
                        <RiskPill risk={drug.risk}>Risiko {drug.riskLabel.toLowerCase()}</RiskPill>
                    </div>

                    {status !== 'ok' ? (
                        <EmptyCard title="Data belum cukup untuk memberi saran">
                            {notes.join(' ') || 'Tambahkan riwayat pemakaian mingguan agar model dapat memberi perkiraan.'}
                        </EmptyCard>
                    ) : (
                        <>
                            <div className="fs-row" style={{ gridTemplateColumns: 'minmax(0,1.5fr) minmax(0,1fr)' }}>
                                <Card>
                                    <h2 style={{ marginTop: 0 }}>Perkiraan kebutuhan &amp; stok</h2>
                                    <p className="fs-card__sub">
                                        Pemakaian mingguan dan proyeksi {chart.projection.length} minggu ({drug.unit}) • belum tervalidasi
                                    </p>
                                    <ForecastChart history={chart.history} projection={chart.projection} unit={drug.unit} />
                                    <p className="fs-card__sub" style={{ marginTop: 12 }}>
                                        Stok saat ini {num(drug.stock)} {drug.unit}
                                        {drug.onOrder > 0 && ` • sedang dipesan ${num(drug.onOrder)} ${drug.unit}`}
                                    </p>
                                </Card>

                                <Card>
                                    <Badge tone="teal">Saran FarmaSight</Badge>
                                    {suggestion.shouldReorder ? (
                                        <>
                                            <div className="fs-big">{num(suggestion.orderQuantity)} {drug.unit}</div>
                                            <div className="fs-fact" style={{ fontSize: 14, marginTop: 0 }}>Jumlah pesan yang disarankan</div>
                                        </>
                                    ) : (
                                        <>
                                            <div className="fs-big" style={{ fontSize: 26 }}>Belum perlu memesan</div>
                                            <p className="fs-text">
                                                Posisi stok masih di atas titik pesan ulang ({num(suggestion.reorderPoint)} {drug.unit}).
                                            </p>
                                        </>
                                    )}
                                    <hr className="fs-rule" />
                                    <p className="fs-text" style={{ marginBottom: 2 }}>Peluang obat habis</p>
                                    <div className="fs-fact" style={{ marginTop: 0 }}>{suggestion.probability}% dalam {suggestion.horizonDays} hari</div>
                                    <p className="fs-text">Perkiraan stok habis: {suggestion.daysText}</p>
                                    
                                    <dl className="fs-dl" style={{ marginTop: 14 }}>
                                        <dt>Titik pesan ulang</dt><dd>{num(suggestion.reorderPoint)} {drug.unit}</dd>
                                        <dt>Stok pengaman</dt><dd>{num(suggestion.safetyStock)} {drug.unit}</dd>
                                        <dt>Target stok setelah pesan</dt><dd>{num(suggestion.orderUpTo)} {drug.unit}</dd>
                                    </dl>
                                    <DecisionPanel drug={drug} suggestion={suggestion} />
                                </Card>
                            </div>

                            {decisions.length > 0 && (
                                <div style={{ marginBottom: 16 }}>
                                <Card>
                                    <h2 style={{ marginTop: 0 }}>Catatan keputusan</h2>
                                    <p className="fs-card__sub">Sistem tidak memesan obat; ini hanya catatan keputusan petugas.</p>
                                    <ul className="fs-hist">
                                        {decisions.map((d) => (
                                            <li key={d.id}>
                                                <b>{d.actionLabel}</b>
                                                {d.final !== null && ` • ${num(d.final)} ${drug.unit}`} (saran {num(d.suggested)})
                                                <span className="fs-muted"> • {d.user} • {fmtDate(d.at)}</span>
                                                {d.reason && <div className="fs-muted">Alasan: {d.reason}</div>}
                                            </li>
                                        ))}
                                    </ul>
                                </Card>
                                </div>
                            )}

                            <Card>
                                <h2 style={{ marginTop: 0 }}>Penjelasan yang bisa ditinjau</h2>
                                <p className="fs-card__sub">Saran disertai alasan; sistem tidak memesan obat secara otomatis.</p>
                                <div className="fs-tiles">
                                    {reasons.map((r, i) => (
                                        <Tile key={r.key} no={String(i + 1).padStart(2, '0')} title={r.label}>{r.text}</Tile>
                                    ))}
                                </div>
                                <hr className="fs-rule" />
                                <p className="fs-card__sub" style={{ margin: 0 }}>
                                    Keputusan akhir tetap di petugas farmasi.
                                    {' Akurasi model dapat diuji pada layar Simulasi dampak.'}
                                </p>
                            </Card>
                        </>
                    )}
                </>
            )}
        </FarmaSightLayout>
    );
}
