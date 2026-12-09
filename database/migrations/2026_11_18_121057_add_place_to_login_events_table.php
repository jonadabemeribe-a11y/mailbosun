<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The city and coordinates of each login, so two logins too far apart to travel between can be spotted and drawn. */
    public function up(): void
    {
        Schema::table('login_events', function (Blueprint $table) {
            $table->string('city', 120)->nullable()->after('country');
            $table->decimal('latitude', 8, 4)->nullable()->after('city');
            $table->decimal('longitude', 8, 4)->nullable()->after('latitude');
        });
    }

    public function down(): void
    {
        Schema::table('login_events', function (Blueprint $table) {
            $table->dropColumn(['city', 'latitude', 'longitude']);
        });
    }
};
