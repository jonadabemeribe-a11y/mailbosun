<?php

namespace App\Console\Commands;

use App\Guard\AccountDiscovery;
use App\Guard\Accounts;
use App\Guard\ActionRunner;
use App\Guard\ConfigScanner;
use App\Guard\CountryBlocker;
use App\Guard\DeliveryHealth;
use App\Guard\Detector;
use App\Guard\DmarcReader;
use App\Guard\Edition;
use App\Guard\HealthCheck;
use App\Guard\Hub;
use App\Guard\HubReport;
use App\Guard\IpDefense;
use App\Guard\LocationDatabase;
use App\Guard\LoginCheck;
use App\Guard\LogParser;
use App\Guard\LogReader;
use App\Guard\MailFlow;
use App\Guard\Notifier;
use App\Guard\OutgoingFlow;
use App\Guard\PasswordRule;
use App\Guard\PhishingScanner;
use App\Guard\Protections;
use App\Guard\Scratch;
use App\Guard\SecurityScore;
use App\Guard\SenderReputation;
use App\Guard\Settings;
use App\Guard\SmartGreylist;
use App\Guard\SpamDigest;
use App\Guard\SpamPrefs;
use App\Guard\StorageWatch;
use App\Guard\UnusedAccounts;
use App\Models\Alert;
use App\Models\GuardAction;
use App\Models\GuardState;
use App\Models\HubServer;
use App\Models\IncomingMessage;
use App\Models\LoginEvent;
use App\Models\OutgoingDelivery;
use App\Models\SentMessage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * One pass of MailBosun, run every minute by root's cron on the mail server:
 * read new log lines, carry out actions asked for on the screen, and every few
 * minutes scan accounts, phishing and the password rule; then send alerts.
 */
#[Signature('guard:run')]
#[Description('Read the mail logs, act on requests and send alerts (root cron, every minute)')]
class GuardRun extends Command
{
    /** Steps built on the server's logs, firewall or server-wide settings. */
    public const NOT_IN_LITE = ['storage', 'logs', 'ip_defense', 'reputation', 'greylist_trust', 'countries', 'login_check', 'delivery'];

    public function handle(Settings $settings, LogReader $reader, LogParser $parser, Detector $detector, MailFlow $flow, ActionRunner $actions, ConfigScanner $config, PhishingScanner $phishing, PasswordRule $passwords, Protections $protections, Notifier $notifier): int
    {
        if (! config('guard.runner')) {
            $this->error('This copy is not the server runner (GUARD_RUNNER is off).');

            return self::FAILURE;
        }

        $lock = fopen(storage_path('guard-run.lock'), 'c');
        if (! flock($lock, LOCK_EX | LOCK_NB)) {
            return self::SUCCESS;
        }

        $settings->fresh();
        app(Accounts::class)->fresh();
        $steps = [
            'scratch' => fn () => Scratch::clear(),
            'storage' => fn () => ! config('guard.storage_watch') ? null : $this->every('storage', 30, fn () => app(StorageWatch::class)->check()),
            'domains' => fn () => $this->every('domains', 60, fn () => app(AccountDiscovery::class)->scan()),
            'config' => fn () => $this->every('config', 5, fn () => $config->scan()),
            'logs' => fn () => $this->readLogs($reader, $parser, $detector, $flow),
            'actions' => fn () => $actions->runPending(),
            'protections' => fn () => $this->every('protections', 1, fn () => $protections->sync()),
            'ip_defense' => fn () => [app(IpDefense::class)->expire(), app(IpDefense::class)->evaluate()],
            'sender_rules' => fn () => $this->every('sender_rules', 2, fn () => app(SpamPrefs::class)->sync()),
            'reputation' => fn () => $this->every('reputation', 30, fn () => app(SenderReputation::class)->evaluate()),
            'greylist_trust' => fn () => $this->every('greylist_trust', 10, fn () => app(SmartGreylist::class)->trustProven()),
            'countries' => fn () => $this->every('countries', 2, fn () => app(CountryBlocker::class)->sync(config('guard.paths.blocked_countries'), config('guard.paths.country_ranges'))),
            'health' => fn () => ! config('guard.health_checks') ? null : (GuardState::read('health:requested')
                ? tap(app(HealthCheck::class)->run(), fn () => GuardState::write('health:requested', null))
                : $this->every('health', 24 * 60, fn () => app(HealthCheck::class)->run())),
            'phishing' => fn () => $this->every('phishing', 5, fn () => $phishing->scan()),
            'passwords' => fn () => $this->every('passwords', 30, fn () => $passwords->apply()),
            'login_check' => fn () => app(LoginCheck::class)->askPending(),
            'hub_report' => fn () => $this->every('hub_report', 5, fn () => app(HubReport::class)->send()),
            'hub_watch' => fn () => HubServer::query()->exists() ? $this->every('hub_watch', 5, fn () => app(Hub::class)->watch()) : null,
            'critical' => fn () => $notifier->sendCritical(),
            'push' => fn () => $notifier->pushNew(),
            'report' => fn () => $notifier->sendDailyReportIfDue(),
            'period_reports' => fn () => $notifier->sendPeriodReportsIfDue(),
            'sms' => fn () => $notifier->textNew(),
            'score' => fn () => $this->every('score', 6 * 60, fn () => app(SecurityScore::class)->remember()),
            'dmarc' => fn () => $this->every('dmarc', 15, fn () => app(DmarcReader::class)->scan()),
            'delivery' => fn () => $this->every('delivery', 30, fn () => app(DeliveryHealth::class)->check()),
            'unused' => fn () => $this->every('unused', 24 * 60, fn () => app(UnusedAccounts::class)->scan()),
            'spam_digest' => fn () => app(SpamDigest::class)->sendIfDue(),
            'prune' => fn () => $this->every('prune', 24 * 60, fn () => $this->prune($settings)),
            'locations' => fn () => config('guard.location_updates') ? $this->every('locations', 24 * 60, fn () => app(LocationDatabase::class)->refreshIfOld()) : null,
        ];

        // Lite (one cPanel account, no root) cannot read the server's logs or use its firewall.
        if (Edition::lite()) {
            $steps = array_diff_key($steps, array_flip(self::NOT_IN_LITE));
        }

        $errors = [];
        foreach ($steps as $name => $step) {
            try {
                $step();
            } catch (Throwable $e) {
                $errors[$name] = mb_substr($e->getMessage(), 0, 500);
                report($e);
            }
        }

        GuardState::write('runner:last_run', ['at' => now()->toDateTimeString(), 'errors' => $errors]);
        flock($lock, LOCK_UN);

        return $errors === [] ? self::SUCCESS : self::FAILURE;
    }

