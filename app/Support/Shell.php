<?php

namespace App\Support;

use App\Models\Drug;

/** Props yang dibutuhkan layout FarmaSight di setiap halaman. */
final class Shell
{
    public static function props(): array
    {
        return [
            'facility' => Settings::facilityName(),
            // Ada data contoh (farmasight:seed-demo) di database: tampilkan penanda agar tidak tertukar dengan data asli.
            'isDemo' => Drug::where('is_demo', true)->exists(),
        ];
    }
}
