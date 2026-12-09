<?php

namespace Tests\Feature;

use App\Filament\Resources\WatchedDomainResource\Pages\ListWatchedDomains;
use App\Guard\AccountDiscovery;
use App\Guard\Accounts;
use App\Guard\ActionRunner;
use App\Models\Alert;
use App\Models\GuardAction;
use App\Models\Mailbox;
use App\Models\User;
use App\Models\WatchedDomain;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class DomainsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->server->domains = [
            ['domain' => 'example-co.test', 'user' => 'exampleco', 'kind' => 'main'],
            ['domain' => 'sister-energy.test', 'user' => 'exampleco', 'kind' => 'addon'],
            ['domain' => 'partner-co.test', 'user' => 'partnr', 'kind' => 'main'],
        ];
    }

    private function signedIn(string $role = 'admin'): User
    {
        $user = User::factory()->create(['role' => $role, 'two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($user)->withSession(['two_factor_passed' => $user->id]);

        return $user;
    }

    public function test_the_first_listing_only_watches_the_configured_domain_and_new_accounts_and_domains_later_raise_alerts(): void
    {
        $this->assertSame(3, app(AccountDiscovery::class)->scan());

        $this->assertSame(['example-co.test'], WatchedDomain::query()->where('watched', true)->pluck('domain')->all());
        $this->assertSame([['exampleco', 'example-co.test']], app(Accounts::class)->fresh()->watched());
        $this->assertSame(0, Alert::query()->count(), 'the first listing only learns what is there');

        $this->server->domains[] = ['domain' => 'newco.com', 'user' => 'newco', 'kind' => 'main'];
        $this->server->domains[] = ['domain' => 'client-co.test', 'user' => 'partnr', 'kind' => 'addon'];
        app(AccountDiscovery::class)->scan();

        $this->assertEqualsCanonicalizing(['account_added', 'domain_added'], Alert::query()->pluck('type')->all());
        $this->assertStringContainsString('new cPanel account was created on the server: newco', Alert::query()->where('type', 'account_added')->sole()->title);
        $this->assertFalse(WatchedDomain::query()->where('domain', 'newco.com')->sole()->watched, 'a new domain waits to be switched on');
    }

    public function test_a_domain_switched_on_is_watched_and_acted_on_and_others_are_refused(): void
    {
        app(AccountDiscovery::class)->scan();
        $smart = Mailbox::create(['email' => 'md@partner-co.test', 'domain' => 'partner-co.test', 'cpanel_user' => 'partnr']);

        GuardAction::request('lock', $smart);
        app(ActionRunner::class)->runPending();
        $this->assertSame('failed', GuardAction::query()->latest('id')->first()->status, 'not watched yet');

        WatchedDomain::query()->where('domain', 'partner-co.test')->update(['watched' => true]);
        app(Accounts::class)->fresh();
        $this->assertSame(['example-co.test', 'partner-co.test'], app(Accounts::class)->domains());

        GuardAction::request('lock', $smart);
        app(ActionRunner::class)->runPending();
        $this->assertSame('done', GuardAction::query()->latest('id')->first()->status);
        $this->assertContains('suspend_login md@partner-co.test', $this->server->calls);
    }

    public function test_mail_moving_to_another_server_warns_and_a_failed_listing_changes_nothing(): void
    {
        app(AccountDiscovery::class)->scan();

        $this->server->remote = ['example-co.test'];
        app(AccountDiscovery::class)->scan();
        $this->assertSame('mail_elsewhere', Alert::query()->sole()->type);
        $this->assertSame([], app(Accounts::class)->fresh()->watched(), 'nothing to watch when the mail is elsewhere');

        $this->server->domains = [];
        $this->assertSame(0, app(AccountDiscovery::class)->scan());
        $this->assertSame(3, WatchedDomain::query()->present()->count());
    }

    public function test_only_admins_switch_watching_on(): void
    {
        app(AccountDiscovery::class)->scan();
        $smart = WatchedDomain::query()->where('domain', 'partner-co.test')->sole();

        $this->signedIn('responder');
        Livewire::test(ListWatchedDomains::class)->assertTableActionHidden('watch', $smart);

        $this->signedIn();
        Livewire::test(ListWatchedDomains::class)->callTableAction('watch', $smart);
        $this->assertTrue($smart->refresh()->watched);
    }
}
