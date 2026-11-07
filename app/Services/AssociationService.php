<?php

namespace App\Services;

use App\Forecast\Apriori;
use App\Models\AssociationRun;
use App\Models\Drug;
use App\Models\PrescriptionTransaction;

class AssociationService
{
    /** Hitung ulang bila ada resep baru sejak hasil terakhir dan hasil sudah > 6 jam. */
    public function current(): ?AssociationRun
    {
        $run = AssociationRun::latest('id')->first();
        $total = PrescriptionTransaction::count();
        if ($total === 0) {
            return $run;
        }
        if ($run && ($run->created_at->gt(now()->subHours(6)) || PrescriptionTransaction::where('created_at', '>', $run->created_at)->doesntExist())) {
            return $run;
        }

        return $this->run();
    }

    public function run(): AssociationRun
    {
        $tx = PrescriptionTransaction::query()->orderByDesc('id')->limit(20000)->pluck('items')
            ->map(fn ($v) => is_string($v) ? json_decode($v, true) : $v)->values()->all();
        if ($tx === []) {
            throw new \RuntimeException('Belum ada transaksi resep. Catat pemakaian obat per resep atau impor data resep.');
        }
        $result = Apriori::run($tx, Drug::query()->pluck('name', 'code')->all(), 0.03, 0.4);

        return AssociationRun::create(['n_transactions' => $result['n_transactions'], 'result' => $result]);
    }
}
