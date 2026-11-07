
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('drugs', function (Blueprint $table) {
            if (!Schema::hasColumn('drugs', 'category')) {
                $table->string('category', 80)->nullable();
            }

            if (!Schema::hasColumn('drugs', 'active')) {
                $table->boolean('active')->default(true)->index();
            }

            if (!Schema::hasColumn('drugs', 'is_demo')) {
                $table->boolean('is_demo')->default(false)->index();
            }
        });
    }

    public function down(): void
    {
        $columns = [];

        foreach (['category', 'active', 'is_demo'] as $column) {
            if (Schema::hasColumn('drugs', $column)) {
                $columns[] = $column;
            }
        }

        if (!empty($columns)) {
            Schema::table('drugs', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }
};
