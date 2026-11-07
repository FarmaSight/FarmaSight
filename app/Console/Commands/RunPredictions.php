<?php

namespace App\Console\Commands;

use App\Services\PredictionService;
use Illuminate\Console\Command;

class RunPredictions extends Command
{
    protected $signature = 'farmasight:run-predictions';

    protected $description = 'Hitung ulang prediksi kekosongan dan saran pemesanan dari stok & pemakaian terkini';

    public function handle(PredictionService $service): int
    {
        try {
            $run = $service->run();
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $s = $run->result['summary'];
        $this->info("Prediksi #{$run->id}: {$s['total_drugs']} obat • {$s['by_risk']['tinggi']} risiko tinggi • {$s['reorder_suggestions']} saran pesan ulang.");

        return self::SUCCESS;
    }
}
