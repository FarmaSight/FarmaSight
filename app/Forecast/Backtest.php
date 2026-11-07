<?php

namespace App\Forecast;

/**
 * Simulasi mundur (backtest) FarmaSight vs praktik AMC + buffer pada riwayat pemakaian fasilitas sendiri.
 * Model hanya "melihat" data sebelum minggu yang sedang diputuskan (tanpa kebocoran data).
 * Klaim dampak yang sah dibuat PADA PERSEDIAAN YANG SAMA (kurva tingkat layanan), bukan dari dua titik operasi berbeda.
 */
final class Backtest
{
    public const MIN_WEEKS = 36;
    public const AMC_BUFFER = 0.2;
    public const AMC_WINDOW = 13;
    public const LEVELS = [0.5, 0.7, 0.8, 0.9, 0.95, 0.98, 0.99];
    private const EXCESS_WEEKS = 8;

    /** @param array $drugs item seperti Engine::predict (drug_id,name,lead_time_days,review_period_days,history) */
    public static function run(array $drugs, float $service = 0.95): array
    {
        $per = [];
        $skipped = [];
        $levels = array_values(array_unique(array_merge(self::LEVELS, [round($service, 2)])));
        sort($levels);
        $testWeeks = [];

        foreach ($drugs as $d) {
            $y = Engine::cleanSeries($d['history'] ?? [])['y'];
            $n = count($y);
            if ($n < self::MIN_WEEKS) {
                $skipped[] = "{$d['name']}: riwayat $n minggu (minimal ".self::MIN_WEEKS.').';
                continue;
            }
            $h = intdiv($n, 2);
            $lw = max(1, (int) ceil(max(1, (int) $d['lead_time_days']) / 7));
            $rw = max(1, (int) ceil(max(1, (int) $d['review_period_days']) / 7));
            $testWeeks[] = $n - $h;

            $fits = [];
            for ($t = $h; $t < $n; $t++) {
                $fits[$t] = Engine::fit(array_slice($y, 0, $t));
            }
            $amc = [];
            for ($t = $h; $t < $n; $t++) {
                $w = array_slice($y, max(0, $t - self::AMC_WINDOW), min(self::AMC_WINDOW, $t));
                $amc[$t] = array_sum($w) / max(1, count($w));
            }

            $base = self::simulate($y, $h, $lw, $rw, fn ($t) => $amc[$t] * ($lw + $rw) * (1 + self::AMC_BUFFER));
            $curve = [];
            foreach ($levels as $q) {
                $curve[(string) $q] = self::simulate($y, $h, $lw, $rw, fn ($t) => Engine::demandQuantile($fits[$t], $lw + $rw, $q));
            }

            // Akurasi perkiraan satu minggu ke depan
            $absFs = $absAmc = $sum = 0.0;
            $inside = 0;
            for ($t = $h; $t < $n; $t++) {
                $f = $fits[$t];
                $absFs += abs($y[$t] - $f['level']);
                $absAmc += abs($y[$t] - $amc[$t]);
                $sum += $y[$t];
                $lo = $f['level'] + Engine::quantile($f['errors'], 0.10);
                $hi = $f['level'] + Engine::quantile($f['errors'], 0.90);
                $inside += ($y[$t] >= $lo && $y[$t] <= $hi) ? 1 : 0;
            }

            $per[] = [
                'drug_id' => $d['drug_id'], 'name' => $d['name'], 'weeks' => $n - $h, 'mean_demand' => $sum / max(1, $n - $h),
                'amc' => $base, 'curve' => $curve, 'service' => $curve[(string) round($service, 2)],
                'abs_fs' => $absFs, 'abs_amc' => $absAmc, 'sum' => $sum, 'inside' => $inside,
            ];
        }

        $assumptions = [
            'Model dilatih pada 50% awal riwayat; sisanya dipakai simulasi, dan tiap minggu hanya memakai data sebelumnya (tanpa kebocoran data).',
            'Acuan AMC: rata-rata '.self::AMC_WINDOW.' minggu terakhir × (waktu tunggu + periode tinjau) × (1 + buffer '.(int) (self::AMC_BUFFER * 100).'%).',
            'Permintaan sebenarnya = pemakaian tercatat yang sudah dikoreksi hari kosong; permintaan yang tak terpenuhi dianggap hilang (bukan ditunda).',
            'Hari kosong dihitung dari bagian permintaan mingguan yang tidak terpenuhi (7 hari × bagian kurang).',
            'Risiko kedaluwarsa didekati dengan rata-rata persediaan di atas '.self::EXCESS_WEEKS.' minggu kebutuhan (satuan: minggu kebutuhan); belum memakai data batch.',
            'Satu fasilitas dan satu simulasi: hasil dapat berbeda pada periode lain. Bukan bukti manfaat di lapangan.',
        ];
        $base = [
            'facility_id' => 'fasilitas', 'test_weeks' => $testWeeks ? (int) round(array_sum($testWeeks) / count($testWeeks)) : 0,
            'indicators' => [], 'per_drug' => [], 'skipped' => $skipped, 'assumptions' => $assumptions,
            'disclaimer' => Engine::DISCLAIMER, 'matched' => null,
        ];
        if ($per === []) {
            return $base;
        }

        $m = fn (callable $f) => array_sum(array_map($f, $per)) / count($per);
        $amcSo = $m(fn ($p) => $p['amc']['stockout_days']);
        $amcCover = $m(fn ($p) => $p['amc']['cover']);
        $amcExp = $m(fn ($p) => $p['amc']['excess']);
        $key = (string) round($service, 2);
        $fsSo = $m(fn ($p) => $p['service']['stockout_days']);
        $fsExp = $m(fn ($p) => $p['service']['excess']);

        $curve = [];
        foreach ($levels as $q) {
            $curve[] = [
                'service_level' => $q,
                'cover_weeks' => round($m(fn ($p) => $p['curve'][(string) $q]['cover']), 2),
                'stockout_days' => round($m(fn ($p) => $p['curve'][(string) $q]['stockout_days']), 2),
            ];
        }
        $soSame = self::stockoutsAtCover($curve, $amcCover);
        $coverSame = self::coverAtStockouts($curve, $amcSo);

        $sumAll = array_sum(array_column($per, 'sum'));
        $wapeFs = $sumAll > 0 ? array_sum(array_column($per, 'abs_fs')) / $sumAll * 100 : null;
        $wapeAmc = $sumAll > 0 ? array_sum(array_column($per, 'abs_amc')) / $sumAll * 100 : null;
        $cov = array_sum(array_column($per, 'inside')) / max(1, array_sum(array_column($per, 'weeks'))) * 100;

        $change = fn ($b, $f) => $b > 0 ? round(($b - $f) / $b * 100, 1) : null;
        $ind = fn ($k, $label, $b, $f, $target, $min) => [
            'key' => $k, 'label' => $label, 'baseline' => $b === null ? null : round($b, 2), 'farmasight' => $f === null ? null : round($f, 2),
            'change_pct' => ($b === null || $f === null) ? null : $change($b, $f), 'target' => $target,
            'target_met' => ($b === null || $f === null || $change($b, $f) === null) ? null : $change($b, $f) >= $min,
        ];
        $base['indicators'] = [
            $ind('stockout_days', 'Hari obat kosong', $amcSo, $fsSo, 'turun ≥ 30%', 30),
            $ind('expiry_risk', 'Nilai risiko kedaluwarsa', $amcExp, $fsExp, 'turun ≥ 20%', 20),
            $ind('wape', 'Kesalahan perkiraan (WAPE)', $wapeAmc, $wapeFs, 'turun ≥ 15%', 15),
            ['key' => 'interval_coverage', 'label' => 'Cakupan interval prediksi 80%', 'baseline' => null, 'farmasight' => round($cov, 1),
                'change_pct' => null, 'target' => '75–85%', 'target_met' => $cov >= 75 && $cov <= 85],
        ];
        $base['per_drug'] = array_map(fn ($p) => [
            'drug_id' => $p['drug_id'], 'name' => $p['name'],
            'stockout_days_baseline' => round($p['amc']['stockout_days'], 2), 'stockout_days_farmasight' => round($p['service']['stockout_days'], 2),
            'expiry_risk_baseline' => round($p['amc']['excess'], 2), 'expiry_risk_farmasight' => round($p['service']['excess'], 2),
        ], $per);
        $base['matched'] = [
            'amc_buffer' => self::AMC_BUFFER, 'amc_cover_weeks' => round($amcCover, 2), 'amc_stockout_days' => round($amcSo, 2),
            'farmasight_stockout_days_same_cover' => $soSame === null ? null : round($soSame, 2),
            'stockout_reduction_pct' => ($soSame === null || $amcSo <= 0) ? null : round(($amcSo - $soSame) / $amcSo * 100, 1),
            'farmasight_cover_same_stockouts' => $coverSame === null ? null : round($coverSame, 2),
            'inventory_reduction_pct' => ($coverSame === null || $amcCover <= 0) ? null : round(($amcCover - $coverSame) / $amcCover * 100, 1),
            'curve' => $curve,
            'note' => 'Klaim dampak yang sah: hari kosong pada persediaan yang sama, atau persediaan pada hari kosong yang sama. '
                .'Indikator tunggal lain membandingkan dua titik operasi berbeda (layanan FarmaSight vs buffer AMC).',
        ];

        return $base;
    }

