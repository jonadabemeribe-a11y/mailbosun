<?php

namespace App\Guard;

use App\Models\ConfigChange;
use App\Models\WatchedDomain;

/**
 * Lists every cPanel account and email domain on the server (hourly), for the
 * Domains page where each one is switched on to be watched. The first listing
 * only learns what is there, watching the accounts in config/guard.php. After
 * that it warns about a new account or domain, and when a watched domain's
 * mail starts going to another server.
 */
class AccountDiscovery
{
    public function __construct(private Server $server, private Alerts $alerts, private Accounts $accounts) {}

    /** @return int domains on the server */
    public function scan(): int
    {
        $found = collect($this->server->listDomains())->keyBy('domain');
        if ($found->isEmpty()) {
            // An empty answer is a failed listing, never "every domain was deleted".
            return 0;
        }
        $remote = $this->server->remoteDomains();
        $first = ! WatchedDomain::query()->exists();
        $configured = array_map(fn (array $pair) => $pair[1], $this->accounts->fresh()->watched());
        $knownUsers = WatchedDomain::query()->distinct()->pluck('cpanel_user')->all();

        foreach ($found as $domain => $row) {
            $mailHere = ! in_array($domain, $remote, true);
            $existing = WatchedDomain::query()->where('domain', $domain)->first();

            if ($existing === null) {
                WatchedDomain::create([
                    'domain' => $domain, 'cpanel_user' => $row['user'], 'kind' => $row['kind'], 'mail_here' => $mailHere,
                    'watched' => $first && in_array($domain, $configured, true), 'first_seen_at' => now(),
                ]);
                if (! $first) {
                    $newAccount = ! in_array($row['user'], $knownUsers, true);
                    $this->log('domain_added', $domain, null, "{$domain} ({$row['user']})");
                    $this->alerts->raise('warning', $newAccount ? 'account_added' : 'domain_added', null,
                        $newAccount ? "A new cPanel account was created on the server: {$row['user']} ({$domain})" : "A new domain was added to the server: {$domain} (account {$row['user']})",
                        ['domain' => $domain, 'account' => $row['user'], 'next' => 'Switch it on under Domains for MailBosun to watch its email.'],
                        dedupeKey: "domain_added:{$domain}", dedupeHours: 24 * 30);
                    $knownUsers[] = $row['user'];
                }

                continue;
            }

            if ($existing->watched && $existing->mail_here && ! $mailHere) {
                $this->log('mail_moved', $domain, 'this server', 'another server');
                $this->alerts->raise('warning', 'mail_elsewhere', null,
                    "Email for {$domain} now goes to another server, so MailBosun can no longer see it",
                    ['domain' => $domain, 'why' => 'Its mail routing in cPanel was set to "Remote Mail Exchanger". Fine if the company moved to Google or Microsoft; otherwise someone changed it.'],
                    dedupeKey: "mail_elsewhere:{$domain}", dedupeHours: 24 * 7);
            }
            $existing->fill(['cpanel_user' => $row['user'], 'kind' => $row['kind'], 'mail_here' => $mailHere, 'removed_at' => null])->save();
        }

        foreach (WatchedDomain::query()->present()->whereNotIn('domain', $found->keys()->all())->get() as $gone) {
            $gone->forceFill(['removed_at' => now()])->save();
            $this->log('domain_removed', $gone->domain, "{$gone->domain} ({$gone->cpanel_user})", null);
            if ($gone->watched) {
                $this->alerts->raise('warning', 'domain_removed', null, "A watched domain is no longer on the server: {$gone->domain}", ['account' => $gone->cpanel_user],
                    dedupeKey: "domain_removed:{$gone->domain}", dedupeHours: 24 * 30);
            }
        }

        $this->accounts->fresh();

        return $found->count();
    }

    private function log(string $kind, string $subject, ?string $before, ?string $after): void
    {
        ConfigChange::create(['kind' => $kind, 'subject' => $subject, 'before' => $before, 'after' => $after, 'detected_at' => now()]);
    }
}
