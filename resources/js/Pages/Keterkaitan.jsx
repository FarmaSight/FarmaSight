import { Badge, Card, EmptyCard, RiskPill, Tile, num } from '@/Components/fs/ui';
import FarmaSightLayout from '@/Layouts/FarmaSightLayout';
import { Head, Link } from '@inertiajs/react';

export default function Keterkaitan({ facility, isDemo, hasData, rules = [], totalRules = 0, nTransactions = 0 }) {
    return (
        <FarmaSightLayout facility={facility} isDemo={isDemo}>
            <Head title="Keterkaitan obat" />
            <h1 className="fs-h1">Keterkaitan obat</h1>
            <p className="fs-lead">Pola obat yang sering muncul bersama membantu petugas memeriksa stok pendamping, bukan saran terapi.</p>

            {!hasData ? (
                <EmptyCard title="Belum ada aturan keterkaitan">
                    Jalankan <code>php artisan farmasight:run-associations</code> setelah transaksi resep tersedia.
                </EmptyCard>
            ) : (
                <>
                    <div className="fs-row fs-row--main">
                        <Card>
                            <div className="fs-card__head">
                                <h2>Aturan asosiasi Apriori</h2>
                                {isDemo && <Badge tone="blue">Data demo</Badge>}
                            </div>
                            <p className="fs-card__sub">
                                {isDemo ? 'Data transaksi sintetis' : 'Data transaksi resep anonim'} • {num(nTransactions)} transaksi • {totalRules} aturan ditemukan
                            </p>
                            {rules.length === 0 && <p className="fs-text">Tidak ada aturan yang memenuhi ambang support dan confidence.</p>}
                            {rules.map((r) => (
                                <div className="fs-rrow" key={r.key}>
                                    <div className="fs-rrow__top">
                                        <div><b>{r.ifText}</b><span className="fs-muted">{r.checkText}</span></div>
                                        <div className="fs-metrics">
                                            <span className="fs-metric">Support {r.support}%</span>
                                            <span className="fs-metric fs-metric--conf">Confidence {r.confidence}%</span>
                                        </div>
                                    </div>
                                    <div className="fs-rrow__stock">
                                        <span className="fs-muted">
                                            Stok {r.target.name}: {r.target.stock === null ? '—' : `${num(r.target.stock)} ${r.target.unit}`}
                                        </span>
                                        {r.target.risk && <RiskPill risk={r.target.risk}>Risiko {r.target.riskLabel.toLowerCase()}</RiskPill>}
                                        <Link className="fs-link" href={route('pemesanan', { obat: r.target.drugId })}>
                                            Lihat<span className="fs-sr"> detail {r.target.name}</span> →
                                        </Link>
                                    </div>
                                </div>
                            ))}
                        </Card>

                        <Card>
                            <h2 style={{ marginTop: 0 }}>Cara membaca hasil</h2>
                            <ol className="fs-steps">
                                <li><span className="fs-steps__no">01</span><div><b>Support</b><span className="fs-muted">Frekuensi pasangan dalam seluruh transaksi.</span></div></li>
                                <li><span className="fs-steps__no">02</span><div><b>Confidence</b><span className="fs-muted">Seberapa sering B muncul saat A muncul.</span></div></li>
                                <li><span className="fs-steps__no">03</span><div><b>Pemeriksaan stok</b><span className="fs-muted">Tandai stok obat pendamping untuk ditinjau.</span></div></li>
                            </ol>
                            <hr className="fs-rule" />
                            <Badge tone="orange">Bukan rekomendasi terapi</Badge>
                        </Card>
                    </div>

                    <Card>
                        <h2 style={{ marginTop: 0 }}>Dari transaksi menjadi pemeriksaan stok</h2>
                        <div className="fs-tiles" style={{ marginTop: 12 }}>
                            <Tile no="01" title="Transaksi resep">Data dianonimkan: hanya daftar obat, tanpa identitas pasien.</Tile>
                            <Tile no="02" title="Apriori">Temukan pola bersama.</Tile>
                            <Tile no="03" title="Cek stok obat lain">Tandai untuk ditinjau.</Tile>
                        </div>
                    </Card>
                    <p className="fs-foot">
                        Aturan asosiasi hanya membantu pemeriksaan stok; keputusan farmasi dan indikasi klinis tidak ditentukan oleh modul ini.
                    </p>
                </>
            )}
        </FarmaSightLayout>
    );
}
