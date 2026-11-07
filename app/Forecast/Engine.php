<?php

namespace App\Forecast;

/**
 * Mesin peramal kebutuhan obat, PHP murni (tanpa database) agar mudah diuji.
 *
 * Metode: pelicinan eksponensial sederhana (SES) pada pemakaian mingguan yang sudah dikoreksi hari kosong,
 * dengan ketidakpastian dari kuantil galat empiris satu-minggu-ke-depan (tanpa asumsi sebaran normal).
 * Kebijakan stok: tinjauan berkala (R, S) dengan target tingkat layanan.
 *
 * Batasan yang disengaja (lihat README): tidak memodelkan musim/cuaca historis; cuaca masuk lewat pemicu BMKG.
 */
final class Engine
{
    public const VERSION = '1.0.0-ses';
    public const MIN_WEEKS = 8;          // di bawah ini: "tinjau data", tanpa prediksi
    public const WARN_WEEKS = 26;        // di bawah ini: prediksi diberi catatan keandalan rendah
    public const DAYS_CAP = 90;
    public const DISCLAIMER = 'Keluaran adalah saran berbasis model untuk ditinjau petugas, bukan keputusan otomatis. Akurasi baru dapat diklaim setelah backtest pada data historis yang representatif.';

    private const RISK_RANK = ['tinggi' => 0, 'sedang' => 1, 'pantau' => 2, 'rendah' => 3, 'tinjau_data' => 4];

    /**
     * @param array $drugs   tiap item: drug_id,name,unit,stock_on_hand,on_order,on_order_in_horizon(opsional),lead_time_days,
     *                       review_period_days,pack_size, history:[{week_start,demand,stockout_days}] (lama→baru, minggu berjalan sudah dibuang)
     * @param array $opts    horizon_days, service_level
     */
    public static function predict(array $drugs, array $opts): array
    {
        $horizon = (int) ($opts['horizon_days'] ?? 14);
        $service = (float) ($opts['service_level'] ?? 0.95);

        $preds = array_map(fn ($d) => self::predictDrug($d, $horizon, $service), $drugs);
        usort($preds, fn ($a, $b) => [self::RISK_RANK[$a['risk']], -$a['stockout_probability'], $a['name']]
            <=> [self::RISK_RANK[$b['risk']], -$b['stockout_probability'], $b['name']]);

        $byRisk = array_fill_keys(array_keys(self::RISK_RANK), 0);
        $maxP = null;
        $reorder = 0;
        foreach ($preds as $p) {
            $byRisk[$p['risk']]++;
            if ($p['status'] === 'ok') {
                $maxP = max($maxP ?? 0, $p['stockout_probability']);
                $reorder += $p['recommendation']['should_reorder'] ? 1 : 0;
            }
        }

        return [
            'predictions' => $preds,
            'summary' => [
                'total_drugs' => count($preds), 'by_risk' => $byRisk,
                'reorder_suggestions' => $reorder, 'max_stockout_probability' => $maxP,
            ],
            'meta' => [
                'engine' => 'ses_empirical', 'model_version' => self::VERSION, 'horizon_days' => $horizon,
                'service_level' => $service, 'weather_used' => false, 'disclaimer' => self::DISCLAIMER,
            ],
        ];
    }

