<?php

namespace App\Support;

/** Layar Keterkaitan obat: aturan Apriori + status stok obat pendamping. */
final class KeterkaitanPresenter
{
    /**
     * @param array $names kode => nama obat
     * @param array $info  kode => ['risk'=>?, 'stock'=>?, 'unit'=>?] dari prediksi & database
     */
    public static function make(array $assoc, array $names, array $info, int $limit = 6): array
    {
        $label = fn ($c) => $names[$c] ?? $c;
        $rules = array_map(function ($r) use ($label, $info) {
            $c = $r['consequent'];
            $i = $info[$c] ?? [];

            return [
                'key' => implode('+', $r['antecedent']).'>'.$c,
                'ifText' => 'Jika '.implode(' + ', array_map($label, $r['antecedent'])).' muncul',
                'checkText' => 'Periksa stok '.$label($c),
                'support' => (int) round($r['support'] * 100),
                'confidence' => (int) round($r['confidence'] * 100),
                'lift' => round($r['lift'], 2),
                'target' => [
                    'drugId' => $c, 'name' => $label($c), 'unit' => $i['unit'] ?? '',
                    'stock' => $i['stock'] ?? null, 'risk' => $i['risk'] ?? null,
                    'riskLabel' => isset($i['risk']) ? Fmt::RISK_LABEL[$i['risk']] : null,
                ],
            ];
        }, array_slice($assoc['rules'] ?? [], 0, $limit));

        return ['rules' => $rules, 'totalRules' => count($assoc['rules'] ?? []), 'nTransactions' => (int) ($assoc['n_transactions'] ?? 0)];
    }
}
