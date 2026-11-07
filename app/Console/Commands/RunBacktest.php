<?php

namespace App\Console\Commands;

use App\Services\BacktestService;
use Illuminate\Console\Command;

class RunBacktest extends Command
{
    protected $signature = 'farmasight:run-backtest';

    protected $description = 'Bandingkan FarmaSight dengan praktik AMC pada riwayat pemakaian (simulasi mundur)';

    public function handle(BacktestService $service): int
    {
        try {
            $run = $service->run();
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $r = $run->result;
        $this->info("Backtest #{$run->id}: ".count($r['per_drug']).' obat diuji, '.count($r['skipped']).' dilewati (riwayat kurang dari '.\App\Forecast\Backtest::MIN_WEEKS.' minggu).');

        return self::SUCCESS;
    }
}
