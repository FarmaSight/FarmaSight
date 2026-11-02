<?php

namespace App\Services;

use App\Models\Drug;
use App\Models\PredictionRun;
use App\Models\WeatherWeek;

class PredictionService
{
    public function __construct(private FarmaSightClient $client)
    {
    }

    /** Susun payload /v1/predictions dari database. Hanya stok, pemakaian, dan cuaca; tanpa data pasien. */
    public function buildPayload(): array
    {
        $drugs = Drug::with(['usages' => fn ($q) => $q->orderBy('week_start')])->orderBy('id')->get()
            ->map(fn (Drug $d) => [
                'drug_id' => $d->code,
                'name' => $d->name,
                'unit' => $d->unit,
                'stock_on_hand' => $d->stock_on_hand,
                'on_order' => $d->on_order,
                'lead_time_days' => $d->lead_time_days,
                'review_period_days' => $d->review_period_days,
                'pack_size' => $d->pack_size,
                'history' => $d->usages->map(fn ($u) => [
                    'week_start' => $u->week_start->toDateString(),
                    'demand' => $u->demand,
                    'stockout_days' => $u->stockout_days,
                ])->values()->all(),
            ])->values()->all();

        $weather = WeatherWeek::orderBy('week_start')->get()
            ->map(fn ($w) => [
                'week_start' => $w->week_start->toDateString(),
                'rainfall_mm' => $w->rainfall_mm,
                'temp_c' => $w->temp_c,
            ])->values()->all();

        return [
            'facility_id' => config('farmasight.facility_id'),
            'horizon_days' => config('farmasight.horizon_days'),
            'service_level' => config('farmasight.service_level'),
            'drugs' => $drugs,
            'weather' => $weather,
        ];
    }

    public function run(): PredictionRun
    {
        $payload = $this->buildPayload();
        if ($payload['drugs'] === []) {
            throw new \RuntimeException('Belum ada data obat. Jalankan: php artisan farmasight:seed-demo');
        }

        $result = $this->client->predictions($payload);

        return PredictionRun::create([
            'horizon_days' => $payload['horizon_days'],
            'drug_count' => count($payload['drugs']),
            'result' => $result,
        ]);
    }
}
