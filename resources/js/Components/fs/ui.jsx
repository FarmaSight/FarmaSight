export function Badge({ tone = 'teal', children }) {
    return <span className={`fs-badge fs-badge--${tone}`}>{children}</span>;
}

export function Card({ children, className = '' }) {
    return <section className={`fs-card ${className}`}>{children}</section>;
}

export function KpiCard({ value, label, note, tone }) {
    return (
        <div className={`fs-kpi fs-kpi--${tone}`}>
            <div className="fs-kpi__value">{value}</div>
            <div className="fs-kpi__label">{label}</div>
            <div className="fs-kpi__note">{note}</div>
        </div>
    );
}

/** Grafik batang sederhana. Batang terakhir (minggu terbaru) diberi warna pekat. */
export function BarChart({ weeks, label }) {
    const max = Math.max(...weeks.map((w) => w.value), 1);
    const summary = weeks.map((w) => `${w.label}: ${w.value}`).join(', ');
    return (
        <figure className="fs-chart">
            <div className="fs-chart__plot" role="img" aria-label={`${label}. ${summary}`}>
                {weeks.map((w, i) => (
                    <div className="fs-chart__col" key={w.label}>
                        <div
                            className={`fs-chart__bar${i === weeks.length - 1 ? ' is-latest' : ''}`}
                            style={{ height: `${(w.value / max) * 100}%` }}
                            title={`${w.label}: ${w.value}`}
                        />
                    </div>
                ))}
            </div>
            <div className="fs-chart__ticks" aria-hidden="true">
                {weeks.map((w) => (
                    <span key={w.label}>{w.label}</span>
                ))}
            </div>
        </figure>
    );
}

export const num = (v, digits = 0) =>
    v === null || v === undefined ? '—' : Number(v).toLocaleString('id-ID', { maximumFractionDigits: digits });

const RISK_TONE = { tinggi: 'red', sedang: 'orange', pantau: 'blue', rendah: 'teal', tinjau_data: 'gray' };
export const riskTone = (risk) => RISK_TONE[risk] ?? 'gray';

export function RiskPill({ risk, children }) {
    return <span className={`fs-badge fs-badge--plain fs-badge--${riskTone(risk)}`}>{children}</span>;
}

export function Tile({ no, title, children }) {
    return (
        <div className="fs-tile">
            <div className="fs-tile__head"><span className="fs-tile__no">{no}</span>{title}</div>
            <p>{children}</p>
        </div>
    );
}

export function EmptyCard({ title, children }) {
    return (
        <Card className="fs-empty">
            <h2>{title}</h2>
            <p className="fs-text">{children}</p>
        </Card>
    );
}

/** Riwayat (terang) + proyeksi median (pekat) dengan rentang p10–p90. Minggu perkiraan habis berwarna oranye. */
export function ForecastChart({ history, projection, unit }) {
    const max = Math.max(1, ...history.map((h) => h.value), ...projection.map((p) => p.p90));
    const pct = (v) => `${(v / max) * 100}%`;
    const alt = `Pemakaian ${history.length} minggu terakhir dan proyeksi ${projection.length} minggu (${unit}). `
        + projection.map((p) => `${p.label}: median ${num(p.p50)}, rentang ${num(p.p10)} sampai ${num(p.p90)}`).join('; ');
    return (
        <figure style={{ margin: 0 }}>
            <div className="fs-legend" aria-hidden="true">
                <span><i className="fs-sw" style={{ background: 'var(--bar)' }} />Historis</span>
                <span><i className="fs-sw" style={{ background: 'var(--bar-now)' }} />Proyeksi (median)</span>
                <span><i className="fs-sw" style={{ background: '#b45f0b' }} />Minggu perkiraan habis</span>
                <span><i className="fs-sw" style={{ background: 'var(--ink)', opacity: .5, width: 2 }} />Rentang 80%</span>
            </div>
            <div className="fs-fc" role="img" aria-label={alt}>
                {history.map((h) => (
                    <div className="fs-fc__col" key={h.label} title={`${h.label}: ${num(h.value)} ${unit}`}>
                        <div className="fs-fc__bar" style={{ height: pct(h.value) }} />
                    </div>
                ))}
                <div className="fs-fc__gap" />
                {projection.map((p) => (
                    <div className="fs-fc__col" key={p.label} title={`${p.label}: ${num(p.p50)} ${unit} (${num(p.p10)}–${num(p.p90)})`}>
                        <div className={`fs-fc__bar ${p.stockout ? 'fs-fc__bar--so' : 'fs-fc__bar--proj'}`} style={{ height: pct(p.p50) }} />
                        <div className="fs-fc__range" style={{ bottom: pct(p.p10), height: pct(p.p90 - p.p10) }} />
                    </div>
                ))}
            </div>
            <div className="fs-fc__axis" aria-hidden="true"><span>Minggu lalu</span><span>Proyeksi →</span></div>
        </figure>
    );
}
