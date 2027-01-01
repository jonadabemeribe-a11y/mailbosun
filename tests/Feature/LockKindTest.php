<?php

namespace Tests\Feature;

use App\Filament\Resources\MailboxResource;
use App\Filament\Resources\MailboxResource\Pages\ListMailboxes;
use App\Guard\Locker;
use App\Guard\SecurityScore;
use App\Guard\Settings;
use App\Models\GuardState;
use App\Models\Mailbox;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/** An expired password is routine; a break-in deserves attention. */
class LockKindTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{0: ?string, 1: string, 2: string}> */
    public static function reasons(): array
    {
        return [
            'expired' => [Mailbox::PASSWORD_EXPIRED, 'password', 'Waiting for a new password'],
            'by hand' => ['Locked from the screen', 'person', 'Locked by hand'],
            'guessed' => ['Password guessed after repeated failures', 'break_in', 'Locked: possible break-in'],
            'country' => ['Login from a country that is not allowed', 'break_in', 'Locked: possible break-in'],
            'disowned' => ['ada.obi@example-co.test said a sign-in from Peru was not them', 'break_in', 'Locked: possible break-in'],
            'unknown' => [null, 'break_in', 'Locked: possible break-in'],
        ];
    }

    #[DataProvider('reasons')]
    public function test_each_reason_gets_its_kind_in_the_label_and_in_searches(?string $reason, string $kind, string $label): void
    {
        $mailbox = $this->locked('ada.obi', $reason);

        $this->assertSame($label, MailboxResource::status($mailbox));
        foreach (['password', 'person', 'break_in'] as $each) {
            $this->assertSame($each === $kind ? 1 : 0, Mailbox::query()->lockedFor($each)->count(), $each);
        }
    }

    public function test_the_score_treats_expired_passwords_lightly_and_break_ins_seriously(): void
    {
        GuardState::write('runner:last_run', ['at' => now()->toDateTimeString(), 'errors' => []]);
        app(Settings::class)->save(['rotation_enabled' => true]);
        foreach (range(1, 12) as $n) {
            $this->locked("expired{$n}", Mailbox::PASSWORD_EXPIRED);
        }
        $this->locked('by.hand', 'Locked from the screen');
        $this->locked('finished', 'Mass sending', ['incoming_suspended' => true]);
        $this->assertSame(97, app(SecurityScore::class)->calculate()['score']);

        $this->locked('hacked', 'Password guessed after repeated failures');

        $result = app(SecurityScore::class)->calculate();
        $this->assertSame(92, $result['score']);
        $this->assertSame('1 account locked after a possible break-in', $result['items'][0]['problem']);
    }

    public function test_a_break_in_on_an_account_locked_for_its_password_is_raised_to_a_break_in_but_never_the_reverse(): void
    {
        $mailbox = $this->locked('ada.obi', Mailbox::PASSWORD_EXPIRED);

        app(Locker::class)->lock($mailbox, 'Mass sending');
        app(Locker::class)->lock($mailbox, Mailbox::PASSWORD_EXPIRED, automatic: false);

        $this->assertSame('Mass sending', $mailbox->refresh()->locked_reason);
    }

    public function test_the_accounts_list_can_show_only_the_possible_break_ins(): void
    {
        $this->signedIn();
        $expired = $this->locked('expired', Mailbox::PASSWORD_EXPIRED);
        $hacked = $this->locked('hacked', 'Mass sending');

        Livewire::test(ListMailboxes::class)->filterTable('lock_kind', 'break_in')
            ->assertCanSeeTableRecords([$hacked])->assertCanNotSeeTableRecords([$expired]);
    }

    /** @param  array<string, mixed>  $attributes */
    private function locked(string $local, ?string $reason, array $attributes = []): Mailbox
    {
        return $this->mailbox($local, ['login_suspended' => true, 'outgoing_suspended' => true, 'incoming_suspended' => false, 'locked_by_guard' => true, 'locked_at' => now()->subDay(), 'locked_reason' => $reason, ...$attributes]);
    }

    private function signedIn(): User
    {
        $user = User::factory()->create(['two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($user)->withSession(['two_factor_passed' => $user->id]);

        return $user;
    }
}
