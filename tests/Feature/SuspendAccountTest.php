<?php

namespace Tests\Feature;

use App\Filament\Resources\MailboxResource\Pages\ListMailboxes;
use App\Guard\ActionRunner;
use App\Models\GuardAction;
use App\Models\Mailbox;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class SuspendAccountTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $user = User::factory()->create(['two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($user)->withSession(['two_factor_passed' => $user->id]);
    }

    public function test_stop_and_resume_receiving_for_one_account(): void
    {
        $mailbox = $this->mailbox('careers');

        Livewire::test(ListMailboxes::class)->callTableAction('stop_receiving', $mailbox);
        app(ActionRunner::class)->runPending();

        $this->assertTrue($mailbox->refresh()->incoming_suspended);
        $this->assertSame(['suspend_incoming careers@example-co.test'], $this->server->calls);

        Livewire::test(ListMailboxes::class)->callTableAction('resume_receiving', $mailbox);
        app(ActionRunner::class)->runPending();

        $this->assertFalse($mailbox->refresh()->incoming_suspended);
        $this->assertSame('unsuspend_incoming careers@example-co.test', end($this->server->calls));
    }

    public function test_several_accounts_can_be_suspended_completely_at_once(): void
    {
        $old = collect(['old.one', 'old.two'])->map(fn ($local) => $this->mailbox($local));
        $keep = $this->mailbox('still.working');

        Livewire::test(ListMailboxes::class)->callTableBulkAction('bulk_suspend_all', $old);
        app(ActionRunner::class)->runPending();

        foreach ($old as $mailbox) {
            $mailbox->refresh();
            $this->assertTrue($mailbox->login_suspended && $mailbox->outgoing_suspended && $mailbox->incoming_suspended);
        }
        $this->assertFalse($keep->refresh()->incoming_suspended);
        $this->assertSame(['done', 'done'], GuardAction::query()->pluck('status')->all());
        $this->assertContains('kick old.one@example-co.test', $this->server->calls);
    }

    public function test_restore_brings_a_suspended_account_fully_back_in_one_step(): void
    {
        $mailbox = $this->mailbox('old.one', ['login_suspended' => true, 'outgoing_suspended' => true, 'incoming_suspended' => true, 'locked_by_guard' => true]);

        Livewire::test(ListMailboxes::class)->callTableAction('restore', $mailbox);
        app(ActionRunner::class)->runPending();

        $mailbox->refresh();
        $this->assertFalse($mailbox->login_suspended || $mailbox->outgoing_suspended || $mailbox->incoming_suspended || $mailbox->locked_by_guard);
        $this->assertSame(['unsuspend_login old.one@example-co.test', 'unsuspend_outgoing old.one@example-co.test', 'unsuspend_incoming old.one@example-co.test'], $this->server->calls);
    }

    public function test_the_accounts_page_shows_who_is_not_receiving(): void
    {
        $this->mailbox('careers', ['incoming_suspended' => true]);
        $this->mailbox('ada.obi');

        Livewire::test(ListMailboxes::class)
            ->filterTable('incoming_suspended', true)
            ->assertCanSeeTableRecords(Mailbox::query()->where('email', 'careers@example-co.test')->get())
            ->assertCanNotSeeTableRecords(Mailbox::query()->where('email', 'ada.obi@example-co.test')->get());
    }
}
