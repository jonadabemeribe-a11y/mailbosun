<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** When an alert went out by text message, so it is never texted twice. */
    public function up(): void
    {
        Schema::table('alerts', function (Blueprint $table) {
            $table->timestamp('texted_at')->nullable()->after('pushed_at');
        });
    }

    public function down(): void
    {
        Schema::table('alerts', function (Blueprint $table) {
            $table->dropColumn('texted_at');
        });
    }
};
