<?php

namespace App\Console\Commands;

use App\Guard\Agent\SecurityAgent;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Runs the AI agent when there is something new for it (root cron, every few minutes). Kept apart from
 * guard:run so a long investigation never delays reading the logs.
 */
#[Signature('guard:agent')]
#[Description('Let the AI agent investigate new alerts (root cron, every 5 minutes)')]
class GuardAgent extends Command
{
    public function handle(SecurityAgent $agent): int
    {
        if (! config('guard.runner')) {
            $this->error('This copy is not the server runner (GUARD_RUNNER is off).');

            return self::FAILURE;
        }

        $lock = fopen(storage_path('guard-agent.lock'), 'c');
        if (! flock($lock, LOCK_EX | LOCK_NB)) {
            return self::SUCCESS;
        }

        $run = $agent->runIfNeeded();
        flock($lock, LOCK_UN);
        if ($run === null) {
            return self::SUCCESS;
        }
        $this->line("Agent run #{$run->id}: {$run->status}");

        return $run->status === 'done' ? self::SUCCESS : self::FAILURE;
    }
}
