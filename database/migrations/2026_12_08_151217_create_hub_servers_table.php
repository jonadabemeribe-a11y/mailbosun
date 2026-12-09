<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // On a central dashboard ("hub"): the servers that report to it, each with its own key.
        Schema::create('hub_servers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('token_hash', 64)->unique();
            $table->json('report')->nullable();
            $table->timestamp('reported_at')->nullable();
            $table->string('reported_from', 45)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hub_servers');
    }
};
