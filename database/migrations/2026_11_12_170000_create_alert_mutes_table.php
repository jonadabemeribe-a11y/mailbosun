<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** "Don't alert me about this again": a kind of alert, optionally only for one account or one address, for a while or for good. */
    public function up(): void
    {
        Schema::create('alert_mutes', function (Blueprint $table) {
            $table->id();
            $table->string('type', 48);
            $table->foreignId('mailbox_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('ip', 45)->nullable();
            $table->timestamp('until')->nullable();
            $table->string('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('hits')->default(0);
            $table->timestamp('last_hit_at')->nullable();
            $table->timestamps();
            $table->index('type');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_mutes');
    }
};
