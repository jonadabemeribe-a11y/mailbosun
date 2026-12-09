<?php

namespace Tests\Feature;

use App\Filament\Resources\MailboxResource\Pages\ListMailboxes;
use App\Guard\UnusedAccounts;
use App\Models\Alert;
use App\Models\Mailbox;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class UnusedAccountsTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('framework/testing/unused-'.uniqid());
        config(['guard.paths.home' => $this->root]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_an_account_with_months_of_unopened_mail_and_no_login_is_unused_and_reported_once_a_week(): void
    {
        $this->mailbox('old.staff');
        $this->unopened('old.staff', [400, 200, 3]);
        $this->mailbox('busy.staff');
        $this->unopened('busy.staff', [2]);
        $this->mailbox('reads.on.phone', ['last_login_at' => now()->subDay()]);
        $this->unopened('reads.on.phone', [300]);
        $this->mailbox('already.locked', ['login_suspended' => true]);
        $this->unopened('already.locked', [900]);

        $this->assertSame(1, app(UnusedAccounts::class)->scan());
        app(UnusedAccounts::class)->scan();

        $old = Mailbox::query()->where('email', 'old.staff@example-co.test')->sole();
        $this->assertSame(3, $old->unread_count);
        $this->assertTrue($old->oldest_unread_at->isSameDay(now()->subDays(400)));
        $this->assertNull(Mailbox::query()->where('email', 'already.locked@example-co.test')->sole()->unread_count);

        $alert = Alert::query()->sole();
        $this->assertSame('info', $alert->severity);
        $this->assertStringStartsWith('1 email account looks unused', $alert->title);
        $this->assertStringStartsWith('old.staff@example-co.test: 3 unopened since', $alert->details['accounts'][0]);
    }

    public function test_the_accounts_list_filters_to_the_unused_ones(): void
    {
        $user = User::factory()->create(['two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($user)->withSession(['two_factor_passed' => $user->id]);
        $old = $this->mailbox('old.staff', ['unread_count' => 3, 'oldest_unread_at' => now()->subDays(400)]);
        $busy = $this->mailbox('busy.staff', ['unread_count' => 1, 'oldest_unread_at' => now()->subDay()]);

        Livewire::test(ListMailboxes::class)
            ->filterTable('unused')
            ->assertCanSeeTableRecords([$old])
            ->assertCanNotSeeTableRecords([$busy])
            ->assertSee('3 since');
    }

    /** @param  list<int>  $daysAgo */
    private function unopened(string $local, array $daysAgo): void
    {
        $dir = "{$this->root}/exampleco/mail/example-co.test/{$local}/new";
        File::ensureDirectoryExists($dir);
        foreach ($daysAgo as $i => $days) {
            File::put("{$dir}/{$i}.M{$i}.server", 'x');
            touch("{$dir}/{$i}.M{$i}.server", now()->subDays($days)->timestamp);
        }
    }
}
