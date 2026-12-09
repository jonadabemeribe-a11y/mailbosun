<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Addresses blocked at the firewall: automatically (with escalation and expiry) or by hand.
        Schema::create('blocked_ips', function (Blueprint $table) {
            $table->id();
            $table->string('ip', 45)->index();
            $table->string('country', 8)->nullable();
            $table->string('reason');
            $table->string('source', 16)->default('auto');
            $table->unsignedSmallInteger('level')->default(1);
            $table->timestamp('blocked_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('unblocked_at')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->index(['unblocked_at', 'expires_at']);
        });

        // Senders blocked (their mail goes to Spam) or trusted (never treated as spam when they really sent it).
        Schema::create('sender_rules', function (Blueprint $table) {
            $table->id();
            $table->string('pattern')->unique();
            $table->string('kind', 8);
            $table->string('source', 8)->default('manual');
            $table->string('reason')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // The daily health check of the server's reputation and email security records.
        Schema::create('health_checks', function (Blueprint $table) {
            $table->id();
            $table->string('check');
            $table->string('group', 32);
            $table->string('status', 8);
            $table->string('detail', 500)->nullable();
            $table->timestamp('checked_at');
            $table->unique(['check']);
        });

        // Every forwarder and auto-reply on the watched domains, as the server has them now.
        Schema::create('forwarders', function (Blueprint $table) {
            $table->id();
            $table->string('address');
            $table->string('target', 500);
            $table->string('kind', 16);
            $table->boolean('outside')->default(false);
            $table->foreignId('mailbox_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('first_seen_at');
            $table->unique(['address', 'target'], 'forwarders_address_target_unique');
        });
    }

    public function down(): void
    {
        foreach (['forwarders', 'health_checks', 'sender_rules', 'blocked_ips'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