    /** Simulasi persediaan mingguan dengan kebijakan order-up-to; mengembalikan rata-rata metrik pada periode uji. */
    private static function simulate(array $y, int $h, int $lw, int $rw, callable $target): array
    {
        $n = count($y);
        $onHand = $target($h);
        $pipe = [];
        $stockoutDays = 0.0;
        $sumHand = 0.0;
        $sumDemand = 0.0;
        for ($t = $h; $t < $n; $t++) {
            $onHand += $pipe[$t] ?? 0.0;
            $inPipe = 0.0;
            foreach ($pipe as $at => $q) {
                $inPipe += $at > $t ? $q : 0.0;
            }
            if (($t - $h) % $rw === 0) {
                $order = $target($t) - ($onHand + $inPipe);
                if ($order > 1e-9) {
                    $pipe[$t + $lw] = ($pipe[$t + $lw] ?? 0.0) + $order;
                }
            }
            $demand = $y[$t];
            $sold = min($onHand, $demand);
            $onHand -= $sold;
            if ($demand > 0) {
                $stockoutDays += 7 * ($demand - $sold) / $demand;
            }
            $sumHand += $onHand;
            $sumDemand += $demand;
        }
        $weeks = max(1, $n - $h);
        $meanDemand = $sumDemand / $weeks;
        $excess = 0.0;
        if ($meanDemand > 0) {
            // simulasi kedua tidak perlu: hitung dari rata-rata persediaan akhir minggu
            $excess = max(0.0, ($sumHand / $weeks) / $meanDemand - self::EXCESS_WEEKS);
        }

        return [
            'stockout_days' => $stockoutDays,
            'cover' => $meanDemand > 0 ? ($sumHand / $weeks) / $meanDemand : 0.0,
            'excess' => $excess,
        ];
    }

