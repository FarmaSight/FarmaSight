<?php

namespace App\Support;

/** Props yang dibutuhkan layout FarmaSight di setiap halaman. */
final class Shell
{
    public static function props(): array
    {
        return [
            'facility' => config('farmasight.facility_name'),
            'isDemo' => (bool) config('farmasight.demo_mode'),
        ];
    }
}
