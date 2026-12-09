<?php

namespace Tests\Feature;

use App\Guard\Detector;
use App\Models\Alert;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class ImpossibleTravelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->places([
            '102.90.1.1' => ['country' => 'NG', 'network' => null, 'city' => 'Lagos', 'latitude' => 6.45, 'longitude' => 3.39],
            '102.91.1.1' => ['country' => 'NG', 'network' => null, 'city' => 'Abuja', 'latitude' => 9.06, 'longitude' => 7.49],
            '81.2.69.1' => ['country' => 'GB', 'network' => null, 'city' => 'London', 'latitude' => 51.51, 'longitude' => -0.13],
            // A typical false alarm: one dual-SIM phone, one network placed in Maiduguri, the other in Port Harcourt.
            '105.117.0.126' => ['country' => 'NG', 'network' => null, 'city' => 'Maiduguri', 'latitude' => 11.85, 'longitude' => 13.16],
            '102.90.0.130' => ['country' => 'NG', 'network' => null, 'city' => 'Port Harcourt', 'latitude' => 4.89, 'longitude' => 7.00],
        ]);
    }

    public function test_switching_between_nigerian_mobile_networks_is_not_impossible_travel(): void
    {
        $this->mailbox('kalu.james');
        $this->login('105.117.0.126', 6, 'kalu.james@example-co.test');
        $this->login('102.90.0.130', 0, 'kalu.james@example-co.test');

        $this->assertSame(0, Alert::query()->where('type', 'impossible_travel')->count(), '1,027 km inside one country is within the error of mobile network locations');
    }

    private function login(string $ip, int $minutesAgo = 0, string $email = 'ada.obi@example-co.test'): void
    {
        app(Detector::class)->handle(['kind' => 'login', 'email' => $email, 'service' => 'imap', 'success' => true, 'ip' => $ip, 'attempts' => 1, 'at' => now()->subMinutes($minutesAgo)]);
    }

    public function test_lagos_then_london_half_an_hour_later_is_impossible_travel_and_shows_on_its_map_page(): void
    {
        $this->mailbox();
        $this->login('102.90.1.1', 30);
        $this->login('81.2.69.1');

        $alert = Alert::query()->where('type', 'impossible_travel')->sole();
        $this->assertSame('warning', $alert->severity);
        $this->assertStringContainsString('Lagos, Nigeria and London, United Kingdom 30 minutes apart', $alert->title);
        $this->assertEqualsWithDelta(5000, $alert->details['km'], 100);
        $this->assertSame(0, Alert::query()->where('type', 'two_places')->count(), 'the stronger alert replaces "two places"');

        $user = User::factory()->create(['two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($user)->withSession(['two_factor_passed' => $user->id])
            ->get('/impossible-travel')->assertOk()->assertSee('ada.obi@example-co.test')->assertSee('London, United Kingdom');
    }

    public function test_a_journey_someone_could_make_or_a_short_hop_raises_nothing(): void
    {
        $this->mailbox();
        $this->mailbox('bola.ade');
        // Lagos to London in 10 hours: a flight.
        $this->login('102.90.1.1', 600);
        $this->login('81.2.69.1');
        // Lagos to Abuja in 5 minutes: too close to judge (an address's city is often a few hundred km out).
        $this->login('102.90.1.1', 5, 'bola.ade@example-co.test');
        $this->login('102.91.1.1', 0, 'bola.ade@example-co.test');

        $this->assertSame(0, Alert::query()->where('type', 'impossible_travel')->count());
    }
}
