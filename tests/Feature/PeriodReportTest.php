<?php

namespace Tests\Feature;

use App\Filament\Pages\Reports;
use App\Guard\Notifier;
use App\Guard\Settings;
use App\Models\DailyReport;
use App\Models\IncomingMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/** Weekly and monthly reports, emailed with a PDF, and the PDF download on the Reports page. */
class PeriodReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_weekly_report_starts_from_the_next_week_then_goes_out_on_monday_with_its_pdf(): void
    {
        app(Settings::class)->save(['alert_emails' => ['ict@example.com'], 'daily_report_hour' => 7]);
        // Thursday 12 November 2026, 9:00 in Lagos: the first run only marks where to start.
        $this->travelTo(Carbon::parse('2026-11-12 08:00:00', 'UTC'));
        $this->assertSame(0, app(Notifier::class)->sendPeriodReportsIfDue());
        $this->assertSame([], $this->server->mails);

        IncomingMessage::create(['status' => 'spam', 'country' => 'CN', 'received_at' => Carbon::parse('2026-11-13 10:00:00', 'UTC')]);
        IncomingMessage::create(['status' => 'spam', 'country' => 'CN', 'received_at' => Carbon::parse('2026-11-15 22:00:00', 'UTC')]);
        IncomingMessage::create(['status' => 'spam', 'country' => 'CN', 'received_at' => Carbon::parse('2026-11-16 08:00:00', 'UTC')]);

        // Monday 16 November, 6:30 in Lagos: before the report hour, nothing.
        $this->travelTo(Carbon::parse('2026-11-16 05:30:00', 'UTC'));
        $this->assertSame(0, app(Notifier::class)->sendPeriodReportsIfDue());
        // 8:00: last week (9 to 15 November) goes out, once.
        $this->travelTo(Carbon::parse('2026-11-16 07:00:00', 'UTC'));
        $this->assertSame(1, app(Notifier::class)->sendPeriodReportsIfDue());
        $this->assertSame(0, app(Notifier::class)->sendPeriodReportsIfDue());

        $mail = $this->server->mails[0];
        $this->assertSame('ict@example.com', $mail['to']);
        $this->assertStringStartsWith('MailBosun weekly summary, Week of 9 to 15 November 2026: 0 attacks, 2 spam', $mail['subject']);
        $this->assertSame(['mailbosun-weekly-report-2026-11-09.pdf'], array_keys($mail['attachments']));
        $this->assertGreaterThan(1000, $mail['attachments']['mailbosun-weekly-report-2026-11-09.pdf']);
        $this->assertSame('week', DailyReport::query()->whereNotNull('sent_at')->sole()->period);
    }

    public function test_the_reports_page_shows_a_week_and_its_pdf_downloads_for_a_signed_in_person_only(): void
    {
        $this->travelTo(Carbon::parse('2026-11-12 08:00:00', 'UTC'));
        $this->get(route('reports.pdf', ['period' => 'week', 'day' => '2026-11-09']))->assertRedirect('/login');

        $user = User::factory()->create(['two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($user)->withSession(['two_factor_passed' => $user->id]);
        IncomingMessage::create(['status' => 'rejected', 'country' => 'RU', 'reason' => 'Sender verify failed', 'received_at' => now()->subHour()]);

        Livewire::test(Reports::class)->set('period', 'week')->assertSee('Week of 9 to 15 November 2026')->assertSee('weekly security summary');
        Livewire::test(Reports::class)->set('period', 'month')->assertSee('November 2026');

        $response = $this->get(route('reports.pdf', ['period' => 'week', 'day' => '2026-11-11']))->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('mailbosun-weekly-report-2026-11-09.pdf', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF', $response->getContent());
        $this->get(route('reports.pdf', ['period' => 'year', 'day' => '2026-11-11']))->assertSessionHasErrors('period');
    }
}
