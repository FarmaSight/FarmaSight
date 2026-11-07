<?php

namespace App\Console\Commands;

use App\Models\Drug;
use App\Models\PrescriptionTransaction;
use App\Models\WeeklyUsage;
use App\Services\PredictionService;
use App\Services\StockService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Data CONTOH untuk mencoba aplikasi. Ditandai is_demo; hapus dengan farmasight:clear-demo sebelum memakai data asli. */
class SeedDemo extends Command
{
    protected $signature = 'farmasight:seed-demo {--weeks=78}';

    protected $description = 'Isi data contoh (obat, stok, riwayat pemakaian, resep) agar semua layar bisa dicoba';

    // kode, nama, satuan, kemasan, lead, pemakaian dasar/minggu, kebisingan, stok awal (≈ minggu kebutuhan), hari ke ED batch
    private const DRUGS = [
        ['paracetamol-500', 'Parasetamol 500 mg', 'tablet', 100, 7, 450, 90, 1.2, 400],
        ['amoxicillin-500', 'Amoksisilin 500 mg', 'kapsul', 100, 7, 260, 70, 4.0, 300],
        ['ors', 'Oralit', 'sachet', 50, 7, 90, 35, 0.6, 200],
        ['zinc-20', 'Zinc 20 mg', 'tablet', 100, 10, 70, 25, 5.0, 28],
        ['ctm-4', 'CTM 4 mg', 'tablet', 100, 7, 180, 45, 6.0, 500],
        ['cetirizine-10', 'Cetirizine 10 mg', 'tablet', 100, 7, 120, 30, 3.0, 450],
        ['salbutamol-2', 'Salbutamol 2 mg', 'tablet', 100, 14, 60, 20, 5.0, 350],
        ['metformin-500', 'Metformin 500 mg', 'tablet', 100, 14, 520, 60, 6.0, 600],
        ['amlodipine-5', 'Amlodipin 5 mg', 'tablet', 100, 14, 480, 50, 4.5, 700],
        ['omeprazole-20', 'Omeprazol 20 mg', 'kapsul', 100, 7, 210, 50, 2.5, 380],
        ['vitamin-b-complex', 'Vitamin B Kompleks', 'tablet', 100, 7, 300, 60, 8.0, 520],
        ['ibuprofen-400', 'Ibuprofen 400 mg', 'tablet', 100, 7, 140, 40, 3.5, -10],   // sengaja sudah kedaluwarsa
    ];

    public function handle(StockService $stock, PredictionService $predictions): int
    {
        if (Drug::where('is_demo', false)->exists()) {
            $this->error('Sudah ada data obat asli. Data contoh hanya boleh dibuat pada instalasi kosong, agar tidak tercampur.');

            return self::FAILURE;
        }
        if (Drug::where('is_demo', true)->exists()) {
            $this->error('Data contoh sudah ada. Hapus dulu dengan: php artisan farmasight:clear-demo');

            return self::FAILURE;
        }

        mt_srand(2026);
        $weeks = max(20, (int) $this->option('weeks'));
        $monday = now()->startOfWeek();
        $today = now()->toDateString();

        DB::transaction(function () use ($weeks, $monday) {
            foreach (self::DRUGS as $i => [$code, $name, $unit, $pack, $lead, $base, $noise]) {
                $drug = Drug::create([
                    'code' => $code, 'name' => $name, 'unit' => $unit, 'pack_size' => $pack, 'lead_time_days' => $lead,
                    'review_period_days' => 7, 'active' => true, 'is_demo' => true,
                ]);
                $rows = [];
                for ($w = $weeks; $w >= 1; $w--) {
                    $season = 1 + 0.18 * sin(($weeks - $w) / 52 * 2 * M_PI + $i);
                    $demand = max(0, round($base * $season + (mt_rand(-100, 100) / 100) * $noise));
                    $so = (mt_rand(0, 99) < 4) ? mt_rand(1, 3) : 0;
                    $rows[] = ['drug_id' => $drug->id, 'week_start' => $monday->copy()->subWeeks($w)->toDateString(), 'demand' => $demand, 'stockout_days' => $so];
                }
                WeeklyUsage::insert($rows);
            }
        });

        foreach (Drug::where('is_demo', true)->get() as $drug) {
            $spec = collect(self::DRUGS)->firstWhere(0, $drug->code);
            $qty = max($spec[3], round($spec[5] * $spec[7] / $spec[3]) * $spec[3]);
            $received = $spec[8] < 0 ? now()->subDays(120)->toDateString() : now()->subDays(5)->toDateString();
            $stock->receive($drug, (float) $qty, $received, 'DEMO-'.strtoupper(substr($drug->code, 0, 4)),
                now()->addDays($spec[8])->toDateString(), 'Pemasok contoh', null, 'import', null, null, 'Stok awal data contoh');
        }

        // Resep sintetis dengan pola: ISPA (amoksisilin+CTM+parasetamol), diare (ORS+zinc), alergi, kronis
        $codes = array_column(self::DRUGS, 0);
        $sets = [
            [['amoxicillin-500', 'ctm-4', 'paracetamol-500'], 18], [['ors', 'zinc-20'], 12], [['cetirizine-10', 'ctm-4'], 8],
            [['metformin-500', 'amlodipine-5'], 10], [['omeprazole-20', 'ibuprofen-400'], 6], [['paracetamol-500'], 14],
            [['salbutamol-2', 'ctm-4'], 5], [['vitamin-b-complex', 'paracetamol-500'], 7],
        ];
        $pool = [];
        foreach ($sets as [$s, $weight]) {
            for ($k = 0; $k < $weight; $k++) {
                $pool[] = $s;
            }
        }
        $now = now();
        $batch = [];
        for ($n = 0; $n < 1500; $n++) {
            $items = $pool[mt_rand(0, count($pool) - 1)];
            if (mt_rand(0, 99) < 20) {
                $items[] = $codes[mt_rand(0, count($codes) - 1)];
            }
            $batch[] = ['items' => json_encode(array_values(array_unique($items))), 'occurred_on' => $today, 'created_at' => $now, 'updated_at' => $now];
        }
        foreach (array_chunk($batch, 500) as $chunk) {
            PrescriptionTransaction::insert($chunk);
        }

        $run = $predictions->run();
        $this->info(count(self::DRUGS).' obat contoh, '.$weeks.' minggu riwayat, 1.500 resep contoh dibuat. Prediksi #'.$run->id.' dihitung.');
        $this->line('Buat akun masuk: php artisan farmasight:make-admin email@anda.id');

        return self::SUCCESS;
    }
}
