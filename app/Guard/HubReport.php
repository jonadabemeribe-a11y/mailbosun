<?php

namespace App\Guard;

use App\Models\Alert;
use App\Models\BlockedIp;
use App\Models\GuardState;
use App\Models\HealthCheck;
use App\Models\IncomingMessage;
use App\Models\LoginEvent;
use App\Models\Mailbox;
use App\Models\PhishingMessage;
use Illuminate\Support\Facades\Http;

/**
 * For a server looked after by an IT support company: every 5 minutes, a short status report to
 * their central dashboard (the "hub"). Only counts, the grade and the titles of the open alerts go
 * (a title may name an account): no email contents, no passwords, nothing the hub could use to get in.
 */
class HubReport
{
    public function __construct(private Settings $settings, private Status $status, private SecurityScore $score) {}

    /** @return bool|null null when no hub is set, otherwise whether the hub took the report */
    public function send(): ?bool
    {
        $url = rtrim((string) $this->settings->get('hub_url'), '/');
        $token = (string) $this->settings->get('hub_token');
        if ($url === '' || $token === '') {
            return null;
        }

        try {
            // Named, so web firewalls such as ModSecurity (which refuse anonymous tools like curl) let it through.
            $response = Http::withToken($token)->withUserAgent('MailBosun/'.$this->version().' (central dashboard report)')->acceptJson()->timeout(15)->post($url.'/hub/report', $this->snapshot());
            $ok = $response->successful();
            $result = $ok ? 'Sent' : 'Refused by the dashboard ('.$response->status().($response->status() === 401 ? ': the key is wrong or was withdrawn' : '').')';
        } catch (\Throwable $e) {
            $ok = false;
            $result = 'Could not reach the dashboard: '.mb_strimwidth($e->getMessage(), 0, 160, '…');
        }
        GuardState::write('hub:last', ['at' => now()->toDateTimeString(), 'ok' => $ok, 'result' => $result]);

        return $ok;
    }

    /** @return array<string, mixed> */
    public function snapshot(): array
    {
        $score = $this->score->calculate();
        $alerts = $this->status->alerts();
        $today = now(config('guard.timezone'))->startOfDay()->utc();

        return [
            'company' => config('guard.company'),
            'domain' => Company::domain(),
            'url' => config('app.url'),
            'version' => $this->version(),
            'score' => $score['score'],
            'grade' => $score['grade'],
            'alerts' => [
                'critical' => $alerts['critical'],
                'warnings' => $alerts['warnings'],
                'open' => Alert::query()->open()->whereIn('severity', ['critical', 'warning'])->latest('id')->limit(5)->get()
                    ->map(fn (Alert $a) => ['id' => $a->id, 'severity' => $a->severity, 'title' => mb_strimwidth($a->title, 0, 200, '…'), 'at' => $a->created_at->toIso8601String()])->all(),
            ],
            'watcher' => $this->status->watcher()[1],
            'health_failing' => HealthCheck::query()->where('status', 'fail')->pluck('check')->take(10)->values()->all(),
            'today' => [
                'mail_in' => IncomingMessage::query()->where('received_at', '>=', $today)->count(),
                'failed_logins' => (int) LoginEvent::query()->where('success', false)->where('last_seen_at', '>=', $today)->sum('attempts'),
                'phishing' => PhishingMessage::query()->where('created_at', '>=', $today)->count(),
            ],
            'blocked_ips' => BlockedIp::query()->active()->count(),
            'mailboxes' => Mailbox::query()->active()->count(),
            'locked' => Mailbox::query()->active()->where('locked_by_guard', true)->count(),
        ];
    }

    /** The release this server runs (the VERSION file a release carries), or "dev". */
    private function version(): string
    {
        return trim((string) @file_get_contents(base_path('VERSION'))) ?: 'dev';
    }
}
