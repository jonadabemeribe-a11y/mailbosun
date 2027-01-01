<?php

namespace App\Filament\Widgets;

use App\Filament\Pages\Health;
use App\Filament\Resources\AlertResource;
use App\Filament\Resources\BlockedIpResource;
use App\Filament\Resources\IncomingMessageResource;
use App\Filament\Resources\LoginEventResource;
use App\Filament\Resources\MailboxResource;
use App\Filament\Resources\PhishingMessageResource;
use App\Filament\Resources\SentMessageResource;
use App\Guard\Countries;
use App\Guard\Edition;
use App\Guard\Settings;
use App\Guard\Trends;
use App\Models\Alert;
use App\Models\BlockedIp;
use App\Models\HealthCheck;
use App\Models\IncomingMessage;
use App\Models\LoginEvent;
use App\Models\Mailbox;
use App\Models\PhishingMessage;
use App\Models\SentMessage;
use Filament\Widgets\Widget;

/**
 * The key numbers, each with its trend: alerts, logins, wrong passwords, blocked addresses,
 * mail in and out, phishing and the email accounts. Each tile opens the list behind its number.
 */
class KeyNumbers extends Widget
{
    protected static string $view = 'filament.widgets.key-numbers';

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected static bool $isLazy = false;

    protected static ?string $pollingInterval = '15s';

