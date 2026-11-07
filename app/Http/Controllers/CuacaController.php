<?php

namespace App\Http\Controllers;

use App\Services\PredictionService;
use App\Services\WeatherService;
use App\Support\CuacaPresenter;
use App\Support\Settings;
use App\Support\Shell;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class CuacaController extends Controller
{
    public function __invoke(PredictionService $predictions, WeatherService $weather): Response
    {
        dispatch(fn () => $weather->refreshIfStale())->afterResponse();
        $result = $predictions->current()?->result ?? [];

        return Inertia::render('Cuaca', Shell::props() + CuacaPresenter::make($result)
            + ['bmkg' => $weather->props($result), 'locationSet' => Settings::adm4() !== null]);
    }

    /** Tombol "Perbarui sekarang". */
    public function refresh(WeatherService $weather): RedirectResponse
    {
        try {
            $weather->refresh();
        } catch (\Throwable $e) {
            return back()->with('error', 'Gagal mengambil prakiraan BMKG: '.$e->getMessage());
        }

        return back()->with('success', 'Prakiraan BMKG diperbarui.');
    }
}
