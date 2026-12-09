<?php

namespace App\Console\Commands;

use App\Guard\CountryBlocker;
use App\Guard\Server;
use App\Guard\SpamPrefs;
use App\Models\BlockedIp;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Run by the uninstaller before the files go: lifts every firewall block MailBosun
 * made, takes its sender rules out of the accounts' spam settings and empties its
 * list of refused countries, so the server is left as it was before MailBosun.
 */
#[Signature('guard:remove {--force : Do it without asking}')]
#[Description('Undo what MailBosun changed on the server (used when uninstalling)')]
class GuardRemove extends Command
{
    public function handle(Server $server, SpamPrefs $prefs): int
    {
        if (! $this->option('force') && ! $this->confirm('Lift every block MailBosun made and remove its sender rules?')) {
            return self::FAILURE;
        }

        $lifted = 0;
        foreach (BlockedIp::query()->active()->get() as $block) {
            try {
                $server->unblockIp($block->ip);
                $block->forceFill(['unblocked_at' => now()])->save();
                $lifted++;
            } catch (Throwable $e) {
                $this->warn("Could not lift the block on {$block->ip}: {$e->getMessage()}");
            }
        }
        $this->info("Blocks lifted: {$lifted}");
        $this->info('Accounts whose sender rules were removed: '.$prefs->removeAll());

        $list = (string) config('guard.paths.blocked_countries', CountryBlocker::LIST_FILE);
        if (is_file($list)) {
            file_put_contents($list, '');
            $this->info('Refused-country list emptied.');
        }

        return self::SUCCESS;
    }
}
