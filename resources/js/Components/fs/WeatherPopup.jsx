import { Badge, RiskPill, num } from '@/Components/fs/ui';
import { Link } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

const key = (k) => `fs-cuaca-popup:${k}`;
const wasDismissed = (k) => { try { return window.localStorage.getItem(key(k)) === '1'; } catch { return false; } };
const markDismissed = (k) => { try { window.localStorage.setItem(key(k), '1'); } catch { /* mode privat: abaikan */ } };

export const fmtDay = (date) =>
    new Date(`${date}T00:00:00`).toLocaleDateString('id-ID', { weekday: 'short', day: 'numeric', month: 'short' });

/** Pop-up peringatan dini dari prakiraan BMKG. Muncul sekali per prakiraan+level, tidak muncul bila data usang. */
export default function WeatherPopup({ bmkg }) {
    const t = bmkg?.trigger;
    const active = Boolean(bmkg?.connected && !bmkg.stale && t && t.level !== 'none');
    const ref = useRef(null);
    const [open, setOpen] = useState(false);

    useEffect(() => {
        if (active && !wasDismissed(t.key)) setOpen(true);
    }, [active, t?.key]);

    useEffect(() => {
        const d = ref.current;
        if (!d) return;
        if (open && !d.open) d.showModal();
        if (!open && d.open) d.close();
    }, [open, active]);

    if (!active) return null;
    const close = () => { markDismissed(t.key); setOpen(false); };

    return (
        <dialog ref={ref} className="fs-dialog" aria-labelledby="fs-pop-title" onClose={close}>
            <div className="fs-popup__head">
                <span className="fs-popup__icon" aria-hidden="true">!</span>
                <div>
                    <h2 id="fs-pop-title">{t.title}</h2>
                    <div className="fs-card__sub" style={{ margin: 0 }}>Pemicu: prakiraan BMKG 3 harian • {t.levelLabel}</div>
                </div>
            </div>
            <ul className="fs-dialog__trig">
                {t.triggers.slice(0, 3).map((x) => (
                    <li key={x.date}>
                        <b>{fmtDay(x.date)}</b> • {x.desc || 'Hujan'}
                        {x.rainMm !== null && ` • ±${num(x.rainMm, 1)} mm`}
                        {x.partial && ' (sisa hari)'}
                    </li>
                ))}
            </ul>
            <p className="fs-text" style={{ marginTop: 12 }}>{t.message}</p>
            {bmkg.related.length > 0 && (
                <ul className="fs-list" aria-label="Obat musiman untuk ditinjau">
                    {bmkg.related.slice(0, 3).map((r) => (
                        <li key={r.drugId}>
                            <span className={`fs-dot fs-dot--${r.risk}`} aria-hidden="true" />
                            <div style={{ flex: 1 }}><b>{r.name}</b><span>{r.daysText}{r.probability !== null && ` • peluang ${r.probability}%`}</span></div>
                            <RiskPill risk={r.risk}>{r.riskLabel}</RiskPill>
                        </li>
                    ))}
                </ul>
            )}
            <div style={{ marginTop: 10 }}><Badge tone="orange">Bukan prediksi penyakit</Badge></div>
            <div className="fs-btns">
                <Link className="fs-btn" href={route('cuaca')} onClick={close}>Tinjau sekarang</Link>
                <button type="button" className="fs-btn fs-btn--ghost" onClick={close}>Nanti</button>
            </div>
            <p className="fs-attrib">Sumber: <a href={bmkg.source.url} target="_blank" rel="noreferrer">{bmkg.source.name}</a></p>
        </dialog>
    );
}
