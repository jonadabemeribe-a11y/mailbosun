<?php

namespace Tests\Feature;

use App\Filament\Resources\MailboxResource\Pages\ListMailboxes;
use App\Guard\ActionRunner;
use App\Guard\Alerts;
use App\Guard\Locker;
use App\Guard\PasswordRule;
use App\Guard\Settings;
use App\Models\ConfigChange;
use App\Models\GuardAction;
use App\Models\Mailbox;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class KeepUnlockedTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create(['two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($user)->withSession(['two_factor_passed' => $user->id]);
    }

    public function test_an_account_unlocked_for_always_is_not_locked_again_by_mailbosun_but_the_alert_still_comes(): void
    {
        $mailbox = $this->lockedMailbox();

        $this->unlock($mailbox, 'forever');
        $this->assertFalse($mailbox->refresh()->locked_by_guard);
        $this->assertTrue($mailbox->keep_unlocked_forever);

        $alert = app(Alerts::class)->raise('critical', 'guessed_password', $mailbox, 'Guessed', []);
        $this->assertFalse(app(Locker::class)->lock($mailbox, 'Password guessed after repeated failures', $alert));

        $this->assertFalse($mailbox->refresh()->locked_by_guard);
        $this->assertStringStartsWith('Not locked: a person unlocked this account', $alert->refresh()->action_taken);
    }

    public function test_an_account_kept_unlocked_for_a_day_is_left_alone_by_the_password_rule_until_the_day_ends(): void
    {
        app(Settings::class)->save(['rotation_enabled' => true, 'rotation_started_on' => today()->subYear()->toDateString(), 'rotation_days' => 60]);
        $mailbox = $this->lockedMailbox(['password_changed_on' => today()->subDays(90)]);

        $this->unlock($mailbox, 'day');
        $this->assertSame(['reminded' => 0, 'locked' => 0], app(PasswordRule::class)->apply());
        $this->assertFalse($mailbox->refresh()->locked_by_guard);

        $this->travel(25)->hours();
        $this->assertSame(['reminded' => 0, 'locked' => 1], app(PasswordRule::class)->apply());
        $this->assertTrue($mailbox->refresh()->locked_by_guard);
    }

    public function test_locking_on_the_screen_ends_keep_unlocked(): void
    {
        $mailbox = $this->mailbox('ada.obi', ['keep_unlocked_forever' => true]);

        Livewire::test(ListMailboxes::class)->callTableAction('lock', $mailbox);
        app(ActionRunner::class)->runPending();

        $mailbox->refresh();
        $this->assertTrue($mailbox->locked_by_guard);
        $this->assertFalse($mailbox->keptUnlocked());
    }

    public function test_changing_the_password_sets_it_unlocks_logs_out_and_does_not_keep_the_password(): void
    {
        $mailbox = $this->lockedMailbox(['password_changed_on' => today()->subDays(90)]);

        Livewire::test(ListMailboxes::class)
            ->callTableAction('change_password', $mailbox, ['password' => 'Kx7m-Pq2r-Ns9w', 'kick' => true])
            ->assertHasNoTableActionErrors();
        app(ActionRunner::class)->runPending();

        $mailbox->refresh();
        $this->assertSame('Kx7m-Pq2r-Ns9w', $this->server->passwords['ada.obi@example-co.test']);
        $this->assertFalse($mailbox->locked_by_guard);
        $this->assertSame(today()->toDateString(), $mailbox->password_changed_on->toDateString());
        $this->assertContains('kick ada.obi@example-co.test', $this->server->calls);
        $this->assertSame(1, ConfigChange::query()->where('kind', 'password_changed')->count());

        $action = GuardAction::query()->where('type', 'change_password')->sole();
        $this->assertSame('done', $action->status);
        $this->assertStringNotContainsString('Kx7m', json_encode($action->payload).$action->result);
    }

    public function test_a_weak_password_is_refused_before_anything_is_sent(): void
    {
        $mailbox = $this->mailbox();

        Livewire::test(ListMailboxes::class)
            ->callTableAction('change_password', $mailbox, ['password' => 'short1'])
            ->assertHasTableActionErrors(['password']);
        Livewire::test(ListMailboxes::class)
            ->callTableAction('change_password', $mailbox, ['password' => 'ada.obi2026-secure'])
            ->assertHasTableActionErrors(['password']);

        $this->assertSame(0, GuardAction::query()->count());
    }

    /** @param  array<string, mixed>  $attributes */
    private function lockedMailbox(array $attributes = []): Mailbox
    {
        return $this->mailbox('ada.obi', ['login_suspended' => true, 'outgoing_suspended' => true, 'locked_by_guard' => true, 'locked_at' => now()->subHour(), 'locked_reason' => 'Password guessed after repeated failures', ...$attributes]);
    }

    private function unlock(Mailbox $mailbox, string $keep): void
    {
        Livewire::test(ListMailboxes::class)->callTableAction('unlock', $mailbox, ['keep' => $keep])->assertHasNoTableActionErrors();
        app(ActionRunner::class)->runPending();
    }
}
