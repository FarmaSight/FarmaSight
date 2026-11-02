<?php

namespace App\Http\Controllers;

use App\Models\Drug;
use App\Models\PredictionRun;
use App\Support\PrediksiPresenter;
use App\Support\Shell;
use Inertia\Inertia;
use Inertia\Response;

class PrediksiController extends Controller
{
    public function __invoke(): Response
    {
        $shell = Shell::props();
        $run = PredictionRun::latest('id')->first();
        if (! $run) {
            return Inertia::render('Prediksi', $shell + ['hasData' => false]);
        }

        return Inertia::render('Prediksi', $shell + ['hasData' => true]
            + PrediksiPresenter::make($run->result, Drug::query()->pluck('stock_on_hand', 'code')->all(), $shell['isDemo']));
    }
}
