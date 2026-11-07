<?php

namespace App\Services;

use App\Forecast\Backtest;
use App\Models\BacktestRun;
use App\Support\Settings;

class BacktestService
{
    public function __construct(private PredictionService $predictions)
    {
    }

    public function run(): BacktestRun
    {
        $drugs = $this->predictions->buildInput();
        if ($drugs === []) {
            throw new \RuntimeException('Belum ada data obat.');
        }

        return BacktestRun::create(['result' => Backtest::run($drugs, Settings::serviceLevel())]);
    }
}
