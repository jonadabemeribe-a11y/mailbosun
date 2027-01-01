<?php

namespace App\Guard;

use App\Filament\Pages\Health;
use App\Filament\Pages\Settings as SettingsPage;
use App\Filament\Resources\AlertResource;
use App\Filament\Resources\ForwarderResource;
use App\Filament\Resources\MailboxResource;
use App\Filament\Resources\UserResource;
use App\Models\Alert;
use App\Models\Forwarder;
use App\Models\GuardState;
use App\Models\HealthCheck;
use App\Models\Mailbox;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * One grade, A to F, for how safe the company's email is right now: 100 points, less for each thing
 * that weakens it (a failing health check, a protection switched off, open critical alerts, accounts
 * taken over, mail forwarded outside, unused accounts, old passwords, screen logins without the phone
 * code). Each deduction says what to do about it, worst first.
 */
class SecurityScore
{
    public const GRADES = ['A' => 90, 'B' => 80, 'C' => 70, 'D' => 60];

    public function __construct(private Settings $settings) {}

    /** @return array{score: int, grade: string, items: list<array{area: string, problem: string, fix: string, points: int, url: ?string}>} */
    public function calculate(): array
    {
        $items = [];
        $add = function (string $area, string $problem, string $fix, int $points, ?string $url = null) use (&$items) {
            if ($points > 0) {
                $items[] = compact('area', 'problem', 'fix', 'points', 'url');
            }
        };
        $url = fn (callable $make) => rescue($make, null, false);

        // The watcher itself: nothing else counts if it is not running.
        $run = GuardState::read('runner:last_run');
        if ($run === null || Carbon::parse($run['at'])->lt(now()->subMinutes(10))) {
            $add('Watcher', 'MailBosun\'s watcher is not running, so nothing is being checked', 'Check the cron job on the server (guard:run every minute).', 25);
        }

        // Server health: blocklists, SPF, DKIM, DMARC, certificates, disk.
        foreach (HealthCheck::query()->whereIn('status', ['fail', 'warn'])->get() as $check) {
            $blocklist = str_starts_with($check->check, 'Blocklist');
            $points = $check->status === 'fail' ? ($blocklist ? 12 : 8) : 3;
            $add('Health', "{$check->check}: {$check->detail}", $blocklist ? 'Find what sent spam from the server, then ask the list to remove it.' : 'See the Health page for the record to fix.', $points, $url(fn () => Health::getUrl()));
        }

        // Protections switched off.
        $settingsUrl = $url(fn () => SettingsPage::getUrl());
        $switches = [
            'auto_lock' => [10, 'Accounts are not locked automatically on critical alerts', 'Switch on "Lock accounts automatically" in Settings.'],
            'auto_block_ips' => [8, 'Attacking addresses are not blocked automatically', 'Switch on "Block attacking addresses automatically" in Settings.'],
            'greylisting_enabled' => [5, 'Greylisting is off, so more spam robots get through', 'Switch on Greylisting in Settings.'],
            'phishing_auto_block' => [4, 'Very likely phishing is only reported, not moved to Spam', 'Switch on "Act on very likely phishing by itself" in Settings.'],
            'rotation_enabled' => [6, 'Staff are never asked to change their email password', 'Switch on the 2-month password rule in Settings (sort out shared accounts first).'],
        ];
        // Lite cannot switch these on (they need the server's logs, firewall or root), so they cost it nothing.
        if (Edition::lite()) {
            unset($switches['auto_lock'], $switches['auto_block_ips'], $switches['greylisting_enabled']);
        }
        foreach ($switches as $key => [$points, $problem, $fix]) {
            if (! $this->settings->get($key)) {
                $add('Protection', $problem, $fix, $points, $settingsUrl);
            }
        }

        // Open alerts.
        $critical = Alert::query()->open()->where('severity', 'critical')->count();
        $add('Alerts', "{$critical} critical alert".($critical === 1 ? '' : 's').' not dealt with', 'Open Alerts, act on each one and mark it done.', min(20, $critical * 10), $url(fn () => AlertResource::getUrl('index')));
        $warnings = Alert::query()->open()->where('severity', 'warning')->count();
        $add('Alerts', "{$warnings} warning".($warnings === 1 ? '' : 's').' not looked at', 'Open Alerts and deal with or mute them.', min(8, $warnings), $url(fn () => AlertResource::getUrl('index')));

        // Accounts.
        $accounts = Mailbox::query()->whereNull('removed_at');
        $lockedUrl = fn (string $kind) => $url(fn () => MailboxResource::getUrl('index', ['tableFilters' => ['lock_kind' => ['value' => $kind]]]));
        $taken = (clone $accounts)->lockedFor('break_in')->count();
        $add('Accounts', "{$taken} account".($taken === 1 ? '' : 's').' locked after a possible break-in', 'Check what happened, then set a new password for each; that unlocks it.', min(15, $taken * 5), $lockedUrl('break_in'));
        // Already safe: nobody can log in. Only a small reminder that people are waiting.
        $expired = (clone $accounts)->lockedFor('password')->count();
        $add('Accounts', "{$expired} account".($expired === 1 ? '' : 's').' waiting for a new password (expired, not a break-in)', 'Set a new password for people who still work here, and suspend completely the accounts of those who left.', min(3, $expired), $lockedUrl('password'));
        $outside = Forwarder::query()->where('outside', true)->count();
        $add('Accounts', "{$outside} address".($outside === 1 ? ' forwards' : 'es forward').' mail outside the company', 'Check each forwarder is wanted; remove the rest.', min(9, $outside * 3), $url(fn () => ForwarderResource::getUrl('index')));
        $unused = Mailbox::query()->tap(fn (Builder $q) => UnusedAccounts::scope($q, app(UnusedAccounts::class)->days()))->count();
        $add('Accounts', "{$unused} account".($unused === 1 ? ' looks' : 's look').' unused but can still log in', 'Suspend completely the ones no longer needed, or forward them.', min(8, $unused), $url(fn () => MailboxResource::getUrl('index')));
        $active = (clone $accounts)->where('login_suspended', false)->count();
        $old = (clone $accounts)->where('login_suspended', false)->where('is_shared', false)
            ->where(fn (Builder $q) => $q->whereNull('password_changed_on')->orWhere('password_changed_on', '<', today()->subDays(max(30, (int) $this->settings->get('rotation_days')))))->count();
        if ($active > 0) {
            $add('Accounts', "{$old} of {$active} active accounts have a password older than ".(int) $this->settings->get('rotation_days').' days', 'Ask those staff to change their password (or switch on the password rule).', (int) round(10 * $old / $active), $url(fn () => MailboxResource::getUrl('index')));
        }

        // The screen's own logins.
        $noCode = User::query()->whereNull('two_factor_confirmed_at')->count();
        $add('MailBosun logins', "{$noCode} MailBosun login".($noCode === 1 ? ' has' : 's have').' not set up the phone code yet', 'They are asked at their next login; remove logins nobody uses.', min(10, $noCode * 5), $url(fn () => UserResource::getUrl('index')));

        usort($items, fn (array $a, array $b) => $b['points'] <=> $a['points']);
        $score = max(0, 100 - array_sum(array_column($items, 'points')));

        return ['score' => $score, 'grade' => self::grade($score), 'items' => $items];
    }

    public static function grade(int $score): string
    {
        foreach (self::GRADES as $grade => $from) {
            if ($score >= $from) {
                return $grade;
            }
        }

        return 'F';
    }

    public static function color(string $grade): string
    {
        return ['A' => '#34d399', 'B' => '#a3e635', 'C' => '#fbbf24', 'D' => '#fb923c'][$grade] ?? '#f87171';
    }

    /** Keeps one score a day (the last 90 days) for the trend. */
    public function remember(): void
    {
        $history = (array) GuardState::read('score:history', []);
        $history[now(config('guard.timezone'))->toDateString()] = $this->calculate()['score'];
        ksort($history);
        GuardState::write('score:history', array_slice($history, -90, null, true));
    }
}
