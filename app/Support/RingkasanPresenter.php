<?php

namespace App\Support;

/**
 * Mengubah respons /v1/predictions menjadi props halaman Ringkasan.
 * PHP murni (tanpa Eloquent) agar mudah diuji; data pola pemakaian disuplai lewat closure.
 */
final class RingkasanPresenter
{
    /** @param callable(string): array $patternFor menerima kode obat, mengembalikan pemakaian mingguan lama→baru */
    public static function make(array $result, callable $patternFor, bool $isDemo = false, ?array $expiry = null): array
    {
        $summary = $result['summary'] ?? [];
        $byRisk = $summary['by_risk'] ?? [];
        $horizon = (int) ($result['meta']['horizon_days'] ?? 14);
        // Layanan AI sudah mengurutkan dari risiko tertinggi
        $ok = array_values(array_filter($result['predictions'] ?? [], fn ($p) => ($p['status'] ?? '') === 'ok'));
        $top = $ok[0] ?? null;

        $kpis = [
            ['key' => 'monitored', 'value' => self::pad($summary['total_drugs'] ?? count($ok)), 'label' => 'Obat dipantau',
                'note' => $isDemo ? 'Termasuk data contoh' : 'Inventaris fasilitas', 'tone' => 'teal'],
            ['key' => 'high_risk', 'value' => self::pad($byRisk['tinggi'] ?? 0), 'label' => 'Risiko habis',
                'note' => "Horizon {$horizon} hari", 'tone' => 'red'],
            ['key' => 'reorder', 'value' => self::pad($summary['reorder_suggestions'] ?? 0), 'label' => 'Saran pesan ulang',
                'note' => 'Menunggu tinjauan petugas', 'tone' => 'orange'],
            self::expiryKpi($expiry),
        ];

        $priority = ($top && in_array($top['risk'], ['tinggi', 'sedang'], true)) ? self::priority($top, $horizon) : null;

        $pattern = null;
        if ($top) {
            $values = array_values($patternFor($top['drug_id']));
            $pattern = ['drug' => $top['name'], 'weeks' => array_map(
                fn ($v, $i) => ['label' => 'W'.($i + 1), 'value' => (int) round($v)], $values, array_keys($values)
            )];
        }

        $attention = array_values(array_filter($ok, fn ($p) => in_array($p['risk'], ['tinggi', 'sedang', 'pantau'], true)));
        $review = array_map(fn ($p) => [
            'drugId' => $p['drug_id'], 'name' => $p['name'], 'risk' => $p['risk'], 'detail' => self::detail($p),
        ], array_slice($attention ?: $ok, 0, 3));

        return [
            'kpis' => $kpis, 'priority' => $priority, 'pattern' => $pattern, 'review' => $review,
            'horizonDays' => $horizon, 'needsData' => (int) ($byRisk['tinjau_data'] ?? 0),
        ];
    }

    /** KPI kedaluwarsa dari data batch. Tanpa tanggal kedaluwarsa terisi, tampil "—" (bukan angka karangan). */
    private static function expiryKpi(?array $e): array
    {
        if (! $e || ! ($e['tracked'] ?? false)) {
            return ['key' => 'expiry', 'value' => '—', 'label' => 'Risiko kedaluwarsa', 'note' => 'Isi tanggal kedaluwarsa saat terima stok', 'tone' => 'blue'];
        }
        $n = $e['expired'] + $e['soon'];

        return ['key' => 'expiry', 'value' => self::pad($n), 'label' => 'Batch hampir kedaluwarsa',
            'note' => $e['expired'] > 0 ? "{$e['expired']} sudah lewat • {$e['soon']} dalam {$e['warnDays']} hari" : "Dalam {$e['warnDays']} hari ke depan",
            'tone' => $e['expired'] > 0 ? 'red' : 'blue'];
    }

    private static function pad(int|float $n): string
    {
        return sprintf('%02d', (int) $n);
    }

    private static function priority(array $p, int $horizon): array
    {
        $rec = $p['recommendation'] ?? [];

        return [
            'drugId' => $p['drug_id'], 'name' => $p['name'], 'unit' => $p['unit'] ?? '',
            'risk' => $p['risk'], 'riskLabel' => Fmt::RISK_LABEL[$p['risk']],
            'probability' => Fmt::pct($p),
            'headline' => Fmt::daysText($p) === 'sudah habis'
                ? 'Stok diperkirakan sudah habis'
                : 'Diperkirakan habis dalam '.Fmt::daysText($p),
            'orderQuantity' => (int) round($rec['order_quantity'] ?? 0),
            'shouldReorder' => (bool) ($rec['should_reorder'] ?? false),
            'horizonDays' => $horizon,
        ];
    }

    private static function detail(array $p): string
    {
        $pct = Fmt::pct($p);

        return match ($p['risk']) {
            'tinggi', 'sedang' => Fmt::daysText($p)." • peluang {$pct}%",
            'pantau' => "Risiko stok meningkat • peluang {$pct}%",
            default => "Stok aman • peluang {$pct}%",
        };
    }
}
