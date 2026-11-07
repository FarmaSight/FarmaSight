<?php

namespace App\Http\Controllers;

use App\Models\WeeklyUsage;
use App\Services\ExpiryService;
use App\Services\PredictionService;
use App\Services\WeatherService;
use App\Support\RingkasanPresenter;
use App\Support\Shell;
use Inertia\Inertia;
use Inertia\Response;

class RingkasanController extends Controller
{
    public function __invoke(PredictionService $predictions, WeatherService $weather, ExpiryService $expiry): Response
    {
        $shell = Shell::props();
        // Segarkan BMKG di belakang layar bila sudah lewat 3 jam; halaman tidak menunggu dan tidak error bila BMKG gagal.
        dispatch(fn () => $weather->refreshIfStale())->afterResponse();
        $run = $predictions->current();

        if (! $run) {
            return Inertia::render('Ringkasan', $shell + ['hasData' => false, 'weatherAlert' => $weather->props([])]);
        }

        $data = RingkasanPresenter::make(
            $run->result,
            fn (string $code) => WeeklyUsage::recentFor($code, 10),
            $shell['isDemo'],
            $expiry->summary(),
        );

        return Inertia::render('Ringkasan', $shell + $data + [
            'hasData' => true,
            'weatherAlert' => $weather->props($run->result),
            'generatedAt' => $run->updated_at->toIso8601String(),
        ]);
    }
}
