<?php

namespace App\Http\Controllers;

use App\Models\PredictionRun;
use App\Models\WeeklyUsage;
use App\Services\WeatherService;
use App\Support\RingkasanPresenter;
use App\Support\Shell;
use Inertia\Inertia;
use Inertia\Response;

class RingkasanController extends Controller
{
    public function __invoke(WeatherService $weather): Response
    {
        $shell = Shell::props();
        $run = PredictionRun::latest('id')->first();

        if (! $run) {
            return Inertia::render('Ringkasan', $shell + ['hasData' => false, 'weatherAlert' => $weather->props([])]);
        }

        $data = RingkasanPresenter::make(
            $run->result,
            fn (string $code) => WeeklyUsage::recentFor($code, 10),
            $shell['isDemo'],
        );

        return Inertia::render('Ringkasan', $shell + $data + [
            'hasData' => true,
            'weatherAlert' => $weather->props($run->result),
            'generatedAt' => $run->created_at->toIso8601String(),
        ]);
    }
}