    public static function predictDrug(array $d, int $horizon, float $service): array
    {
        $base = [
            'drug_id' => $d['drug_id'], 'name' => $d['name'], 'unit' => $d['unit'] ?? '', 'model' => 'ses_empirical',
        ];
        $series = self::cleanSeries($d['history'] ?? []);
        $notes = $series['notes'];

        if (count($series['y']) < self::MIN_WEEKS) {
            return $base + [
                'status' => 'insufficient_data', 'risk' => 'tinjau_data', 'stockout_probability' => 0.0,
                'days_to_stockout' => null, 'days_to_stockout_beyond_cap' => false,
                'demand_forecast' => [], 'recommendation' => null, 'reasons' => [],
                'notes' => array_merge([
                    'Riwayat pemakaian '.count($series['y']).' minggu; minimal '.self::MIN_WEEKS.' minggu agar model dapat memberi perkiraan.',
                ], $notes),
            ];
        }
        if (count($series['y']) < self::WARN_WEEKS) {
            $notes[] = 'Riwayat baru '.count($series['y']).' minggu (disarankan ≥ '.self::WARN_WEEKS.'): perkiraan masih kasar.';
        }

        $fit = self::fit($series['y']);
        $l = $fit['level'];
        $alpha = $fit['alpha'];
        $stock = max(0.0, (float) $d['stock_on_hand']);
        $arriving = max(0.0, (float) ($d['on_order_in_horizon'] ?? 0));
        $onOrder = max(0.0, (float) ($d['on_order'] ?? 0));
        $lead = max(1, (int) $d['lead_time_days']);
        $review = max(1, (int) $d['review_period_days']);
        $pack = max(1, (int) $d['pack_size']);
        $daily = $l / 7;

        // Peluang habis dalam horizon: stok + pesanan yang diperkirakan tiba dalam horizon.
        $avail = $stock + $arriving;
        $pStockout = $avail <= 0 && $l > 0 ? 1.0 : self::exceedProbability($fit, $horizon / 7, $avail);
        $days = null;
        $beyond = false;
        if ($stock <= 0) {
            $days = 0.0;
        } elseif ($daily > 0) {
            $days = $stock / $daily;
            if ($days > self::DAYS_CAP) {
                $beyond = true;
                $days = null;
            } else {
                $days = round($days, 1);
            }
        } else {
            $beyond = true;
        }

        $risk = 'rendah';
        $dz = $days;   // null = jauh (> cap) atau tanpa pemakaian
        if ($l > 0 && ($pStockout >= 0.6 || ($dz !== null && $dz <= $lead))) {
            $risk = 'tinggi';
        } elseif ($l > 0 && ($pStockout >= 0.3 || ($dz !== null && $dz <= $lead + $review))) {
            $risk = 'sedang';
        } elseif ($l > 0 && $pStockout >= 0.1) {
            $risk = 'pantau';
        }

        // Rekomendasi (R, S)
        $kL = $lead / 7;
        $kT = ($lead + $review) / 7;
        $qL = self::demandQuantile($fit, $kL, $service);
        $qT = self::demandQuantile($fit, $kT, $service);
        $position = $stock + $onOrder;
        $reorderPoint = $qL + ($review / 7) * $l;
        $should = $l > 0 && $position <= $reorderPoint;
        $raw = $should ? max(0.0, $qT - $position) : 0.0;
        $qty = $raw > 0 ? (int) (ceil($raw / $pack) * $pack) : 0;
        $should = $should && $qty > 0;

        // Proyeksi mingguan p10/p50/p90
        $weeks = max(4, (int) ceil(($lead + $review) / 7) + 1, (int) ceil($horizon / 7));
        $weeks = min($weeks, 8);
        $forecast = [];
        for ($k = 1; $k <= $weeks; $k++) {
            $s = sqrt(1 + ($k - 1) * $alpha ** 2);
            $forecast[] = [
                'week_offset' => $k,
                'p10' => round(max(0, $l + $s * self::quantile($fit['errors'], 0.10)), 1),
                'p50' => round(max(0, $l + $s * self::quantile($fit['errors'], 0.50)), 1),
                'p90' => round(max(0, $l + $s * self::quantile($fit['errors'], 0.90)), 1),
            ];
        }

        $recent = array_slice($series['y'], -4);
        $recentAvg = array_sum($recent) / max(1, count($recent));
        $longAvg = array_sum($series['y']) / count($series['y']);
        $trend = $longAvg > 0 ? ($recentAvg / $longAvg - 1) * 100 : 0;
        $spread = $forecast[0]['p90'] - $forecast[0]['p10'];

        $reasons = [
            ['key' => 'tren_pemakaian', 'label' => 'Tren pemakaian', 'value' => round($trend, 1),
                'text' => sprintf('Rata-rata 4 minggu terakhir %s per minggu, %s dibanding rata-rata seluruh riwayat (%s). Perkiraan dasar %s per minggu.',
                    self::n($recentAvg), self::signed($trend), self::n($longAvg), self::n($l))],
            ['key' => 'posisi_stok', 'label' => 'Posisi stok', 'value' => $days,
                'text' => sprintf('Stok %s%s %s setara %s dengan kebutuhan saat ini; waktu tunggu pemesanan %d hari, tinjauan tiap %d hari.',
                    self::n($stock), $onOrder > 0 ? ' (+'.self::n($onOrder).' dipesan)' : '', $d['unit'] ?? '',
                    $beyond ? 'lebih dari '.self::DAYS_CAP.' hari' : '±'.(int) round((float) $days).' hari', $lead, $review)],
            ['key' => 'ketidakpastian', 'label' => 'Ketidakpastian kebutuhan', 'value' => round($spread, 1),
                'text' => sprintf('Pemakaian mingguan biasanya berkisar %s–%s (rentang 80%% dari galat historis). Stok pengaman %s untuk tingkat layanan %d%%.',
                    self::n($forecast[0]['p10']), self::n($forecast[0]['p90']), self::n(max(0, $qT - $kT * $l)), (int) round($service * 100))],
        ];

        return $base + [
            'status' => 'ok',
            'risk' => $risk,
            'stockout_probability' => round($pStockout, 3),
            'days_to_stockout' => $days,
            'days_to_stockout_beyond_cap' => $beyond,
            'demand_forecast' => $forecast,
            'recommendation' => [
                'reorder_point' => round($reorderPoint, 1),
                'safety_stock' => round(max(0, $qT - $kT * $l), 1),
                'order_up_to' => round($qT, 1),
                'order_quantity' => (float) $qty,
                'should_reorder' => $should,
                'coverage_days_after_order' => $daily > 0 ? round(($position + $qty) / $daily, 1) : null,
            ],
            'reasons' => $reasons,
            'notes' => $notes,
        ];
    }

