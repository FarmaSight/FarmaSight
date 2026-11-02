<?php

namespace App\Support;

/** Layar Simulasi dampak: target proposal (tetap) + hasil backtest bila sudah dijalankan. */
final class SimulasiPresenter
{
    private const ROWS = [
        ['key' => 'stockout_days', 'label' => 'Hari obat kosong', 'target' => 'Turun ≥30%', 'validation' => 'Backtest vs AMC'],
        ['key' => 'expiry_risk', 'label' => 'Nilai risiko kedaluwarsa', 'target' => 'Turun ≥20%', 'validation' => 'Backtest vs AMC'],
        ['key' => 'wape', 'label' => 'Kesalahan perkiraan (WAPE)', 'target' => 'Turun ≥15%', 'validation' => 'Backtest vs AMC'],
        ['key' => 'interval_coverage', 'label' => 'Cakupan interval prediksi 80%', 'target' => '75–85%', 'validation' => 'Backtest'],
        ['key' => 'order_prep_time', 'label' => 'Waktu menyusun permintaan', 'target' => 'Turun >50%', 'validation' => 'Uji dengan petugas'],
    ];

    private const KPIS = [
        ['value' => '≥30%', 'label' => 'Hari obat kosong turun', 'note' => 'Target vs baseline AMC', 'tone' => 'teal'],
        ['value' => '≥20%', 'label' => 'Nilai risiko kedaluwarsa turun', 'note' => 'Target proposal', 'tone' => 'teal'],
        ['value' => '≥15%', 'label' => 'Kesalahan WAPE turun', 'note' => 'Target proposal', 'tone' => 'orange'],
        ['value' => '>50%', 'label' => 'Waktu menyusun permintaan turun', 'note' => 'Uji dengan petugas', 'tone' => 'blue'],
    ];

    public static function make(?array $bt): array
    {
        $byKey = [];
        foreach ($bt['indicators'] ?? [] as $i) {
            $byKey[$i['key']] = $i;
        }
        $rows = array_map(function ($r) use ($byKey) {
            $i = $byKey[$r['key']] ?? null;
            $has = $i && ($i['farmasight'] !== null);

            return $r + ['result' => $has ? [
                'baseline' => $i['baseline'], 'farmasight' => $i['farmasight'],
                'changePct' => $i['change_pct'], 'met' => $i['target_met'],
            ] : null];
        }, self::ROWS);

        // Perbandingan SAH: pada persediaan yang sama (dan sebaliknya). Indikator tunggal di `rows` membandingkan dua titik operasi berbeda.
        $m = $bt['matched'] ?? null;
        $matched = $m ? [
            'amcBuffer' => $m['amc_buffer'], 'amcCover' => $m['amc_cover_weeks'], 'amcStockouts' => $m['amc_stockout_days'],
            'fsStockoutsSameCover' => $m['farmasight_stockout_days_same_cover'], 'stockoutReduction' => $m['stockout_reduction_pct'],
            'fsCoverSameStockouts' => $m['farmasight_cover_same_stockouts'], 'inventoryReduction' => $m['inventory_reduction_pct'],
            'curve' => array_map(fn ($p) => ['service' => $p['service_level'], 'cover' => $p['cover_weeks'], 'stockouts' => $p['stockout_days']],
                $m['curve']),
            'note' => $m['note'],
        ] : null;

        return [
            'matched' => $matched,
            'targets' => self::KPIS, 'rows' => $rows, 'hasRun' => $bt !== null,
            'testWeeks' => $bt['test_weeks'] ?? null,
            'assumptions' => $bt['assumptions'] ?? [], 'skipped' => $bt['skipped'] ?? [],
        ];
    }
}
