<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

/** Klien Data Prakiraan Cuaca Terbuka BMKG. Batas akses BMKG: 60 permintaan/menit/IP (jadwal kita jauh di bawahnya). */
class BmkgClient
{
    public function fetch(string $adm4): array
    {
        $res = Http::baseUrl(rtrim(config('farmasight.bmkg.base_url'), '/'))
            ->withHeaders(['User-Agent' => 'FarmaSight/0.1 (+https://data.bmkg.go.id/prakiraan-cuaca/)'])
            ->acceptJson()
            ->timeout(config('farmasight.bmkg.timeout'))
            ->retry(2, 500, throw: false)
            ->get('/publik/prakiraan-cuaca', ['adm4' => $adm4])
            ->throw();

        return (array) ($res->json() ?? []);
    }
}
