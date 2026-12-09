<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The AI agent: one row per investigation it ran, the changes it proposed for a person to
     * approve, and on each alert what it found and when it looked.
     */
    public function up(): void
    {
        Schema::create('agent_runs', function (Blueprint $table) {
            $table->id();
            $table->string('trigger', 40);
            $table->string('status', 20)->default('running');
            $table->unsignedInteger('alerts_checked')->default(0);
            $table->text('summary')->nullable();
            $table->json('steps')->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->text('error')->nullable();
            // Nullable: MariaDB refuses two non-null timestamps without defaults.
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });

        Schema::create('agent_proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_run_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('alert_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('mailbox_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 40);
            $table->json('payload')->nullable();
            $table->text('reason');
            $table->string('status', 20)->default('pending');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('guard_action_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'action']);
        });

        Schema::table('alerts', function (Blueprint $table) {
            $table->text('agent_note')->nullable()->after('action_taken');
            $table->timestamp('agent_checked_at')->nullable()->after('agent_note');
        });
    }

    public function down(): void
    {
        Schema::table('alerts', function (Blueprint $table) {
            $table->dropColumn(['agent_note', 'agent_checked_at']);
        });
        Schema::dropIfExists('agent_proposals');
        Schema::dropIfExists('agent_runs');
    }
};
