<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Reports for a week or a month as well as a day: "day" is then the first day of the period. */
    public function up(): void
    {
        Schema::table('daily_reports', function (Blueprint $table) {
            $table->string('period', 8)->default('day')->after('id');
        });
        Schema::table('daily_reports', function (Blueprint $table) {
            $table->dropUnique(['day']);
            $table->unique(['period', 'day']);
        });
    }

    public function down(): void
    {
        Schema::table('daily_reports', function (Blueprint $table) {
            $table->dropUnique(['period', 'day']);
            $table->unique('day');
        });
        Schema::table('daily_reports', function (Blueprint $table) {
            $table->dropColumn('period');
        });
    }
};
