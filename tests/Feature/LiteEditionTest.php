<?php

namespace Tests\Feature;

use App\Filament\Pages\Settings as SettingsPage;
use App\Guard\SecurityScore;
use App\Guard\Server;
use App\Guard\Settings;
use App\Models\GuardState;
use App\Models\LoginEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use RuntimeException;
use Tests\TestCase;

/** MailBosun Lite: one cPanel account on shared hosting, without the server's logs, firewall or root. */
class LiteEditionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['guard.edition' => 'lite']);
    }

    private function signedIn(): void
    {
        $user = User::factory()->create(['two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($user)->withSession(['two_factor_passed' => $user->id]);
    }

    public function test_screens_built_on_the_server_logs_are_left_out_and_the_dashboard_says_what_lite_lacks(): void
    {
        $this->signedIn();

        $this->get('/')->assertOk()->assertSee('What is left out?')->assertSee('Health checks')
            ->assertDontSee('Logins today')->assertDontSee('Live map');
        foreach (['/login-events', '/blocked-ips', '/incoming-messages', '/sent-messages', '/outgoing-deliveries'] as $url) {
            $this->get($url)->assertForbidden();
        }
        $this->get('/live')->assertNotFound();
        $this->get('/phishing-messages')->assertOk();
        $this->get('/mailboxes')->assertOk();
    }

    public function test_the_watcher_skips_the_server_logs_and_still_runs_the_account_checks(): void
    {
        $log = storage_path('framework/testing/lite-maillog-'.uniqid());
        file_put_contents($log, 'Nov 10 14:59:50 vps dovecot[966795]: pop3-login: Login aborted: Connection closed (auth failed, 3 attempts in 2 secs) (auth_failed): user=<info@example-co.test>, method=PLAIN, rip=123.57.207.84, lip=203.0.113.20, session=<uigICfRfzuh7Oc9U>'."\n");
        $missing = storage_path('framework/testing/none');
        config(['guard.paths.maillog' => $log, 'guard.paths.exim_log' => $missing, 'guard.paths.session_log' => $missing, 'guard.paths.login_log' => $missing, 'guard.paths.home' => $missing, 'guard.paths.valiases' => $missing]);
        app(Settings::class)->save(['greylisting_enabled' => true]);

        $this->artisan('guard:run')->assertSuccessful();

        $this->assertSame(0, LoginEvent::query()->count());
        $this->assertNotNull(GuardState::read('every:phishing'));
        $this->assertSame([], GuardState::read('runner:last_run')['errors']);
        $this->assertNotContains('greylisting on', $this->server->calls, 'greylisting is server-wide, out of an account\'s reach');
        @unlink($log);
    }

    public function test_cpanel_is_asked_as_the_account_itself_and_firewall_work_is_refused_with_the_reason(): void
    {
        Process::fake([
            '*' => Process::result(json_encode(['result' => ['status' => 1, 'data' => [
                'main_domain' => 'Example-Co.test', 'addon_domains' => ['sister.test'], 'parked_domains' => [], 'sub_domains' => ['security.example-co.test'],
            ]]])),
        ]);
        $server = new Server;

        $this->assertSame([
            ['domain' => 'example-co.test', 'user' => 'exampleco', 'kind' => 'main'],
            ['domain' => 'sister.test', 'user' => 'exampleco', 'kind' => 'addon'],
        ], $server->listDomains());
        Process::assertRan(fn ($process) => $process->command === ['uapi', '--output=json', 'DomainInfo', 'list_domains']);

        try {
            $server->blockIp('45.1.1.1');
            $this->fail('Lite must not try to block an address.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('MailBosun Lite', $e->getMessage());
        }
        Process::assertDidntRun(fn ($process) => in_array($process->command[0], ['csf', 'firewall-cmd'], true));
    }

    public function test_saving_settings_keeps_the_ones_lite_hides(): void
    {
        $this->signedIn();
        app(Settings::class)->save(['home_countries' => ['NG', 'GH'], 'trusted_networks' => ['outlook.com']]);

        Livewire::test(SettingsPage::class)
            ->assertDontSee('Block attacking addresses automatically')
            ->set('data.alert_emails', ['ict@example-co.test'])
            ->call('save')
            ->assertHasNoErrors();

        $settings = app(Settings::class)->fresh();
        $this->assertSame(['ict@example-co.test'], $settings->get('alert_emails'));
        $this->assertSame(['NG', 'GH'], $settings->get('home_countries'));
        $this->assertSame(['outlook.com'], $settings->get('trusted_networks'));
    }

    public function test_the_score_does_not_count_protections_lite_cannot_switch_on(): void
    {
        app(Settings::class)->save(['auto_lock' => false, 'auto_block_ips' => false, 'greylisting_enabled' => false, 'phishing_auto_block' => false]);
        $problems = fn () => array_column(app(SecurityScore::class)->calculate()['items'], 'problem');

        $this->assertNotContains('Attacking addresses are not blocked automatically', $problems());
        $this->assertContains('Very likely phishing is only reported, not moved to Spam', $problems());

        config(['guard.edition' => 'full']);
        $this->assertContains('Attacking addresses are not blocked automatically', $problems());
    }
}
