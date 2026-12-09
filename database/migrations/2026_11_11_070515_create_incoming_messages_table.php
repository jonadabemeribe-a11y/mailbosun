<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('incoming_messages', function (Blueprint $table) {
            $table->id();
            $table->string('exim_id', 32)->nullable()->unique();
            $table->string('from_address')->nullable();
            $table->string('from_domain')->nullable()->index();
            $table->string('ip', 45)->nullable()->index();
            $table->string('host')->nullable();
            $table->string('country', 8)->nullable()->index();
            $table->string('subject')->nullable();
            $table->string('to')->nullable();
            $table->unsignedInteger('recipients')->default(0);
            $table->decimal('spam_score', 5, 1)->nullable();
            $table->string('status', 16)->default('inbox');
            $table->string('reason')->nullable();
            $table->timestamp('received_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incoming_messages');
    }
};
