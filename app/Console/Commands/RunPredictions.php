<?php

namespace App\Console\Commands;

use App\Services\PredictionService;
use Illuminate\Console\Command;

class RunPredictions extends Command
{
    protected $signature = 'farmasight:run-predictions';

    protected $description = 'Kirim data stok ke layanan AI dan simpan hasil prediksi terbaru';

    public function handle(PredictionService $service): int
    {
        try {
            $run = $service->run();
        } catch (\Throwable $e) {
            $this->error('Prediksi gagal: '.$e->getMessage());

            return self::FAILURE;
        }

        $s = $run->result['summary'] ?? [];
        $this->info("Prediksi #{$run->id} tersimpan: {$s['total_drugs']} obat, "
            .($s['by_risk']['tinggi'] ?? 0).' berisiko tinggi, '.($s['reorder_suggestions'] ?? 0).' saran pesan ulang.');

        return self::SUCCESS;
    }
}
