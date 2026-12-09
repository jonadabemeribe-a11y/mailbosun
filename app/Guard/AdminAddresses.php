<?php

namespace App\Guard;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Addresses the people who run this server have used in the last 30 days:
 * SSH logins, WHM/cPanel logins and MailBosun screen logins. IpDefense never
 * blocks these, so a blocking rule can never lock the administrator out of
 * their own server (it did on 2 Dec 2026). Read as root by guard:run; the
 * list is cached for ten minutes.
 */
class AdminAddresses
{
    private const DAYS = 30;

    private const CPANEL_SESSION_LOG = '/usr/local/cpanel/logs/session_log';

    /** @return list<string> */
    public function all(): array
    {
        return Cache::remember('guard:admin-addresses', 600, fn (): array => array_values(array_unique([
            ...$this->fromSsh(),
            ...$this->fromCpanel(),
            ...$this->fromMailGuard(),
        ])));
    }

    public function includes(string $ip): bool
    {
        return in_array($ip, $this->all(), true);
    }

    /** @return list<string> */
    private function fromSsh(): array
    {
        try {
            $out = (string) shell_exec('journalctl -u sshd --since "-'.self::DAYS.' days" -o cat --no-pager 2>/dev/null');
        } catch (Throwable) {
            return [];
        }
        preg_match_all('/Accepted \S+ for \S+ from (\S+) port/', $out, $m);

        return $this->valid($m[1]);
    }

    /** @return list<string> */
    private function fromCpanel(): array
    {
        if (! is_readable(self::CPANEL_SESSION_LOG)) {
            return [];
        }
        $cutoff = now()->subDays(self::DAYS)->format('Y-m-d');
        $ips = [];
        try {
            $file = new \SplFileObject(self::CPANEL_SESSION_LOG);
            while (! $file->eof()) {
                $line = (string) $file->fgets();
                // [2026-12-01 22:40:57 +0000] info [whostmgrd] 102.90.0.31 NEW user:...
                if (preg_match('/^\[(\d{4}-\d{2}-\d{2})[^\]]*\] info \[(whostmgrd|cpaneld)\] (\S+) NEW /', $line, $m) && $m[1] >= $cutoff) {
                    $ips[] = $m[3];
                }
            }
        } catch (Throwable) {
            return $this->valid($ips);
        }

        return $this->valid($ips);
    }

    /** @return list<string> */
    private function fromMailGuard(): array
    {
        try {
            return $this->valid(DB::table('sessions')->whereNotNull('user_id')
                ->where('last_activity', '>=', now()->subDays(self::DAYS)->getTimestamp())
                ->pluck('ip_address')->all());
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @param  array<int, mixed>  $ips
     * @return list<string>
     */
    private function valid(array $ips): array
    {
        return array_values(array_filter(array_map('strval', $ips), fn (string $ip): bool => (bool) filter_var($ip, FILTER_VALIDATE_IP)));
    }
}
