<?php

namespace App\Console\Commands;

use App\Services\AssociationService;
use Illuminate\Console\Command;

class RunAssociations extends Command
{
    protected $signature = 'farmasight:run-associations';

    protected $description = 'Cari aturan keterkaitan obat (Apriori) dari transaksi resep dan simpan hasilnya';

    public function handle(AssociationService $service): int
    {
        try {
            $run = $service->run();
        } catch (\Throwable $e) {
            $this->error('Gagal: '.$e->getMessage());

            return self::FAILURE;
        }
        $this->info("Aturan #{$run->id} tersimpan: ".count($run->result['rules'])." aturan dari {$run->n_transactions} transaksi.");

        return self::SUCCESS;
    }
}
