<?php

namespace App\Guard;

use App\Models\Alert;
use App\Models\DailyReport;
use App\Models\GuardState;
use App\Models\User;
use App\Notifications\AlertPushed;
use Illuminate\Support\Carbon;

/** Emails (and, when set up, texts) critical alerts straight away, and a summary every morning. */
class Notifier
{
    public function __construct(private Settings $settings, private Server $server) {}

    public function sendCritical(): int
    {
        $alerts = Alert::query()->with('mailbox')->where('severity', 'critical')->where('status', '!=', 'muted')->whereNull('notified_at')->oldest('id')->get();
        if ($alerts->isEmpty()) {
            return 0;
        }

        $subject = $alerts->count() === 1 ? 'MailBosun alert: '.$alerts->first()->title : "MailBosun: {$alerts->count()} critical alerts";
        $html = view('mail.critical-alerts', ['alerts' => $alerts, 'company' => config('guard.company'), 'url' => config('app.url')])->render();
        foreach ($this->recipients() as $to) {
            $this->server->sendMail($to, $subject, $html);
        }
        Alert::query()->whereKey($alerts->modelKeys())->update(['notified_at' => now()]);

        return $alerts->count();
    }

    /**
     * A text message to the numbers in Settings for each new critical alert (and warnings, if chosen),
     * through Termii. Several at once go as one text. At most the hourly limit, so a storm of alerts
     * cannot use up the SMS credit; the rest are still emailed and pushed.
     *
     * @return int alerts texted
     */
    public function textNew(): int
    {
        $sms = app(Sms::class);
        $numbers = array_values(array_filter(array_map(fn ($n) => Sms::normalise((string) $n), (array) $this->settings->get('sms_numbers'))));
        if (! $this->settings->get('sms_enabled') || $numbers === [] || ! $sms->configured()) {
            return 0;
        }

        $severities = $this->settings->get('sms_warnings') ? ['critical', 'warning'] : ['critical'];
        $alerts = Alert::query()->whereIn('severity', $severities)->where('status', '!=', 'muted')->whereNull('texted_at')
            ->where('created_at', '>=', now()->subHour())->oldest('id')->limit(20)->get();
        if ($alerts->isEmpty()) {
            return 0;
        }

        $sent = collect((array) GuardState::read('sms:sent', []))->filter(fn ($t) => Carbon::parse($t)->gt(now()->subHour()))->values();
        if ($sent->count() >= max(1, (int) $this->settings->get('sms_per_hour'))) {
            Alert::query()->whereKey($alerts->modelKeys())->update(['texted_at' => now()]);

            return 0;
        }

        $first = $alerts->first();
        $text = $alerts->count() === 1
            ? config('guard.company').' MailBosun: '.$first->title
            : config('guard.company')." MailBosun: {$alerts->count()} alerts. Latest: ".$alerts->last()->title;
        $text .= $first->action_taken ? " ({$first->action_taken})" : '';
        foreach ($numbers as $number) {
            $sms->send($number, $text);
        }
        Alert::query()->whereKey($alerts->modelKeys())->update(['texted_at' => now()]);
        GuardState::write('sms:sent', $sent->push(now()->toDateTimeString())->all());

        return $alerts->count();
    }

    /** Push notification to every phone and computer that turned them on, for each new critical or warning alert. */
    public function pushNew(): int
    {
        $alerts = Alert::query()->with('mailbox')->whereIn('severity', ['critical', 'warning'])->where('status', '!=', 'muted')->whereNull('pushed_at')
            ->where('created_at', '>=', now()->subHour())->oldest('id')->limit(10)->get();
        $users = User::query()->whereHas('pushSubscriptions')->get();
        foreach ($alerts as $alert) {
            foreach ($users as $user) {
                $user->notify(new AlertPushed($alert));
            }
        }
        Alert::query()->whereKey($alerts->modelKeys())->update(['pushed_at' => now()]);

        return $alerts->count();
    }

    /** Sends the morning report once a day, at the hour chosen in Settings (company time). */
    public function sendDailyReportIfDue(): bool
    {
        $local = now(config('guard.timezone'));
        if ($local->hour < (int) $this->settings->get('daily_report_hour') || GuardState::read('daily_report:last') === $local->toDateString()) {
            return false;
        }

        // The summary of yesterday (company calendar day), compared with the day before, kept for the Reports page.
        $yesterday = $local->copy()->subDay();
        $report = $this->storeSummary($yesterday);
        $previous = DailyReport::query()->where('period', 'day')->where('day', $yesterday->copy()->subDay()->toDateString())->value('data');
        $html = $this->summaryEmail($report->data, $previous);
        $subject = $this->summarySubject($report->data, $yesterday->format('j M'));
        foreach ($this->recipients() as $to) {
            $this->server->sendMail($to, $subject, $html);
        }
        $report->forceFill(['sent_at' => now()])->save();
        GuardState::write('daily_report:last', $local->toDateString());

        return true;
    }

