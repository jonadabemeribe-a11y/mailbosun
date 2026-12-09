<?php

namespace Tests\Feature;

use App\Guard\Protections;
use App\Guard\Server;
use App\Guard\Settings;
use App\Guard\SpamPrefs;
use App\Models\BlockedIp;
use App\Models\SenderRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class InstallCommandsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_install_starts_watch_only_and_keeps_the_servers_greylisting_as_it_is(): void
    {
        $this->server->greylisting = true;

        $this->artisan('guard:setup')->assertSuccessful();

        $settings = app(Settings::class)->fresh();
        $this->assertFalse($settings->get('auto_lock'));
        $this->assertFalse($settings->get('auto_block_ips'));
        $this->assertFalse($settings->get('phishing_auto_block'));
        $this->assertFalse($settings->get('spam_digest_enabled'));
        $this->assertFalse($settings->get('manage_protections'));
        $this->assertTrue($settings->get('greylisting_enabled'));
    }

    public function test_setup_never_changes_an_install_that_already_has_settings(): void
    {
        app(Settings::class)->save(['auto_lock' => true]);

        $this->artisan('guard:setup')->assertSuccessful();

        $this->assertTrue(app(Settings::class)->fresh()->get('auto_lock'));
        $this->assertTrue(app(Settings::class)->get('manage_protections'), 'not switched to watch-only');
    }

    public function test_with_management_off_the_servers_spam_settings_are_left_alone(): void
    {
        $this->server->greylisting = false;
        app(Settings::class)->save(['manage_protections' => false, 'greylisting_enabled' => true, 'spam_score_line' => 4]);

        app(Protections::class)->sync();

        $this->assertFalse($this->server->greylisting);
        $this->assertSame([], $this->server->spamLines);

        app(Settings::class)->save(['manage_protections' => true]);
        app(Protections::class)->sync();
        $this->assertTrue($this->server->greylisting);
    }

    public function test_blocks_use_csf_when_it_is_the_firewall_and_firewalld_otherwise(): void
    {
        Process::fake();
        $this->app->forgetInstance(Server::class);
        $server = new Server;

        config(['guard.firewall' => 'csf']);
        $server->blockIp('45.1.1.1');
        $server->unblockIp('45.1.1.1');
        Process::assertRan(fn ($process) => $process->command === ['csf', '-d', '45.1.1.1', 'MailBosun']);
        Process::assertRan(fn ($process) => $process->command === ['csf', '-dr', '45.1.1.1']);

        config(['guard.firewall' => 'firewalld']);
        $server->blockIp('45.1.1.2');
        Process::assertRan(fn ($process) => $process->command === ['firewall-cmd', '--permanent', '--add-rich-rule', 'rule family=ipv4 source address=45.1.1.2 drop']);
    }

    public function test_remove_lifts_every_block_and_takes_the_sender_rules_out_of_the_accounts(): void
    {
        $home = storage_path('framework/testing/remove-'.uniqid());
        config(['guard.paths.home' => $home]);
        File::ensureDirectoryExists("{$home}/exampleco/.spamassassin");
        SenderRule::query()->create(['pattern' => '*@junk.test', 'kind' => 'block', 'source' => 'manual', 'reason' => 'junk']);
        app(SpamPrefs::class)->sync();
        file_put_contents("{$home}/exampleco/.spamassassin/user_prefs", "required_score 5\n".file_get_contents("{$home}/exampleco/.spamassassin/user_prefs"));
        BlockedIp::create(['ip' => '45.1.1.1', 'reason' => 'guessing', 'source' => 'auto', 'level' => 1, 'blocked_at' => now(), 'expires_at' => now()->addDay()]);

        $this->artisan('guard:remove', ['--force' => true])->assertSuccessful();

        $this->assertContains('unblock_ip 45.1.1.1', $this->server->calls);
        $this->assertSame(0, BlockedIp::query()->active()->count());
        $this->assertSame("required_score 5\n", file_get_contents("{$home}/exampleco/.spamassassin/user_prefs"), 'only MailBosun\'s own lines are removed');
        File::deleteDirectory($home);
    }
}
