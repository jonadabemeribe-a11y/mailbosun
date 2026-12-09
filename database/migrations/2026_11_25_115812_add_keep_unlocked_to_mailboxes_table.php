<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A person's unlock can tell MailBosun not to lock the account again by itself, for a while or always.
     */
    public function up(): void
    {
        Schema::table('mailboxes', function (Blueprint $table) {
            $table->timestamp('keep_unlocked_until')->nullable()->after('locked_at');
            $table->boolean('keep_unlocked_forever')->default(false)->after('keep_unlocked_until');
        });
    }

    public function down(): void
    {
        Schema::table('mailboxes', function (Blueprint $table) {
            $table->dropColumn(['keep_unlocked_until', 'keep_unlocked_forever']);
        });
    }
};
