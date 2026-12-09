<?php

namespace App\Guard;

use DateTimeZone;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Who MailBosun is protecting: the company's name, main email domain, time zone, home country,
 * the point the live map flies mail to, and the mail server's own addresses. Set during install
 * (the GUARD_* lines in .env); anything left out is worked out from the time zone or the server.
 */
class Company
{
    /** @var list<string>|null */
    private static ?array $detectedIps = null;

    public static function name(): string
    {
        return (string) config('guard.company');
    }

    /** The main email domain, e.g. example.com. */
    public static function domain(): string
    {
        return (string) config('guard.domain');
    }

    public static function timezone(): string
    {
        return (string) config('guard.timezone');
    }

    /** The time zone's city, for labels like "7:00 am (company time)". */
    public static function zoneLabel(): string
    {
        return str(self::timezone())->afterLast('/')->replace('_', ' ')->toString();
    }

    public static function now(): Carbon
    {
        return now(self::timezone());
    }

    /** The country the time zone is in (Africa/Lagos gives NG), or null for zones like UTC. */
    public static function homeCountry(): ?string
    {
        $configured = strtoupper(trim((string) config('guard.home_country')));
        if ($configured !== '') {
            return $configured;
        }

        try {
            $code = (new DateTimeZone(self::timezone()))->getLocation()['country_code'] ?? null;
        } catch (Throwable) {
            return null;
        }

        return is_string($code) && preg_match('/^[A-Z]{2}$/', $code) ? $code : null;
    }

    /**
     * Where the live map draws the company: set in .env, or the time zone's city.
     *
     * @return array{name: string, latitude: float, longitude: float}
     */
    public static function homePoint(): array
    {
        $home = (array) config('guard.home');
        if (is_numeric($home['latitude'] ?? null) && is_numeric($home['longitude'] ?? null)) {
            return ['name' => (string) ($home['name'] ?: self::name()), 'latitude' => (float) $home['latitude'], 'longitude' => (float) $home['longitude']];
        }

        try {
            $location = (new DateTimeZone(self::timezone()))->getLocation() ?: [];
        } catch (Throwable) {
            $location = [];
        }

        return [
            'name' => (string) ($home['name'] ?? '') ?: self::name().', '.self::zoneLabel(),
            'latitude' => (float) ($location['latitude'] ?? 0),
            'longitude' => (float) ($location['longitude'] ?? 0),
        ];
    }

    /**
     * The mail server's own public addresses: never blocked, and counted as "ours" in domain reports.
     * From GUARD_SERVER_IPS, else read from the server (cPanel's main address and the host name).
     *
     * @return list<string>
     */
    public static function serverIps(): array
    {
        $configured = array_values(array_filter(array_map('trim', (array) config('guard.server_ips'))));
        if ($configured !== []) {
            return $configured;
        }

        return self::$detectedIps ??= self::detectIps();
    }

    /** @return list<string> */
    private static function detectIps(): array
    {
        $found = [];
        $wwwacct = '/etc/wwwacct.conf';
        if (is_readable($wwwacct) && preg_match('/^ADDR\s+(\S+)/m', (string) file_get_contents($wwwacct), $match)) {
            $found[] = $match[1];
        }
        $byName = gethostbyname((string) gethostname());
        $found[] = $byName;

        return array_values(array_unique(array_filter($found, fn (string $ip) => filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false)));
    }
}