    /**
     * Seri mingguan bersih: isi minggu kosong dengan 0, koreksi minggu berhari kosong (permintaan tertahan),
     * dan batasi lonjakan ekstrem agar tidak mendominasi.
     * @return array{y: float[], notes: string[]}
     */
    public static function cleanSeries(array $history): array
    {
        $notes = [];
        if ($history === []) {
            return ['y' => [], 'notes' => $notes];
        }
        $by = [];
        foreach ($history as $h) {
            $by[$h['week_start']] = ['d' => (float) $h['demand'], 's' => (int) ($h['stockout_days'] ?? 0)];
        }
        ksort($by);
        $first = new \DateTimeImmutable((string) array_key_first($by));
        $last = new \DateTimeImmutable((string) array_key_last($by));
        $y = [];
        $filled = 0;
        $corrected = 0;
        for ($w = $first; $w <= $last; $w = $w->modify('+7 days')) {
            $k = $w->format('Y-m-d');
            if (! isset($by[$k])) {
                $y[] = 0.0;
                $filled++;
                continue;
            }
            $v = $by[$k]['d'];
            $s = min(6, $by[$k]['s']);
            if ($s > 0 && $v > 0) {   // pemakaian hanya teramati pada (7 - s) hari
                $v *= min(3.0, 7 / (7 - $s));
                $corrected++;
            }
            $y[] = $v;
        }
        if ($corrected > 0) {
            $notes[] = "$corrected minggu dikoreksi karena hari obat kosong.";
        }
        if ($filled > 0) {
            $notes[] = "$filled minggu tanpa catatan pemakaian dianggap 0.";
        }
        $nz = array_values(array_filter($y, fn ($v) => $v > 0));
        if (count($nz) >= 8) {
            sort($nz);
            $q1 = self::quantile($nz, 0.25);
            $q3 = self::quantile($nz, 0.75);
            $cap = $q3 + 3 * max($q3 - $q1, 0.5 * $q3);   // lantai sebaran agar data sangat stabil tidak "memotong" lonjakan wajar
            $clipped = 0;
            foreach ($y as $i => $v) {
                if ($v > $cap && $cap > 0) {
                    $y[$i] = $cap;
                    $clipped++;
                }
            }
            if ($clipped > 0) {
                $notes[] = "$clipped minggu dengan lonjakan ekstrem dibatasi.";
            }
        }

        return ['y' => $y, 'notes' => $notes];
    }

