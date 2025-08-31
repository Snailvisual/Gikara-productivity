<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'google_calendar_ids')) {
                $table->text('google_calendar_ids')->nullable()->after('google_timezone');
            }
            if (!Schema::hasColumn('users', 'google_calendar_colors')) {
                $table->text('google_calendar_colors')->nullable()->after('google_calendar_ids');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'google_calendar_ids')) {
                $table->dropColumn('google_calendar_ids');
            }
            if (Schema::hasColumn('users', 'google_calendar_colors')) {
                $table->dropColumn('google_calendar_colors');
            }
        });
    }
};
