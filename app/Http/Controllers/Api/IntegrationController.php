<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Drug;
use App\Services\PredictionService;
use App\Services\StockException;
use App\Services\StockService;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * API untuk menyambungkan sistem stok/SIMRS/apotek lain ke FarmaSight. Semua permintaan butuh token Bearer.
 * `external_ref` (ID unik dari sistem asal) membuat pengiriman ulang aman: transaksi yang sama tidak tercatat dua kali.
 */
class IntegrationController extends Controller
{
    public function drugs(): JsonResponse
    {
        return response()->json(['data' => Drug::orderBy('code')->get()->map(fn ($d) => [
            'code' => $d->code, 'name' => $d->name, 'unit' => $d->unit, 'pack_size' => $d->pack_size, 'category' => $d->category,
            'lead_time_days' => $d->lead_time_days, 'review_period_days' => $d->review_period_days,
            'stock_on_hand' => $d->stock_on_hand, 'on_order' => $d->on_order, 'active' => $d->active,
        ])->values()]);
    }

    public function upsertDrug(Request $request, string $code): JsonResponse
    {
        $d = $request->validate([
            'name' => ['required', 'string', 'max:160'], 'unit' => ['nullable', 'string', 'max:40'], 'category' => ['nullable', 'string', 'max:80'],
            'pack_size' => ['nullable', 'integer', 'min:1', 'max:1000000'], 'lead_time_days' => ['nullable', 'integer', 'min:1', 'max:365'],
            'review_period_days' => ['nullable', 'integer', 'min:1', 'max:365'], 'active' => ['nullable', 'boolean'],
        ]);
        if (! preg_match('/^[A-Za-z0-9._-]{1,60}$/', $code)) {
            return response()->json(['message' => 'Kode obat hanya boleh huruf, angka, titik, minus, garis bawah.'], 422);
        }
        $drug = Drug::firstOrNew(['code' => $code]);
        $created = ! $drug->exists;
        $drug->fill(array_filter($d, fn ($v) => $v !== null) + ($created ? ['unit' => 'tablet', 'pack_size' => 1, 'lead_time_days' => 7, 'review_period_days' => 7] : []));
        $drug->save();
        Settings::bump();

        return response()->json(['code' => $drug->code, 'created' => $created], $created ? 201 : 200);
    }

    public function receipt(Request $request, StockService $stock): JsonResponse
    {
        $d = $request->validate([
            'code' => ['required', 'string'], 'quantity' => ['required', 'numeric', 'gt:0'], 'date' => ['nullable', 'date_format:Y-m-d'],
            'batch_no' => ['nullable', 'string', 'max:80'], 'expiry_date' => ['nullable', 'date_format:Y-m-d'], 'supplier' => ['nullable', 'string', 'max:120'],
            'external_ref' => ['nullable', 'string', 'max:120'],
        ]);
        $drug = Drug::where('code', $d['code'])->first();
        if (! $drug) {
            return response()->json(['message' => "Kode obat {$d['code']} belum terdaftar. Daftarkan dulu lewat PUT /drugs/{code}."], 422);
        }
        try {
            $mv = $stock->receive($drug, (float) $d['quantity'], $d['date'] ?? now()->toDateString(), $d['batch_no'] ?? null, $d['expiry_date'] ?? null,
                $d['supplier'] ?? null, null, 'api', $d['external_ref'] ?? null, null, 'API');
        } catch (StockException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['group_id' => $mv->group_id, 'stock_on_hand' => $drug->fresh()->stock_on_hand], 201);
    }

    public function dispense(Request $request, StockService $stock): JsonResponse
    {
        $d = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'], 'external_ref' => ['nullable', 'string', 'max:120'],
            'items' => ['required', 'array', 'min:1', 'max:100'], 'items.*.code' => ['required', 'string'], 'items.*.quantity' => ['required', 'numeric', 'gt:0'],
        ]);
        $drugs = Drug::whereIn('code', array_column($d['items'], 'code'))->get()->keyBy('code');
        $lines = [];
        foreach ($d['items'] as $i => $it) {
            if (! $drugs->has($it['code'])) {
                return response()->json(['message' => "items.$i: kode obat {$it['code']} belum terdaftar."], 422);
            }
            $lines[] = ['drug' => $drugs[$it['code']], 'quantity' => (float) $it['quantity']];
        }
        try {
            $group = $stock->dispense($lines, $d['date'] ?? now()->toDateString(), null, 'api', $d['external_ref'] ?? null, 'API');
        } catch (StockException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['group_id' => $group], 201);
    }

    /** Untuk sistem yang hanya bisa mengekspor saldo: samakan stok FarmaSight dengan saldo yang dikirim. */
    public function snapshot(Request $request, StockService $stock): JsonResponse
    {
        $d = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'], 'items' => ['required', 'array', 'min:1', 'max:2000'],
            'items.*.code' => ['required', 'string'], 'items.*.quantity' => ['required', 'numeric', 'min:0'],
        ]);
        $drugs = Drug::whereIn('code', array_column($d['items'], 'code'))->get()->keyBy('code');
        $missing = array_values(array_filter(array_column($d['items'], 'code'), fn ($c) => ! $drugs->has($c)));
        if ($missing) {
            return response()->json(['message' => 'Kode obat belum terdaftar: '.implode(', ', array_slice($missing, 0, 20))], 422);
        }
        $changed = 0;
        try {
            foreach ($d['items'] as $it) {
                $rows = $stock->setTotal($drugs[$it['code']], (float) $it['quantity'], $d['date'] ?? now()->toDateString(), 'Sinkronisasi saldo via API', null, 'api');
                $changed += $rows === [] ? 0 : 1;
            }
        } catch (StockException $e) {
            return response()->json(['message' => $e->getMessage(), 'changed_before_error' => $changed], 422);
        }

        return response()->json(['changed' => $changed, 'unchanged' => count($d['items']) - $changed]);
    }

    public function predictions(PredictionService $predictions): JsonResponse
    {
        $run = $predictions->current();

        return response()->json($run ? ['generated_at' => $run->updated_at->toIso8601String()] + $run->result : ['predictions' => []]);
    }
}
