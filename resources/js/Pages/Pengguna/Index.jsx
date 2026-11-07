import { Badge, Card } from '@/Components/fs/ui';
import { Field, TextInput } from '@/Components/fs/forms';
import FarmaSightLayout from '@/Layouts/FarmaSightLayout';
import { Head, router, useForm, usePage } from '@inertiajs/react';

export default function Index({ facility, isDemo, users }) {
    const { auth } = usePage().props;
    const f = useForm({ name: '', email: '', role: 'petugas', password: '' });
    const e = f.errors;
    const patch = (u, data) => router.put(route('pengguna.update', u.id), { role: u.role, active: u.active, ...data }, { preserveScroll: true });
    const reset = (u) => { const p = prompt(`Kata sandi baru untuk ${u.name} (min. 8 karakter):`); if (p) patch(u, { password: p }); };
    return (
        <FarmaSightLayout facility={facility} isDemo={isDemo}>
            <Head title="Pengguna" />
            <h1 className="fs-h1">Pengguna</h1>
            <p className="fs-lead">Admin mengelola pengaturan, impor, dan pengguna. Petugas mencatat stok dan memutuskan saran pemesanan. Tidak ada pendaftaran mandiri.</p>
            <Card>
                <div className="fs-tablewrap"><table className="fs-table">
                    <thead><tr><th>Nama</th><th>Peran</th><th>Status</th><th /></tr></thead>
                    <tbody>{users.map((u) => (
                        <tr key={u.id}>
                            <td>{u.name}<div className="fs-muted" style={{ fontSize: 12 }}>{u.email}</div></td>
                            <td><select className="fs-select" style={{ width: 'auto' }} value={u.role} aria-label={`Peran ${u.name}`} onChange={(ev) => patch(u, { role: ev.target.value })}>
                                <option value="petugas">Petugas</option><option value="admin">Admin</option></select></td>
                            <td>{u.active ? <Badge tone="teal">Aktif</Badge> : <Badge tone="red">Nonaktif</Badge>}</td>
                            <td><button type="button" className="fs-linkbtn" style={{ color: 'var(--brand-dark)' }} onClick={() => reset(u)}>Ganti sandi</button>{' • '}
                                {u.id !== auth.user.id && <button type="button" className="fs-linkbtn" onClick={() => patch(u, { active: !u.active })}>{u.active ? 'Nonaktifkan' : 'Aktifkan'}</button>}</td>
                        </tr>))}</tbody>
                </table></div>
            </Card>
            <div style={{ marginTop: 16 }}><Card>
                <h2 style={{ marginTop: 0 }}>Tambah pengguna</h2>
                <form onSubmit={(ev) => { ev.preventDefault(); f.post(route('pengguna.store'), { preserveScroll: true, onSuccess: () => f.reset() }); }} noValidate>
                    <div className="fs-grid2">
                        <TextInput label="Nama" value={f.data.name} onChange={(v) => f.setData('name', v)} error={e.name} />
                        <TextInput label="Email" type="email" value={f.data.email} onChange={(v) => f.setData('email', v)} error={e.email} />
                        <Field label="Peran" htmlFor="role"><select id="role" className="fs-select" value={f.data.role} onChange={(ev) => f.setData('role', ev.target.value)}>
                            <option value="petugas">Petugas</option><option value="admin">Admin</option></select></Field>
                        <TextInput label="Kata sandi awal" type="password" value={f.data.password} onChange={(v) => f.setData('password', v)} error={e.password} hint="Min. 8 karakter" autoComplete="new-password" />
                    </div>
                    <div className="fs-btns"><button className="fs-btn" type="submit" disabled={f.processing}>Tambah pengguna</button></div>
                </form>
            </Card></div>
        </FarmaSightLayout>
    );
}
