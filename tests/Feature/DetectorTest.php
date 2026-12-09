<?php

namespace Tests\Feature;

use App\Guard\Detector;
use App\Guard\Settings;
use App\Models\Alert;
use App\Models\KnownCountry;
use App\Models\LoginEvent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DetectorTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function login(string $ip, bool $success = true, int $attempts = 1, string $email = 'ada.obi@example-co.test'): array
    {
        return ['kind' => 'login', 'email' => $email, 'service' => 'imap', 'success' => $success, 'ip' => $ip, 'attempts' => $attempts, 'at' => now()];
    }

    /** @return array<string, mixed> */
    private function sent(int $outside = 1): array
    {
        $recipients = array_map(fn ($i) => "person{$i}@example.com", range(1, $outside));

        return ['kind' => 'sent', 'email' => 'ada.obi@example-co.test', 'ip' => '102.90.1.1', 'via' => 'smtp', 'recipients' => $recipients, 'subject' => 'Hello', 'at' => now()];
    }

    public function test_mass_sending_raises_a_critical_alert_and_locks_the_account(): void
    {
        $mailbox = $this->mailbox();
        app(Settings::class)->save(['send_limit_per_hour' => 3]);

        foreach (range(1, 3) as $i) {
            app(Detector::class)->handle($this->sent());
        }

        $alert = Alert::query()->where('type', 'mass_sending')->sole();
        $this->assertSame('critical', $alert->severity);
        $this->assertSame('Account locked and logged out everywhere', $alert->action_taken);
        $this->assertTrue($mailbox->refresh()->locked_by_guard);
        $this->assertSame(['suspend_login ada.obi@example-co.test', 'suspend_outgoing ada.obi@example-co.test', 'kick ada.obi@example-co.test'], $this->server->calls);
    }

    public function test_with_automatic_locking_off_it_only_alerts(): void
    {
        $mailbox = $this->mailbox();
        app(Settings::class)->save(['send_limit_per_hour' => 2, 'auto_lock' => false]);

        app(Detector::class)->handle($this->sent());
        app(Detector::class)->handle($this->sent());

        $this->assertFalse($mailbox->refresh()->locked_by_guard);
        $this->assertSame([], $this->server->calls);
        $this->assertSame('Not locked: automatic locking is off', Alert::query()->sole()->action_taken);
    }

    public function test_a_first_login_from_abroad_warns_but_outlook_fetching_mail_does_not(): void
    {
        $this->mailbox();
        $this->places(['52.98.1.1' => ['country' => 'US', 'network' => 'outlook.com'], '45.1.1.1' => ['country' => 'RU', 'network' => null]]);

        app(Detector::class)->handle($this->login('52.98.1.1'));
        $this->assertSame(0, Alert::query()->count());

        app(Detector::class)->handle($this->login('45.1.1.1'));
        $alert = Alert::query()->sole();
        $this->assertSame(['warning', 'new_country', 'RU'], [$alert->severity, $alert->type, $alert->country]);
        $this->assertSame(1, KnownCountry::query()->where('country', 'RU')->value('logins'));
    }

    public function test_a_login_after_repeated_wrong_passwords_from_the_same_address_locks_the_account(): void
    {
        $mailbox = $this->mailbox();

        app(Detector::class)->handle($this->login('45.1.1.1', success: false, attempts: 4));
        app(Detector::class)->handle($this->login('45.1.1.1'));

        $this->assertSame('critical', Alert::query()->where('type', 'guessed_password')->sole()->severity);
        $this->assertTrue($mailbox->refresh()->locked_by_guard);
    }

    public function test_a_phone_with_the_old_password_after_a_recent_change_is_not_treated_as_a_guessed_password(): void
    {
        $mailbox = $this->mailbox('info', ['password_changed_on' => today()->subDay()]);

        app(Detector::class)->handle($this->login('102.90.0.35', success: false, attempts: 5, email: 'info@example-co.test'));
        app(Detector::class)->handle($this->login('102.90.0.35', email: 'info@example-co.test'));

        $this->assertSame(0, Alert::query()->where('type', 'guessed_password')->count());
        $this->assertFalse($mailbox->refresh()->locked_by_guard);
    }

    public function test_password_guessing_from_one_address_is_one_alert_counted_on_one_row(): void
    {
        $this->mailbox();
        app(Settings::class)->save(['failed_logins_per_ip' => 5]);

        foreach (range(1, 8) as $i) {
            app(Detector::class)->handle($this->login('5.164.26.191', success: false));
        }

        $this->assertSame(8, LoginEvent::query()->sole()->attempts);
        $alert = Alert::query()->where('type', 'password_guessing')->sole();
        $this->assertSame(4, $alert->details['repeats']);
    }

    public function test_country_blocking_locks_a_login_from_a_country_not_allowed_unless_the_person_is_exempt(): void
    {
        $ada = $this->mailbox();
        $traveller = $this->mailbox('bisi.ade', ['country_block_exempt' => true]);
        app(Settings::class)->save(['country_blocking_enabled' => true, 'allowed_countries' => ['NG']]);
        $this->places(['31.1.1.1' => ['country' => 'GB', 'network' => null]]);

        app(Detector::class)->handle($this->login('31.1.1.1'));
        app(Detector::class)->handle($this->login('31.1.1.1', email: 'bisi.ade@example-co.test'));

        $this->assertTrue($ada->refresh()->locked_by_guard);
        $this->assertFalse($traveller->refresh()->locked_by_guard);
        $this->assertSame(1, Alert::query()->where('type', 'blocked_country')->count());
    }
}
