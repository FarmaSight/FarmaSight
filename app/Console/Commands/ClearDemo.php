<?php

namespace App\Console\Commands;

use App\Models\AssociationRun;
use App\Models\BacktestRun;
use App\Models\Drug;
use App\Models\PredictionRun;
use App\Models\PrescriptionTransaction;
use App\Support\Settings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ClearDemo extends Command
{
    protected $signature = 'farmasight:clear-demo {--force : Tanpa konfirmasi}';

    protected $description = 'Hapus semua data contoh (obat contoh beserta stok, riwayat, resep, dan hasil analisis)';

    public function handle(): int
    {
        if (! Drug::where('is_demo', true)->exists()) {
            $this->info('Tidak ada data contoh.');

            return self::SUCCESS;
        }
        if (! $this->option('force') && ! $this->confirm('Hapus data contoh? Data obat asli tidak disentuh.')) {
            return self::FAILURE;
        }
        DB::transaction(function () {
            Drug::where('is_demo', true)->delete();   // batch, pergerakan, pemakaian, pesanan, keputusan ikut terhapus (cascade)
            // Resep & hasil analisis dihitung dari data contoh; hanya dihapus bila tidak ada obat asli.
            if (! Drug::exists()) {
                PrescriptionTransaction::query()->delete();
            }
            PredictionRun::query()->delete();
            AssociationRun::query()->delete();
            BacktestRun::query()->delete();
        });
        Settings::bump();
        $this->info('Data contoh dihapus.');

        return self::SUCCESS;
    }
}
