<?php

namespace App\Support;

/** Layar Peringatan cuaca: obat yang paling dipengaruhi cuaca historis menurut model (bukan prakiraan BMKG). */
final class CuacaPresenter
{
    public static function make(array $result, float $minEffect = 2.0, int $limit = 4): array
    {
        $affected = [];
        foreach ($result['predictions'] ?? [] as $p) {
            foreach ($p['reasons'] ?? [] as $r) {
                if ($r['key'] === 'sinyal_cuaca' && $r['value'] !== null && abs($r['value']) >= $minEffect) {
                    $affected[] = [
                        'drugId' => $p['drug_id'], 'name' => $p['name'], 'effectPct' => round($r['value'], 1),
                        'risk' => $p['risk'], 'riskLabel' => Fmt::RISK_LABEL[$p['risk']],
                    ];
                }
            }
        }
        usort($affected, fn ($a, $b) => abs($b['effectPct']) <=> abs($a['effectPct']));

        return [
            'affected' => array_slice($affected, 0, $limit),
            'weatherUsed' => (bool) ($result['meta']['weather_used'] ?? false),
        ];
    }
}