    private function readLogs(LogReader $reader, LogParser $parser, Detector $detector, MailFlow $flow): void
    {
        // The Exim log is read once here and split: incoming mail for the map, logins and sending for intruders.
        $eximLines = $reader->newLines(config('guard.paths.exim_log'));
        // While the live watcher (guard:tail) is running it records incoming and outgoing mail within seconds; otherwise do it here.
        $heartbeat = GuardState::read('tail:heartbeat');
        $liveWatcherRunning = $heartbeat !== null && Carbon::parse($heartbeat)->gt(now()->subMinute());
        $sending = app(OutgoingFlow::class);
        foreach ($liveWatcherRunning ? [] : $eximLines as $line) {
            if (($incoming = $parser->eximIncoming($line)) !== null) {
                $flow->record($incoming);
            }
            if (($outgoing = $parser->eximOutgoing($line)) !== null) {
                $sending->record($outgoing);
            }
        }

        $sources = [
            'maillog' => fn (string $line) => $parser->maillog($line),
            'exim_log' => fn (string $line) => $parser->exim($line),
            'session_log' => fn (string $line) => $parser->sessionLog($line),
            'login_log' => fn (string $line) => $parser->loginLog($line),
        ];
        $watched = array_map(fn (string $domain) => '@'.$domain, app(Accounts::class)->domains());

        foreach ($sources as $path => $parse) {
            foreach ($path === 'exim_log' ? $eximLines : $reader->newLines(config("guard.paths.{$path}")) as $line) {
                $event = $parse($line);
                if ($event !== null && collect($watched)->contains(fn (string $d) => str_ends_with($event['email'], $d))) {
                    $detector->handle($event);
                }
            }
        }
    }

    /** Runs $work at most once every $minutes. */
    private function every(string $name, int $minutes, callable $work): mixed
    {
        $last = GuardState::read("every:{$name}");
        // Minutes since the last run (diffInMinutes from the earlier time, so it is never negative).
        if ($last !== null && Carbon::parse($last)->diffInMinutes(now()) < $minutes) {
            return null;
        }
        GuardState::write("every:{$name}", now()->toDateTimeString());

        return $work();
    }

    private function prune(Settings $settings): void
    {
        $before = now()->subDays(max(30, (int) $settings->get('keep_days')));
        LoginEvent::query()->where('last_seen_at', '<', $before)->delete();
        SentMessage::query()->where('sent_at', '<', $before)->delete();
        IncomingMessage::query()->where('received_at', '<', $before)->delete();
        OutgoingDelivery::query()->where('delivered_at', '<', $before)->delete();
        Alert::query()->where('status', '!=', 'open')->where('updated_at', '<', $before)->delete();
        GuardAction::query()->where('status', '!=', 'pending')->where('updated_at', '<', $before->copy()->subDays(275))->delete();
    }
}
