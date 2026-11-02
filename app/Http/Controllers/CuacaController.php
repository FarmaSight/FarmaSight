<?php

namespace App\Http\Controllers;

use App\Models\PredictionRun;
use App\Services\WeatherService;
use App\Support\CuacaPresenter;
use App\Support\Shell;
use Inertia\Inertia;
use Inertia\Response;

class CuacaController extends Controller
{
    public function __invoke(WeatherService $weather): Response
    {
        $result = PredictionRun::latest('id')->first()?->result ?? [];

        return Inertia::render('Cuaca', Shell::props() + CuacaPresenter::make($result)
            + ['bmkg' => $weather->props($result)]);
    }
}
