<?php

namespace Tests\Feature;

use App\Guard\ActionRunner;
use App\Guard\Settings;
use App\Guard\SpamDigest;
use App\Models\GuardAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class SpamDigestTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('framework/testing/digest-'.uniqid());
        config(['guard.paths.home' => $this->root]);
        // 8:00 in Lagos, after the 7:00 report hour.
        $this->travelTo(Carbon::parse('2026-11-12 07:00:00', 'UTC'));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_each_person_gets_their_own_new_spam_once_a_day_and_nobody_else_is_emailed(): void
    {
        $ada = $this->mailbox('ada.obi');
        $this->mailbox('tunde.bello');
        $this->mailbox('locked.out', ['login_suspended' => true]);
        $this->spam('ada.obi', '1.M1.server', 'Your First Bank statement', 'alerts@firstbanknigeria.com', hoursAgo: 2);
        $this->spam('ada.obi', '2.M2.server!2,S', 'Last week\'s junk', 'junk@example.com', hoursAgo: 30);
        $this->spam('locked.out', '3.M3.server', 'Prize', 'win@example.com', hoursAgo: 1);

        $this->assertSame(1, app(SpamDigest::class)->sendIfDue());
        $this->assertSame(0, app(SpamDigest::class)->sendIfDue());

        $this->assertCount(1, $this->server->mails);
        $mail = $this->server->mails[0];
        $this->assertSame($ada->email, $mail['to']);
        $this->assertStringStartsWith('1 email went to your Spam folder', $mail['subject']);
        $this->assertStringContainsString('Your First Bank statement', $mail['html']);
        $this->assertStringNotContainsString('Last week', $mail['html']);
    }

    public function test_no_digest_before_the_report_hour_or_when_switched_off(): void
    {
        $this->mailbox('ada.obi');
        $this->spam('ada.obi', '1.M1.server', 'Statement', 'alerts@bank.com', hoursAgo: 1);

        $this->travelTo(Carbon::parse('2026-11-12 05:00:00', 'UTC'));
        $this->assertSame(0, app(SpamDigest::class)->sendIfDue());

        $this->travelTo(Carbon::parse('2026-11-12 07:00:00', 'UTC'));
        app(Settings::class)->save(['spam_digest_enabled' => false]);
        $this->assertSame(0, app(SpamDigest::class)->sendIfDue());
        $this->assertSame([], $this->server->mails);
    }

    public function test_not_spam_asks_first_then_puts_the_email_back_in_the_inbox_once(): void
    {
        $this->mailbox('ada.obi');
        $this->spam('ada.obi', '1.M1.server!2,S', 'Statement', 'alerts@bank.com', hoursAgo: 1);
        app(SpamDigest::class)->sendIfDue();
        preg_match('/href="([^"]+not-spam[^"]+)"/', $this->server->mails[0]['html'], $m);
        $link = html_entity_decode($m[1]);

        $this->get($link)->assertOk()->assertSee('Put this email back in the Inbox?');
        $this->assertSame(0, GuardAction::query()->count());

        $this->post($link)->assertOk()->assertSee('It is on its way back');
        $this->post($link)->assertOk();
        $this->assertSame(1, GuardAction::query()->where('type', 'release_spam')->count());

        app(ActionRunner::class)->runPending();
        $maildir = "{$this->root}/exampleco/mail/example-co.test/ada.obi";
        $this->assertFileExists("{$maildir}/cur/1.M1.server!2,S");
        $this->assertFileDoesNotExist("{$maildir}/.spam/cur/1.M1.server!2,S");
        $this->assertContains('learn ham 1.M1.server!2,S', $this->server->calls);
        $this->assertSame('done', GuardAction::query()->first()->status);
    }

    public function test_a_tampered_or_unsigned_link_does_nothing(): void
    {
        $ada = $this->mailbox('ada.obi');
        $this->spam('ada.obi', '1.M1.server', 'Statement', 'alerts@bank.com', hoursAgo: 1);
        app(SpamDigest::class)->sendIfDue();
        preg_match('/href="([^"]+not-spam[^"]+)"/', $this->server->mails[0]['html'], $m);
        $link = html_entity_decode($m[1]);

        $this->post(str_replace('1.M1.server', '..%2F..%2Fcur%2Fx', $link))->assertForbidden();
        $this->post("/not-spam/{$ada->id}?file=1.M1.server")->assertForbidden();
        $this->assertSame(0, GuardAction::query()->count());

        GuardAction::query()->create(['type' => 'release_spam', 'mailbox_id' => $ada->id, 'payload' => ['file' => '../../etc/passwd']]);
        app(ActionRunner::class)->runPending();
        $this->assertSame('failed', GuardAction::query()->first()->status);
    }

    private function spam(string $local, string $file, string $subject, string $from, int $hoursAgo): void
    {
        $dir = "{$this->root}/exampleco/mail/example-co.test/{$local}";
        File::ensureDirectoryExists("{$dir}/cur");
        File::ensureDirectoryExists("{$dir}/.spam/cur");
        File::put("{$dir}/.spam/cur/{$file}", "From: {$from}\r\nSubject: {$subject}\r\n\r\nBody");
        touch("{$dir}/.spam/cur/{$file}", now()->subHours($hoursAgo)->timestamp);
    }
}
