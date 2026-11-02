<?php

namespace App\Console\Commands;

use App\Models\Drug;
use App\Models\PrescriptionTransaction;
use App\Models\User;
use App\Models\WeatherWeek;
use App\Models\WeeklyUsage;
use App\Services\FarmaSightClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class SeedDemo extends Command
{
    protected $signature = 'farmasight:seed-demo {--drugs=15} {--weeks=78} {--fresh : Hapus data obat, pemakaian, dan cuaca lebih dulu}';

    protected $description = 'Isi database dengan data sintetis dari layanan AI dan buat pengguna demo';

    public function handle(FarmaSightClient $client): int
    {
        if (Drug::exists() && ! $this->option('fresh')) {
            $this->error('Data obat sudah ada. Pakai --fresh untuk mengganti dengan data sintetis baru.');

            return self::FAILURE;
        }

        try {
            $data = $client->demoDataset((int) $this->option('drugs'), (int) $this->option('weeks'));
            $tx = $client->demoTransactions(2000);
        } catch (\Throwable $e) {
            $this->error('Gagal menghubungi layanan AI ('.config('farmasight.url').'): '.$e->getMessage());

            return self::FAILURE;
        }

        DB::transaction(function () use ($data, $tx) {
            if ($this->option('fresh')) {
                WeeklyUsage::query()->delete();
                Drug::query()->delete();
                WeatherWeek::query()->delete();
                PrescriptionTransaction::query()->delete();
            }
            foreach ($data['drugs'] as $d) {
                $drug = Drug::updateOrCreate(['code' => $d['drug_id']], [
                    'name' => $d['name'], 'unit' => $d['unit'],
                    'stock_on_hand' => $d['stock_on_hand'], 'on_order' => $d['on_order'],
                    'lead_time_days' => $d['lead_time_days'], 'review_period_days' => $d['review_period_days'],
                    'pack_size' => $d['pack_size'],
                ]);
                $rows = array_map(fn ($h) => [
                    'drug_id' => $drug->id, 'week_start' => $h['week_start'],
                    'demand' => $h['demand'], 'stockout_days' => $h['stockout_days'],
                ], $d['history']);
                foreach (array_chunk($rows, 200) as $chunk) {
                    WeeklyUsage::upsert($chunk, ['drug_id', 'week_start'], ['demand', 'stockout_days']);
                }
            }
            WeatherWeek::upsert($data['weather'], ['week_start'], ['rainfall_mm', 'temp_c']);

            $now = now();
            foreach (array_chunk($tx['transactions'], 500) as $chunk) {
                DB::table('prescription_transactions')->insert(array_map(
                    fn ($items) => ['items' => json_encode($items), 'created_at' => $now, 'updated_at' => $now], $chunk));
            }

            User::firstOrCreate(['email' => 'demo@farmasight.test'], [
                'name' => 'Petugas Demo',
                'password' => Hash::make('password'),
                'email_verified_at' => now(),
            ]);
        });

        $this->info(count($data['drugs']).' obat dan '.count($data['weather']).' minggu cuaca, dan '.count($tx['transactions']).' transaksi resep sintetis dimuat.');
        $this->line('Masuk dengan demo@farmasight.test / password. Lanjut: farmasight:run-predictions, farmasight:run-associations, farmasight:run-backtest');

        return self::SUCCESS;
    }
}
