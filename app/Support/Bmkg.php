<?php

namespace App\Support;

/**
 * Pengurai dan aturan pemicu untuk Data Prakiraan Cuaca Terbuka BMKG
 * (https://data.bmkg.go.id/prakiraan-cuaca/). PHP murni agar bisa diuji dengan respons asli BMKG.
 *
 * Skema respons (diverifikasi dari contoh resmi infoBMKG/data-cuaca): { lokasi, data:[{ lokasi, cuaca:[hari:[langkah]] }] },
 * langkah = tiap 3 jam, memuat t, hu, tp, weather, weather_desc, local_datetime, dst.
 * CATATAN: `tp` (curah hujan, mm) ada di respons tetapi TIDAK tercantum di daftar field resmi, dan satuan periodenya
 * tidak didokumentasikan. Diasumsikan mm per langkah 3 jam. Karena itu `tp` diperlakukan opsional.
 */
final class Bmkg
{
    public const SOURCE = ['name' => 'BMKG', 'url' => 'https://data.bmkg.go.id/prakiraan-cuaca/'];

    public const LEVEL_LABEL = ['none' => 'Tidak ada sinyal', 'watch' => 'Perlu ditinjau', 'alert' => 'Prioritas tinggi'];

    private const LEVEL_RANK = ['none' => 0, 'watch' => 1, 'alert' => 2];

    private const RISK_RANK = ['tinggi' => 0, 'sedang' => 1, 'pantau' => 2, 'rendah' => 3, 'tinjau_data' => 4];

    public static function validAdm4(?string $code): bool
    {
        return $code !== null && preg_match('/^\d{2}\.\d{2}\.\d{2}\.\d{4}$/', $code) === 1;
    }

    /** Tingkat keparahan dari teks cuaca Indonesia (lebih andal daripada kode numerik yang tidak terdokumentasi). */
    public static function severity(string $desc): int
    {
        $d = mb_strtolower($desc);

        return match (true) {
            str_contains($d, 'petir') => 5,
            str_contains($d, 'lebat') => 4,
            str_contains($d, 'sedang') => 3,
            str_contains($d, 'hujan') => 2,
            str_contains($d, 'kabut'), str_contains($d, 'asap'), str_contains($d, 'kabur') => 1,
            default => 0,
        };
    }

    /** @throws \UnexpectedValueException bila respons tidak memuat data prakiraan */
    public static function normalize(array $raw): array
    {
        $loc = $raw['lokasi'] ?? ($raw['data'][0]['lokasi'] ?? []);
        $steps = [];
        foreach ($raw['data'][0]['cuaca'] ?? [] as $day) {
            foreach ((array) $day as $e) {
                if (is_array($e) && isset($e['local_datetime'])) {
                    $steps[$e['local_datetime']] = $e;   // kunci waktu: buang duplikat
                }
            }
        }
        if ($steps === []) {
            throw new \UnexpectedValueException('Respons BMKG tidak memuat data prakiraan.');
        }
        ksort($steps);

        $hasRain = false;
        $byDay = [];
        foreach ($steps as $e) {
            $tp = isset($e['tp']) && is_numeric($e['tp']) ? (float) $e['tp'] : null;
            $hasRain = $hasRain || $tp !== null;
            $byDay[substr($e['local_datetime'], 0, 10)][] = [
                'time' => substr($e['local_datetime'], 11, 5),
                'desc' => (string) ($e['weather_desc'] ?? ''),
                't' => isset($e['t']) && is_numeric($e['t']) ? (float) $e['t'] : null,
                'hu' => isset($e['hu']) && is_numeric($e['hu']) ? (float) $e['hu'] : null,
                'tp' => $tp,
            ];
        }

        $days = [];
        foreach ($byDay as $date => $list) {
            $temps = array_values(array_filter(array_column($list, 't'), fn ($v) => $v !== null));
            $hums = array_values(array_filter(array_column($list, 'hu'), fn ($v) => $v !== null));
            $tps = array_values(array_filter(array_column($list, 'tp'), fn ($v) => $v !== null));
            $worst = ['desc' => '', 'sev' => -1];
            foreach ($list as $s) {
                $sev = self::severity($s['desc']);
                if ($sev > $worst['sev']) {
                    $worst = ['desc' => $s['desc'], 'sev' => $sev];
                }
            }
            $days[] = [
                'date' => $date,
                'partial' => count($list) < 8,     // hari berjalan hanya memuat sisa langkahnya
                'entries' => count($list),
                'tempMin' => $temps ? (int) round(min($temps)) : null,
                'tempMax' => $temps ? (int) round(max($temps)) : null,
                'humidity' => $hums ? (int) round(array_sum($hums) / count($hums)) : null,
                'rainMm' => $tps ? round(array_sum($tps), 1) : null,
                'maxStepMm' => $tps ? max($tps) : null,
                'worstDesc' => $worst['desc'],
                'severity' => max($worst['sev'], 0),
                'steps' => array_map(fn ($s) => ['time' => $s['time'], 'desc' => $s['desc'], 't' => $s['t'], 'tp' => $s['tp']], $list),
            ];
        }
        $first = reset($steps);

        return [
            'location' => [
                'adm4' => $loc['adm4'] ?? null, 'desa' => $loc['desa'] ?? null, 'kecamatan' => $loc['kecamatan'] ?? null,
                'kotkab' => $loc['kotkab'] ?? null, 'provinsi' => $loc['provinsi'] ?? null,
                'lat' => $loc['lat'] ?? null, 'lon' => $loc['lon'] ?? null,
            ],
            'analysisDate' => $first['analysis_date'] ?? null,
            'hasRainField' => $hasRain,
            'days' => $days,
        ];
    }

