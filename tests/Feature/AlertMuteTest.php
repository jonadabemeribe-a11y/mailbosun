<?php

namespace Tests\Feature;

use App\Filament\Resources\AlertResource\Pages\ListAlerts;
use App\Guard\Alerts;
use App\Guard\Notifier;
use App\Models\Alert;
use App\Models\AlertMute;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/** "Don't alert me about this again": a muted alert is still recorded, but nobody is emailed or notified. */
class AlertMuteTest extends TestCase
{
    use RefreshDatabase;

    public function test_muting_from_the_alert_list_silences_that_kind_of_alert_for_that_account_only(): void
    {
        $user = User::factory()->create(['two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($user)->withSession(['two_factor_passed' => $user->id]);
        $info = $this->mailbox('info');
        $ada = $this->mailbox('ada.obi');
        $alerts = app(Alerts::class);
        $first = $alerts->raise('critical', 'brute_force', $info, 'Wrong passwords for info@');

        Livewire::test(ListAlerts::class)->callTableAction('mute', $first, ['scope' => 'mailbox', 'for' => '7', 'reason' => 'our own scanner']);

        $this->assertSame('muted', $first->refresh()->status);
        $mute = AlertMute::query()->sole();
        $this->assertSame([$info->id, null, 'our own scanner'], [$mute->mailbox_id, $mute->ip, $mute->reason]);
        $this->assertTrue($mute->until->isSameDay(now()->addDays(7)));

        $again = $alerts->raise('critical', 'brute_force', $info, 'Wrong passwords for info@ again');
        $other = $alerts->raise('critical', 'brute_force', $ada, 'Wrong passwords for ada.obi@');
        $this->assertSame(['muted', 'open'], [$again->status, $other->status]);
        $this->assertSame(1, $mute->refresh()->hits);

        // Only the alert that is not muted is emailed.
        app(Notifier::class)->sendCritical();
        // (the one muted from the list, after it was raised, is not emailed either)
        $this->assertNull($first->refresh()->notified_at);
        $this->assertNotNull($again->refresh()->notified_at);
        $this->assertCount(1, $this->server->mails);
        $this->assertStringContainsString('ada.obi@', $this->server->mails[0]['html']);
    }

    public function test_a_mute_ends_when_its_time_is_up_and_the_banner_never_shows_muted_alerts(): void
    {
        $user = User::factory()->create(['two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($user)->withSession(['two_factor_passed' => $user->id]);
        AlertMute::create(['type' => 'new_country', 'ip' => '91.12.4.7', 'until' => now()->addDay()]);
        $alerts = app(Alerts::class);
        $before = Alert::query()->max('id') ?? 0;

        $muted = $alerts->raise('warning', 'new_country', null, 'Login from Germany', ip: '91.12.4.7');
        $this->getJson(route('alerts.latest', ['after' => $before]))->assertOk()->assertJsonCount(0, 'alerts');

        $this->travel(2)->days();
        $this->assertSame('open', $alerts->raise('warning', 'new_country', null, 'Login from Germany again', ip: '91.12.4.7')->status);
        $this->assertSame('muted', $muted->status);
    }
}
