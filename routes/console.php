<?php

use Illuminate\Support\Facades\Schedule;

// Jalankan penjadwal: cron "* * * * * cd /path/ke/app && php artisan schedule:run >> /dev/null 2>&1"
// (lokal: php artisan schedule:work).
Schedule::command('farmasight:fetch-bmkg')->everyThreeHours()->withoutOverlapping();   // BMKG memutakhirkan 2x sehari; batas 60 permintaan/menit/IP
Schedule::command('farmasight:daily-close')->dailyAt('23:50')->withoutOverlapping();
Schedule::command('farmasight:run-predictions')->dailyAt('02:00')->withoutOverlapping();   // prediksi juga dihitung ulang otomatis tiap data berubah
Schedule::command('farmasight:run-associations')->weeklyOn(1, '03:00')->withoutOverlapping();
