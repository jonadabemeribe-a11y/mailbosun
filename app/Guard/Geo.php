<?php

namespace App\Guard;

use MaxMind\Db\Reader;
use Throwable;

/**
 * Where an IP address is: its country, city and coordinates (from the first
 * location database found: DB-IP's monthly free one, else the server's
 * GeoLite2) and, when it belongs to a mail service like Outlook.com or Gmail
 * fetching mail on the person's behalf, that service's name.
 */
class Geo
{
    private ?Reader $reader = null;

    private bool $opened = false;

    /** @var array<string, array{country: ?string, network: ?string}> */
    private array $cache = [];

    /** @var array<string, array<string, mixed>|null> */
    private array $records = [];

    public function __construct(private Settings $settings) {}

    /** @return array{country: ?string, network: ?string} */
    public function locate(string $ip): array
    {
        return $this->cache[$ip] ??= ['country' => $this->country($ip), 'network' => $this->trustedNetwork($ip)];
    }

    public function country(string $ip): ?string
    {
        if (! $this->isPublic($ip)) {
            return 'LOCAL';
        }
        $record = $this->record($ip);

        return $record['country']['iso_code'] ?? $record['registered_country']['iso_code'] ?? null;
    }

    /** @return array{country: ?string, city: ?string, latitude: ?float, longitude: ?float} */
    public function place(string $ip): array
    {
        $record = $this->isPublic($ip) ? $this->record($ip) : null;

        return [
            'country' => $this->country($ip),
            'city' => $record['city']['names']['en'] ?? null,
            'latitude' => isset($record['location']['latitude']) ? (float) $record['location']['latitude'] : null,
            'longitude' => isset($record['location']['longitude']) ? (float) $record['location']['longitude'] : null,
        ];
    }

    private function isPublic(string $ip): bool
    {
        return (bool) filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }

    /** @return array<string, mixed>|null */
    private function record(string $ip): ?array
    {
        if (! array_key_exists($ip, $this->records)) {
            try {
                $this->records[$ip] = $this->reader()?->get($ip);
            } catch (Throwable) {
                $this->records[$ip] = null;
            }
        }

        return $this->records[$ip];
    }

    /**
     * The mail service the address belongs to, if it is a trusted one: first by
     * the services' published address ranges (Microsoft's have no reverse-DNS
     * names), then by a reverse-DNS name that points back to the same address.
     */
    public function trustedNetwork(string $ip): ?string
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }
        foreach (self::SERVICE_RANGES as $service => $ranges) {
            foreach ($ranges as $range) {
                if ($this->inRange($ip, $range)) {
                    return $service;
                }
            }
        }

        $host = strtolower((string) @gethostbyaddr($ip));
        if ($host === '' || $host === $ip) {
            return null;
        }
        foreach ((array) $this->settings->get('trusted_networks') as $suffix) {
            $suffix = strtolower(ltrim(trim((string) $suffix), '.'));
            if ($suffix !== '' && ($host === $suffix || str_ends_with($host, '.'.$suffix))) {
                // Only trust the name if it points back to the same address, so nobody can fake it.
                return in_array($ip, (array) @gethostbynamel($host), true) ? $suffix : null;
            }
        }

        return null;
    }

    /** Published ranges of mail services that fetch mail for people (Outlook.com / Microsoft 365, Gmail's "check mail from other accounts"). */
    private const SERVICE_RANGES = [
        'outlook.com' => ['40.92.0.0/15', '40.96.0.0/13', '40.104.0.0/15', '40.107.0.0/16', '52.96.0.0/14', '52.100.0.0/14', '104.47.0.0/17', '132.245.0.0/16', '13.107.6.152/31', '13.107.18.10/31', '13.107.128.0/22', '23.103.160.0/20', '150.171.32.0/22', '2603:1000::/24'],
        'google.com' => ['209.85.128.0/17', '66.249.80.0/20', '72.14.192.0/18', '74.125.0.0/16', '108.177.8.0/21', '173.194.0.0/16', '64.233.160.0/19', '35.190.247.0/24', '2607:f8b0::/32'],
    ];

    private function inRange(string $ip, string $cidr): bool
    {
        [$subnet, $bits] = explode('/', $cidr);
        $ipBin = @inet_pton($ip);
        $subnetBin = @inet_pton($subnet);
        if ($ipBin === false || $subnetBin === false || strlen($ipBin) !== strlen($subnetBin)) {
            return false;
        }
        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        if (strncmp($ipBin, $subnetBin, $bytes) !== 0) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($ipBin[$bytes]) & $mask) === (ord($subnetBin[$bytes]) & $mask);
    }

    private function reader(): ?Reader
    {
        if (! $this->opened) {
            $this->opened = true;
            // The first database that exists: current DB-IP city data, then the server's older GeoLite2 files.
            $path = collect(explode(',', (string) config('guard.paths.geoip')))->map(fn ($p) => trim($p))->first(fn ($p) => $p !== '' && is_readable($p));
            $this->reader = $path ? new Reader($path) : null;
        }

        return $this->reader;
    }
}
