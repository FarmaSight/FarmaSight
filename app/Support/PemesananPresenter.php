<?php

namespace App\Support;

/** Layar Saran pemesanan (Detail prediksi) untuk satu obat. */
final class PemesananPresenter
{
    /**
     * @param array $history   pemakaian mingguan terakhir (lama→baru)
     * @param array $drug      ['stock','onOrder','packSize'] dari database
     * @param array $decisions riwayat keputusan petugas (sudah diformat)
     * @return array|null null bila obat tidak ada di hasil prediksi
     */
    public static function make(array $result, string $code, array $history, array $drug, array $decisions): ?array
    {
        $pred = null;
        foreach ($result['predictions'] ?? [] as $p) {
            if ($p['drug_id'] === $code) {
                $pred = $p;
            }
        }
        if (! $pred) {
            return null;
        }
        $horizon = (int) ($result['meta']['horizon_days'] ?? 14);
        $base = [
            'drug' => [
                'drugId' => $code, 'name' => $pred['name'], 'unit' => $pred['unit'] ?? '',
                'risk' => $pred['risk'], 'riskLabel' => Fmt::RISK_LABEL[$pred['risk']],
                'stock' => $drug['stock'], 'onOrder' => $drug['onOrder'], 'packSize' => $drug['packSize'],
            ],
            'status' => $pred['status'], 'horizonDays' => $horizon, 'decisions' => $decisions,
        ];
        if ($pred['status'] !== 'ok') {
            return $base + ['suggestion' => null, 'chart' => null, 'reasons' => [], 'notes' => $pred['notes'] ?? []];
        }

        $rec = $pred['recommendation'];
        $forecast = $pred['demand_forecast'];
        $cum = 0.0;
        $stockoutWeek = null;   // minggu proyeksi tempat lintasan median menghabiskan stok
        foreach ($forecast as $i => $f) {
            $cum += $f['p50'];
            if ($stockoutWeek === null && $cum >= $drug['stock']) {
                $stockoutWeek = $i;
            }
        }
        $n = count($history);

        return $base + [
            'suggestion' => [
                'orderQuantity' => (int) round($rec['order_quantity']), 'shouldReorder' => (bool) $rec['should_reorder'],
                'reorderPoint' => (int) round($rec['reorder_point']), 'safetyStock' => (int) round($rec['safety_stock']),
                'orderUpTo' => (int) round($rec['order_up_to']), 'probability' => Fmt::pct($pred),
                'daysText' => Fmt::daysText($pred), 'horizonDays' => $horizon,
            ],
            'chart' => [
                'history' => array_map(fn ($v, $i) => ['label' => 'M-'.($n - $i), 'value' => (int) round($v)],
                    $history, array_keys($history)),
                'projection' => array_map(fn ($f, $i) => [
                    'label' => 'M+'.$f['week_offset'], 'p10' => $f['p10'], 'p50' => $f['p50'], 'p90' => $f['p90'],
                    'stockout' => $i === $stockoutWeek,
                ], $forecast, array_keys($forecast)),
            ],
            'reasons' => array_map(fn ($r) => ['key' => $r['key'], 'label' => $r['label'], 'text' => $r['text']],
                $pred['reasons'] ?? []),
            'notes' => $pred['notes'] ?? [],
        ];
    }
}
