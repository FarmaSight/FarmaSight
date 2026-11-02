<?php

namespace App\Http\Controllers;

use App\Models\AssociationRun;
use App\Models\Drug;
use App\Models\PredictionRun;
use App\Support\KeterkaitanPresenter;
use App\Support\Shell;
use Inertia\Inertia;
use Inertia\Response;

class KeterkaitanController extends Controller
{
    public function __invoke(): Response
    {
        $shell = Shell::props();
        $assoc = AssociationRun::latest('id')->first();
        if (! $assoc) {
            return Inertia::render('Keterkaitan', $shell + ['hasData' => false]);
        }

        $drugs = Drug::all();
        $info = $drugs->mapWithKeys(fn ($d) => [$d->code => ['stock' => $d->stock_on_hand, 'unit' => $d->unit, 'risk' => null]])->all();
        foreach (PredictionRun::latest('id')->first()?->result['predictions'] ?? [] as $p) {
            if (isset($info[$p['drug_id']])) {
                $info[$p['drug_id']]['risk'] = $p['risk'];
            }
        }

        return Inertia::render('Keterkaitan', $shell + ['hasData' => true]
            + KeterkaitanPresenter::make($assoc->result, $drugs->pluck('name', 'code')->all(), $info));
    }
}
