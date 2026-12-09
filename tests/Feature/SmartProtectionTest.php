<?php

namespace Tests\Feature;

use App\Guard\AdminAddresses;
use App\Guard\ConfigScanner;
use App\Guard\CountryBlocker;
use App\Guard\IpDefense;
use App\Guard\SenderReputation;
use App\Guard\Settings;
use App\Guard\SmartGreylist;
use App\Guard\SpamPrefs;
use App\Models\Alert;
use App\Models\BlockedIp;
use App\Models\Forwarder;
use App\Models\IncomingMessage;
use App\Models\LoginEvent;
use App\Models\SenderRule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class SmartProtectionTest extends TestCase
{
    use RefreshDatabase;

    private function guess(string $ip, int $tries, string $email = 'ada.obi@example-co.test'): void
    {
        LoginEvent::create(['email' => $email, 'service' => 'imap', 'success' => false, 'ip' => $ip, 'country' => 'RU', 'attempts' => $tries, 'first_seen_at' => now(), 'last_seen_at' => now()]);
    }

    public function test_password_guessers_are_blocked_for_24_hours_then_7_days_then_for_good(): void
    {
        $this->places(['45.1.1.1' => ['country' => 'RU', 'network' => null]]);
        $defense = app(IpDefense::class);

        $this->guess('45.1.1.1', 12);
        $this->assertSame(1, $defense->evaluate());
        $first = BlockedIp::query()->sole();
        $this->assertSame([1, 'auto'], [$first->level, $first->source]);
        $this->assertTrue($first->expires_at->between(now()->addHours(23), now()->addHours(25)));
        $this->assertContains('block_ip 45.1.1.1', $this->server->calls);

        $this->travel(25)->hours();
        $this->assertSame(1, $defense->expire());
        $this->assertContains('unblock_ip 45.1.1.1', $this->server->calls);

        $this->guess('45.1.1.1', 12);
        $defense->evaluate();
        $this->assertSame(2, BlockedIp::query()->active()->sole()->level);

        $this->travel(8)->days();
        $defense->expire();
        $this->guess('45.1.1.1', 12);
        $defense->evaluate();
        $third = BlockedIp::query()->active()->sole();
        $this->assertSame(3, $third->level);
        $this->assertNull($third->expires_at, 'the third offence is permanent');
    }

    public function test_an_address_staff_logged_in_from_is_never_blocked(): void
    {
        LoginEvent::create(['email' => 'ada.obi@example-co.test', 'service' => 'imap', 'success' => true, 'ip' => '102.90.1.1', 'country' => 'NG', 'attempts' => 1, 'first_seen_at' => now()->subDays(3), 'last_seen_at' => now()->subDays(3)]);
        $this->guess('102.90.1.1', 30);

        $this->assertSame(0, app(IpDefense::class)->evaluate());
        $this->assertSame(0, BlockedIp::query()->count());
    }

    public function test_an_address_the_administrators_used_is_never_blocked(): void
    {
        $this->partialMock(AdminAddresses::class, fn ($mock) => $mock->shouldReceive('all')->andReturn(['45.1.1.1']));
        $this->guess('45.1.1.1', 30, 'ada.obi@example-co.test');
        $this->guess('45.1.1.1', 30, 'info@example-co.test');

        $this->assertSame(0, app(IpDefense::class)->evaluate());
        $this->assertSame(0, BlockedIp::query()->count());
    }

    public function test_a_home_country_address_failing_on_one_mailbox_raises_a_warning_instead_of_a_block(): void
    {
        $this->places(['102.90.5.5' => ['country' => 'NG', 'network' => null]]);
        $this->guess('102.90.5.5', 14);

        $this->assertSame(0, app(IpDefense::class)->evaluate());
        $this->assertSame(0, BlockedIp::query()->count());
        $alert = Alert::query()->where('type', 'old_password_device')->sole();
        $this->assertSame('warning', $alert->severity);
        $this->assertStringContainsString('ada.obi@example-co.test', $alert->title);

        // The same address trying several mailboxes is an attack, home country or not.
        $this->guess('102.90.5.5', 14, 'info@example-co.test');
        $this->assertSame(1, app(IpDefense::class)->evaluate());
    }

    public function test_sender_rules_are_kept_in_one_managed_block_and_older_blocks_are_taken_in(): void
    {
        $home = storage_path('framework/testing/prefs-'.uniqid());
        config(['guard.paths.home' => $home]);
        File::ensureDirectoryExists("{$home}/exampleco/.spamassassin");
        File::put("{$home}/exampleco/.spamassassin/user_prefs", "required_score 4\nblacklist_from *@old-spam.example\n");
        SenderRule::create(['pattern' => '*@bank.example', 'kind' => 'trust']);

        app(SpamPrefs::class)->sync();
        $prefs = File::get("{$home}/exampleco/.spamassassin/user_prefs");
        $this->assertStringContainsString("required_score 4\n", $prefs);
        $this->assertSame(1, substr_count($prefs, 'blacklist_from *@old-spam.example'));
        $this->assertStringContainsString('whitelist_auth *@bank.example', $prefs);

        SenderRule::query()->where('pattern', '*@old-spam.example')->delete();
        app(SpamPrefs::class)->sync();
        $this->assertStringNotContainsString('old-spam.example', File::get("{$home}/exampleco/.spamassassin/user_prefs"));

        File::deleteDirectory($home);
    }

    public function test_reputation_blocks_junk_domains_trusts_genuine_ones_and_leaves_gmail_alone(): void
    {
        config(['guard.paths.home' => storage_path('framework/testing/rep-'.uniqid())]);
        $mail = fn (string $domain, string $status, int $count) => collect(range(1, $count))->each(fn () => IncomingMessage::create(['from_domain' => $domain, 'status' => $status, 'received_at' => now()]));
        $mail('junk.example', 'rejected', 6);
        $mail('bank.example', 'inbox', 7);
        $mail('gmail.com', 'rejected', 20);
        // A bank whose newsletters all land in Spam is NOT blocked: only refused mail or phishing counts.
        $mail('nc.bank.example', 'spam', 9);

        $result = app(SenderReputation::class)->evaluate();

        $this->assertSame(['blocked' => 1, 'trusted' => 1], $result);
        $this->assertSame(['*@bank.example' => 'trust', '*@junk.example' => 'block'], SenderRule::query()->orderBy('pattern')->pluck('kind', 'pattern')->all());
    }

    public function test_smart_greylisting_trusts_a_server_that_came_back_and_was_delivered(): void
    {
        IncomingMessage::create(['ip' => '203.0.113.9', 'from_domain' => 'client.example', 'status' => 'delayed', 'received_at' => now()->subMinutes(20)]);
        IncomingMessage::create(['ip' => '203.0.113.9', 'from_domain' => 'client.example', 'status' => 'inbox', 'spam_score' => 0.4, 'received_at' => now()]);
        IncomingMessage::create(['ip' => '198.51.100.7', 'status' => 'delayed', 'received_at' => now()]);

        $this->assertSame(1, app(SmartGreylist::class)->trustProven());
        $this->assertSame(0, app(SmartGreylist::class)->trustProven(), 'trusted once only');
        $this->assertSame(['greylist_trust 203.0.113.9'], $this->server->calls);
    }

    public function test_country_ranges_are_written_for_refused_countries_but_never_for_nigeria(): void
    {
        $blocker = app(CountryBlocker::class);
        $this->assertSame(['10.0.0.0/8'], $blocker->toCidrs('10.0.0.0', '10.255.255.255'));
        $this->assertSame(['1.2.3.4/31'], $blocker->toCidrs('1.2.3.4', '1.2.3.5'));
        $this->assertSame(['1.2.3.5/32', '1.2.3.6/32'], $blocker->toCidrs('1.2.3.5', '1.2.3.6'));

        $csv = storage_path('framework/testing/ranges-'.uniqid().'.csv');
        $list = storage_path('framework/testing/list-'.uniqid());
        File::put($csv, "5.0.0.0,5.0.0.255,RU\n41.0.0.0,41.0.0.255,NG\n2001:db8::,2001:db8::ffff,RU\n");
        touch($csv);
        app(Settings::class)->save(['blocked_mail_countries' => ['RU', 'NG']]);

        $this->assertTrue($blocker->sync($list, $csv));
        $this->assertSame("5.0.0.0/24: RU\n", File::get($list));

        File::delete([$csv, $list]);
    }

    public function test_the_forwarders_list_marks_outside_forwarding_and_auto_replies(): void
    {
        $root = storage_path('framework/testing/fwd-'.uniqid());
        File::ensureDirectoryExists("{$root}/valiases");
        File::ensureDirectoryExists("{$root}/home/exampleco/etc/example-co.test");
        File::put("{$root}/home/exampleco/etc/example-co.test/shadow", "ada.obi:x:20000::::::\n");
        File::put("{$root}/valiases/example-co.test", implode("\n", [
            'project@example-co.test: ada.obi@example-co.test,partner@outside.example',
            'nwosu.peter@example-co.test: "|/usr/local/cpanel/bin/autorespond nwosu.peter@example-co.test /home/exampleco/.autorespond"',
            '*: ":fail: No Such User Here"',
        ])."\n");
        config(['guard.paths.home' => "{$root}/home", 'guard.paths.valiases' => "{$root}/valiases"]);

        app(ConfigScanner::class)->scan();

        $this->assertSame(
            [['partner@outside.example', 'forward', true], ['ada.obi@example-co.test', 'forward', false]],
            Forwarder::query()->where('address', 'project@example-co.test')->orderByDesc('outside')->get()->map(fn ($f) => [$f->target, $f->kind, $f->outside])->all(),
        );
        $this->assertSame('autoreply', Forwarder::query()->where('address', 'nwosu.peter@example-co.test')->value('kind'));

        File::deleteDirectory($root);
    }

    public function test_the_new_pages_open(): void
    {
        $user = User::factory()->create(['two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($user)->withSession(['two_factor_passed' => $user->id]);
        IncomingMessage::create(['from_domain' => 'junk.example', 'country' => 'RU', 'status' => 'rejected', 'received_at' => now()]);

        foreach (['/blocked-ips', '/forwarders', '/senders', '/countries', '/health'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_blocking_an_address_closes_its_alerts_and_an_expiring_block_never_lifts_a_newer_one(): void
    {
        $defense = app(IpDefense::class);
        $alert = Alert::create(['severity' => 'warning', 'type' => 'password_guessing', 'title' => 'Guessing', 'ip' => '45.1.1.1']);

        $defense->block('45.1.1.1', 'Guessing passwords', 'auto');
        $this->assertSame(['resolved', 'Address blocked for 24 hours by MailBosun'], [$alert->refresh()->status, $alert->action_taken]);

        // Blocked for good by hand before the 24 hours are up.
        $defense->block('45.1.1.1', 'By hand', 'manual');
        $this->assertSame(1, BlockedIp::query()->active()->where('ip', '45.1.1.1')->count());

        $this->travel(25)->hours();
        $defense->expire();
        $this->assertNotContains('unblock_ip 45.1.1.1', $this->server->calls, 'the permanent block stays in the firewall');
        $this->assertNull(BlockedIp::query()->active()->sole()->expires_at);
    }
}
