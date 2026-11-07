
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tambahkan kolom users hanya jika belum ada.
        if (!Schema::hasColumn('users', 'role')) {
            Schema::table('users', function (Blueprint $t) {
                $t->string('role', 20)->default('petugas');
            });
        }

        if (!Schema::hasColumn('users', 'active')) {
            Schema::table('users', function (Blueprint $t) {
                $t->boolean('active')->default(true);
            });
        }

        // Settings
        if (!Schema::hasTable('settings')) {
            Schema::create('settings', function (Blueprint $t) {
                $t->string('key')->primary();
                $t->json('value')->nullable();
            });
        }

        // drug_batches
        if (!Schema::hasTable('drug_batches')) {
            Schema::create('drug_batches', function (Blueprint $t) {
                $t->id();
                $t->foreignId('drug_id')->constrained()->cascadeOnDelete();
                $t->string('batch_no', 80)->nullable();
                $t->date('expiry_date')->nullable()->index();
                $t->decimal('qty_received', 14, 2);
                $t->decimal('qty_remaining', 14, 2);
                $t->date('received_on');
                $t->string('supplier', 120)->nullable();
                $t->foreignId('purchase_order_id')->nullable();
                $t->timestamps();
                $t->index(['drug_id', 'qty_remaining']);
            });
        }

        // purchase_orders
        if (!Schema::hasTable('purchase_orders')) {
            Schema::create('purchase_orders', function (Blueprint $t) {
                $t->id();
                $t->foreignId('drug_id')->constrained()->cascadeOnDelete();
                $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $t->foreignId('order_decision_id')->nullable();
                $t->decimal('quantity', 14, 2);
                $t->decimal('quantity_received', 14, 2)->default(0);
                $t->string('status', 20)->default('ordered')->index();
                $t->string('supplier', 120)->nullable();
                $t->date('ordered_on');
                $t->date('expected_on')->nullable();
                $t->string('note', 300)->nullable();
                $t->timestamps();
            });
        }

        // stock_movements
        if (!Schema::hasTable('stock_movements')) {
            Schema::create('stock_movements', function (Blueprint $t) {
                $t->id();
                $t->uuid('group_id')->index();
                $t->foreignId('drug_id')->constrained()->cascadeOnDelete();
                $t->foreignId('batch_id')->nullable()
                    ->constrained('drug_batches')->nullOnDelete();
                $t->foreignId('user_id')->nullable()
                    ->constrained()->nullOnDelete();
                $t->string('type', 20)->index();
                $t->decimal('quantity', 14, 2);
                $t->decimal('balance_after', 14, 2);
                $t->date('occurred_on')->index();
                $t->string('note', 300)->nullable();
                $t->string('source', 10)->default('web');
                $t->string('external_ref', 120)->nullable();
                $t->foreignId('prescription_id')->nullable();
                $t->timestamp('voided_at')->nullable();
                $t->timestamps();
                $t->unique(['drug_id', 'external_ref']);
            });
        }

        // stock_snapshots
        if (!Schema::hasTable('stock_snapshots')) {
            Schema::create('stock_snapshots', function (Blueprint $t) {
                $t->id();
                $t->foreignId('drug_id')->constrained()->cascadeOnDelete();
                $t->date('day');
                $t->decimal('balance', 14, 2);
                $t->unique(['drug_id', 'day']);
            });
        }

        // api_tokens
        if (!Schema::hasTable('api_tokens')) {
            Schema::create('api_tokens', function (Blueprint $t) {
                $t->id();
                $t->string('name', 100);
                $t->string('token_hash', 64)->unique();
                $t->foreignId('user_id')->nullable()
                    ->constrained()->nullOnDelete();
                $t->timestamp('last_used_at')->nullable();
                $t->timestamp('revoked_at')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        foreach ([
            'api_tokens',
            'stock_snapshots',
            'stock_movements',
            'purchase_orders',
            'drug_batches',
            'settings'
        ] as $table) {
            Schema::dropIfExists($table);
        }

        if (Schema::hasColumn('users', 'role')) {
            Schema::table('users', function (Blueprint $t) {
                $t->dropColumn('role');
            });
        }

        if (Schema::hasColumn('users', 'active')) {
            Schema::table('users', function (Blueprint $t) {
                $t->dropColumn('active');
            });
        }
    }
};
