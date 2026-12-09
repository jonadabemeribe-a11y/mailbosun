<?php

namespace Tests\Feature;

use App\Filament\Pages\Servers;
use App\Guard\Alerts;
use App\Guard\Hub;
use App\Guard\HubReport;
use App\Guard\Settings;
use App\Models\Alert;
use App\Models\GuardSetting;
use App\Models\GuardState;
use App\Models\HubServer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as SentRequest;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class HubTest extends TestCase
{
    use RefreshDatabase;

    private function signedIn(string $role = 'admin'): User
    {
        $user = User::factory()->create(['role' => $role, 'two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($user)->withSession(['two_factor_passed' => $user->id]);

        return $user;
    }

    /** @return array<string, mixed> what a server sends, with one open critical alert */
    private function report(int $alertId = 7, string $severity = 'critical'): array
    {
        return [...app(HubReport::class)->snapshot(), 'alerts' => ['critical' => 1, 'warnings' => 0, 'open' => [
            ['id' => $alertId, 'severity' => $severity, 'title' => 'ada.obi@example-co.test was logged into after 9 wrong passwords', 'at' => now()->toIso8601String()],
        ]]];
    }

    public function test_a_server_with_a_dashboard_set_sends_its_status_with_its_key_and_the_dashboard_accepts_it(): void
    {
        $this->mailbox();
        app(Alerts::class)->raise('critical', 'mass_sending', null, 'ada.obi@example-co.test sent 400 emails in an hour');
        [$server, $token] = HubServer::register('Example Co');
        GuardSetting::query()->create(['key' => 'hub_url', 'value' => 'https://hub.example.net']);
        GuardSetting::query()->create(['key' => 'hub_token', 'value' => $token]);
        Http::fake(['hub.example.net/*' => Http::response(['ok' => true])]);

        $this->assertTrue(app(HubReport::class)->send());

        $sent = null;
        Http::assertSent(function (SentRequest $request) use ($token, &$sent) {
            $sent = $request->data();

            return $request->url() === 'https://hub.example.net/hub/report' && $request->hasHeader('Authorization', "Bearer {$token}")
                && str_starts_with($request->header('User-Agent')[0] ?? '', 'MailBosun/');
        });
        $this->assertSame(['Example Co', 1, 'ada.obi@example-co.test sent 400 emails in an hour'], [$sent['company'], $sent['alerts']['critical'], $sent['alerts']['open'][0]['title']]);
        $this->assertTrue(GuardState::read('hub:last')['ok']);

        // The same report, as the dashboard receives it.
        $this->withToken($token)->postJson('/hub/report', $sent)->assertOk();
        $this->assertSame(1, $server->refresh()->report['alerts']['critical']);
    }

    public function test_without_a_dashboard_nothing_is_sent_and_a_refusal_is_shown_in_settings(): void
    {
        Http::fake(['*' => Http::response(['message' => 'Unknown key.'], 401)]);
        $this->assertNull(app(HubReport::class)->send());
        Http::assertNothingSent();

        GuardSetting::query()->create(['key' => 'hub_url', 'value' => 'https://hub.example.net']);
        GuardSetting::query()->create(['key' => 'hub_token', 'value' => 'mbh_withdrawn']);
        app(Settings::class)->fresh();
        $this->assertFalse(app(HubReport::class)->send());
        $this->assertStringContainsString('the key is wrong or was withdrawn', GuardState::read('hub:last')['result']);
    }

    public function test_the_dashboard_refuses_unknown_keys_and_malformed_reports(): void
    {
        [, $token] = HubServer::register('Example Co');

        $this->postJson('/hub/report', $this->report())->assertUnauthorized();
        $this->withToken('mbh_guess')->postJson('/hub/report', $this->report())->assertUnauthorized();
        $this->withToken($token)->postJson('/hub/report', [...$this->report(), 'url' => 'javascript:alert(1)'])->assertUnprocessable();
        $this->withToken($token)->postJson('/hub/report', [...$this->report(), 'grade' => 'Z'])->assertUnprocessable();
        $this->assertNull(HubServer::query()->sole()->reported_at);
    }

    public function test_a_new_critical_alert_on_a_server_raises_one_alert_on_the_dashboard(): void
    {
        [$server, $token] = HubServer::register('Example Co');

        $this->withToken($token)->postJson('/hub/report', $this->report(7))->assertOk();
        $this->withToken($token)->postJson('/hub/report', $this->report(7))->assertOk();
        $this->withToken($token)->postJson('/hub/report', $this->report(8, 'warning'))->assertOk();

        $alert = Alert::query()->where('type', 'hub_critical')->sole();
        $this->assertSame('Example Co: ada.obi@example-co.test was logged into after 9 wrong passwords', $alert->title);
        $this->assertSame($server->id, $alert->details['hub_server_id']);
    }

    public function test_a_silent_server_raises_one_critical_alert_that_closes_when_it_reports_again(): void
    {
        [$server, $token] = HubServer::register('Example Co');
        $this->withToken($token)->postJson('/hub/report', $this->report())->assertOk();
        $this->assertSame(0, app(Hub::class)->watch());

        $this->travel(20)->minutes();
        $this->assertSame(1, app(Hub::class)->watch());
        app(Hub::class)->watch();
        $offline = Alert::query()->where('type', 'hub_offline')->sole();
        $this->assertSame('critical', $offline->severity);
        $this->assertStringStartsWith('Example Co stopped reporting', $offline->title);

        $this->withToken($token)->postJson('/hub/report', $this->report())->assertOk();
        $this->assertSame('resolved', $offline->refresh()->status);
    }

    public function test_the_servers_page_shows_only_on_a_dashboard_and_only_admins_add_or_remove_servers(): void
    {
        $this->signedIn();
        $this->get(Servers::getUrl())->assertForbidden();

        config(['guard.hub' => true]);
        Livewire::test(Servers::class)->callAction('add', ['name' => 'Acme Ltd'])->assertNotified();
        $server = HubServer::query()->sole();
        $this->get(Servers::getUrl())->assertOk()->assertSee('Acme Ltd')->assertSee('Never reported');

        $this->signedIn('viewer');
        Livewire::test(Servers::class)->assertActionHidden('add')->call('remove', $server->id)->assertForbidden();
        $this->assertModelExists($server);

        $this->signedIn();
        Livewire::test(Servers::class)->call('remove', $server->id);
        $this->assertModelMissing($server);
    }

    public function test_a_new_key_stops_the_old_one_working(): void
    {
        config(['guard.hub' => true]);
        [$server, $old] = HubServer::register('Example Co');
        $this->signedIn();

        Livewire::test(Servers::class)->call('newKey', $server->id)->assertNotified();

        $this->withToken($old)->postJson('/hub/report', $this->report())->assertUnauthorized();
    }
}
