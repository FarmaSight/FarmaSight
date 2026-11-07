import { Badge, Card, RiskPill, Tile, num } from '@/Components/fs/ui';
import { fmtDay } from '@/Components/fs/WeatherPopup';
import FarmaSightLayout from '@/Layouts/FarmaSightLayout';
import { useAutoRefresh } from '@/pwa/hooks';
import { Head, Link, router } from '@inertiajs/react';

const fmtTime = (iso) => new Date(iso).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' });

export default function Cuaca({ facility, isDemo, affected = [], weatherUsed = false, bmkg = null, locationSet = false }) {
    useAutoRefresh(['bmkg', 'affected']);
    const b = bmkg ?? { connected: false, source: { name: 'BMKG', url: 'https://data.bmkg.go.id/prakiraan-cuaca/' } };
    const t = b.trigger;
    const active = b.connected && t && t.level !== 'none';
    const hitDates = new Set((t?.triggers ?? []).map((x) => x.date));
    const target = active && b.related?.[0] ? route('pemesanan', { obat: b.related[0].drugId }) : route('prediksi');
    const loc = b.location ? [b.location.desa, b.location.kecamatan, b.location.kotkab].filter(Boolean).join(', ') : null;

    return (
        <FarmaSightLayout facility={facility} isDemo={isDemo}>
            <Head title="Peringatan cuaca" />
            <h1 className="fs-h1">Peringatan cuaca</h1>
            <p className="fs-lead">Sinyal cuaca memulai pemeriksaan kesiapan stok, bukan memastikan lonjakan penyakit.</p>

            <div className="fs-row fs-row--even">
                <Card>
                    <Badge tone={!b.connected || b.stale ? 'orange' : 'teal'}>
                        {!b.connected ? 'Simulasi peringatan' : b.stale ? 'Data lama' : 'Terhubung ke BMKG'}
                    </Badge>
                    <h2>Sinyal cuaca untuk persiapan stok</h2>
                    <p className="fs-text">
                        FarmaSight memanfaatkan prakiraan cuaca 3 harian BMKG sebagai pemicu pop-up agar petugas meninjau pola kebutuhan
                        dan kesiapan stok.
                    </p>
                    <hr className="fs-rule" />
                    <p className="fs-eyebrow" style={{ color: 'var(--muted)' }}>Sumber data</p>
                    <div className="fs-fact" style={{ marginTop: 0 }}>BMKG • Data Terbuka / prakiraan 3 harian</div>

                    {b.connected ? (
                        <>
                            <p className="fs-text" style={{ marginBottom: 2 }}>{loc}</p>
                            <p className="fs-card__sub" style={{ margin: 0 }}>
                                Diperbarui {fmtTime(b.fetchedAt)}
                                {b.stale && ' • lebih dari 12 jam, tidak memicu pop-up'}
                            </p>
                            <div className="fs-days">
                                {b.days.map((d) => (
                                    <div key={d.date} className={`fs-day${hitDates.has(d.date) ? ' is-hit' : ''}`}>
                                        <b>{fmtDay(d.date)}{d.partial && <span className="fs-muted"> (sisa hari)</span>}</b>
                                        <span>{d.worstDesc || '—'}</span>
                                        <span>{d.rainMm === null ? 'Hujan: tidak tersedia' : `Hujan ±${num(d.rainMm, 1)} mm`}</span>
                                        <span>{d.tempMin !== null ? `${d.tempMin}–${d.tempMax}°C` : '—'}</span>
                                    </div>
                                ))}
                            </div>
                            {t && !t.hasRainField && (
                                <p className="fs-warnline">Data curah hujan tidak ada pada respons BMKG; pemicu hanya memakai teks kondisi cuaca.</p>
                            )}
                        </>
                    ) : (
                        <>
                            <Badge tone="blue">Belum terkoneksi</Badge>
                            <p className="fs-text" style={{ marginTop: 10 }}>
                                Layar ini belum menampilkan cuaca aktual. {locationSet ? 'Menunggu pengambilan pertama dari BMKG; tekan “Perbarui sekarang”.' : 'Admin perlu mengisi kode wilayah (adm4) di menu Pengaturan.'}
                            </p>
                        </>
                    )}
                    <div className="fs-btns" style={{ marginTop: 6 }}>
                        <Link className="fs-btn" href={route('prediksi')}>Lihat obat terkait →</Link>
                        {locationSet && <button type="button" className="fs-btn fs-btn--ghost" onClick={() => router.post(route('cuaca.perbarui'), {}, { preserveScroll: true })}>Perbarui sekarang</button>}
                    </div>
                    <p className="fs-attrib">
                        Sumber data: <a href={b.source.url} target="_blank" rel="noreferrer">BMKG (Badan Meteorologi, Klimatologi, dan Geofisika)</a>
                    </p>
                </Card>

                <Card>
                    <p className="fs-eyebrow">{active ? 'Pop-up saat ini' : 'Pratinjau pop-up'}</p>
                    <div className="fs-popup">
                        <div className="fs-popup__head">
                            <span className="fs-popup__icon" aria-hidden="true">!</span>
                            <div>
                                <div className="fs-popup__title">{active ? t.title : 'Tinjau kesiapan obat musiman'}</div>
                                <div className="fs-card__sub" style={{ margin: 0 }}>
                                    {active ? `Pemicu: prakiraan BMKG • ${t.levelLabel}` : 'Pemicu contoh • data cuaca sintetis'}
                                </div>
                            </div>
                        </div>
                        <hr className="fs-rule" />
                        {active && (
                            <ul className="fs-dialog__trig" style={{ marginTop: 0 }}>
                                {t.triggers.slice(0, 3).map((x) => (
                                    <li key={x.date}>
                                        <b>{fmtDay(x.date)}</b> • {x.desc || 'Hujan'}{x.rainMm !== null && ` • ±${num(x.rainMm, 1)} mm`}
                                    </li>
                                ))}
                            </ul>
                        )}
                        <p className="fs-text" style={{ marginTop: active ? 10 : 0 }}>
                            {active ? t.message
                                : 'Ada sinyal yang perlu ditinjau. Periksa tren pemakaian, stok pengaman, dan obat terkait sebelum memutuskan tindakan.'}
                        </p>
                        <Badge tone="orange">Bukan prediksi penyakit</Badge>
                        <div className="fs-btns">
                            <Link className="fs-btn" href={target}>Tinjau sekarang</Link>
                        </div>
                    </div>
                    <p className="fs-card__sub" style={{ marginTop: 12 }}>
                        {active
                            ? `Pemicu: hujan ≥ ${t.rules.watchMm} mm/hari atau cuaca sedang/lebat/petir. Ambang ini asumsi awal dan belum divalidasi lewat backtest.`
                            : b.connected
                                ? 'Contoh tampilan: saat ini tidak ada sinyal hujan menonjol dalam prakiraan BMKG.'
                                : 'Tampilan ilustratif, belum terhubung ke BMKG atau data epidemiologi.'}
                    </p>
                </Card>
            </div>

            {b.connected && b.related?.length > 0 && (
                <div style={{ marginBottom: 16 }}>
                    <Card>
                        <h2 style={{ marginTop: 0 }}>Obat terkait (daftar musiman)</h2>
                        <p className="fs-card__sub">
                            Daftar obat musiman adalah asumsi awal dan perlu divalidasi apoteker. Diurutkan dari risiko stok tertinggi.
                        </p>
                        <ul className="fs-list">
                            {b.related.map((r) => (
                                <li key={r.drugId}>
                                    <span className={`fs-dot fs-dot--${r.risk}`} aria-hidden="true" />
                                    <div style={{ flex: 1 }}>
                                        <b>{r.name}</b>
                                        <span>{r.stock === null ? '—' : `Stok ${num(r.stock)} ${r.unit}`} • {r.daysText}{r.probability !== null && ` • peluang ${r.probability}%`}</span>
                                    </div>
                                    <RiskPill risk={r.risk}>{r.riskLabel}</RiskPill>
                                    <Link className="fs-link" href={route('pemesanan', { obat: r.drugId })}>
                                        Lihat<span className="fs-sr"> detail {r.name}</span> →
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    </Card>
                </div>
            )}

            <div style={{ marginBottom: 16 }}>
                <Card>
                    <div className="fs-card__head">
                        <h2>Obat yang paling dipengaruhi cuaca historis</h2>
                        {isDemo && <Badge tone="blue">Ada data contoh</Badge>}
                    </div>
                    <p className="fs-card__sub">
                        Pengaruh cuaca historis (lag 0–8 minggu) pada perkiraan 2 minggu ke depan menurut model. Terpisah dari prakiraan BMKG di atas.
                    </p>
                    {!weatherUsed ? (
                        <p className="fs-text">
                            Mesin prediksi saat ini tidak memakai cuaca historis (mesin statistik, atau data cuaca historis belum tersedia).
                            Cuaca dipakai sebagai pemicu peringatan dari prakiraan BMKG di atas.
                        </p>
                    ) : affected.length === 0 ? (
                        <p className="fs-text">Tidak ada obat dengan pengaruh cuaca yang menonjol (minimal 2%).</p>
                    ) : (
                        <ul className="fs-list">
                            {affected.map((a) => (
                                <li key={a.drugId}>
                                    <span className={`fs-dot fs-dot--${a.risk}`} aria-hidden="true" />
                                    <div style={{ flex: 1 }}>
                                        <b>{a.name}</b>
                                        <span>{a.effectPct > 0 ? 'Cuaca menaikkan' : 'Cuaca menurunkan'} perkiraan sekitar {Math.abs(a.effectPct)}%</span>
                                    </div>
                                    <RiskPill risk={a.risk}>{a.riskLabel}</RiskPill>
                                    <Link className="fs-link" href={route('pemesanan', { obat: a.drugId })}>
                                        Lihat<span className="fs-sr"> detail {a.name}</span> →
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    )}
                </Card>
            </div>

            <Card>
                <h2 style={{ marginTop: 0 }}>Tindakan yang disarankan untuk petugas</h2>
                <div className="fs-tiles" style={{ marginTop: 12 }}>
                    <Tile no="01" title="Periksa stok">Cek ketersediaan dan tanggal kedaluwarsa.</Tile>
                    <Tile no="02" title="Tinjau pola">Bandingkan sinyal dengan pemakaian historis.</Tile>
                    <Tile no="03" title="Catat keputusan">Terima, ubah, atau abaikan saran dengan alasan.</Tile>
                </div>
                <hr className="fs-rule" />
                <Badge tone="teal">Petugas memutuskan</Badge>
            </Card>
            <p className="fs-foot">Proposal: prakiraan BMKG 3 harian sebagai pemicu pop-up; manfaatnya tetap perlu diuji melalui backtest.</p>
        </FarmaSightLayout>
    );
}
