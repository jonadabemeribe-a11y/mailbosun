<?php

namespace Tests\Feature;

use App\Filament\Resources\PhishingMessageResource\Pages\ListPhishingMessages;
use App\Guard\ActionRunner;
use App\Models\GuardAction;
use App\Models\PhishingMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/** "Move to Spam" on the Phishing list: only emails still in an Inbox are moved, once, and a second press changes nothing. */
class MoveToSpamTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_bulk_button_moves_inbox_emails_once_and_leaves_ones_already_in_spam_alone(): void
    {
        $root = storage_path('framework/testing/spam-'.uniqid());
        config(['guard.paths.home' => $root]);
        $user = User::factory()->create(['two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($user)->withSession(['two_factor_passed' => $user->id]);
        $info = $this->mailbox('info');
        $maildir = "{$root}/exampleco/mail/example-co.test/info";
        File::ensureDirectoryExists("{$maildir}/cur");
        File::ensureDirectoryExists("{$maildir}/.spam/cur");
        File::put("{$maildir}/cur/1.M1.server", 'x');
        File::put("{$maildir}/.spam/cur/2.M2.server", 'x');
        $inInbox = PhishingMessage::create(['mailbox_id' => $info->id, 'path' => "{$maildir}/cur/1.M1.server", 'message_key' => 'k1', 'subject' => 'Salary Increase approval !', 'score' => 90, 'reasons' => []]);
        $alreadyMoved = PhishingMessage::create(['mailbox_id' => $info->id, 'path' => "{$maildir}/.spam/cur/2.M2.server", 'message_key' => 'k2', 'subject' => 'Old one', 'score' => 90, 'reasons' => [], 'status' => 'moved_to_spam']);

        Livewire::test(ListPhishingMessages::class)->callTableBulkAction('bulk_spam', [$inInbox, $alreadyMoved]);
        $this->assertSame(1, GuardAction::query()->where('type', 'move_to_spam')->count());

        // The live watcher and the minute runner both look: the request is carried out once.
        app(ActionRunner::class)->runPending();
        app(ActionRunner::class)->runPending();
        $this->assertFileExists("{$maildir}/.spam/cur/1.M1.server");
        $this->assertSame('moved_to_spam', $inInbox->refresh()->status);
        $this->assertSame(['done'], GuardAction::query()->pluck('status')->all());

        // Pressed again for an email that is already in Spam: nothing is moved or learned twice.
        Livewire::test(ListPhishingMessages::class)->callTableBulkAction('bulk_spam', [$inInbox]);
        $this->assertSame(1, GuardAction::query()->count());
        GuardAction::request('move_to_spam', $info, ['phishing_message_id' => $inInbox->id]);
        app(ActionRunner::class)->runPending();
        $this->assertSame('Already in the Spam folder', GuardAction::query()->latest('id')->first()->result);

        File::deleteDirectory($root);
    }
}
