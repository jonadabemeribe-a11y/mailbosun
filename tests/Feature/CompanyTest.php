<?php

namespace Tests\Feature;

use App\Guard\Company;
use App\Guard\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_install_takes_its_home_country_and_map_point_from_the_time_zone(): void
    {
        config(['guard.timezone' => 'Africa/Accra', 'guard.company' => 'Kofi Ltd', 'guard.home_country' => '', 'guard.home' => ['name' => '', 'latitude' => null, 'longitude' => null]]);

        $this->assertSame('GH', Company::homeCountry());
        $this->assertSame(['GH'], app(Settings::class)->fresh()->get('home_countries'));
        $this->assertSame('Kofi Ltd, Accra', Company::homePoint()['name']);
        $this->assertEqualsWithDelta(5.55, Company::homePoint()['latitude'], 0.1);
    }

    public function test_the_home_country_and_map_point_set_at_install_win_over_the_time_zone(): void
    {
        config(['guard.timezone' => 'Africa/Lagos', 'guard.home_country' => 'gh', 'guard.home' => ['name' => 'Head office, Accra', 'latitude' => '5.6037', 'longitude' => '-0.187']]);

        $this->assertSame('GH', Company::homeCountry());
        $this->assertSame(['name' => 'Head office, Accra', 'latitude' => 5.6037, 'longitude' => -0.187], Company::homePoint());
    }

    public function test_a_time_zone_with_no_country_leaves_the_home_country_unset(): void
    {
        config(['guard.timezone' => 'UTC', 'guard.home_country' => '']);

        $this->assertNull(Company::homeCountry());
        $this->assertSame([], app(Settings::class)->fresh()->get('home_countries'));
    }

    public function test_home_countries_saved_in_settings_are_kept(): void
    {
        app(Settings::class)->save(['home_countries' => ['KE']]);

        $this->assertSame(['KE'], app(Settings::class)->fresh()->get('home_countries'));
    }
}
