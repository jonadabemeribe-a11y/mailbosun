<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings as SettingsPage;
use App\Filament\Resources\AlertResource\Pages\ListAlerts;
use App\Filament\Resources\MailboxResource\Pages\ListMailboxes;
use App\Filament\Resources\SentMessageResource\Pages\ListSentMessages;
use App\Filament\Widgets\KeyNumbers;
use App\Guard\ActionRunner;
use App\Guard\Settings;
use App\Models\Alert;
use App\Models\GuardAction;
use App\Models\Mailbox;
use App\Models\SentMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class ScreenTest extends TestCase
{
    use RefreshDatabase;

    private function signedIn(): User
    {
        $user = User::factory()->create(['two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($user)->withSession(['two_factor_passed' => $user->id]);

        return $user;
    }

    public function test_the_screen_needs_a_login_and_then_the_authenticator_code(): void
    {
        $this->get('/')->assertRedirect('/login');

        $user = User::factory()->create();
        $this->actingAs($user)->get('/')->assertRedirect(route('two-factor.setup'));

        $user->forceFill(['two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($user)->get('/')->assertRedirect(route('two-factor.challenge'));
        $this->post(route('two-factor.challenge'), ['code' => '000000'])->assertSessionHasErrors('code');

        $code = app(Google2FA::class)->getCurrentOtp($user->two_factor_secret);
        $this->post(route('two-factor.challenge'), ['code' => $code])->assertRedirect('/');
        $this->get('/')->assertOk()->assertSee('Example Co MailBosun');
    }

    public function test_nobody_gets_in_without_setting_up_the_phone_code(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/')->assertRedirect(route('two-factor.setup'));
        $this->get(route('two-factor.setup'))->assertOk()->assertDontSee('Set up later');
        $this->post('/two-factor/later')->assertNotFound();
        $this->get('/alerts')->assertRedirect(route('two-factor.setup'));
        $this->get(route('map.attacker', ['ip' => '45.1.1.1']))->assertRedirect(route('two-factor.setup'));
    }

    public function test_the_set_password_link_works_once(): void
    {
        $user = User::factory()->create();
        $link = URL::temporarySignedRoute('password.set', now()->addDay(), ['user' => $user->id, 'v' => $user->passwordVersion()]);

        $this->get($link)->assertOk();
        $this->post($link, ['password' => 'a long new passphrase', 'password_confirmation' => 'a long new passphrase'])->assertRedirect('/login');
        $this->get($link)->assertForbidden();
    }

    public function test_every_page_opens(): void
    {
        $this->signedIn();
        $mailbox = $this->mailbox();

        foreach (['/', '/alerts', '/mailboxes', "/mailboxes/{$mailbox->id}", "/mailboxes/{$mailbox->id}/edit", '/login-events', '/incoming-messages', '/sent-messages', '/phishing-messages', '/config-changes', '/guard-actions', '/settings'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_the_lists_the_status_cards_open_are_really_filtered(): void
    {
        $this->signedIn();
        $old = $this->mailbox('old.password', ['password_changed_on' => today()->subDays(90)]);
        $fresh = $this->mailbox('new.password', ['password_changed_on' => today()->subDays(5)]);
        $today = SentMessage::create(['email' => $fresh->email, 'via' => 'smtp', 'recipients' => 1, 'external_recipients' => 1, 'sent_at' => now()->subHour()]);
        $lastWeek = SentMessage::create(['email' => $fresh->email, 'via' => 'smtp', 'recipients' => 1, 'external_recipients' => 0, 'sent_at' => now()->subWeek()]);

        Livewire::test(ListMailboxes::class)->filterTable('old_password')
            ->assertCanSeeTableRecords([$old])->assertCanNotSeeTableRecords([$fresh]);
        Livewire::test(ListSentMessages::class)->filterTable('today')
            ->assertCanSeeTableRecords([$today])->assertCanNotSeeTableRecords([$lastWeek]);
    }

    public function test_the_status_cards_count_every_account_including_ones_locked_before_mailbosun_and_link_to_their_lists(): void
    {
        $this->signedIn();
        $this->mailbox('active.one');
        $this->mailbox('old.hack', ['login_suspended' => true]);
        $this->mailbox('guarded', ['login_suspended' => true, 'locked_by_guard' => true, 'locked_reason' => 'Mass sending']);
        $this->mailbox('expired', ['login_suspended' => true, 'locked_by_guard' => true, 'locked_reason' => Mailbox::PASSWORD_EXPIRED]);

        Livewire::test(KeyNumbers::class)
            ->assertSee('1 active · 3 locked')
            ->assertSee('1 locked after a possible break-in')
            ->assertSee('1 waiting for a new password')
            ->assertSeeHtml('/mailboxes?tableFilters%5Block_kind%5D%5Bvalue%5D=break_in')
            ->assertSeeHtml('/sent-messages?tableFilters%5Btoday%5D%5BisActive%5D=1');
    }

    public function test_lock_on_an_alert_only_queues_the_request_and_the_runner_carries_it_out(): void
    {
        $user = $this->signedIn();
        $mailbox = $this->mailbox();
        $alert = Alert::create(['severity' => 'warning', 'type' => 'new_country', 'mailbox_id' => $mailbox->id, 'title' => 'New country']);

        Livewire::test(ListAlerts::class)->callTableAction('lock', $alert);

        $action = GuardAction::query()->sole();
        $this->assertSame(['lock', 'pending', $user->id], [$action->type, $action->status, $action->requested_by]);
        $this->assertSame([], $this->server->calls);

        app(ActionRunner::class)->runPending();
        $this->assertSame('done', $action->refresh()->status);
        $this->assertTrue($mailbox->refresh()->locked_by_guard);
    }

    public function test_the_runner_refuses_accounts_it_does_not_watch_and_bad_ip_addresses(): void
    {
        $this->signedIn();
        $stranger = Mailbox::create(['email' => 'x@other.com', 'domain' => 'other.com', 'cpanel_user' => 'other']);
        GuardAction::request('lock', $stranger);
        GuardAction::request('block_ip', null, ['ip' => '192.168.1.1']);

        app(ActionRunner::class)->runPending();

        $this->assertSame(['failed', 'failed'], GuardAction::query()->orderBy('id')->pluck('status')->all());
        $this->assertSame([], $this->server->calls);
    }

    public function test_settings_save_alert_emails_and_tidy_country_codes(): void
    {
        $this->signedIn();

        Livewire::test(SettingsPage::class)
            ->set('data.alert_emails', ['Owner@Example.net', 'ict@example-co.test'])
            ->set('data.home_countries', ['ng'])
            ->set('data.rotation_enabled', true)
            ->call('save')
            ->assertHasNoErrors();

        $settings = app(Settings::class)->fresh();
        $this->assertSame(['owner@example.net', 'ict@example-co.test'], $settings->get('alert_emails'));
        $this->assertSame(['NG'], $settings->get('home_countries'));
        $this->assertSame(today()->toDateString(), $settings->get('rotation_started_on'));

        Livewire::test(SettingsPage::class)->set('data.alert_emails', ['not-an-email'])->call('save')->assertHasErrors();
    }
}
