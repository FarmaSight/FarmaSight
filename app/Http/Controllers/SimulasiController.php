<?php

namespace App\Http\Controllers;

use App\Models\BacktestRun;
use App\Services\BacktestService;
use App\Support\Shell;
use App\Support\SimulasiPresenter;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class SimulasiController extends Controller
{
    public function show(): Response
    {
        $run = BacktestRun::latest('id')->first();

        return Inertia::render('Simulasi', Shell::props() + SimulasiPresenter::make($run?->result)
            + ['generatedAt' => $run?->created_at->toIso8601String()]);
    }

    public function run(BacktestService $service): RedirectResponse
    {
        try {
            $service->run();
        } catch (\Throwable $e) {
            return back()->withErrors(['backtest' => 'Backtest gagal: '.$e->getMessage()]);
        }

        return redirect()->route('simulasi');
    }
}