    /** @return array{level: float, alpha: float, errors: float[]} errors urut waktu, hanya setelah masa awal */
    public static function fit(array $y): array
    {
        $n = count($y);
        $warm = min(4, $n - 1);
        $init = array_sum(array_slice($y, 0, $warm)) / max(1, $warm);
        $best = null;
        for ($a = 0.05; $a <= 0.5001; $a += 0.05) {
            $level = $init;
            $err = [];
            $sse = 0.0;
            for ($t = $warm; $t < $n; $t++) {
                $e = $y[$t] - $level;
                $err[] = $e;
                $sse += $e * $e;
                $level += $a * $e;
            }
            if ($best === null || $sse < $best['sse'] - 1e-9) {
                $best = ['sse' => $sse, 'alpha' => round($a, 2), 'level' => $level, 'errors' => $err];
            }
        }
        $best['level'] = max(0.0, $best['level']);

        return ['level' => $best['level'], 'alpha' => $best['alpha'], 'errors' => $best['errors']];
    }

    /** Kuantil kebutuhan kumulatif selama $weeks minggu pada tingkat $q (galat empiris diskalakan). */
    public static function demandQuantile(array $fit, float $weeks, float $q): float
    {
        $s = self::errScale($fit['alpha'], $weeks);
        $mean = $weeks * $fit['level'];

        return max(0.0, $mean + $s * self::quantile($fit['errors'], $q));
    }

    /** Peluang kebutuhan kumulatif selama $weeks minggu ≥ $available. */
    public static function exceedProbability(array $fit, float $weeks, float $available): float
    {
        $mean = $weeks * $fit['level'];
        if ($mean <= 0) {
            return 0.0;
        }
        $s = self::errScale($fit['alpha'], $weeks);
        $errs = $fit['errors'];
        if ($errs === [] || $s * (max($errs) - min($errs)) < 1e-9) {
            return $mean >= $available ? 1.0 : 0.0;
        }
        $hit = 0;
        foreach ($errs as $e) {
            if ($mean + $s * $e >= $available) {
                $hit++;
            }
        }

        return $hit / count($errs);
    }

    private static function errScale(float $alpha, float $weeks): float
    {
        return sqrt(max($weeks, 1e-9)) * sqrt(1 + max(0, $weeks - 1) * $alpha ** 2);
    }

    /** Kuantil dengan interpolasi linear (jenis 7). */
    public static function quantile(array $values, float $q): float
    {
        $n = count($values);
        if ($n === 0) {
            return 0.0;
        }
        $v = array_values($values);
        sort($v);
        $pos = ($n - 1) * min(1.0, max(0.0, $q));
        $lo = (int) floor($pos);
        $hi = (int) ceil($pos);

        return $v[$lo] + ($v[$hi] - $v[$lo]) * ($pos - $lo);
    }

    private static function n(float $v): string
    {
        return number_format($v, $v >= 100 ? 0 : 1, ',', '.');
    }

    private static function signed(float $pct): string
    {
        return ($pct >= 0 ? '+' : '−').number_format(abs($pct), 0, ',', '.').'%';
    }
}
