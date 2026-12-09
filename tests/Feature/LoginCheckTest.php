<?php

namespace Tests\Feature;

use App\Guard\ActionRunner;
use App\Guard\Detector;
use App\Guard\LoginCheck;
use App\Models\Alert;
use App\Models\BlockedIp;
use App\Models\GuardSetting;
use App\Models\Mailbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginCheckTest extends TestCase
{
    use RefreshDatabase;

    private const INTRUDER = '45.1.1.1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->places([self::INTRUDER => ['country' => 'RU', 'network' => null, 'city' => 'Moscow', 'latitude' => 55.76, 'longitude' => 37.62]]);
    }

    private function signInFromMoscow(Mailbox $mailbox): void
    {
        app(Detector::class)->handle(['kind' => 'login', 'success' => true, 'email' => $mailbox->email, 'ip' => self::INTRUDER, 'service' => 'imap', 'attempts' => 1, 'at' => now()->toDateTimeString()]);
    }

    /** @return array{yes: string, no: string} the two buttons in the last email sent */
    private function buttons(): array
    {
        preg_match_all('/href="([^"]+)"/', html_entity_decode(end($this->server->mails)['html']), $links);

        return ['yes' => $links[1][0], 'no' => $links[1][1]];
    }

    public function test_an_unusual_sign_in_emails_the_person_once_and_shared_or_locked_accounts_are_not_asked(): void
    {
        $ada = $this->mailbox('ada.obi');
        $this->signInFromMoscow($ada);
        $this->signInFromMoscow($this->mailbox('info', ['is_shared' => true]));
        $this->signInFromMoscow($this->mailbox('locked.out', ['login_suspended' => true]));

        $this->assertSame(1, app(LoginCheck::class)->askPending());
        $this->assertSame(0, app(LoginCheck::class)->askPending());

        $this->assertCount(1, $this->server->mails);
        $this->assertSame('ada.obi@example-co.test', $this->server->mails[0]['to']);
        $this->assertSame('Was this you? A sign-in to your email from Moscow, Russia', $this->server->mails[0]['subject']);
        $this->assertStringContainsString('with an email app on a phone or computer', $this->server->mails[0]['html']);
    }

    public function test_nobody_is_asked_while_the_switch_is_off(): void
    {
        GuardSetting::query()->create(['key' => 'login_check_enabled', 'value' => false]);
        $this->signInFromMoscow($this->mailbox());

        $this->assertSame(0, app(LoginCheck::class)->askPending());
        $this->assertSame([], $this->server->mails);
    }

    public function test_yes_closes_the_alert_but_only_after_the_confirmation_button(): void
    {
        $this->signInFromMoscow($this->mailbox());
        app(LoginCheck::class)->askPending();
        $yes = $this->buttons()['yes'];

        $this->get($yes)->assertOk()->assertSee('Yes, it was me');
        $this->assertSame('open', Alert::query()->sole()->status);

        $this->post($yes)->assertOk()->assertSee('Thank you');
        $alert = Alert::query()->sole();
        $this->assertSame('resolved', $alert->status);
        $this->assertSame('yes', $alert->details['answer']);
        $this->assertStringStartsWith('ada.obi@example-co.test said it was them', $alert->action_taken);
    }

    public function test_no_raises_a_critical_alert_locks_the_account_and_blocks_the_intruder_and_a_later_yes_cannot_undo_it(): void
    {
        $ada = $this->mailbox();
        $this->signInFromMoscow($ada);
        app(LoginCheck::class)->askPending();
        ['yes' => $yes, 'no' => $no] = $this->buttons();

        $this->post($no)->assertOk()->assertSee('being locked');
        $this->post($yes)->assertOk();

        $original = Alert::query()->where('type', 'new_country')->sole();
        $this->assertSame(['critical', 'open', 'no'], [$original->severity, $original->status, $original->details['answer']]);
        $this->assertSame('critical', Alert::query()->where('type', 'not_me')->sole()->severity);

        app(ActionRunner::class)->runPending();
        $this->assertTrue($ada->refresh()->login_suspended);
        $this->assertTrue(BlockedIp::query()->where('ip', self::INTRUDER)->exists(), 'the intruder\'s own sign-in must not protect its address');
    }

    public function test_with_watch_only_protections_no_only_alerts(): void
    {
        GuardSetting::query()->create(['key' => 'auto_lock', 'value' => false]);
        GuardSetting::query()->create(['key' => 'auto_block_ips', 'value' => false]);
        $ada = $this->mailbox();
        $this->signInFromMoscow($ada);
        app(LoginCheck::class)->askPending();

        $this->post($this->buttons()['no'])->assertOk()->assertSee('will contact you');

        $this->assertSame('critical', Alert::query()->where('type', 'not_me')->sole()->severity);
        app(ActionRunner::class)->runPending();
        $this->assertFalse($ada->refresh()->login_suspended);
        $this->assertFalse(BlockedIp::query()->exists());
    }

    public function test_a_tampered_or_unsigned_link_is_refused(): void
    {
        $this->signInFromMoscow($this->mailbox());
        app(LoginCheck::class)->askPending();
        $alert = Alert::query()->sole();

        $this->post(route('login-check', ['alert' => $alert->id, 'answer' => 'yes']))->assertForbidden();
        $this->post(str_replace('/yes?', '/no?', $this->buttons()['yes']))->assertForbidden();
        $this->assertSame('open', $alert->refresh()->status);
    }
}
