<?php

namespace App\Services;

use App\Models\Drug;
use App\Models\WeatherForecast;
use App\Support\Bmkg;
use App\Support\BmkgPresenter;

class WeatherService
{
    public function __construct(private BmkgClient $client)
    {
    }

    public function adm4(): ?string
    {
        $c = config('farmasight.bmkg.adm4');

        return Bmkg::validAdm4($c) ? $c : null;
    }

    /** Ambil prakiraan terbaru dan simpan. Bila gagal, data lama tetap utuh (pemanggil menangkap pengecualian). */
    public function refresh(): WeatherForecast
    {
        $adm4 = $this->adm4()
            ?? throw new \RuntimeException('FARMASIGHT_BMKG_ADM4 belum diatur atau formatnya salah (contoh: 11.73.03.2014).');

        $raw = $this->client->fetch($adm4);
        $summary = Bmkg::normalize($raw);
        $trigger = Bmkg::evaluate($summary, config('farmasight.bmkg.rules'));

        return WeatherForecast::create([
            'adm4' => $adm4, 'fetched_at' => now(), 'analysis_date' => $summary['analysisDate'],
            'trigger_level' => $trigger['level'], 'summary' => $summary, 'raw' => $raw,
        ]);
    }

    public function latest(): ?WeatherForecast
    {
        $adm4 = $this->adm4();

        return $adm4 ? WeatherForecast::where('adm4', $adm4)->latest('id')->first() : null;
    }

    /** Props siap pakai untuk halaman Inertia. */
    public function props(array $predResult): array
    {
        $row = $this->latest();

        return BmkgPresenter::make(
            $row ? ['summary' => $row->summary, 'fetched_at' => $row->fetched_at->toIso8601String()] : null,
            $predResult,
            config('farmasight.bmkg.rules'),
            config('farmasight.bmkg.watchlist'),
            Drug::query()->pluck('stock_on_hand', 'code')->all(),
            now(),
            (int) config('farmasight.bmkg.stale_hours'),
        );
    }
}
