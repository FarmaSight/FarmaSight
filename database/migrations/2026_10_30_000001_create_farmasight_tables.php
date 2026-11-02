<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('drugs', function (Blueprint $t) {
            $t->id();
            $t->string('code')->unique();               // dikirim sebagai drug_id ke layanan AI
            $t->string('name');
            $t->string('unit')->default('tablet');
            $t->decimal('stock_on_hand', 12, 2)->default(0);
            $t->decimal('on_order', 12, 2)->default(0);
            $t->unsignedSmallInteger('lead_time_days')->default(7);
            $t->unsignedSmallInteger('review_period_days')->default(7);
            $t->unsignedInteger('pack_size')->default(1);
            $t->timestamps();
        });

        Schema::create('weekly_usages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('drug_id')->constrained()->cascadeOnDelete();
            $t->date('week_start');                      // hari Senin
            $t->decimal('demand', 12, 2);
            $t->unsignedTinyInteger('stockout_days')->default(0);
            $t->unique(['drug_id', 'week_start']);
        });

        Schema::create('weather_weeks', function (Blueprint $t) {
            $t->id();
            $t->date('week_start')->unique();
            $t->decimal('rainfall_mm', 8, 2)->nullable();
            $t->decimal('temp_c', 5, 2)->nullable();
        });

        Schema::create('prediction_runs', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('horizon_days');
            $t->unsignedInteger('drug_count');
            $t->json('result');                          // respons utuh layanan AI
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prediction_runs');
        Schema::dropIfExists('weather_weeks');
        Schema::dropIfExists('weekly_usages');
        Schema::dropIfExists('drugs');
    }
};
