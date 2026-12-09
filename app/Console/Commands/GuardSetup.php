<?php

namespace App\Console\Commands;

use App\Guard\Server;
use App\Guard\Settings;
use App\Models\GuardSetting;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Run by the installer. On a new install MailBosun starts WATCH-ONLY: it records,
 * alerts and reports, but every switch that acts on the server or on staff starts
 * off, and the server's own spam settings are left as they are. The owner turns
 * each protection on in Settings once they trust what they see. An install that
 * already has settings is never changed.
 */
#[Signature('guard:setup')]
#[Description('Give a new install its watch-only starting settings')]
class GuardSetup extends Command
{
    /** Everything that acts by itself starts off. */
    public const WATCH_ONLY = [
        'auto_lock' => false,
        'auto_block_ips' => false,
        'phishing_auto_block' => false,
        'reputation_auto_block' => false,
        'reputation_auto_trust' => false,
        'smart_greylisting' => false,
        'spam_digest_enabled' => false,
        'login_check_enabled' => false,
        'manage_protections' => false,
        'rotation_enabled' => false,
        'country_blocking_enabled' => false,
        'agent_enabled' => false,
    ];

    public function handle(Settings $settings, Server $server): int
    {
        if (GuardSetting::query()->exists()) {
            $this->info('Settings already exist: left as they are.');

            return self::SUCCESS;
        }

        // Show the server's greylisting as it really is, so switching management on later changes nothing by surprise.
        try {
            $greylisting = $server->greylistEnabled();
        } catch (Throwable) {
            $greylisting = false;
        }
        $settings->save([...self::WATCH_ONLY, 'greylisting_enabled' => $greylisting]);
        $this->info('Started watch-only: MailBosun records, alerts and reports; each protection is switched on in Settings.');

        return self::SUCCESS;
    }
}
