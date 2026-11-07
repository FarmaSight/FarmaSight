<?php

namespace App\Services;

use App\Models\Drug;
use App\Models\WeatherForecast;
use App\Support\Bmkg;
use App\Support\BmkgPresenter;
use App\Support\Settings;

class WeatherService
{
    public function __construct(private BmkgClient $client)
    {
    }

    public function adm4(): ?string
    {
        return Settings::adm4();
    }

    /** Ambil prakiraan terbaru dan simpan. Bila gagal, data lama tetap utuh (pemanggil menangkap pengecualian). */
    public function refresh(): WeatherForecast
    {
        $adm4 = $this->adm4()
            ?? throw new \RuntimeException('Kode wilayah BMKG belum diatur atau formatnya salah (contoh: 11.73.03.2014). Atur di menu Pengaturan.');

        $raw = $this->client->fetch($adm4);
        $summary = Bmkg::normalize($raw);
        $trigger = Bmkg::evaluate($summary, Settings::rules());

        return WeatherForecast::create([
            'adm4' => $adm4, 'fetched_at' => now(), 'analysis_date' => $summary['analysisDate'],
            'trigger_level' => $trigger['level'], 'summary' => $summary, 'raw' => $raw,
        ]);
    }

    /** Uji sebuah kode wilayah tanpa menyimpan. Mengembalikan ringkasan lokasi; melempar pengecualian bila gagal. */
    public function probe(string $adm4): array
    {
        if (! Bmkg::validAdm4($adm4)) {
            throw new \InvalidArgumentException('Format kode wilayah harus NN.NN.NN.NNNN (contoh: 11.73.03.2014).');
        }
        $n = Bmkg::normalize($this->client->fetch($adm4));

        return ['location' => $n['location'], 'days' => count($n['days']), 'from' => $n['days'][0]['date'], 'to' => end($n['days'])['date']];
    }

    public function latest(): ?WeatherForecast
    {
        $adm4 = $this->adm4();

        return $adm4 ? WeatherForecast::where('adm4', $adm4)->latest('id')->first() : null;
    }

    /** True bila lokasi sudah diatur dan prakiraan belum ada atau lebih tua dari batas penyegaran otomatis. */
    public function needsRefresh(): bool
    {
        if (! $this->adm4()) {
            return false;
        }
        $row = $this->latest();

        return ! $row || $row->fetched_at->lt(now()->subHours((int) config('farmasight.bmkg.refresh_hours', 3)));
    }

    /**
     * Penyegaran otomatis yang aman dipanggil dari permintaan halaman: hanya satu proses per 10 menit
     * (kunci cache), kegagalan tidak pernah mengganggu halaman, dan data lama tetap dipakai.
     */
    public function refreshIfStale(): void
    {
        if (! $this->needsRefresh()) {
            return;
        }
        $lock = \Illuminate\Support\Facades\Cache::lock('farmasight:bmkg-refresh', 600);
        if (! $lock->get()) {
            return;
        }
        try {
            $this->refresh();
        } catch (\Throwable $e) {
            report($e);
        }
        // Kunci sengaja tidak dilepas: ia kedaluwarsa sendiri setelah 10 menit sehingga kegagalan tidak memicu pengulangan beruntun.
    }

    /** Props siap pakai untuk halaman Inertia. */
    public function props(array $predResult): array
    {
        $row = $this->latest();

        return BmkgPresenter::make(
            $row ? ['summary' => $row->summary, 'fetched_at' => $row->fetched_at->toIso8601String()] : null,
            $predResult,
            Settings::rules(),
            Settings::watchlist(),
            Drug::query()->pluck('stock_on_hand', 'code')->all(),
            now(),
            (int) config('farmasight.bmkg.stale_hours'),
        );
    }
}
