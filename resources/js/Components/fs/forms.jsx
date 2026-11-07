import { router } from '@inertiajs/react';
import { useEffect, useId, useState } from 'react';

export function Field({ label, error, hint, children, htmlFor }) {
    return (
        <div className="fs-field">
            <label htmlFor={htmlFor}>{label}</label>
            {children}
            {hint && !error && <div className="fs-hint">{hint}</div>}
            {error && <div className="fs-error" role="alert">{error}</div>}
        </div>
    );
}

export function TextInput({ id, label, value, onChange, error, hint, type = 'text', ...rest }) {
    const auto = useId();
    const i = id || auto;
    return (
        <Field label={label} error={error} hint={hint} htmlFor={i}>
            <input id={i} className="fs-input" type={type} value={value ?? ''} onChange={(e) => onChange(e.target.value)}
                aria-invalid={!!error} {...rest} />
        </Field>
    );
}

/** Pilih obat dengan mengetik kode atau nama. value = kode obat. */
export function DrugPicker({ label = 'Obat', drugs, value, onChange, error, id }) {
    const auto = useId();
    const i = id || auto;
    const labelOf = (d) => `${d.code} — ${d.name}`;
    const [text, setText] = useState(() => {
        const d = drugs.find((x) => x.code === value);
        return d ? labelOf(d) : '';
    });
    useEffect(() => {
        const d = drugs.find((x) => x.code === value);
        if (d) setText(labelOf(d));
    }, [value]);
    const change = (t) => {
        setText(t);
        const q = t.trim().toLowerCase();
        const d = drugs.find((x) => labelOf(x).toLowerCase() === q || x.code.toLowerCase() === q);
        onChange(d ? d.code : '');
    };
    const picked = drugs.find((x) => x.code === value);
    return (
        <Field label={label} error={error} htmlFor={i}
            hint={picked && picked.stock !== undefined ? `Stok saat ini: ${Number(picked.stock).toLocaleString('id-ID')} ${picked.unit}` : 'Ketik kode atau nama, lalu pilih dari daftar'}>
            <input id={i} className="fs-input" list={`${i}-list`} value={text} onChange={(e) => change(e.target.value)}
                autoComplete="off" aria-invalid={!!error} />
            <datalist id={`${i}-list`}>{drugs.map((d) => <option key={d.code} value={labelOf(d)} />)}</datalist>
        </Field>
    );
}

export function Pager({ page, only }) {
    if (!page || page.last <= 1) return page ? <div className="fs-pager">{page.total} data</div> : null;
    const go = (p) => router.get(window.location.pathname, { ...Object.fromEntries(new URLSearchParams(window.location.search)), page: p },
        { preserveScroll: false, preserveState: true, only });
    return (
        <div className="fs-pager">
            <button type="button" className="fs-btn fs-btn--ghost" disabled={page.current <= 1} onClick={() => go(page.current - 1)}>← Sebelumnya</button>
            <span>Halaman {page.current} dari {page.last} • {page.total} data</span>
            <button type="button" className="fs-btn fs-btn--ghost" disabled={page.current >= page.last} onClick={() => go(page.current + 1)}>Berikutnya →</button>
        </div>
    );
}

export const fmtDate = (iso) => (iso ? new Date(iso + (iso.length === 10 ? 'T00:00:00' : '')).toLocaleDateString('id-ID', { dateStyle: 'medium' }) : '—');
export const fmtDateTime = (iso) => (iso ? new Date(iso).toLocaleString('id-ID', { dateStyle: 'medium', timeStyle: 'short' }) : '—');
