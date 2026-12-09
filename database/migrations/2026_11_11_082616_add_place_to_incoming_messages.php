<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The sender's city and coordinates, so the map can draw each email's route to the company. */
    public function up(): void
    {
        Schema::table('incoming_messages', function (Blueprint $table) {
            $table->string('city')->nullable()->after('country');
            $table->decimal('latitude', 8, 4)->nullable()->after('city');
            $table->decimal('longitude', 8, 4)->nullable()->after('latitude');
        });
    }

    public function down(): void
    {
        Schema::table('incoming_messages', function (Blueprint $table) {
            $table->dropColumn(['city', 'latitude', 'longitude']);
        });
    }
};
