<?php

namespace App\Guard;

use App\Models\WatchedDomain;

/**
 * Which cPanel accounts and email domains MailBosun watches. The Domains page
 * decides once the server's domains have been listed; until then (a new install,
 * or tests) the accounts in config/guard.php are watched. Re-read at most once a
 * minute, so a domain switched on in the screen is picked up by the long-running
 * live watcher too.
 */
class Accounts
{
    /** @var list<array{0: string, 1: string}>|null */
    private ?array $watched = null;

    private float $loadedAt = 0;

    /** @return list<array{0: string, 1: string}> [cPanel user, domain] pairs */
    public function watched(): array
    {
        if ($this->watched === null || microtime(true) - $this->loadedAt > 60) {
            $this->watched = $this->load();
            $this->loadedAt = microtime(true);
        }

        return $this->watched;
    }

    /** @return list<string> the watched email domains, lower case */
    public function domains(): array
    {
        return array_values(array_unique(array_map(fn (array $pair) => $pair[1], $this->watched())));
    }

    /** @return list<string> the cPanel accounts that own a watched domain */
    public function users(): array
    {
        return array_values(array_unique(array_map(fn (array $pair) => $pair[0], $this->watched())));
    }

    public function isWatched(string $cpanelUser, string $domain): bool
    {
        return in_array([$cpanelUser, strtolower($domain)], $this->watched(), true);
    }

    /** @return array{0: string, 1: string}|null the watched [cPanel user, domain] an email address belongs to */
    public function forAddress(string $email): ?array
    {
        $domain = strtolower((string) substr((string) strrchr($email, '@'), 1));
        foreach ($this->watched() as $pair) {
            if ($pair[1] === $domain) {
                return $pair;
            }
        }

        return null;
    }

    public function fresh(): self
    {
        $this->watched = null;

        return $this;
    }

    /** @return list<array{0: string, 1: string}> */
    private function load(): array
    {
        if (! WatchedDomain::query()->exists()) {
            return array_values(array_map(function (string $account) {
                [$user, $domain] = array_pad(explode(':', $account), 2, '');

                return [$user, strtolower($domain)];
            }, (array) config('guard.accounts')));
        }

        // The screen can write these rows, and the root watcher acts on them: an account name that is not a
        // real cPanel name ("../..", "-c ...") or a domain with a slash is never watched.
        return WatchedDomain::query()->present()->where('watched', true)->where('mail_here', true)->orderBy('id')->get(['cpanel_user', 'domain'])
            ->filter(fn (WatchedDomain $row) => AccountFiles::validUser((string) $row->cpanel_user) && preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/i', (string) $row->domain) === 1)
            ->map(fn (WatchedDomain $row) => [$row->cpanel_user, strtolower($row->domain)])->values()->all();
    }
}
