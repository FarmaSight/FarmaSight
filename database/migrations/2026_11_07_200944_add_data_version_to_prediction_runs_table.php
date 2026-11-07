
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('prediction_runs', 'data_version')) {
            Schema::table('prediction_runs', function (Blueprint $table) {
                $table->unsignedBigInteger('data_version')
                    ->default(0)
                    ->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('prediction_runs', 'data_version')) {
            Schema::table('prediction_runs', function (Blueprint $table) {
                $table->dropColumn('data_version');
            });
        }
    }
};
