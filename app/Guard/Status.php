<?php

namespace App\Guard;

use App\Models\Alert;
use App\Models\GuardState;
use Illuminate\Support\Carbon;

/**
 * The overall state shown on every page (dashboard header, top bar, sidebar):
 * how many alerts are open, and whether the watcher is still running.
 */
class Status
{
    /**
     * @return array{state: 'good'|'warn'|'bad', label: string, headline: string, critical: int, warnings: int}
     */
    public function alerts(): array
    {
        $critical = Alert::query()->open()->where('severity', 'critical')->count();
        $warnings = Alert::query()->open()->where('severity', 'warning')->count();

        [$state, $label, $headline] = match (true) {
            $critical > 0 => ['bad', $critical.' critical alert'.($critical === 1 ? '' : 's'), $critical === 1 ? 'Something needs your attention now' : 'Several things need your attention now'],
            $warnings > 0 => ['warn', $warnings.' thing'.($warnings === 1 ? '' : 's').' to check', 'Mostly calm, a few things to look at'],
            default => ['good', 'All clear', 'Your email is safe right now'],
        };

        return ['state' => $state, 'label' => $label, 'headline' => $headline, 'critical' => $critical, 'warnings' => $warnings];
    }

    /**
     * The watcher runs every minute; five minutes without a run means it has stopped. Shared hosting
     * (MailBosun Lite) often allows a cron job only every 5 or 15 minutes, so there it is given 20.
     *
     * @return array{0: 'good'|'warn'|'bad', 1: string}
     */
    public function watcher(): array
    {
        $run = GuardState::read('runner:last_run');
        $lastRun = $run ? Carbon::parse($run['at']) : null;

        return match (true) {
            $lastRun === null => ['bad', 'Watcher has not run yet'],
            $lastRun->lt(now()->subMinutes(Edition::lite() ? 20 : 5)) => ['bad', 'Watcher stopped '.$lastRun->diffForHumans()],
            ! empty($run['errors']) => ['warn', 'Watcher running with errors'],
            default => ['good', 'Watcher checked '.$lastRun->diffForHumans()],
        };
    }
}