    /**
     * The summary email: its own layout (tables, so every mail app shows it right), with today's security score.
     *
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $previous
     */
    private function summaryEmail(array $data, ?array $previous): string
    {
        return view('mail.summary', ['data' => $data, 'previous' => $previous, 'company' => config('guard.company'), 'url' => config('app.url'),
            'score' => app(SecurityScore::class)->calculate()])->render();
    }

    /**
     * Straight to the point: whether anything needs someone, then the main numbers.
     * "MailBosun daily, 10 Nov: All clear · 15 attacks, 1 blocked, 0 phishing".
     *
     * @param  array<string, mixed>  $data
     */
    private function summarySubject(array $data, string $when): string
    {
        $open = (int) ($data['alerts']['open_now'] ?? 0);
        $critical = collect($data['pending'] ?? [])->where('severity', 'critical')->count();
        $state = match (true) {
            $critical > 0 => $critical.' critical '.($critical === 1 ? 'alert needs' : 'alerts need').' you',
            $open > 0 => $open.' '.($open === 1 ? 'thing' : 'things').' to check',
            default => 'All clear',
        };
        $numbers = Edition::lite()
            ? ($data['phishing']['caught'] ?? 0).' phishing caught'
            : number_format((int) $data['attacks']['wrong_passwords']).' attacks, '.number_format((int) $data['blocks']['automatic'] + (int) $data['blocks']['by_hand']).' blocked, '.($data['phishing']['caught'] ?? 0).' phishing';

        $period = ['week' => 'weekly', 'month' => 'monthly'][$data['period'] ?? 'day'] ?? 'daily';

        return "MailBosun {$period}, {$when}: {$state} · {$numbers}";
    }

    /** Works out (or refreshes) one day's summary and keeps it. */
    public function storeSummary(Carbon $day): DailyReport
    {
        return DailyReport::query()->updateOrCreate(
            ['period' => 'day', 'day' => $day->copy()->timezone(config('guard.timezone'))->toDateString()],
            ['data' => app(DailySummary::class)->for($day)],
        );
    }

    /**
     * The weekly report (on Monday, for the week before) and the monthly one (on the 1st, for the month before),
     * at the daily report hour, each emailed once with its PDF attached. The first time MailBosun runs this it
     * only marks where to start, so it never sends reports for weeks before it was watching.
     *
     * @return int reports sent
     */
    public function sendPeriodReportsIfDue(): int
    {
        $local = now(config('guard.timezone'));
        if ($local->hour < (int) $this->settings->get('daily_report_hour')) {
            return 0;
        }
        $sent = 0;
        foreach (['week' => $local->copy()->startOfWeek(Carbon::MONDAY)->subWeek(), 'month' => $local->copy()->startOfMonth()->subMonthNoOverflow()] as $period => $start) {
            $key = "{$period}_report:last";
            $last = GuardState::read($key);
            if ($last === $start->toDateString()) {
                continue;
            }
            GuardState::write($key, $start->toDateString());
            if ($last === null) {
                continue;
            }
            $this->sendPeriodReport($period, $start);
            $sent++;
        }

        return $sent;
    }

    /** Works out a week's or a month's summary, keeps it, and emails it with the PDF. */
    public function sendPeriodReport(string $period, Carbon $start): DailyReport
    {
        $report = $this->storePeriod($period, $start);
        $previousStart = $period === 'week' ? $start->copy()->subWeek() : $start->copy()->subMonthNoOverflow();
        $previous = DailyReport::query()->where('period', $period)->where('day', $previousStart->toDateString())->value('data');
        $html = $this->summaryEmail($report->data, $previous);
        $pdf = app(ReportPdf::class);
        $attachment = [$pdf->filename($report) => $pdf->render($report, $previous)];

        $subject = $this->summarySubject($report->data, $report->data['label']);
        foreach ($this->recipients() as $to) {
            $this->server->sendMail($to, $subject, $html, $attachment);
        }
        $report->forceFill(['sent_at' => now()])->save();

        return $report;
    }

    /** Works out (or refreshes) a week's or a month's summary and keeps it. */
    public function storePeriod(string $period, Carbon $start): DailyReport
    {
        $summary = app(DailySummary::class);

        return DailyReport::query()->updateOrCreate(
            ['period' => $period, 'day' => $start->copy()->timezone(config('guard.timezone'))->toDateString()],
            ['data' => $period === 'week' ? $summary->forWeek($start) : $summary->forMonth($start)],
        );
    }

    /** @return list<string> */
    private function recipients(): array
    {
        return array_values(array_filter((array) $this->settings->get('alert_emails'), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));
    }
}
