<?php

namespace Tests\Feature;

use App\Guard\PasswordRule;
use App\Guard\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PasswordRuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_nothing_happens_while_the_rule_is_switched_off(): void
    {
        $this->mailbox('ada.obi', ['password_changed_on' => today()->subYears(2)]);

        $this->assertSame(['reminded' => 0, 'locked' => 0], app(PasswordRule::class)->apply());
        $this->assertSame([], $this->server->mails);
    }

    public function test_reminds_in_the_last_week_and_locks_at_the_deadline_leaving_shared_and_old_locked_accounts_alone(): void
    {
        app(Settings::class)->save(['rotation_enabled' => true, 'rotation_started_on' => today()->subDays(30)->toDateString(), 'rotation_grace_days' => 14, 'rotation_days' => 60]);
        $due = $this->mailbox('due.soon', ['password_changed_on' => today()->subDays(57)]);
        $overdue = $this->mailbox('over.due', ['password_changed_on' => today()->subDays(61)]);
        $this->mailbox('info', ['is_shared' => true, 'password_changed_on' => today()->subYears(3)]);
        $this->mailbox('old.hack', ['login_suspended' => true, 'password_changed_on' => today()->subYears(3)]);

        $this->assertSame(['reminded' => 1, 'locked' => 1], app(PasswordRule::class)->apply());

        $this->assertSame('due.soon@example-co.test', $this->server->mails[0]['to']);
        // The reminder carries what lets staff tell it from a phishing copy: the sender, their last change, no links.
        $this->assertStringContainsString(config('guard.from_address'), $this->server->mails[0]['html']);
        $this->assertStringContainsString(today()->subDays(57)->format('j F Y'), $this->server->mails[0]['html']);
        $this->assertStringNotContainsString('<a ', $this->server->mails[0]['html']);
        $this->assertTrue($overdue->refresh()->locked_by_guard);
        $this->assertSame('Password expired (not changed in time)', $overdue->locked_reason);

        // A second pass the same day sends no second reminder.
        $this->assertSame(['reminded' => 0, 'locked' => 0], app(PasswordRule::class)->apply());
        $this->assertSame(today()->toDateString(), $due->refresh()->last_reminder_on->toDateString());
    }

    public function test_when_first_switched_on_everyone_gets_the_grace_period(): void
    {
        app(Settings::class)->save(['rotation_enabled' => true, 'rotation_grace_days' => 14]);
        $ancient = $this->mailbox('ancient', ['password_changed_on' => today()->subYears(5)]);

        $this->assertSame(['reminded' => 0, 'locked' => 0], app(PasswordRule::class)->apply());
        $this->assertSame(today()->addDays(14)->toDateString(), $ancient->passwordDeadline()->toDateString());
    }
}
