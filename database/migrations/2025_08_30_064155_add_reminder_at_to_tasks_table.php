<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Tambahkan kolom hanya jika belum ada (idempotent)
        if (!Schema::hasColumn('tasks', 'reminder_at')) {
            Schema::table('tasks', function (Blueprint $table) {
                // Menambahkan kolom untuk waktu pengingat setelah kolom priority
                $table->timestamp('reminder_at')->nullable()->after('priority');
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Hapus kolom hanya jika ada
        if (Schema::hasColumn('tasks', 'reminder_at')) {
            Schema::table('tasks', function (Blueprint $table) {
                // Menghapus kolom jika migrasi di-rollback
                $table->dropColumn('reminder_at');
            });
        }
    }
};
