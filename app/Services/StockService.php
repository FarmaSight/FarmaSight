<?php

namespace App\Services;

use App\Models\Drug;
use App\Models\DrugBatch;
use App\Models\PrescriptionTransaction;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\WeeklyUsage;
use App\Support\Settings;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Satu-satunya pintu perubahan stok. Semua operasi atomik, memakai FEFO (kedaluwarsa terdekat keluar lebih dulu),
 * mencatat buku besar (stock_movements) dan menjaga pemakaian mingguan yang menjadi bahan prediksi.
 */
class StockService
{
    /** Penerimaan barang: membuat batch baru. */
    public function receive(Drug $drug, float $qty, string $date, ?string $batchNo = null, ?string $expiry = null,
        ?string $supplier = null, ?User $user = null, string $source = 'web', ?string $ref = null, ?int $poId = null, ?string $note = null): StockMovement
    {
        if ($qty <= 0) {
            throw new StockException('Jumlah penerimaan harus lebih dari 0.');
        }
        $this->assertDate($date);
        if ($expiry !== null && $expiry < $date) {
            throw new StockException('Tanggal kedaluwarsa tidak boleh sebelum tanggal terima.');
        }

        $mv = DB::transaction(function () use ($drug, $qty, $date, $batchNo, $expiry, $supplier, $user, $source, $ref, $poId, $note) {
            $drug = Drug::whereKey($drug->id)->lockForUpdate()->firstOrFail();
            if ($ref !== null && ($dup = StockMovement::where('drug_id', $drug->id)->where('external_ref', $ref)->first())) {
                return $dup;
            }
            $batch = DrugBatch::create([
                'drug_id' => $drug->id, 'batch_no' => $batchNo, 'expiry_date' => $expiry, 'qty_received' => $qty,
                'qty_remaining' => $qty, 'received_on' => $date, 'supplier' => $supplier, 'purchase_order_id' => $poId,
            ]);
            $balance = $this->recompute($drug);

            return StockMovement::create([
                'group_id' => (string) Str::uuid(), 'drug_id' => $drug->id, 'batch_id' => $batch->id, 'user_id' => $user?->id,
                'type' => 'receipt', 'quantity' => $qty, 'balance_after' => $balance, 'occurred_on' => $date,
                'note' => $note, 'source' => $source, 'external_ref' => $ref,
            ]);
        });
        Settings::bump();

        return $mv;
    }

    /**
     * Pemakaian/resep. $lines = [['drug' => Drug, 'quantity' => float], ...]. Semua baris berhasil atau tidak sama sekali.
     * Mengembalikan group_id transaksi. Dengan $ref yang sudah pernah dipakai, tidak membuat transaksi ganda.
     */
    public function dispense(array $lines, string $date, ?User $user = null, string $source = 'web', ?string $ref = null, ?string $note = null): string
    {
        $this->assertDate($date);
        $merged = [];
        foreach ($lines as $l) {
            $qty = (float) $l['quantity'];
            if ($qty <= 0) {
                throw new StockException('Jumlah pemakaian harus lebih dari 0.');
            }
            $id = $l['drug']->id;
            $merged[$id] = ['drug' => $l['drug'], 'quantity' => ($merged[$id]['quantity'] ?? 0) + $qty];
        }
        if ($merged === []) {
            throw new StockException('Belum ada obat yang diisi.');
        }
        ksort($merged);
        $group = (string) Str::uuid();

        $duplicateGroup = DB::transaction(function () use ($merged, $date, $user, $source, $ref, $note, $group) {
            if ($ref !== null) {
                $dup = StockMovement::whereIn('drug_id', array_keys($merged))->where('external_ref', $ref)->first();
                if ($dup) {
                    return $dup->group_id;
                }
            }
            $rx = PrescriptionTransaction::create([
                'items' => array_values(array_map(fn ($m) => $m['drug']->code, $merged)), 'occurred_on' => $date,
            ]);
            foreach ($merged as $m) {
                $drug = Drug::whereKey($m['drug']->id)->lockForUpdate()->firstOrFail();
                $remaining = (float) $m['quantity'];
                $batches = DrugBatch::where('drug_id', $drug->id)->where('qty_remaining', '>', 0)
                    ->where(fn ($q) => $q->whereNull('expiry_date')->orWhere('expiry_date', '>=', $date))
                    ->orderByRaw('expiry_date is null')->orderBy('expiry_date')->orderBy('id')->lockForUpdate()->get();
                $available = (float) $batches->sum('qty_remaining');
                if ($available + 1e-9 < $remaining) {
                    throw new StockException(sprintf('Stok %s tidak cukup: tersedia %s %s (tidak termasuk yang sudah kedaluwarsa), diminta %s.',
                        $drug->name, $this->fmt($available), $drug->unit, $this->fmt($remaining)));
                }
                $balance = (float) $drug->stock_on_hand;
                $rowRef = $ref;   // external_ref unik per obat: hanya baris pertama tiap obat yang membawanya
                foreach ($batches as $b) {
                    if ($remaining <= 1e-9) {
                        break;
                    }
                    $take = min($remaining, (float) $b->qty_remaining);
                    $b->update(['qty_remaining' => round((float) $b->qty_remaining - $take, 2)]);
                    $remaining -= $take;
                    $balance -= $take;
                    StockMovement::create([
                        'group_id' => $group, 'drug_id' => $drug->id, 'batch_id' => $b->id, 'user_id' => $user?->id,
                        'type' => 'dispense', 'quantity' => -$take, 'balance_after' => round($balance, 2), 'occurred_on' => $date,
                        'note' => $note, 'source' => $source, 'external_ref' => $rowRef, 'prescription_id' => $rx->id,
                    ]);
                    $rowRef = null;
                }
                $this->recompute($drug);
                $this->addUsage($drug, $date, (float) $m['quantity']);
            }

            return null;
        });
        Settings::bump();

        return $duplicateGroup ?? $group;
    }

