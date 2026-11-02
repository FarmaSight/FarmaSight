<?php

namespace App\Support;

/** Layar Prediksi obat: KPI + tabel prediksi kekosongan. */
final class PrediksiPresenter
{
    /** @param array<string,float|int|null> $stocks kode obat => stok saat ini */
    public static function make(array $result, array $stocks, bool $isDemo = true): array
    {
        $summary = $result['summary'] ?? [];
        $horizon = (int) ($result['meta']['horizon_days'] ?? 14);
        $maxP = $summary['max_stockout_probability'] ?? null;

        $rows = array_map(function ($p) use ($stocks) {
            $ok = ($p['status'] ?? '') === 'ok';
            $rec = $p['recommendation'] ?? [];

            return [
                'drugId' => $p['drug_id'], 'name' => $p['name'], 'unit' => $p['unit'] ?? '',
                'stock' => isset($stocks[$p['drug_id']]) ? (float) $stocks[$p['drug_id']] : null,
                'status' => $p['status'], 'risk' => $p['risk'], 'riskLabel' => Fmt::RISK_LABEL[$p['risk']],
                'daysText' => $ok ? Fmt::daysText($p) : 'Data belum cukup',
                'probability' => $ok ? Fmt::pct($p) : null,
                'orderQuantity' => $ok ? (int) round($rec['order_quantity'] ?? 0) : 0,
            ];
        }, $result['predictions'] ?? []);

        return [
            'kpis' => [
                ['key' => 'high', 'value' => sprintf('%02d', $summary['by_risk']['tinggi'] ?? 0),
                    'label' => 'Obat berisiko tinggi', 'note' => "Horizon {$horizon} hari", 'tone' => 'red'],
                ['key' => 'maxp', 'value' => $maxP === null ? '—' : (int) round($maxP * 100).'%',
                    'label' => 'Peluang habis tertinggi', 'note' => 'Dapat ditinjau per obat', 'tone' => 'orange'],
                ['key' => 'horizon', 'value' => $horizon.' hari',
                    'label' => 'Horizon perkiraan', 'note' => 'Perlu validasi historis', 'tone' => 'teal'],
            ],
            'rows' => $rows,
            'horizonDays' => $horizon,
        ];
    }
}
