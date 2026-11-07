<?php

namespace App\Services;

use App\Models\Drug;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/** Pencatatan pesanan ke pemasok. Aplikasi TIDAK memesan ke pemasok; ini hanya mencatat apa yang sudah dipesan petugas. */
class PurchaseOrderService
{
    public function __construct(private StockService $stock)
    {
    }

    public function create(Drug $drug, float $qty, string $orderedOn, ?string $expectedOn = null, ?string $supplier = null,
        ?string $note = null, ?User $user = null, ?int $decisionId = null): PurchaseOrder
    {
        if ($qty <= 0) {
            throw new StockException('Jumlah pesanan harus lebih dari 0.');
        }
        $po = DB::transaction(function () use ($drug, $qty, $orderedOn, $expectedOn, $supplier, $note, $user, $decisionId) {
            $po = PurchaseOrder::create([
                'drug_id' => $drug->id, 'user_id' => $user?->id, 'order_decision_id' => $decisionId, 'quantity' => $qty,
                'status' => 'ordered', 'supplier' => $supplier, 'ordered_on' => $orderedOn,
                'expected_on' => $expectedOn ?: date('Y-m-d', strtotime($orderedOn.' +'.max(1, $drug->lead_time_days).' days')),
                'note' => $note,
            ]);
            $this->refreshOnOrder($drug);

            return $po;
        });
        Settings::bump();

        return $po;
    }

    /** Terima barang untuk pesanan (boleh sebagian). Membuat batch dan menambah stok. */
    public function receive(PurchaseOrder $po, float $qty, string $date, ?string $batchNo, ?string $expiry, ?User $user = null): PurchaseOrder
    {
        $po = DB::transaction(function () use ($po, $qty, $date, $batchNo, $expiry, $user) {
            $po = PurchaseOrder::whereKey($po->id)->lockForUpdate()->firstOrFail();
            if ($po->status !== 'ordered') {
                throw new StockException('Pesanan ini sudah selesai atau dibatalkan.');
            }
            $this->stock->receive($po->drug, $qty, $date, $batchNo, $expiry, $po->supplier, $user, 'web', null, $po->id,
                'Penerimaan pesanan #'.$po->id);
            $received = round((float) $po->quantity_received + $qty, 2);
            $po->update(['quantity_received' => $received, 'status' => $received + 1e-9 >= (float) $po->quantity ? 'received' : 'ordered']);
            $this->refreshOnOrder($po->drug);

            return $po;
        });
        Settings::bump();

        return $po;
    }

    public function cancel(PurchaseOrder $po): void
    {
        DB::transaction(function () use ($po) {
            $po = PurchaseOrder::whereKey($po->id)->lockForUpdate()->firstOrFail();
            if ($po->status !== 'ordered') {
                throw new StockException('Hanya pesanan yang masih berjalan yang dapat dibatalkan.');
            }
            $po->update(['status' => 'cancelled']);
            $this->refreshOnOrder($po->drug);
        });
        Settings::bump();
    }

    public function refreshOnOrder(Drug $drug): void
    {
        $open = PurchaseOrder::where('drug_id', $drug->id)->where('status', 'ordered')
            ->selectRaw('coalesce(sum(quantity - quantity_received), 0) as open')->value('open');
        Drug::whereKey($drug->id)->update(['on_order' => max(0, round((float) $open, 2))]);
        $drug->on_order = max(0, (float) $open);
    }
}
