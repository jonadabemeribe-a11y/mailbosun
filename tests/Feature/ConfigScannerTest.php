<?php

namespace Tests\Feature;

use App\Guard\ConfigScanner;
use App\Models\Alert;
use App\Models\ConfigChange;
use App\Models\Mailbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ConfigScannerTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('framework/testing/server-'.uniqid());
        File::ensureDirectoryExists("{$this->root}/home/exampleco/etc/example-co.test");
        File::ensureDirectoryExists("{$this->root}/valiases");
        config(['guard.paths.home' => "{$this->root}/home", 'guard.paths.valiases' => "{$this->root}/valiases"]);
        $this->shadow(['ada.obi' => 20000, 'bisi.ade' => 20100]);
        $this->forwarders([]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    /**
     * Like cPanel's file, it can start with a comment line, which is not an account.
     *
     * @param  array<string, int>  $accounts  local part => days since 1970 of the last password change
     */
    private function shadow(array $accounts): void
    {
        File::put("{$this->root}/home/exampleco/etc/example-co.test/shadow", "# example-co.test TEST\n".collect($accounts)->map(fn ($days, $local) => "{$local}:\$6\$hash:{$days}::::::")->implode("\n")."\n");
    }

    /** @param  list<string>  $lines */
    private function forwarders(array $lines): void
    {
        File::put("{$this->root}/valiases/example-co.test", implode("\n", [...$lines, '*: ":fail: No Such User Here"'])."\n");
    }

    public function test_the_first_scan_learns_the_accounts_and_password_dates_without_alerts(): void
    {
        $this->server->mailboxes['exampleco'] = [['email' => 'bisi.ade@example-co.test', 'suspended_login' => true, 'suspended_outgoing' => false]];

        app(ConfigScanner::class)->scan();

        $this->assertSame(['ada.obi@example-co.test', 'bisi.ade@example-co.test'], Mailbox::query()->orderBy('email')->pluck('email')->all());
        $this->assertSame('2024-10-04', Mailbox::query()->where('email', 'ada.obi@example-co.test')->first()->password_changed_on->toDateString());
        $this->assertTrue(Mailbox::query()->where('email', 'bisi.ade@example-co.test')->first()->login_suspended);
        $this->assertSame(0, Alert::query()->count());
    }

    public function test_a_forwarder_to_an_outside_address_is_critical_but_one_inside_the_company_is_not(): void
    {
        app(ConfigScanner::class)->scan();
        $this->forwarders([
            'account@example-co.test: pyroll099@proton.me',
            'info@example-co.test: ada.obi@example-co.test',
            'sales@example-co.test: "|/usr/local/cpanel/bin/autorespond sales@example-co.test /home/exampleco/.autorespond"',
        ]);

        app(ConfigScanner::class)->scan();

        $alert = Alert::query()->sole();
        $this->assertSame(['critical', 'external_forwarder'], [$alert->severity, $alert->type]);
        $this->assertSame('pyroll099@proton.me', $alert->details['target']);
        $this->assertSame(2, ConfigChange::query()->where('kind', 'forwarder_added')->count());
    }

    public function test_a_new_password_unlocks_an_account_mailbosun_locked(): void
    {
        app(ConfigScanner::class)->scan();
        $ada = Mailbox::query()->where('email', 'ada.obi@example-co.test')->first();
        $ada->forceFill(['locked_by_guard' => true, 'login_suspended' => true, 'locked_reason' => 'Mass sending', 'locked_at' => now()->subHour()])->save();
        Alert::create(['severity' => 'critical', 'type' => 'mass_sending', 'mailbox_id' => $ada->id, 'title' => 'Mass sending']);
        $this->server->mailboxes['exampleco'] = [['email' => 'ada.obi@example-co.test', 'suspended_login' => true, 'suspended_outgoing' => true]];

        $this->shadow(['ada.obi' => (int) floor(now()->timestamp / 86400), 'bisi.ade' => 20100]);
        app(ConfigScanner::class)->scan();

        $this->assertFalse($ada->refresh()->locked_by_guard);
        $this->assertContains('unsuspend_login ada.obi@example-co.test', $this->server->calls);
        $this->assertSame('resolved', Alert::query()->where('type', 'mass_sending')->value('status'));
        $this->assertSame(1, ConfigChange::query()->where('kind', 'password_changed')->count());
    }

    public function test_a_new_account_is_reported_and_a_deleted_one_marked_removed(): void
    {
        app(ConfigScanner::class)->scan();

        $this->shadow(['ada.obi' => 20000, 'zz.new' => 20500]);
        app(ConfigScanner::class)->scan();

        $this->assertSame('mailbox_added', Alert::query()->sole()->type);
        $this->assertNotNull(Mailbox::query()->where('email', 'bisi.ade@example-co.test')->value('removed_at'));
    }

    public function test_webmail_reply_to_outside_the_company_is_reported(): void
    {
        app(ConfigScanner::class)->scan();
        $pdo = new \PDO('sqlite:'."{$this->root}/home/exampleco/etc/example-co.test/ada.obi.rcube.db");
        $pdo->exec('CREATE TABLE identities (identity_id integer primary key, del tinyint default 0, name text, email text, "reply-to" text, bcc text)');
        $pdo->exec("INSERT INTO identities (name, email, \"reply-to\", bcc) VALUES ('William Jarvis', 'ada.obi@example-co.test', 'wjarvisr11@gmail.com', '')");
        unset($pdo);

        app(ConfigScanner::class)->scan();

        $alert = Alert::query()->sole();
        $this->assertSame('outside_identity', $alert->type);
        $this->assertStringContainsString('wjarvisr11@gmail.com', $alert->title);
    }

    public function test_webmail_databases_are_copied_into_mailbosuns_own_scratch_folder_and_removed(): void
    {
        config(['guard.paths.scratch' => "{$this->root}/scratch"]);
        $pdo = new \PDO('sqlite:'."{$this->root}/home/exampleco/etc/example-co.test/ada.obi.rcube.db");
        $pdo->exec('CREATE TABLE identities (identity_id integer primary key, del tinyint default 0, name text, email text, "reply-to" text, bcc text)');
        unset($pdo);
        $inSharedTemp = fn () => glob(sys_get_temp_dir().'/mb-rcube*') ?: [];
        $before = $inSharedTemp();

        app(ConfigScanner::class)->scan();

        $this->assertDirectoryExists("{$this->root}/scratch");
        $this->assertSame([], glob("{$this->root}/scratch/*"));
        $this->assertSame($before, $inSharedTemp());
    }
}
