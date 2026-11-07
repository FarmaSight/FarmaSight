
<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        // Tidak membuat tabel baru.
        // Semua tabel analisis sudah dibuat oleh migration sebelumnya.
    }

    public function down(): void
    {
        // Tidak menghapus tabel karena tabel dimiliki migration lain.
    }
};
