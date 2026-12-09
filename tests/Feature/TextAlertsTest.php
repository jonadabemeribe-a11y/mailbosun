<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings as SettingsPage;
use App\Guard\Notifier;
use App\Guard\Settings;
use App\Guard\Sms;
use App\Models\Alert;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TextAlertsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['v3.api.termii.com/*' => Http::response(['message_id' => '3017', 'message' => 'Successfully Sent', 'balance' => 99])]);
        app(Settings::class)->save([
            'sms_enabled' => true, 'sms_numbers' => ['2348031234567'], 'termii_api_key' => 'TLtestkey', 'termii_sender_id' => 'ExampleCo', 'sms_per_hour' => 10,
        ]);
    }

    private function alert(string $severity = 'critical', string $title = 'ada.obi@ sent 140 emails'): Alert
    {
        return Alert::create(['severity' => $severity, 'type' => 'mass_sending', 'title' => $title, 'status' => 'open']);
    }

    public function test_a_critical_alert_is_texted_once_through_termii(): void
    {
        $this->alert();

        $this->assertSame(1, app(Notifier::class)->textNew());
        $this->assertSame(0, app(Notifier::class)->textNew(), 'never texted twice');

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->url() === 'https://v3.api.termii.com/api/sms/send'
            && $request['to'] === '2348031234567' && $request['from'] === 'ExampleCo' && $request['channel'] === 'dnd'
            && $request['sms'] === 'Example Co MailBosun: ada.obi@ sent 140 emails');
    }

    public function test_warnings_only_when_chosen_and_never_more_than_the_hourly_limit(): void
    {
        $this->alert('warning');
        $this->assertSame(0, app(Notifier::class)->textNew());

        app(Settings::class)->save(['sms_per_hour' => 1]);
        $this->alert();
        app(Notifier::class)->textNew();
        $this->alert('critical', 'Another one');
        $this->assertSame(0, app(Notifier::class)->textNew());

        Http::assertSentCount(1);
        $this->assertSame(0, Alert::query()->where('severity', 'critical')->whereNull('texted_at')->count(), 'the rest are not texted later in a burst');
    }

    public function test_nothing_is_sent_when_switched_off_and_numbers_are_tidied(): void
    {
        app(Settings::class)->save(['sms_enabled' => false]);
        $this->alert();
        $this->assertSame(0, app(Notifier::class)->textNew());
        Http::assertNothingSent();

        $this->assertSame('2348031234567', Sms::normalise('0803 123 4567'));
        $this->assertSame('2348031234567', Sms::normalise('+234 803-123-4567'));
        $this->assertNull(Sms::normalise('12345'));
    }

    public function test_the_settings_page_never_shows_the_key_and_keeps_it_when_left_blank(): void
    {
        $user = User::factory()->create(['two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($user)->withSession(['two_factor_passed' => $user->id]);

        Livewire::test(SettingsPage::class)
            ->assertSet('data.termii_api_key', '')
            ->assertDontSeeHtml('TLtestkey')
            ->set('data.sms_numbers', ['0805 555 1234'])
            ->call('save')
            ->assertHasNoErrors();

        $settings = app(Settings::class)->fresh();
        $this->assertSame('TLtestkey', $settings->get('termii_api_key'));
        $this->assertSame(['2348055551234'], $settings->get('sms_numbers'));
    }
}
