<?php

namespace Tests\Feature;

use App\Guard\ActionRunner;
use App\Guard\MailMapData;
use App\Models\BlockedIp;
use App\Models\GuardAction;
use App\Models\IncomingMessage;
use App\Models\LoginEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class AttackerCardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create(['two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($user)->withSession(['two_factor_passed' => $user->id]);
        $this->places(['45.1.1.1' => ['country' => 'RU', 'network' => null, 'city' => 'Moscow', 'latitude' => 55.76, 'longitude' => 37.62]]);
    }

    private function guess(string $email, int $tries): void
    {
        LoginEvent::create(['email' => $email, 'service' => 'imap', 'success' => false, 'ip' => '45.1.1.1', 'country' => 'RU', 'attempts' => $tries, 'first_seen_at' => now(), 'last_seen_at' => now()]);
    }

    public function test_the_card_says_what_the_address_did_and_attacks_on_the_map_open_it(): void
    {
        $this->guess('info@example-co.test', 9);
        $this->guess('ada.obi@example-co.test', 3);
        IncomingMessage::create(['ip' => '45.1.1.1', 'from_address' => 'x@bad.example', 'status' => 'rejected', 'received_at' => now()]);

        $this->getJson(route('map.attacker', ['ip' => '45.1.1.1']))->assertOk()->assertJson([
            'ip' => '45.1.1.1', 'place' => 'Moscow, Russia', 'wrongPasswords' => 12, 'accountsTried' => 2, 'refused' => 1,
            'accounts' => [['email' => 'info@example-co.test', 'tries' => 9]], 'blocked' => null, 'protected' => false, 'canAct' => true,
        ]);
        $this->getJson(route('map.attacker', ['ip' => '10.0.0.1']))->assertStatus(422);

        $threat = app(MailMapData::class)->threatsBetween(now()->subHour(), now()->addMinute(), 10)->first();
        $this->assertSame('45.1.1.1', $threat['attacker']);
    }

    public function test_block_for_24_hours_from_the_card_is_carried_out_by_the_watcher_and_can_be_undone(): void
    {
        $this->guess('info@example-co.test', 9);

        $this->postJson(route('map.attacker.block'), ['ip' => '45.1.1.1', 'for' => 'day'])->assertOk()->assertJsonPath('ok', true);
        $this->assertSame(['ip' => '45.1.1.1', 'for' => 'day'], GuardAction::query()->sole()->payload);

        app(ActionRunner::class)->runPending();
        $block = BlockedIp::query()->active()->sole();
        $this->assertTrue($block->expires_at->between(now()->addHours(23), now()->addHours(25)));
        $this->assertSame('Blocked in the firewall for 24 hours', GuardAction::query()->sole()->result);
        $this->assertContains('block_ip 45.1.1.1', $this->server->calls);

        $this->postJson(route('map.attacker.unblock'), ['ip' => '45.1.1.1'])->assertOk();
        app(ActionRunner::class)->runPending();
        $this->assertSame(0, BlockedIp::query()->active()->count());
    }

    public function test_an_address_staff_log_in_from_is_never_blocked(): void
    {
        LoginEvent::create(['email' => 'ada.obi@example-co.test', 'service' => 'imap', 'success' => true, 'ip' => '45.1.1.1', 'country' => 'RU', 'attempts' => 1, 'first_seen_at' => now(), 'last_seen_at' => now()]);

        $this->getJson(route('map.attacker', ['ip' => '45.1.1.1']))->assertJsonPath('protected', true)->assertJsonPath('gotIn', ['ada.obi@example-co.test']);
        $this->postJson(route('map.attacker.block'), ['ip' => '45.1.1.1', 'for' => 'forever']);
        app(ActionRunner::class)->runPending();

        $this->assertSame('failed', GuardAction::query()->sole()->status);
        $this->assertSame(0, BlockedIp::query()->count());
    }
}
