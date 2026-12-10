<?php

namespace Tests\Feature;

use App\Guard\DailySummary;
use App\Guard\Notifier;
use App\Guard\Server;
use App\Models\Alert;
use App\Models\BlockedIp;
use App\Models\DailyReport;
use App\Models\IncomingMessage;
use App\Models\LoginEvent;
use App\Models\SentMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class DailySummaryTest extends TestCase
{
    use RefreshDatabase;

    /** 10 Nov in Lagos runs from 9 Nov 23:00 to 10 Nov 23:00 UTC. */
    private function fillTenthOfNovember(): void
    {
        $at = Carbon::parse('2026-11-10 12:00:00', 'UTC');
        LoginEvent::create(['email' => 'ada.obi@example-co.test', 'service' => 'imap', 'success' => false, 'ip' => '45.1.1.1', 'country' => 'RU', 'attempts' => 12, 'first_seen_at' => $at, 'last_seen_at' => $at]);
        LoginEvent::create(['email' => 'info@example-co.test', 'service' => 'smtp', 'success' => false, 'ip' => '5.5.5.5', 'country' => 'US', 'attempts' => 3, 'first_seen_at' => $at, 'last_seen_at' => $at]);
        foreach (['inbox', 'inbox', 'spam', 'rejected', 'delayed'] as $status) {
            IncomingMessage::create(['status' => $status, 'from_domain' => 'x.example', 'country' => 'DE', 'reason' => $status === 'rejected' ? 'Access denied - Invalid HELO name' : null, 'received_at' => $at]);
        }
        BlockedIp::create(['ip' => '45.1.1.1', 'reason' => 'guessing', 'source' => 'auto', 'level' => 1, 'blocked_at' => $at, 'expires_at' => $at->copy()->addDay()]);
        SentMessage::create(['email' => 'ada.obi@example-co.test', 'via' => 'smtp', 'recipients' => 2, 'external_recipients' => 2, 'sent_at' => $at]);
        // The next Lagos day: must not be counted.
        IncomingMessage::create(['status' => 'spam', 'received_at' => Carbon::parse('2026-11-10 23:30:00', 'UTC')]);
    }

    public function test_the_summary_counts_one_lagos_day(): void
    {
        $this->fillTenthOfNovember();

        $data = app(DailySummary::class)->for(Carbon::parse('2026-11-10', 'Africa/Lagos'));

        $this->assertSame(['wrong_passwords' => 15, 'attacking_addresses' => 2, 'accounts_targeted' => 2], array_intersect_key($data['attacks'], array_flip(['wrong_passwords', 'attacking_addresses', 'accounts_targeted'])));
        $this->assertSame(['ada.obi@example-co.test' => 12, 'info@example-co.test' => 3], $data['attacks']['top_targets']);
        $this->assertSame(['total' => 5, 'delivered' => 2, 'spam' => 1, 'refused' => 1, 'delayed' => 1], array_intersect_key($data['mail_in'], array_flip(['total', 'delivered', 'spam', 'refused', 'delayed'])));
        $this->assertSame(['Bad server greeting' => 1], $data['mail_in']['refused_why']);
        $this->assertSame(1, $data['blocks']['automatic']);
        $this->assertSame([1, 2], [$data['mail_out']['sent'], $data['mail_out']['outside_recipients']]);

        Alert::create(['severity' => 'warning', 'type' => 'password_guessing', 'title' => '165.154.60.23 (HK) is guessing passwords']);
        $pending = app(DailySummary::class)->for(Carbon::parse('2026-11-10', 'Africa/Lagos'))['pending'];
        $this->assertSame(['warning', '165.154.60.23 (HK) is guessing passwords'], [$pending[0]['severity'], $pending[0]['title']]);
    }

    public function test_the_morning_email_is_yesterdays_summary_and_is_kept(): void
    {
        $this->fillTenthOfNovember();
        $this->travelTo(Carbon::parse('2026-11-11 07:05:00', 'Africa/Lagos'));

        $this->assertTrue(app(Notifier::class)->sendDailyReportIfDue());
        $this->assertFalse(app(Notifier::class)->sendDailyReportIfDue(), 'once a day');

        $mail = $this->server->mails[0];
        $this->assertSame('MailBosun daily, 10 Nov: All clear · 15 attacks, 1 blocked, 0 phishing', $mail['subject']);
        $this->assertStringContainsString('All clear: nothing needs you', $mail['html']);
        $this->assertStringContainsString('Tuesday 10 November 2026', $mail['html']);
        $this->assertNotNull(DailyReport::query()->where('day', '2026-11-10')->value('sent_at'));
    }

    public function test_the_morning_email_stays_short_and_has_a_plain_text_copy(): void
    {
        $this->fillTenthOfNovember();
        foreach (range(1, 7) as $i) {
            Alert::create(['severity' => 'warning', 'type' => 'new_country', 'title' => "Waiting alert {$i}"]);
        }
        $this->travelTo(Carbon::parse('2026-11-11 07:05:00', 'Africa/Lagos'));

        app(Notifier::class)->sendDailyReportIfDue();
        $html = $this->server->mails[0]['html'];

        $this->assertSame(5, substr_count($html, 'Waiting alert '), 'only the first five alerts are listed');
        $this->assertStringContainsString('And 2 more waiting.', $html);
        $this->assertStringContainsString('No phishing caught yesterday, and none left in inboxes.', $html);
        $this->assertStringNotContainsString('Deleted by staff', $html);

        $text = Server::plainText($html);
        $this->assertStringContainsString('7 things to check', $text);
        $this->assertMatchesRegularExpression('#Open \(https?://\S+\)#', $text);
        $this->assertStringNotContainsString('<', $text);
    }

    public function test_the_reports_page_shows_today_and_past_days(): void
    {
        $this->fillTenthOfNovember();
        app(Notifier::class)->storeSummary(Carbon::parse('2026-11-10', 'Africa/Lagos'));
        $user = User::factory()->create(['two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($user)->withSession(['two_factor_passed' => $user->id]);

        $this->get('/reports')->assertOk()->assertSee('daily security summary');
        $this->get('/reports?day=2026-11-10')->assertOk()->assertSee('Tuesday 10 November 2026')->assertSee('wrong-password attempts');
    }
}
