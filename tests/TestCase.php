<?php

namespace Tests;

use App\Guard\AdminAddresses;
use App\Guard\Geo;
use App\Guard\Server;
use App\Models\Mailbox;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Tests\Fakes\FakeGeo;
use Tests\Fakes\FakeServer;

abstract class TestCase extends BaseTestCase
{
    protected FakeServer $server;

    protected function setUp(): void
    {
        parent::setUp();
        // Tests never reach the internet.
        Http::preventStrayRequests();
        config([
            'guard.accounts' => ['exampleco:example-co.test'],
            'guard.runner' => true,
            'guard.paths.blocked_countries' => storage_path('framework/testing/blocked_countries'),
            'guard.paths.country_ranges' => storage_path('framework/testing/country-ranges.csv'),
        ]);
        $this->server = new FakeServer;
        $this->app->instance(Server::class, $this->server);
        $this->places([]);
        // The real list reads this machine's SSH and cPanel logins; tests start with no administrator addresses.
        $this->app->instance(AdminAddresses::class, new class extends AdminAddresses
        {
            public function all(): array
            {
                return [];
            }
        });
    }

    /** @param  array<string, array{country: ?string, network: ?string}>  $places */
    protected function places(array $places): void
    {
        $this->app->instance(Geo::class, new FakeGeo($places));
    }

    /** @param  array<string, mixed>  $attributes */
    protected function mailbox(string $local = 'ada.obi', array $attributes = []): Mailbox
    {
        return Mailbox::create([
            'email' => "{$local}@example-co.test",
            'domain' => 'example-co.test',
            'cpanel_user' => 'exampleco',
            'password_changed_on' => today()->subDays(10),
            ...$attributes,
        ]);
    }
}
