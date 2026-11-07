<?php

namespace App\Http\Controllers;

use App\Models\Drug;
use App\Services\PredictionService;
use App\Support\PrediksiPresenter;
use App\Support\Shell;
use Inertia\Inertia;
use Inertia\Response;

class PrediksiController extends Controller
{
    public function __invoke(PredictionService $predictions): Response
    {
        $shell = Shell::props();
        $run = $predictions->current();
        if (! $run) {
            return Inertia::render('Prediksi', $shell + ['hasData' => false]);
        }

        return Inertia::render('Prediksi', $shell + ['hasData' => true, 'generatedAt' => $run->updated_at->toIso8601String()]
            + PrediksiPresenter::make($run->result, Drug::query()->pluck('stock_on_hand', 'code')->all(), $shell['isDemo']));
    }
}
