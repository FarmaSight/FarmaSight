<?php

namespace App\Services;

use App\Models\BacktestRun;

class BacktestService
{
    public function __construct(private FarmaSightClient $client, private PredictionService $predictions)
    {
    }

    public function run(): BacktestRun
    {
        $p = $this->predictions->buildPayload();
        if ($p['drugs'] === []) {
            throw new \RuntimeException('Belum ada data obat. Jalankan: php artisan farmasight:seed-demo');
        }
        $keep = array_flip(['drug_id', 'name', 'lead_time_days', 'review_period_days', 'pack_size', 'history']);

        $result = $this->client->backtest([
            'facility_id' => $p['facility_id'],
            'drugs' => array_map(fn ($d) => array_intersect_key($d, $keep), $p['drugs']),
            'weather' => $p['weather'],
            'service_level' => $p['service_level'],
        ]);

        return BacktestRun::create(['result' => $result]);
    }
}
