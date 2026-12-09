<?php

namespace App\Guard;

use App\Models\ConfigChange;
use App\Models\GuardState;

/**
 * Keeps the server's spam protections in line with the switches on the
 * Settings page: greylisting on or off, and the spam score line for each
 * watched account. Records what it changed.
 */
class Protections
{
    public function __construct(private Settings $settings, private Server $server) {}

    public function sync(): void
    {
        if (! $this->settings->get('manage_protections')) {
            return;
        }
        // Greylisting is server-wide: Lite (one account) leaves it to the host.
        $wanted = ! Edition::lite() && (bool) $this->settings->get('greylisting_enabled');
        $current = Edition::lite() ? false : $this->server->greylistEnabled();
        if ($wanted !== $current) {
            $this->server->setGreylisting($wanted);
            $this->log('Greylisting', $current ? 'on' : 'off', $wanted ? 'on' : 'off');
        }

        $line = round((float) $this->settings->get('spam_score_line'), 1);
        foreach (app(Accounts::class)->users() as $user) {
            $now = $this->server->spamScoreLine($user);
            if ($now === null || abs($now - $line) > 0.05) {
                $this->server->setSpamScoreLine($user, $line);
                $this->log("Spam line ({$user})", $now === null ? null : (string) $now, (string) $line);
            }
        }

        GuardState::write('protections', ['greylisting' => $wanted, 'spam_score_line' => $line, 'checked_at' => now()->toDateTimeString()]);
    }

    private function log(string $what, ?string $before, ?string $after): void
    {
        ConfigChange::create(['kind' => 'protection_changed', 'subject' => $what, 'before' => $before, 'after' => $after, 'detected_at' => now()]);
    }
}