    /**
     * Opname: samakan saldo obat dengan hasil hitung fisik. Selisih positif jadi batch "penyesuaian",
     * selisih negatif diambil dari batch FEFO (termasuk yang sudah kedaluwarsa lebih dulu).
     * @return StockMovement[]
     */
    public function setTotal(Drug $drug, float $counted, string $date, string $reason, ?User $user = null, string $source = 'web', ?string $ref = null): array
    {
        if ($counted < 0) {
            throw new StockException('Hasil hitung tidak boleh negatif.');
        }
        $this->assertDate($date);
        if (trim($reason) === '') {
            throw new StockException('Alasan penyesuaian wajib diisi.');
        }

        $out = DB::transaction(function () use ($drug, $counted, $date, $reason, $user, $source, $ref) {
            $drug = Drug::whereKey($drug->id)->lockForUpdate()->firstOrFail();
            if ($ref !== null && ($dup = StockMovement::where('drug_id', $drug->id)->where('external_ref', $ref)->first())) {
                return [$dup];
            }
            $diff = round($counted - (float) $drug->stock_on_hand, 2);
            $group = (string) Str::uuid();
            $rows = [];
            if ($diff > 0) {
                $batch = DrugBatch::create([
                    'drug_id' => $drug->id, 'batch_no' => 'PENYESUAIAN', 'expiry_date' => null, 'qty_received' => $diff,
                    'qty_remaining' => $diff, 'received_on' => $date,
                ]);
                $balance = $this->recompute($drug);
                $rows[] = StockMovement::create([
                    'group_id' => $group, 'drug_id' => $drug->id, 'batch_id' => $batch->id, 'user_id' => $user?->id, 'type' => 'adjustment',
                    'quantity' => $diff, 'balance_after' => $balance, 'occurred_on' => $date, 'note' => $reason, 'source' => $source, 'external_ref' => $ref,
                ]);
            } elseif ($diff < 0) {
                $need = -$diff;
                $balance = (float) $drug->stock_on_hand;
                $batches = DrugBatch::where('drug_id', $drug->id)->where('qty_remaining', '>', 0)
                    ->orderByRaw('expiry_date is null')->orderBy('expiry_date')->orderBy('id')->lockForUpdate()->get();
                foreach ($batches as $b) {
                    if ($need <= 1e-9) {
                        break;
                    }
                    $take = min($need, (float) $b->qty_remaining);
                    $b->update(['qty_remaining' => round((float) $b->qty_remaining - $take, 2)]);
                    $need -= $take;
                    $balance -= $take;
                    $rows[] = StockMovement::create([
                        'group_id' => $group, 'drug_id' => $drug->id, 'batch_id' => $b->id, 'user_id' => $user?->id, 'type' => 'adjustment',
                        'quantity' => -$take, 'balance_after' => round($balance, 2), 'occurred_on' => $date, 'note' => $reason,
                        'source' => $source, 'external_ref' => $rows === [] ? $ref : null,
                    ]);
                }
                $this->recompute($drug);
            }

            return $rows;
        });
        Settings::bump();

        return $out;
    }

