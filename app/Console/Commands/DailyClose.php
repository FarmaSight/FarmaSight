<?php

namespace App\Console\Commands;

use App\Services\DailyCloseService;
use Illuminate\Console\Command;

class DailyClose extends Command
{
    protected $signature = 'farmasight:daily-close {--date= : Tanggal (YYYY-MM-DD), bawaan hari ini}';

    protected $description = 'Simpan saldo akhir hari dan hitung hari obat kosong pada minggu berjalan';

    public function handle(DailyCloseService $service): int
    {
        $n = $service->run($this->option('date') ?: null);
        $this->info("Saldo $n obat dicatat.");

        return self::SUCCESS;
    }
}
