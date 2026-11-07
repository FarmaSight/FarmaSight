<?php

namespace App\Services;

use App\Models\DrugBatch;
use App\Support\Settings;

class ExpiryService
{
    /** Ringkasan untuk KPI Ringkasan. 'tracked' = ada batch ber-stok yang tanggal kedaluwarsanya terisi. */
    public function summary(): array
    {
        $today = now()->toDateString();
        $warn = Settings::expiryWarningDays();
        $until = now()->addDays($warn)->toDateString();
        $base = DrugBatch::where('qty_remaining', '>', 0)->whereNotNull('expiry_date');

        return [
            'tracked' => (clone $base)->exists(),
            'expired' => (clone $base)->where('expiry_date', '<', $today)->count(),
            'soon' => (clone $base)->whereBetween('expiry_date', [$today, $until])->count(),
            'warnDays' => $warn,
        ];
    }

    /** 'expired' | 'soon' | 'ok' | 'unknown' untuk satu batch. */
    public static function status(?string $expiry, int $warnDays): string
    {
        if ($expiry === null) {
            return 'unknown';
        }
        if ($expiry < now()->toDateString()) {
            return 'expired';
        }

        return $expiry <= now()->addDays($warnDays)->toDateString() ? 'soon' : 'ok';
    }
}