    /**
     * Aturan pemicu pop-up (ASUMSI, diuji lewat backtest): per hari,
     *  - alert: hujan ≥ alert_mm, atau teks cuaca "lebat"
     *  - watch: hujan ≥ watch_mm, atau teks "sedang" / "petir"
     * Ini sinyal untuk memeriksa kesiapan stok, bukan prediksi penyakit.
     */
    public static function evaluate(array $n, array $rules): array
    {
        $watch = (float) ($rules['watch_mm'] ?? 20);
        $alert = (float) ($rules['alert_mm'] ?? 50);
        $triggers = [];
        $top = 0;
        foreach ($n['days'] as $d) {
            $lvl = 0;
            $mm = $d['rainMm'];
            if ($mm !== null && $mm >= $alert) {
                $lvl = 2;
            } elseif ($mm !== null && $mm >= $watch) {
                $lvl = 1;
            }
            if ($d['severity'] === 4) {
                $lvl = max($lvl, 2);
            } elseif ($d['severity'] === 3 || $d['severity'] === 5) {
                $lvl = max($lvl, 1);
            }
            if ($lvl > 0) {
                $triggers[] = [
                    'date' => $d['date'], 'rainMm' => $mm, 'desc' => $d['worstDesc'], 'partial' => $d['partial'],
                    'level' => $lvl === 2 ? 'alert' : 'watch',
                ];
                $top = max($top, $lvl);
            }
        }
        usort($triggers, fn ($a, $b) => [self::LEVEL_RANK[$b['level']], $a['date']] <=> [self::LEVEL_RANK[$a['level']], $b['date']]);
        $level = ['none', 'watch', 'alert'][$top];

        return [
            'level' => $level, 'levelLabel' => self::LEVEL_LABEL[$level],
            'title' => 'Tinjau kesiapan obat musiman',
            'message' => $level === 'none'
                ? 'Tidak ada sinyal hujan menonjol dalam prakiraan 3 hari ke depan.'
                : 'Ada sinyal yang perlu ditinjau. Periksa tren pemakaian, stok pengaman, dan obat terkait sebelum memutuskan tindakan.',
            'triggers' => $triggers,
            'rules' => ['watchMm' => $watch, 'alertMm' => $alert],
            'hasRainField' => (bool) ($n['hasRainField'] ?? false),
            // kunci unik per prakiraan+level: pop-up muncul lagi bila prakiraan baru atau level naik
            'key' => ($n['analysisDate'] ?? 'x').'|'.$level,
        ];
    }

    /** Obat dalam daftar musiman, diurutkan dari risiko stok tertinggi. */
    public static function related(array $predResult, array $watchlist, array $stocks, int $limit = 5): array
    {
        $out = [];
        foreach ($predResult['predictions'] ?? [] as $p) {
            if (! in_array($p['drug_id'], $watchlist, true)) {
                continue;
            }
            $ok = ($p['status'] ?? '') === 'ok';
            $out[] = [
                'drugId' => $p['drug_id'], 'name' => $p['name'], 'unit' => $p['unit'] ?? '',
                'risk' => $p['risk'], 'riskLabel' => Fmt::RISK_LABEL[$p['risk']],
                'stock' => isset($stocks[$p['drug_id']]) ? (float) $stocks[$p['drug_id']] : null,
                'probability' => $ok ? Fmt::pct($p) : null,
                'daysText' => $ok ? Fmt::daysText($p) : 'Data belum cukup',
            ];
        }
        usort($out, fn ($a, $b) => [self::RISK_RANK[$a['risk']], -($a['probability'] ?? -1)] <=> [self::RISK_RANK[$b['risk']], -($b['probability'] ?? -1)]);

        return array_slice($out, 0, $limit);
    }
}
