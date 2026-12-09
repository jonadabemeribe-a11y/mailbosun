<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Every email domain on the server (each cPanel account's main, addon and parked domains), and whether MailBosun watches it. */
    public function up(): void
    {
        Schema::create('watched_domains', function (Blueprint $table) {
            $table->id();
            $table->string('domain')->unique();
            $table->string('cpanel_user', 32);
            $table->string('kind', 16)->default('main');
            $table->boolean('watched')->default(false);
            // False when the domain's mail is handled by another server (Google Workspace, Microsoft 365...).
            $table->boolean('mail_here')->default(true);
            $table->timestamp('first_seen_at')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();
            $table->index('cpanel_user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('watched_domains');
    }
};
