<?php

namespace App\Support;

/** Pemformat bersama untuk presenter. */
final class Fmt
{
    public const RISK_LABEL = [
        'tinggi' => 'Tinggi', 'sedang' => 'Sedang', 'pantau' => 'Pantau',
        'rendah' => 'Rendah', 'tinjau_data' => 'Tinjau data',
    ];

    public static function pct(array $p): int
    {
        return (int) round(($p['stockout_probability'] ?? 0) * 100);
    }

    public static function daysText(array $p): string
    {
        $days = $p['days_to_stockout'] ?? null;
        if (! empty($p['days_to_stockout_beyond_cap']) || $days === null) {
            return '> 90 hari';
        }
        if ($days <= 0) {
            return 'sudah habis';
        }

        return '±'.(int) round($days).' hari';
    }
}