    /** @return array{tiles: list<array<string, mixed>>} */
    protected function getViewData(): array
    {
        $trends = app(Trends::class);
        $today = now(config('guard.timezone'))->startOfDay()->utc();
        $home = array_map('strtoupper', (array) app(Settings::class)->get('home_countries'));
        $homeName = count($home) === 1 ? Countries::name($home[0]) : 'home countries';

        $critical = Alert::query()->open()->where('severity', 'critical')->count();
        $warnings = Alert::query()->open()->where('severity', 'warning')->count();

        $logins = LoginEvent::query()->where('success', true)->where('last_seen_at', '>=', $today);
        $abroad = LoginEventResource::abroad(clone $logins)->distinct()->count('email');
        $failed = LoginEvent::query()->where('success', false)->where('last_seen_at', '>=', $today);
        $blockedToday = BlockedIp::query()->where('source', 'auto')->where('blocked_at', '>=', $today)->count();

        $incoming = IncomingMessage::query()->where('received_at', '>=', $today);
        $spam = (clone $incoming)->where('status', 'spam')->count();
        $refused = (clone $incoming)->where('status', 'rejected')->count();
        $delayed = (clone $incoming)->where('status', 'delayed')->count();
        $received = (clone $incoming)->whereIn('status', ['inbox', 'spam'])->count();
        $sent = SentMessage::query()->where('sent_at', '>=', $today);
        $flagged = PhishingMessage::query()->where('status', 'flagged')->count();

        $accounts = Mailbox::query()->active();
        $total = (clone $accounts)->count();
        $locked = (clone $accounts)->where('login_suspended', true)->count();
        $breakIns = (clone $accounts)->lockedFor('break_in')->count();
        $expired = (clone $accounts)->lockedFor('password')->count();
        $oldPasswords = (clone $accounts)->where('login_suspended', false)
            ->where(fn ($q) => $q->whereNull('password_changed_on')->orWhere('password_changed_on', '<', today()->subDays(60)))->count();

        $tiles = [
            [
                'label' => 'Open alerts', 'icon' => 'heroicon-o-bell-alert', 'value' => $critical + $warnings,
                'sub' => $critical || $warnings ? "{$critical} critical · {$warnings} ".str('warning')->plural($warnings) : 'Nothing waiting', 'tone' => $critical ? 'bad' : ($warnings ? 'warn' : 'good'),
                'url' => AlertResource::getUrl('index'), 'trend' => $trends->daily(Alert::query()->whereIn('severity', ['critical', 'warning']), 'created_at'), 'color' => '#f87171', 'unit' => 'alerts',
                'frame' => $critical ? 'alert-bad' : ($warnings ? 'alert-warn' : ''),
            ],
            [
                'logs' => true,
                'label' => 'Logins today', 'icon' => 'heroicon-o-finger-print', 'value' => (clone $logins)->distinct()->count('email'), 'suffix' => 'accounts',
                'sub' => $abroad ? "{$abroad} from outside {$homeName}" : "All from {$homeName} or Outlook/Gmail", 'tone' => $abroad ? 'warn' : 'good',
                'url' => LoginEventResource::getUrl('index', ['tableFilters' => ['success' => ['value' => '1'], 'today' => ['isActive' => '1']]]),
                'trend' => $trends->hourly(LoginEvent::query()->where('success', true), 'last_seen_at'), 'color' => '#38bdf8', 'unit' => 'logins',
            ],
            [
                'logs' => true,
                'label' => 'Wrong passwords today', 'icon' => 'heroicon-o-key', 'value' => (int) (clone $failed)->sum('attempts'),
                'sub' => (clone $failed)->distinct()->count('ip').' addresses trying', 'tone' => '',
                'url' => LoginEventResource::getUrl('index', ['tableFilters' => ['success' => ['value' => '0'], 'today' => ['isActive' => '1']]]),
                'trend' => $trends->hourly(LoginEvent::query()->where('success', false), 'last_seen_at', sum: 'attempts'), 'color' => '#fb923c', 'unit' => 'tries',
            ],
            [
                'logs' => true,
                'label' => 'Blocked addresses', 'icon' => 'heroicon-o-no-symbol', 'value' => BlockedIp::query()->active()->count(),
                'sub' => $blockedToday.' blocked automatically today', 'tone' => '',
                'url' => BlockedIpResource::getUrl('index'), 'trend' => $trends->daily(BlockedIp::query(), 'blocked_at'), 'color' => '#a78bfa', 'unit' => 'blocked',
            ],
            [
                'logs' => true,
                'label' => 'Mail received today', 'icon' => 'heroicon-o-inbox-arrow-down', 'value' => $received,
                'sub' => "{$spam} to Spam · {$refused} refused · {$delayed} delayed", 'tone' => '',
                'url' => IncomingMessageResource::getUrl('index', ['tableFilters' => ['today' => ['isActive' => '1']]]),
                'trend' => $trends->daily(IncomingMessage::query(), 'received_at'), 'color' => '#34d399', 'unit' => 'emails',
            ],
            [
                'logs' => true,
                'label' => 'Emails sent today', 'icon' => 'heroicon-o-paper-airplane', 'value' => (clone $sent)->count(),
                'sub' => (int) (clone $sent)->sum('external_recipients').' outside recipients', 'tone' => '',
                'url' => SentMessageResource::getUrl('index', ['tableFilters' => ['today' => ['isActive' => '1']]]),
                'trend' => $trends->hourly(SentMessage::query(), 'sent_at'), 'color' => '#38bdf8', 'unit' => 'emails',
            ],
            [
                'label' => 'Phishing in inboxes', 'icon' => 'heroicon-o-shield-exclamation', 'value' => $flagged,
                'sub' => PhishingMessage::query()->where('created_at', '>=', $today)->count().' caught today', 'tone' => $flagged ? 'warn' : 'good',
                'url' => PhishingMessageResource::getUrl('index', ['tableFilters' => ['status' => ['value' => 'flagged']]]),
                'trend' => $trends->daily(PhishingMessage::query(), 'created_at'), 'color' => '#fbbf24', 'unit' => 'caught',
            ],
            [
                'label' => 'Email accounts', 'icon' => 'heroicon-o-users', 'value' => $total,
                'sub' => $total - $locked.' active · '.$locked.' locked', 'tone' => $breakIns ? 'bad' : '',
                'url' => MailboxResource::getUrl('index'),
                'extra' => [
                    ['text' => $oldPasswords.' '.str('password')->plural($oldPasswords).' over 2 months old', 'tone' => $oldPasswords ? 'warn' : 'good',
                        'url' => MailboxResource::getUrl('index', ['tableFilters' => ['old_password' => ['isActive' => '1'], 'locked' => ['value' => '0']]])],
                    ['text' => $breakIns ? $breakIns.' locked after a possible break-in' : 'No account locked for a break-in', 'tone' => $breakIns ? 'bad' : 'good',
                        'url' => MailboxResource::getUrl('index', ['tableFilters' => $breakIns ? ['lock_kind' => ['value' => 'break_in']] : ['locked' => ['value' => '1']]])],
                    ...($expired ? [['text' => $expired.' waiting for a new password', 'tone' => '',
                        'url' => MailboxResource::getUrl('index', ['tableFilters' => ['lock_kind' => ['value' => 'password']]])]] : []),
                ],
            ],
        ];

        if (! Edition::lite()) {
            return ['tiles' => $tiles];
        }

        // Lite cannot read the server's logs: no login or mail tiles, the health checks instead.
        $failing = HealthCheck::query()->where('status', 'fail')->count();
        $tiles = array_values(array_filter($tiles, fn (array $tile) => empty($tile['logs'])));
        $tiles[] = [
            'label' => 'Health checks', 'icon' => 'heroicon-o-heart', 'value' => HealthCheck::query()->where('status', 'ok')->count(), 'suffix' => 'passing',
            'sub' => $failing ? "{$failing} failing: blocklists, records or certificates" : 'Blocklists, records and certificates', 'tone' => $failing ? 'bad' : 'good',
            'url' => Health::getUrl(),
        ];

        return ['tiles' => $tiles];
    }
}
