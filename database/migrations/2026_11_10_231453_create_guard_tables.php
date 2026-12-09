<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('two_factor_secret')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
        });

        Schema::create('mailboxes', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('domain');
            $table->string('cpanel_user');
            $table->string('owner_name')->nullable();
            $table->boolean('is_shared')->default(false);
            $table->boolean('rotation_exempt')->default(false);
            $table->boolean('country_block_exempt')->default(false);
            $table->date('password_changed_on')->nullable();
            $table->boolean('login_suspended')->default(false);
            $table->boolean('outgoing_suspended')->default(false);
            $table->boolean('locked_by_guard')->default(false);
            $table->string('locked_reason')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->date('last_reminder_on')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
            $table->string('last_login_country', 8)->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('login_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mailbox_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email');
            $table->string('service', 16);
            $table->boolean('success');
            $table->string('ip', 45);
            $table->string('country', 8)->nullable();
            $table->string('network')->nullable();
            $table->unsignedInteger('attempts')->default(1);
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->index(['email', 'ip', 'service', 'success', 'last_seen_at']);
            $table->index('last_seen_at');
            $table->index('ip');
        });

        Schema::create('known_countries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mailbox_id')->constrained()->cascadeOnDelete();
            $table->string('country', 8);
            $table->unsignedInteger('logins')->default(0);
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->unique(['mailbox_id', 'country']);
        });

        Schema::create('sent_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mailbox_id')->nullable()->constrained()->nullOnDelete();
            $table->string('email');
            $table->string('ip', 45)->nullable();
            $table->string('country', 8)->nullable();
            $table->string('via', 16);
            $table->unsignedInteger('recipients')->default(0);
            $table->unsignedInteger('external_recipients')->default(0);
            $table->string('subject')->nullable();
            $table->timestamp('sent_at');
            $table->index(['mailbox_id', 'sent_at']);
            $table->index('sent_at');
        });

        Schema::create('alerts', function (Blueprint $table) {
            $table->id();
            $table->string('severity', 16);
            $table->string('type', 48);
            $table->foreignId('mailbox_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->json('details')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('country', 8)->nullable();
            $table->string('status', 16)->default('open');
            $table->string('action_taken')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('notified_at')->nullable();
            $table->string('dedupe_key')->nullable()->index();
            $table->timestamps();
            $table->index(['status', 'severity']);
        });

        Schema::create('phishing_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mailbox_id')->constrained()->cascadeOnDelete();
            $table->string('path', 600);
            $table->string('message_key', 64)->unique();
            $table->string('from_address')->nullable();
            $table->string('from_name')->nullable();
            $table->string('reply_to')->nullable();
            $table->string('subject')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->unsignedSmallInteger('score');
            $table->json('reasons');
            $table->string('status', 16)->default('flagged');
            $table->timestamps();
            $table->index(['status', 'received_at']);
        });

        Schema::create('config_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mailbox_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 48);
            $table->string('subject');
            $table->text('before')->nullable();
            $table->text('after')->nullable();
            $table->timestamp('detected_at');
            $table->index('detected_at');
        });

        Schema::create('guard_actions', function (Blueprint $table) {
            $table->id();
            $table->string('type', 32);
            $table->foreignId('mailbox_id')->nullable()->constrained()->nullOnDelete();
            $table->json('payload')->nullable();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('reason')->nullable();
            $table->string('status', 16)->default('pending');
            $table->text('result')->nullable();
            $table->timestamp('executed_at')->nullable();
            $table->timestamps();
            $table->index('status');
        });

        Schema::create('guard_settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->json('value')->nullable();
            $table->timestamps();
        });

        Schema::create('guard_state', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->longText('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['guard_state', 'guard_settings', 'guard_actions', 'config_changes', 'phishing_messages', 'alerts', 'sent_messages', 'known_countries', 'login_events', 'mailboxes'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['two_factor_secret', 'two_factor_confirmed_at']);
        });
    }
};
