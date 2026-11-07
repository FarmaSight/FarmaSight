<?php

namespace App\Forecast;

/** Aturan asosiasi (Apriori) untuk obat yang sering muncul bersama dalam satu resep. Hanya membantu memeriksa stok pendamping. */
final class Apriori
{
    public const NOTE = 'Aturan asosiasi hanya membantu pemeriksaan stok obat pendamping. Bukan rekomendasi terapi; keputusan farmasi dan indikasi klinis tidak ditentukan modul ini.';

    /**
     * @param array<int, string[]> $transactions daftar resep, tiap resep = kode obat
     * @param array<string,string> $names        kode => nama
     */
    public static function run(array $transactions, array $names = [], float $minSupport = 0.03, float $minConfidence = 0.4, int $maxRules = 50): array
    {
        $tx = [];
        foreach ($transactions as $items) {
            $u = array_values(array_unique(array_map('strval', $items)));
            sort($u);
            if (count($u) >= 1) {
                $tx[] = array_slice($u, 0, 12);
            }
        }
        $n = count($tx);
        $out = ['n_transactions' => $n, 'rules' => [], 'note' => self::NOTE];
        if ($n === 0) {
            return $out;
        }
        $minCount = max(2, (int) ceil($minSupport * $n));

        $c1 = [];
        foreach ($tx as $t) {
            foreach ($t as $i) {
                $c1[$i] = ($c1[$i] ?? 0) + 1;
            }
        }
        $c1 = array_filter($c1, fn ($c) => $c >= $minCount);
        $count = [];   // kunci "a|b|c" => jumlah
        foreach ($c1 as $i => $c) {
            $count[$i] = $c;
        }

        $c2 = [];
        foreach ($tx as $t) {
            $f = array_values(array_filter($t, fn ($i) => isset($c1[$i])));
            for ($a = 0; $a < count($f); $a++) {
                for ($b = $a + 1; $b < count($f); $b++) {
                    $k = $f[$a].'|'.$f[$b];
                    $c2[$k] = ($c2[$k] ?? 0) + 1;
                }
            }
        }
        $c2 = array_filter($c2, fn ($c) => $c >= $minCount);
        foreach ($c2 as $k => $c) {
            $count[$k] = $c;
        }

        $c3 = [];
        if ($c2 !== []) {
            foreach ($tx as $t) {
                $f = array_values(array_filter($t, fn ($i) => isset($c1[$i])));
                for ($a = 0; $a < count($f); $a++) {
                    for ($b = $a + 1; $b < count($f); $b++) {
                        if (! isset($c2[$f[$a].'|'.$f[$b]])) {
                            continue;
                        }
                        for ($c = $b + 1; $c < count($f); $c++) {
                            if (isset($c2[$f[$a].'|'.$f[$c]], $c2[$f[$b].'|'.$f[$c]])) {
                                $k = $f[$a].'|'.$f[$b].'|'.$f[$c];
                                $c3[$k] = ($c3[$k] ?? 0) + 1;
                            }
                        }
                    }
                }
            }
            $c3 = array_filter($c3, fn ($c) => $c >= $minCount);
            foreach ($c3 as $k => $c) {
                $count[$k] = $c;
            }
        }

        $label = fn (string $c) => $names[$c] ?? $c;
        $rules = [];
        foreach ($count as $key => $cnt) {
            $items = explode('|', $key);
            if (count($items) < 2) {
                continue;
            }
            foreach ($items as $cons) {
                $ante = array_values(array_diff($items, [$cons]));
                sort($ante);
                $anteCount = $count[implode('|', $ante)] ?? null;
                if (! $anteCount) {
                    continue;
                }
                $conf = $cnt / $anteCount;
                $lift = $conf / (($c1[$cons] ?? 1) / $n);
                if ($conf < $minConfidence || $lift <= 1.0) {
                    continue;
                }
                $rules[] = [
                    'antecedent' => $ante, 'consequent' => $cons,
                    'support' => round($cnt / $n, 4), 'confidence' => round($conf, 4), 'lift' => round($lift, 3), 'count' => $cnt,
                    'text' => 'Jika '.implode(' + ', array_map($label, $ante)).' muncul, periksa stok '.$label($cons),
                ];
            }
        }
        usort($rules, fn ($a, $b) => [$b['lift'], $b['confidence'], $b['count']] <=> [$a['lift'], $a['confidence'], $a['count']]);
        $out['rules'] = array_slice($rules, 0, $maxRules);

        return $out;
    }
}
