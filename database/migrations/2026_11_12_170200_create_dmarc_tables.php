<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * DMARC reports: Gmail, Microsoft, Yahoo and others say each day which servers sent mail claiming to be
     * from the company's domain, how much, and whether it passed the checks (or failed: an impersonation).
     */
    public function up(): void
    {
        Schema::create('dmarc_reports', function (Blueprint $table) {
            $table->id();
            $table->string('message_key', 64)->unique();
            $table->string('org')->nullable();
            $table->string('report_id')->nullable();
            $table->string('domain')->nullable();
            $table->string('policy', 16)->nullable();
            $table->timestamp('begin_at')->nullable();
            $table->timestamp('end_at')->nullable();
            $table->string('status', 16)->default('read');
            $table->string('problem')->nullable();
            $table->timestamps();
            $table->index('end_at');
        });

        Schema::create('dmarc_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dmarc_report_id')->constrained()->cascadeOnDelete();
            $table->string('source_ip', 45)->index();
            $table->unsignedInteger('count');
            $table->string('header_from')->nullable();
            $table->string('disposition', 16)->nullable();
            $table->string('dkim', 8)->nullable();
            $table->string('spf', 8)->nullable();
            $table->string('dkim_domain')->nullable();
            $table->string('spf_domain')->nullable();
            $table->string('verdict', 16);
            $table->string('country', 8)->nullable();
            $table->string('city')->nullable();
            $table->timestamps();
            $table->index(['verdict', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dmarc_records');
        Schema::dropIfExists('dmarc_reports');
    }
};
