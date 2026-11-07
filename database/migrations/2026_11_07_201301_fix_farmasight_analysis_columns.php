
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('prescription_transactions', 'occurred_on')) {
            Schema::table('prescription_transactions', function (Blueprint $table) {
                $table->date('occurred_on')->nullable()->index();
            });
        }

        Schema::table('order_decisions', function (Blueprint $table) {
            $table->decimal('suggested_quantity', 14, 2)
                ->default(0)
                ->change();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('prescription_transactions', 'occurred_on')) {
            Schema::table('prescription_transactions', function (Blueprint $table) {
                $table->dropColumn('occurred_on');
            });
        }

        Schema::table('order_decisions', function (Blueprint $table) {
            $table->decimal('suggested_quantity', 12, 2)
                ->default(0)
                ->change();
        });
    }
};