    /** Hapus buku satu batch (mis. kedaluwarsa/rusak). Bukan pemakaian: tidak masuk riwayat kebutuhan. */
    public function writeOff(DrugBatch $batch, string $date, ?string $reason = null, ?User $user = null): StockMovement
    {
        $this->assertDate($date);
        $mv = DB::transaction(function () use ($batch, $date, $reason, $user) {
            $batch = DrugBatch::whereKey($batch->id)->lockForUpdate()->firstOrFail();
            $drug = Drug::whereKey($batch->drug_id)->lockForUpdate()->firstOrFail();
            $qty = (float) $batch->qty_remaining;
            if ($qty <= 0) {
                throw new StockException('Batch ini sudah kosong.');
            }
            $batch->update(['qty_remaining' => 0]);
            $balance = $this->recompute($drug);

            return StockMovement::create([
                'group_id' => (string) Str::uuid(), 'drug_id' => $drug->id, 'batch_id' => $batch->id, 'user_id' => $user?->id,
                'type' => 'writeoff', 'quantity' => -$qty, 'balance_after' => $balance, 'occurred_on' => $date,
                'note' => $reason ?: 'Hapus buku batch', 'source' => 'web',
            ]);
        });
        Settings::bump();

        return $mv;
    }

    /** Batalkan satu transaksi (semua baris sekelompok). Saldo, batch, dan pemakaian dikembalikan. */
    public function void(string $groupId): void
    {
        DB::transaction(function () use ($groupId) {
            $rows = StockMovement::where('group_id', $groupId)->lockForUpdate()->get();
            if ($rows->isEmpty()) {
                throw new StockException('Transaksi tidak ditemukan.');
            }
            if ($rows->contains(fn ($r) => $r->voided_at !== null)) {
                throw new StockException('Transaksi ini sudah dibatalkan.');
            }
            foreach ($rows->sortBy('drug_id')->groupBy('drug_id') as $drugRows) {
                $drug = Drug::whereKey($drugRows->first()->drug_id)->lockForUpdate()->firstOrFail();
                $dispensed = 0.0;
                foreach ($drugRows as $r) {
                    $batch = $r->batch_id ? DrugBatch::whereKey($r->batch_id)->lockForUpdate()->first() : null;
                    if (! $batch) {
                        throw new StockException('Batch transaksi ini sudah tidak ada; gunakan penyesuaian stok.');
                    }
                    if ($r->type === 'receipt' && $batch->purchase_order_id) {
                        throw new StockException('Penerimaan dari pesanan tidak bisa dibatalkan di sini; gunakan penyesuaian stok.');
                    }
                    $new = round((float) $batch->qty_remaining - (float) $r->quantity, 2);
                    if ($new < 0) {
                        throw new StockException('Batch hasil penerimaan ini sudah terpakai sebagian; gunakan penyesuaian stok.');
                    }
                    $batch->update(['qty_remaining' => $new]);
                    $dispensed += $r->type === 'dispense' ? -(float) $r->quantity : 0;
                }
                $this->recompute($drug);
                if ($dispensed > 0) {
                    $this->addUsage($drug, $drugRows->first()->occurred_on->toDateString(), -$dispensed);
                }
            }
            $rx = $rows->pluck('prescription_id')->filter()->unique();
            if ($rx->isNotEmpty()) {
                PrescriptionTransaction::whereIn('id', $rx)->delete();
            }
            StockMovement::where('group_id', $groupId)->update(['voided_at' => now()]);
        });
        Settings::bump();
    }

    /** Hitung ulang cache stok obat dari batch. @return float saldo baru */
    public function recompute(Drug $drug): float
    {
        $sum = round((float) DrugBatch::where('drug_id', $drug->id)->sum('qty_remaining'), 2);
        Drug::whereKey($drug->id)->update(['stock_on_hand' => $sum]);
        $drug->stock_on_hand = $sum;

        return $sum;
    }

    /** Tambah (atau kurangi, bila negatif) pemakaian pada minggu tanggal tsb. */
    public function addUsage(Drug $drug, string $date, float $qty): void
    {
        $week = Carbon::parse($date)->startOfWeek()->toDateString();
        $row = WeeklyUsage::firstOrCreate(['drug_id' => $drug->id, 'week_start' => $week], ['demand' => 0, 'stockout_days' => 0]);
        $row->demand = max(0, round((float) $row->demand + $qty, 2));
        $row->save();
    }

    private function assertDate(string $date): void
    {
        if ($date > now()->toDateString()) {
            throw new StockException('Tanggal transaksi tidak boleh di masa depan.');
        }
    }

    private function fmt(float $v): string
    {
        return number_format($v, 2, ',', '.');
    }
}