    private static function stockoutsAtCover(array $curve, float $cover): ?float
    {
        $c = array_values($curve);
        if ($c === []) {
            return null;
        }
        if ($cover <= $c[0]['cover_weeks']) {
            return $c[0]['stockout_days'];
        }
        for ($i = 1; $i < count($c); $i++) {
            if ($cover <= $c[$i]['cover_weeks']) {
                $span = $c[$i]['cover_weeks'] - $c[$i - 1]['cover_weeks'];
                $f = $span > 0 ? ($cover - $c[$i - 1]['cover_weeks']) / $span : 1;

                return $c[$i - 1]['stockout_days'] + $f * ($c[$i]['stockout_days'] - $c[$i - 1]['stockout_days']);
            }
        }

        return null;   // persediaan AMC melebihi kurva: tidak diekstrapolasi
    }

    private static function coverAtStockouts(array $curve, float $stockouts): ?float
    {
        $c = array_values($curve);
        for ($i = 1; $i < count($c); $i++) {
            $a = $c[$i - 1]['stockout_days'];
            $b = $c[$i]['stockout_days'];
            if ($a >= $stockouts && $stockouts >= $b && $a > $b) {
                $f = ($a - $stockouts) / ($a - $b);

                return $c[$i - 1]['cover_weeks'] + $f * ($c[$i]['cover_weeks'] - $c[$i - 1]['cover_weeks']);
            }
        }

        return null;   // di luar rentang kurva
    }
}
