<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Each email the company's accounts send (or forward) to an outside mail server, where that server is, and whether it took it. */
    public function up(): void
    {
        Schema::create('outgoing_deliveries', function (Blueprint $table) {
            $table->id();
            $table->string('exim_id', 32);
            $table->foreignId('mailbox_id')->nullable()->constrained()->nullOnDelete();
            $table->string('sender')->nullable();
            $table->string('forwarded_for')->nullable();
            $table->string('recipient');
            $table->string('recipient_domain')->index();
            $table->string('subject')->nullable();
            $table->string('host')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('country', 8)->nullable();
            $table->string('city')->nullable();
            $table->double('latitude')->nullable();
            $table->double('longitude')->nullable();
            $table->string('status', 16);
            $table->string('reason')->nullable();
            $table->unsignedSmallInteger('attempts')->default(1);
            $table->timestamp('first_tried_at');
            $table->timestamp('delivered_at')->index();
            $table->unique(['exim_id', 'recipient']);
            $table->index(['mailbox_id', 'delivered_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('outgoing_deliveries');
    }
};
