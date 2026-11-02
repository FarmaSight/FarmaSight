<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Keputusan petugas atas saran AI: sistem tidak memesan otomatis, hanya mencatat.
        Schema::create('order_decisions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('prediction_run_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('drug_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('action');                                  // approved | adjusted | dismissed
            $t->decimal('suggested_quantity', 12, 2)->default(0);
            $t->decimal('final_quantity', 12, 2)->nullable();
            $t->string('reason', 500)->nullable();
            $t->timestamps();
        });

        // Satu baris = satu transaksi resep, hanya daftar kode obat (tanpa identitas pasien).
        Schema::create('prescription_transactions', function (Blueprint $t) {
            $t->id();
            $t->json('items');
            $t->timestamps();
        });

        Schema::create('association_runs', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('n_transactions');
            $t->json('result');
            $t->timestamps();
        });

        Schema::create('backtest_runs', function (Blueprint $t) {
            $t->id();
            $t->json('result');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('backtest_runs');
        Schema::dropIfExists('association_runs');
        Schema::dropIfExists('prescription_transactions');
        Schema::dropIfExists('order_decisions');
    }
};
