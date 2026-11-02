<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Riwayat prakiraan sengaja disimpan (tidak dihapus): BMKG tidak menyediakan riwayat prakiraan lewat API terbuka,
        // jadi hanya dengan menyimpannya mulai sekarang pemicu cuaca dapat diuji lewat backtest di kemudian hari.
        Schema::create('weather_forecasts', function (Blueprint $t) {
            $t->id();
            $t->string('adm4')->index();
            $t->timestamp('fetched_at');
            $t->string('analysis_date')->nullable();   // waktu produksi prakiraan oleh BMKG
            $t->string('trigger_level');               // none | watch | alert (saat diambil)
            $t->json('summary');                       // hasil normalisasi
            $t->json('raw');                           // respons asli BMKG
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weather_forecasts');
    }
};
