import { Badge, BarChart, Card, KpiCard, num } from '@/Components/fs/ui';
import WeatherPopup from '@/Components/fs/WeatherPopup';
import FarmaSightLayout from '@/Layouts/FarmaSightLayout';
import { useAutoRefresh } from '@/pwa/hooks';
import { Head, Link } from '@inertiajs/react';

const RISK_TONE = { tinggi: 'red', sedang: 'orange', pantau: 'blue', rendah: 'teal' };

function EmptyState() {
    return (
        <Card className="fs-empty">
            <h2>Belum ada hasil prediksi</h2>
            <p className="fs-text">
                Tambahkan obat lalu catat stok masuk dan pemakaian (atau impor riwayat CSV). Prediksi muncul otomatis setelah ada riwayat pemakaian minimal 8 minggu.
                {' '}<Link className="fs-link" href={route('obat.index')}>Buka daftar obat →</Link>
            </p>
        </Card>
    );
}

function WeatherCard({ bmkg }) {
    if (!bmkg?.connected) {
        return (
            <Card>
                <Badge tone="blue">Sinyal cuaca</Badge>
                <h2>Persiapan kebutuhan musiman</h2>
                <p className="fs-text">Belum terhubung. Admin dapat mengisi kode wilayah di menu Pengaturan untuk mengaktifkan prakiraan BMKG.</p>
                <hr className="fs-rule" />
                <p className="fs-text">Saran awal • keputusan tetap pada petugas</p>
                <Link className="fs-btn" href={route('cuaca')}>Tinjau peringatan</Link>
            </Card>
        );
    }
    const t = bmkg.trigger;
    const tone = { alert: 'red', watch: 'orange', none: 'blue' }[t.level];
    const maxRain = Math.max(0, ...bmkg.days.map((d) => d.rainMm ?? 0));
    const updated = new Date(bmkg.fetchedAt).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' });
    return (
        <Card>
            <Badge tone={tone}>Sinyal cuaca</Badge>
            <h2>Persiapan kebutuhan musiman</h2>
            <p className="fs-text">
                {t.level === 'none' ? t.message : `${t.levelLabel}: prakiraan hujan hingga ±${num(maxRain, 1)} mm/hari dalam 3 hari ke depan.`}
            </p>
            {bmkg.stale && <p className="fs-warnline">Prakiraan sudah lebih dari 12 jam dan belum diperbarui.</p>}
            <hr className="fs-rule" />
            <p className="fs-text">Saran awal • keputusan tetap pada petugas</p>
            <Link className="fs-btn" href={route('cuaca')}>Tinjau peringatan</Link>
            <p className="fs-attrib">Sumber: <a href={bmkg.source.url} target="_blank" rel="noreferrer">{bmkg.source.name}</a> • diperbarui {updated}</p>
        </Card>
    );
}

export default function Ringkasan({
    facility, isDemo, hasData, kpis = [], priority = null, pattern = null, review = [], horizonDays = 14, generatedAt = null, weatherAlert = null,
}) {
    const { lastAt } = useAutoRefresh(['kpis', 'priority', 'pattern', 'review', 'weatherAlert', 'generatedAt']);
    const updated = generatedAt
        ? new Date(generatedAt).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' })
        : null;

    return (
        <FarmaSightLayout facility={facility} isDemo={isDemo}>
            <Head title="Ringkasan" />
            <WeatherPopup bmkg={weatherAlert} />
            <h1 className="fs-h1">Ringkasan stok</h1>
            <p className="fs-lead">
                Pantau risiko kekosongan sebelum mengganggu pelayanan resep.
                {updated && ` Diperbarui ${updated}.`} <span className="fs-live"><i />Langsung • cek {lastAt.toLocaleTimeString('id-ID', { timeStyle: 'short' })}</span>
            </p>

            {!hasData ? <EmptyState /> : (
                <>
                    <div className="fs-row fs-row--kpi">
                        {kpis.map((k) => (
                            <KpiCard key={k.key} value={k.value} label={k.label} note={k.note} tone={k.tone} />
                        ))}
                    </div>

                    <div className="fs-row fs-row--main">
                        <Card>
                            {priority ? (
                                <>
                                    <Badge tone={RISK_TONE[priority.risk]}>Prioritas {priority.riskLabel.toLowerCase()}</Badge>
                                    <h2>{priority.name}</h2>
                                    <div className="fs-fact">{priority.headline}</div>
                                    <p className="fs-text">
                                        Peluang {priority.probability}% dalam {priority.horizonDays} hari
                                        {priority.shouldReorder && ` • saran pesan ${priority.orderQuantity.toLocaleString('id-ID')} ${priority.unit}`}
                                    </p>
                                    <p className="fs-text">Tinjau jumlah pesan dan stok pengaman sebelum menyetujui.</p>
                                    <Link className="fs-btn" href={route('pemesanan', { obat: priority.drugId })}>Lihat rekomendasi →</Link>
                                </>
                            ) : (
                                <>
                                    <Badge tone="teal">Stok aman</Badge>
                                    <h2>Tidak ada obat berisiko tinggi</h2>
                                    <p className="fs-text">Tidak ada obat dengan peluang habis tinggi dalam {horizonDays} hari ke depan.</p>
                                </>
                            )}
                        </Card>

                        <WeatherCard bmkg={weatherAlert} />
                    </div>

                    <div className="fs-row fs-row--main">
                        <Card>
                            <div className="fs-card__head">
                                <h2>Pola kebutuhan obat</h2>
                                <Badge tone="teal">Pemakaian</Badge>
                            </div>
                            {pattern && pattern.weeks.length > 0 ? (
                                <>
                                    <p className="fs-card__sub">
                                        Pemakaian mingguan {pattern.drug} • {isDemo ? 'termasuk data contoh' : 'data fasilitas'}
                                    </p>
                                    <BarChart weeks={pattern.weeks} label={`Pemakaian mingguan ${pattern.drug}`} />
                                </>
                            ) : <p className="fs-card__sub">Belum ada riwayat pemakaian.</p>}
                        </Card>

                        <Card>
                            <h2 style={{ marginTop: 0 }}>Perlu ditinjau</h2>
                            <p className="fs-card__sub">Rekomendasi AI bukan keputusan otomatis</p>
                            <ul className="fs-list">
                                {review.map((r) => (
                                    <li key={r.drugId}>
                                        <span className={`fs-dot fs-dot--${r.risk}`} aria-hidden="true" />
                                        <div><b>{r.name}</b><span>{r.detail}</span></div>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    </div>

                    <p className="fs-foot">
                        {isDemo
                            ? 'Ada data contoh di database: sebagian angka berasal dari data contoh, bukan data fasilitas.'
                            : 'Saran dihasilkan model dan perlu ditinjau petugas; akurasi dapat diuji di layar Simulasi dampak.'}
                    </p>
                </>
            )}
        </FarmaSightLayout>
    );
}
