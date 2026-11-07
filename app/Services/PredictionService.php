<?php

namespace App\Services;

use App\Forecast\Engine;
use App\Models\Drug;
use App\Models\PredictionRun;
use App\Models\PurchaseOrder;
use App\Models\WeeklyUsage;
use App\Support\Settings;
use Carbon\Carbon;

/**
 * Prediksi dihitung di server dari data stok & pemakaian terkini. Hasil disimpan (prediction_runs) dan dipakai
 * ulang selama data belum berubah, sehingga layar selalu menampilkan keadaan terbaru tanpa menghitung berulang.
 */
class PredictionService
{
    /** Hitung ulang bila data berubah sejak hasil terakhir, atau hasil sudah lebih dari 6 jam. */
    public function current(): ?PredictionRun
    {
        $run = PredictionRun::latest('id')->first();
        $fresh = $run
            && $run->data_version > Settings::dataVersion()
            && $run->created_at->gt(now()->subHours(6))
            && (int) ($run->result['meta']['horizon_days'] ?? 0) === Settings::horizonDays();
        if ($fresh) {
            return $run;
        }
        if (! Drug::where('active', true)->exists()) {
            return $run;
        }

        return $this->run();
    }

    public function latest(): ?PredictionRun
    {
        return PredictionRun::latest('id')->first();
    }

    /** Susun masukan mesin dari database. Hanya stok, pemakaian, dan pesanan; tanpa data pasien. */
    public function buildInput(): array
    {
        $monday = now()->startOfWeek()->toDateString();
        $usages = WeeklyUsage::where('week_start', '<', $monday)
            ->where('week_start', '>=', now()->startOfWeek()->subWeeks(156)->toDateString())
            ->orderBy('week_start')->get()->groupBy('drug_id');
        $horizon = Settings::horizonDays();
        $until = now()->addDays($horizon)->toDateString();
        $open = PurchaseOrder::where('status', 'ordered')->with('drug:id,lead_time_days')->get()->groupBy('drug_id');

        return Drug::where('active', true)->orderBy('id')->get()->map(function (Drug $d) use ($usages, $open, $until) {
            $arriving = 0.0;
            foreach ($open->get($d->id, []) as $po) {
                $eta = $po->expected_on?->toDateString() ?? $po->ordered_on->copy()->addDays($d->lead_time_days)->toDateString();
                if ($eta <= $until) {
                    $arriving += (float) $po->quantity - (float) $po->quantity_received;
                }
            }

            return [
                'drug_id' => $d->code, 'name' => $d->name, 'unit' => $d->unit,
                'stock_on_hand' => $d->stock_on_hand, 'on_order' => $d->on_order, 'on_order_in_horizon' => $arriving,
                'lead_time_days' => $d->lead_time_days, 'review_period_days' => $d->review_period_days, 'pack_size' => $d->pack_size,
                'history' => $usages->get($d->id, collect())->map(fn ($u) => [
                    'week_start' => $u->week_start->toDateString(), 'demand' => $u->demand, 'stockout_days' => $u->stockout_days,
                ])->values()->all(),
            ];
        })->values()->all();
    }

    public function run(): PredictionRun
    {
        $version = (int) floor(microtime(true) * 1000);   // diambil SEBELUM membaca data
        $drugs = $this->buildInput();
        if ($drugs === []) {
            throw new \RuntimeException('Belum ada data obat. Tambahkan obat atau impor data lebih dulu.');
        }
        $horizon = Settings::horizonDays();
        $result = Engine::predict($drugs, ['horizon_days' => $horizon, 'service_level' => Settings::serviceLevel()]);
        $attrs = ['horizon_days' => $horizon, 'drug_count' => count($drugs), 'result' => $result, 'data_version' => $version];

        // Perubahan beruntun (mis. banyak pemakaian dalam beberapa menit) memperbarui baris yang sama, bukan menumpuk baris.
        $last = PredictionRun::latest('id')->first();
        if ($last && $last->created_at->gt(Carbon::now()->subMinutes(2))) {
            $last->update($attrs);
            $run = $last;
        } else {
            $run = PredictionRun::create($attrs);
            PredictionRun::where('created_at', '<', now()->subDays(30))->delete();
        }

        return $run;
    }
}
