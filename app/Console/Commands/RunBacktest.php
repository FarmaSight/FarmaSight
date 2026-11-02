<?php

namespace App\Console\Commands;

use App\Services\BacktestService;
use Illuminate\Console\Command;

class RunBacktest extends Command
{
    protected $signature = 'farmasight:run-backtest';

    protected $description = 'Jalankan simulasi ulang AMC vs FarmaSight dan simpan hasilnya';

    public function handle(BacktestService $service): int
    {
        try {
            $run = $service->run();
        } catch (\Throwable $e) {
            $this->error('Backtest gagal: '.$e->getMessage());

            return self::FAILURE;
        }
        $this->info("Backtest #{$run->id} tersimpan ({$run->result['test_weeks']} minggu uji).");

        return self::SUCCESS;
    }
}
