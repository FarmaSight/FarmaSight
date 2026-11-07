import { Badge, Card, EmptyCard, RiskPill, num } from '@/Components/fs/ui';
import { Pager, fmtDate } from '@/Components/fs/forms';
import FarmaSightLayout from '@/Layouts/FarmaSightLayout';
import { useAutoRefresh } from '@/pwa/hooks';
import { Head, Link, router } from '@inertiajs/react';
import { useState } from 'react';

const EXP = { expired: ['red', 'Kedaluwarsa'], soon: ['orange', 'Segera ED'] };

export default function Index({ facility, isDemo, filters, rows, page }) {
    const [q, setQ] = useState(filters.q);
    const { online, lastAt } = useAutoRefresh(['rows', 'page']);
    const go = (extra = {}) => router.get(route('obat.index'), { q, status: filters.status, ...extra }, { preserveState: true, replace: true });
    return (
        <FarmaSightLayout facility={facility} isDemo={isDemo}>
            <Head title="Daftar obat" />
            <div className="fs-card__head">
                <div>
                    <h1 className="fs-h1">Daftar obat</h1>
                    <p className="fs-lead">Stok terkini per obat. Halaman ini menyegarkan diri tiap menit.</p>
                </div>
                <Link className="fs-btn" href={route('obat.create')}>+ Tambah obat</Link>
            </div>
            <form className="fs-toolbar" onSubmit={(e) => { e.preventDefault(); go({ page: 1 }); }}>
                <input className="fs-input" placeholder="Cari kode, nama, atau kategori" value={q} onChange={(e) => setQ(e.target.value)} aria-label="Cari obat" />
                <select className="fs-select" value={filters.status} aria-label="Status" onChange={(e) => go({ status: e.target.value, page: 1 })}>
                    <option value="aktif">Aktif</option><option value="nonaktif">Nonaktif</option><option value="semua">Semua</option>
                </select>
                <button className="fs-btn" type="submit">Cari</button>
                <span className={`fs-live${online ? '' : ' is-off'}`}><i />{online ? 'Langsung' : 'Offline'} • {lastAt.toLocaleTimeString('id-ID', { timeStyle: 'short' })}</span>
            </form>
            {rows.length === 0 ? (
                <EmptyCard title="Belum ada obat">
                    Tambahkan obat satu per satu, atau impor daftar obat dan stok awal lewat menu <b>Impor data CSV</b>.
                </EmptyCard>
            ) : (
                <Card>
                    <div className="fs-tablewrap">
                        <table className="fs-table">
                            <thead><tr>
                                <th scope="col">Obat</th><th scope="col" className="fs-num">Stok</th><th scope="col" className="fs-num">Dipesan</th>
                                <th scope="col">ED terdekat</th><th scope="col">Risiko</th>
                            </tr></thead>
                            <tbody>
                                {rows.map((r) => (
                                    <tr key={r.id}>
                                        <td>
                                            <Link className="fs-link" href={route('obat.show', r.id)}>{r.name}</Link>
                                            <div className="fs-muted" style={{ fontSize: 12 }}>{r.code}{r.category && ` • ${r.category}`}{!r.active && ' • nonaktif'}{r.isDemo && ' • contoh'}</div>
                                        </td>
                                        <td className="fs-num">{num(r.stock)} {r.unit}</td>
                                        <td className="fs-num">{r.onOrder > 0 ? num(r.onOrder) : '—'}</td>
                                        <td>{r.nearestExpiry ? <>{fmtDate(r.nearestExpiry)} {EXP[r.expiryStatus] && <Badge tone={EXP[r.expiryStatus][0]}>{EXP[r.expiryStatus][1]}</Badge>}</> : '—'}</td>
                                        <td>{r.risk ? <RiskPill risk={r.risk}>{r.riskLabel}</RiskPill> : <span className="fs-muted">—</span>}</td>
                                    </tr>
                                ))}
                            </tbody>
                        </table>
                    </div>
                    <Pager page={page} only={['rows', 'page', 'filters']} />
                </Card>
            )}
        </FarmaSightLayout>
    );
}
