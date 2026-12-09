<?php

namespace Tests\Feature;

use App\Guard\ActionRunner;
use App\Guard\MessageMover;
use App\Guard\SpamPrefs;
use App\Models\GuardAction;
use App\Models\Mailbox;
use App\Models\SenderRule;
use App\Models\User;
use App\Models\WatchedDomain;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PragmaRX\Google2FA\Google2FA;
use RuntimeException;
use Tests\TestCase;

/**
 * The screen's database login can write every row the root watcher reads. Rows changed by hand (a
 * hacked screen or a stolen database password) must not lead root out of the watched mail folders.
 */
class RootBoundaryTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_tampered_account_name_is_never_watched_or_acted_on(): void
    {
        WatchedDomain::create(['cpanel_user' => '../../etc', 'domain' => 'example-co.test', 'kind' => 'main', 'watched' => true, 'mail_here' => true]);
        $mailbox = Mailbox::create(['email' => 'ada@example-co.test', 'domain' => 'example-co.test', 'cpanel_user' => '../../etc']);
        GuardAction::request('lock', $mailbox);

        app(ActionRunner::class)->runPending();

        $this->assertSame('failed', GuardAction::query()->sole()->status);
        $this->assertSame([], $this->server->calls);
    }

    public function test_a_mailbox_name_leading_out_of_its_folder_is_refused(): void
    {
        $mailbox = new Mailbox(['email' => '../../../root@example-co.test', 'domain' => 'example-co.test', 'cpanel_user' => 'exampleco']);

        $this->expectException(RuntimeException::class);
        app(MessageMover::class)->maildir($mailbox);
    }

    public function test_spam_settings_are_written_as_the_account_and_a_rule_cannot_add_its_own_line(): void
    {
        $home = storage_path('framework/testing/root-boundary-'.uniqid());
        File::ensureDirectoryExists("{$home}/exampleco");
        config(['guard.paths.home' => $home, 'guard.accounts' => ['exampleco:example-co.test']]);
        SenderRule::create(['pattern' => '*@evil.test', 'kind' => 'block', 'source' => 'manual']);
        SenderRule::create(['pattern' => "x@y.test\nallow_user_rules 1", 'kind' => 'block', 'source' => 'manual']);

        app(SpamPrefs::class)->sync();

        $this->assertContains('write_as exampleco user_prefs', $this->server->calls);
        $prefs = (string) file_get_contents("{$home}/exampleco/.spamassassin/user_prefs");
        $this->assertStringContainsString('blacklist_from *@evil.test', $prefs);
        $this->assertStringNotContainsString('allow_user_rules', $prefs);
        File::deleteDirectory($home);
    }

    public function test_guessing_the_phone_code_stops_for_the_day_after_30_tries(): void
    {
        $user = User::factory()->create(['two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($user);

        for ($try = 1; $try <= 30; $try++) {
            if ($try % 6 === 1) {
                $this->travel(61)->seconds();
            }
            $this->post('/two-factor', ['code' => '000000'])->assertRedirect();
        }
        $this->travel(2)->hours();

        $this->post('/two-factor', ['code' => '000000'])->assertTooManyRequests();
    }
}
