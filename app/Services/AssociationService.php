<?php

namespace App\Services;

use App\Models\AssociationRun;
use App\Models\Drug;
use App\Models\PrescriptionTransaction;

class AssociationService
{
    public function __construct(private FarmaSightClient $client)
    {
    }

    public function run(): AssociationRun
    {
        $tx = PrescriptionTransaction::query()->pluck('items')
            ->map(fn ($v) => is_string($v) ? json_decode($v, true) : $v)->values()->all();
        if ($tx === []) {
            throw new \RuntimeException('Belum ada transaksi resep. Jalankan: php artisan farmasight:seed-demo');
        }

        $result = $this->client->associations([
            'transactions' => $tx,
            'names' => Drug::query()->pluck('name', 'code')->all(),
            'min_support' => 0.03,
            'min_confidence' => 0.4,
        ]);

        return AssociationRun::create(['n_transactions' => $result['n_transactions'], 'result' => $result]);
    }
}
