<?php

namespace Tests\Feature;

use App\Filament\Resources\AlertResource\Pages\ListAlerts;
use App\Filament\Resources\LoginEventResource\Pages\ListLoginEvents;
use App\Filament\Widgets\CommandHeader;
use App\Filament\Widgets\Defences;
use App\Filament\Widgets\KeyNumbers;
use App\Filament\Widgets\TopThreats;
use App\Guard\Settings;
use App\Guard\Trends;
use App\Models\Alert;
use App\Models\BlockedIp;
use App\Models\GuardState;
use App\Models\HealthCheck;
use App\Models\IncomingMessage;
use App\Models\LoginEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create(['two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($user)->withSession(['two_factor_passed' => $user->id]);
        config(['guard.timezone' => 'Africa/Lagos']);
    }

    private function login(string $ip, string $country, int $attempts, bool $success = false, ?Carbon $at = null, string $email = 'ada.obi@example.test'): void
    {
        $at ??= now();
        LoginEvent::create(['email' => $email, 'service' => 'imap', 'success' => $success, 'ip' => $ip, 'country' => $country, 'attempts' => $attempts, 'first_seen_at' => $at, 'last_seen_at' => $at]);
    }

    public function test_hourly_trends_count_or_sum_each_hour_and_leave_out_older_rows(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 12:30:00', 'UTC'));
        $this->login('45.1.1.1', 'RU', 5, at: now()->subMinutes(10));
        $this->login('45.1.1.2', 'RU', 7, at: now()->subMinutes(20));
        $this->login('45.1.1.3', 'RU', 3, at: now()->subHours(2));
        $this->login('45.1.1.4', 'RU', 99, at: now()->subHours(30));

        $counts = app(Trends::class)->hourly(LoginEvent::query(), 'last_seen_at');
        $tries = app(Trends::class)->hourly(LoginEvent::query(), 'last_seen_at', sum: 'attempts');

        $this->assertCount(24, $counts['values']);
        $this->assertSame([1, 0, 2], array_slice($counts['values'], -3));
        $this->assertSame([3, 0, 12], array_slice($tries['values'], -3));
        $this->assertSame(15, array_sum($tries['values']), 'The attempt from 30 hours ago is outside the 24 hours.');
        $this->assertSame('1pm', end($tries['labels']), 'Hours are labelled in the company time zone (Lagos is UTC+1).');
    }

    public function test_daily_trends_put_late_evening_mail_on_the_company_day_not_the_utc_day(): void
    {
        $this->travelTo(Carbon::parse('2026-12-07 10:00:00', 'UTC'));
        // 23:30 UTC on 5 December is 00:30 on 6 December in Lagos.
        IncomingMessage::create(['ip' => '1.1.1.1', 'from_address' => 'a@x.test', 'status' => 'inbox', 'received_at' => Carbon::parse('2026-12-05 23:30:00', 'UTC')]);

        $days = app(Trends::class)->daily(IncomingMessage::query(), 'received_at', 3);

        $this->assertSame(['5 Dec', '6 Dec', '7 Dec'], $days['labels']);
        $this->assertSame([0, 1, 0], $days['values']);
    }

    public function test_the_header_says_all_clear_only_when_no_critical_or_warning_alert_is_open(): void
    {
        Livewire::test(CommandHeader::class)->assertSee('All clear')->assertSee('Your email is safe right now');

        Alert::create(['severity' => 'warning', 'type' => 'abroad_login', 'title' => 'Login from London', 'status' => 'open', 'dedupe_key' => 'w1']);
        Livewire::test(CommandHeader::class)->assertSee('1 thing to check')->assertDontSee('All clear');

        Alert::create(['severity' => 'critical', 'type' => 'account_takeover', 'title' => 'Account taken over', 'status' => 'open', 'dedupe_key' => 'c1']);
        Livewire::test(CommandHeader::class)->assertSee('1 critical alert')->assertSee('Something needs your attention now');
    }

    public function test_the_score_change_is_shown_only_against_an_earlier_day_and_says_which(): void
    {
        GuardState::write('score:history', [today()->toDateString() => 40]);
        Livewire::test(CommandHeader::class)->assertDontSee('in a week')->assertDontSee('since');

        GuardState::write('score:history', ['2026-12-03' => 40, today()->toDateString() => 60]);
        Livewire::test(CommandHeader::class)->assertSee('since 3 Dec')->assertDontSee('in a week');

        $days = collect(range(9, 0))->mapWithKeys(fn (int $back) => [today()->subDays($back)->toDateString() => 50])->all();
        GuardState::write('score:history', $days);
        Livewire::test(CommandHeader::class)->assertSee('in a week');
    }

    public function test_top_threats_add_up_each_address_and_say_which_are_blocked(): void
    {
        $this->login('45.1.1.1', 'RU', 10);
        $this->login('45.1.1.1', 'RU', 15, email: 'chidi@example.test');
        $this->login('218.92.0.31', 'CN', 4);
        $this->login('102.90.1.1', 'NG', 50, success: true);
        $this->login('5.5.5.5', 'IR', 80, at: now()->subDays(2));
        BlockedIp::create(['ip' => '45.1.1.1', 'country' => 'RU', 'reason' => 'wrong passwords', 'source' => 'auto', 'level' => 1, 'blocked_at' => now()]);

        $threats = Livewire::test(TopThreats::class)->viewData('threats');

        $this->assertSame(['45.1.1.1', '218.92.0.31'], array_column($threats, 'ip'), 'Successful logins and attempts older than a day are not threats.');
        $this->assertSame([25, 4], array_column($threats, 'tries'));
        $this->assertSame([2, 1], array_column($threats, 'accounts'));
        $this->assertSame([true, false], array_column($threats, 'blocked'));
    }

    public function test_defences_show_each_protection_as_on_or_off_from_settings(): void
    {
        app(Settings::class)->save(['auto_lock' => true, 'greylisting_enabled' => false]);

        $switches = collect(Livewire::test(Defences::class)->viewData('switches'))->pluck('on', 'label');

        $this->assertTrue($switches['Lock taken-over accounts']);
        $this->assertFalse($switches['Greylisting']);
    }

    public function test_defences_count_passing_health_checks_and_list_the_ones_that_are_not(): void
    {
        HealthCheck::create(['check' => 'SPF record', 'group' => 'Records', 'status' => 'ok', 'detail' => 'v=spf1 ...', 'checked_at' => now()]);
        HealthCheck::create(['check' => 'Disk space', 'group' => 'Server', 'status' => 'ok', 'detail' => '40 GB free', 'checked_at' => now()]);
        HealthCheck::create(['check' => 'DMARC record', 'group' => 'Records', 'status' => 'warn', 'detail' => 'Policy: none', 'checked_at' => now()]);

        Livewire::test(Defences::class)->assertSee('2 of 3 pass')->assertSee('DMARC record: Policy: none')->assertDontSee('Disk space');
    }

    public function test_logins_from_outside_the_home_countries_in_settings_are_counted_as_abroad(): void
    {
        app(Settings::class)->save(['home_countries' => ['GH']]);
        $this->login('41.1.1.1', 'GH', 1, success: true);
        $this->login('102.90.1.1', 'NG', 1, success: true, email: 'kofi@example.test');

        Livewire::test(KeyNumbers::class)->assertSee('1 from outside Ghana');
    }

    public function test_the_alert_tabs_show_one_severity_and_count_the_open_ones(): void
    {
        $critical = Alert::create(['severity' => 'critical', 'type' => 'account_takeover', 'title' => 'Taken over', 'status' => 'open', 'dedupe_key' => 'c1']);
        $warning = Alert::create(['severity' => 'warning', 'type' => 'abroad_login', 'title' => 'From London', 'status' => 'open', 'dedupe_key' => 'w1']);
        Alert::create(['severity' => 'critical', 'type' => 'account_takeover', 'title' => 'Old one', 'status' => 'resolved', 'dedupe_key' => 'c2']);

        $page = Livewire::test(ListAlerts::class)->set('activeTab', 'critical')
            ->assertCanSeeTableRecords([$critical])->assertCanNotSeeTableRecords([$warning]);
        $this->assertSame(1, $page->instance()->getTabs()['critical']->getBadge());
    }

    public function test_the_from_abroad_tab_follows_the_home_countries_in_settings(): void
    {
        app(Settings::class)->save(['home_countries' => ['GH']]);
        $this->login('41.1.1.1', 'GH', 1, success: true);
        $this->login('102.90.1.1', 'NG', 1, success: true, email: 'kofi@example.test');
        $this->login('45.1.1.1', 'RU', 9);
        [$ghana, $nigeria, $attacker] = LoginEvent::query()->orderBy('id')->get()->all();

        Livewire::test(ListLoginEvents::class)->set('activeTab', 'abroad')
            ->assertCanSeeTableRecords([$nigeria])->assertCanNotSeeTableRecords([$ghana, $attacker]);
    }

    public function test_every_page_shows_the_open_alerts_the_watcher_and_the_signed_in_role(): void
    {
        Alert::create(['severity' => 'critical', 'type' => 'account_takeover', 'title' => 'Taken over', 'status' => 'open', 'dedupe_key' => 'c1']);
        GuardState::write('runner:last_run', ['at' => now()->subMinutes(20)->toDateTimeString(), 'errors' => []]);

        $this->get('/settings')->assertOk()
            ->assertSee('1 critical alert')
            ->assertSee('Watcher stopped')
            ->assertSee(' / 100')
            ->assertSee(auth()->user()->roleName());

        GuardState::write('runner:last_run', ['at' => now()->toDateTimeString(), 'errors' => []]);
        $this->get('/settings')->assertDontSee('Watcher stopped');
    }
}
