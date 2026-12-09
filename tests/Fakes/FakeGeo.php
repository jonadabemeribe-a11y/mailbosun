<?php

namespace Tests\Fakes;

use App\Guard\Geo;
use App\Guard\Settings;

/** Answers countries and mail services from a fixed list instead of the GeoIP database and DNS. */
class FakeGeo extends Geo
{
    /** @param  array<string, array{country: ?string, network: ?string}>  $places */
    public function __construct(private array $places = [])
    {
        parent::__construct(app(Settings::class));
    }

    public function locate(string $ip): array
    {
        return $this->places[$ip] ?? ['country' => 'NG', 'network' => null];
    }

    public function country(string $ip): ?string
    {
        return $this->locate($ip)['country'];
    }

    public function place(string $ip): array
    {
        $place = $this->places[$ip] ?? [];

        return ['country' => $this->country($ip), 'city' => $place['city'] ?? null, 'latitude' => $place['latitude'] ?? null, 'longitude' => $place['longitude'] ?? null];
    }
}
