<?php

namespace App\Console\Commands;

use App\Services\WeatherService;
use Illuminate\Console\Command;

class FetchBmkg extends Command
{
    protected $signature = 'farmasight:fetch-bmkg';

    protected $description = 'Ambil prakiraan cuaca 3 harian BMKG untuk lokasi fasilitas dan simpan riwayatnya';

    public function handle(WeatherService $weather): int
    {
        try {
            $f = $weather->refresh();
        } catch (\Throwable $e) {
            $this->error('Gagal mengambil prakiraan BMKG: '.$e->getMessage());

            return self::FAILURE;
        }
        $loc = $f->summary['location'];
        $days = $f->summary['days'];
        $lastDay = end($days);

        $this->info("Prakiraan tersimpan untuk {$loc['desa']}, {$loc['kecamatan']}, {$loc['kotkab']} " .
            "({$days[0]['date']} s.d. {$lastDay['date']}). Sinyal: {$f->trigger_level}.");
        $this->line('Sumber: BMKG (https://data.bmkg.go.id/prakiraan-cuaca/)');

        return self::SUCCESS;
    }
}
