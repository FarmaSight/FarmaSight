import { Card } from '@/Components/fs/ui';
import { DrugPicker, TextInput } from '@/Components/fs/forms';
import FarmaSightLayout from '@/Layouts/FarmaSightLayout';
import { Head, useForm } from '@inertiajs/react';

export default function Terima({ facility, isDemo, drugs, prefill, order, today }) {
    const f = useForm({ drug: prefill || '', quantity: order ? order.remaining : '', date: today, batch_no: '', expiry: '', supplier: order?.supplier ?? '', order_id: order?.id ?? '' });
    const e = f.errors;
    return (
        <FarmaSightLayout facility={facility} isDemo={isDemo}>
            <Head title="Terima stok" />
            <h1 className="fs-h1">Terima stok</h1>
            <p className="fs-lead">
                {order ? `Penerimaan untuk pesanan #${order.id}. Boleh sebagian; sisanya tetap tercatat sebagai pesanan berjalan.` : 'Catat barang masuk (pembelian, hibah, mutasi). Setiap penerimaan menjadi satu batch.'}
            </p>
            <Card>
                <form onSubmit={(ev) => { ev.preventDefault(); f.post(route('stok.terima.simpan')); }} noValidate>
                    <div className="fs-grid2">
                        <DrugPicker drugs={drugs} value={f.data.drug} onChange={(v) => f.setData('drug', v)} error={e.drug} />
                        <TextInput label="Jumlah diterima" type="number" step="any" min="0" value={f.data.quantity} onChange={(v) => f.setData('quantity', v)} error={e.quantity} />
                        <TextInput label="Tanggal terima" type="date" max={today} value={f.data.date} onChange={(v) => f.setData('date', v)} error={e.date} />
                        <TextInput label="No. batch (opsional)" value={f.data.batch_no} onChange={(v) => f.setData('batch_no', v)} error={e.batch_no} />
                        <TextInput label="Tanggal kedaluwarsa" type="date" value={f.data.expiry} onChange={(v) => f.setData('expiry', v)} error={e.expiry}
                            hint="Sangat disarankan: dipakai untuk peringatan kedaluwarsa dan FEFO" />
                        <TextInput label="Pemasok (opsional)" value={f.data.supplier} onChange={(v) => f.setData('supplier', v)} error={e.supplier} />
                    </div>
                    <div className="fs-btns"><button className="fs-btn" type="submit" disabled={f.processing}>Simpan penerimaan</button></div>
                </form>
            </Card>
        </FarmaSightLayout>
    );
}
