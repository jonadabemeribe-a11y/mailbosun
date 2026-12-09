<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Unopened mail waiting in each Inbox: the clearest sign nobody uses an account. */
    public function up(): void
    {
        Schema::table('mailboxes', function (Blueprint $table) {
            $table->unsignedInteger('unread_count')->nullable()->after('last_login_country');
            $table->timestamp('oldest_unread_at')->nullable()->after('unread_count');
        });
    }

    public function down(): void
    {
        Schema::table('mailboxes', function (Blueprint $table) {
            $table->dropColumn(['unread_count', 'oldest_unread_at']);
        });
    }
};
