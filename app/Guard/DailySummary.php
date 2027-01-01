<?php

namespace App\Guard;

use App\Filament\Resources\AlertResource;
use App\Filament\Resources\IncomingMessageResource;
use App\Filament\Resources\MailboxResource;
use App\Models\Alert;
use App\Models\BlockedIp;
use App\Models\ConfigChange;
use App\Models\GuardAction;
use App\Models\HealthCheck;
use App\Models\IncomingMessage;
use App\Models\LoginEvent;
use App\Models\Mailbox;
use App\Models\OutgoingDelivery;
use App\Models\PhishingMessage;
use App\Models\SenderRule;
use App\Models\SentMessage;
use Illuminate\Support\Carbon;

/**
 * The whole security picture for one company calendar day: attacks, blocks, mail
 * in and out, spam and phishing, logins, account locks, protection changes,
 * health and alerts. Used for the morning email and the Reports page.
 */
class DailySummary
{
    public function __construct(private Settings $settings) {}

    /** One company calendar day. @return array<string, mixed> */
    public function for(Carbon $day): array
    {
        $start = $day->copy()->timezone(config('guard.timezone'))->startOfDay();

        return $this->between($start, $start->copy()->addDay(), 'day');
    }

    /** The Monday-to-Sunday week (company time) that $day falls in. @return array<string, mixed> */
    public function forWeek(Carbon $day): array
    {
        $start = $day->copy()->timezone(config('guard.timezone'))->startOfWeek(Carbon::MONDAY);

        return $this->between($start, $start->copy()->addWeek(), 'week');
    }

    /** The calendar month (company time) that $day falls in. @return array<string, mixed> */
    public function forMonth(Carbon $day): array
    {
        $start = $day->copy()->timezone(config('guard.timezone'))->startOfMonth();

        return $this->between($start, $start->copy()->addMonthNoOverflow(), 'month');
    }

    /** What a period is called: "Thursday 12 November 2026", "Week of 9 to 15 November 2026", "November 2026". */
    public static function label(string $period, string $startDate): string
    {
        $start = Carbon::parse($startDate, config('guard.timezone'));

        return match ($period) {
            'week' => 'Week of '.$start->format('j').' to '.$start->copy()->addDays(6)->format('j F Y'),
            'month' => $start->format('F Y'),
            default => $start->format('l j F Y'),
        };
    }

    /**
     * Everything from $start (inclusive) to $end (exclusive), both company times.
     *
     * @return array<string, mixed>
     */
    public function between(Carbon $start, Carbon $end, string $period): array
    {
        $from = $start->copy()->utc();
        $to = $end->copy()->utc();
        $between = fn ($query, string $column) => $query->where($column, '>=', $from)->where($column, '<', $to);

        $failed = $between(LoginEvent::query()->where('success', false), 'last_seen_at');
        $logins = $between(LoginEvent::query()->where('success', true), 'last_seen_at');
        $incoming = $between(IncomingMessage::query(), 'received_at');
        $sent = $between(SentMessage::query(), 'sent_at');
        $blocks = $between(BlockedIp::query(), 'blocked_at');
        $home = array_map('strtoupper', (array) $this->settings->get('home_countries'));

        $statusCount = fn (string $status) => (clone $incoming)->where('status', $status)->count();
        $refusedReasons = (clone $incoming)->where('status', 'rejected')->pluck('reason')
            ->map(fn ($r) => IncomingMessageResource::shortReason($r) ?? 'Other')->countBy()->sortDesc()->take(6)->all();
        $delayedIps = (clone $incoming)->where('status', 'delayed')->distinct()->pluck('ip')->all();
        $cameBack = IncomingMessage::query()->whereIn('ip', $delayedIps)->whereIn('status', ['inbox', 'spam'])->where('received_at', '>=', $from)->distinct()->count('ip');

        $outgoing = $between(OutgoingDelivery::query(), 'delivered_at');

        return [
            'day' => $from->copy()->timezone(config('guard.timezone'))->toDateString(),
            'period' => $period,
            'label' => self::label($period, $from->copy()->timezone(config('guard.timezone'))->toDateString()),
            'attacks' => [
                'wrong_passwords' => (int) (clone $failed)->sum('attempts'),
                'attacking_addresses' => (clone $failed)->distinct()->count('ip'),
                'accounts_targeted' => (clone $failed)->distinct()->count('email'),
                'top_targets' => (clone $failed)->selectRaw('email, sum(attempts) as tries')->groupBy('email')->orderByDesc('tries')->limit(5)->pluck('tries', 'email')->map(fn ($n) => (int) $n)->all(),
                'top_countries' => (clone $failed)->whereNotNull('country')->selectRaw('country, sum(attempts) as tries')->groupBy('country')->orderByDesc('tries')->limit(5)->pluck('tries', 'country')
                    ->mapWithKeys(fn ($n, $c) => [Countries::name($c) => (int) $n])->all(),
            ],
            'blocks' => [
                'automatic' => (clone $blocks)->where('source', 'auto')->count(),
                'by_hand' => (clone $blocks)->where('source', 'manual')->count(),
                'permanent' => (clone $blocks)->whereNull('expires_at')->count(),
                'blocked_now' => BlockedIp::query()->active()->count(),
            ],
            'mail_in' => [
                'total' => (clone $incoming)->count(),
                'delivered' => $statusCount('inbox'),
                'spam' => $statusCount('spam'),
                'refused' => $statusCount('rejected'),
                'delayed' => $statusCount('delayed'),
                'delayed_came_back' => $cameBack,
                'refused_why' => $refusedReasons,
                'top_junk_domains' => (clone $incoming)->whereIn('status', ['spam', 'rejected'])->whereNotNull('from_domain')
                    ->selectRaw('from_domain, count(*) as n')->groupBy('from_domain')->orderByDesc('n')->limit(5)->pluck('n', 'from_domain')->map(fn ($n) => (int) $n)->all(),
                'top_countries' => (clone $incoming)->whereNotNull('country')->where('country', '!=', 'LOCAL')
                    ->selectRaw('country, count(*) as n')->groupBy('country')->orderByDesc('n')->limit(5)->pluck('n', 'country')
                    ->mapWithKeys(fn ($n, $c) => [Countries::name($c) => (int) $n])->all(),
            ],
            'phishing' => [
                'caught' => $between(PhishingMessage::query(), 'created_at')->count(),
                'moved_to_spam' => $between(PhishingMessage::query(), 'created_at')->where('status', 'moved_to_spam')->count(),
                'deleted_by_staff' => $between(PhishingMessage::query(), 'created_at')->where('status', 'deleted')->count(),
                'still_in_inboxes' => PhishingMessage::query()->where('status', 'flagged')->count(),
            ],
            'mail_out' => [
                'sent' => (clone $sent)->count(),
                'outside_recipients' => (int) (clone $sent)->sum('external_recipients'),
                'top_senders' => (clone $sent)->selectRaw('email, count(*) as n')->groupBy('email')->orderByDesc('n')->limit(5)->pluck('n', 'email')->map(fn ($n) => (int) $n)->all(),
                'mass_sending_alerts' => $between(Alert::query()->where('type', 'mass_sending'), 'created_at')->count(),
                // Whether it got through, from the Deliveries list.
                'delivered' => (clone $outgoing)->where('status', 'sent')->count(),
                'bounced' => (clone $outgoing)->where('status', 'bounced')->count(),
                'retrying' => (clone $outgoing)->where('status', 'retrying')->count(),
            ],
            'accounts' => [
                'logged_in' => (clone $logins)->distinct()->count('email'),
                'from_abroad' => (clone $logins)->whereNull('network')->whereNotNull('country')->whereNotIn('country', [...$home, 'LOCAL'])->distinct()->count('email'),
                'new_countries' => $between(Alert::query()->where('type', 'new_country'), 'created_at')->count(),
                'locked_by_guard' => $between(GuardAction::query()->whereIn('type', ['lock', 'suspend_all'])->where('status', 'done'), 'executed_at')->count()
                    + $between(Alert::query()->where('action_taken', 'Account locked and logged out everywhere'), 'created_at')->count(),
                'locked_break_in' => Mailbox::query()->active()->lockedFor('break_in')->count(),
                'locked_password' => Mailbox::query()->active()->lockedFor('password')->count(),
                'locked_now' => Mailbox::query()->active()->where('login_suspended', true)->count(),
                'unused' => Mailbox::query()->tap(fn ($q) => UnusedAccounts::scope($q, app(UnusedAccounts::class)->days()))->count(),
                'unused_url' => MailboxResource::getUrl('index', ['tableFilters' => ['unused' => ['isActive' => true]]]),
                'passwords_changed' => $between(ConfigChange::query()->where('kind', 'password_changed'), 'detected_at')->count(),
            ],
            'protection' => [
                'senders_blocked' => $between(SenderRule::query()->where('kind', 'block'), 'created_at')->count(),
                'senders_trusted' => $between(SenderRule::query()->where('kind', 'trust'), 'created_at')->count(),
                'forwarders_added' => $between(ConfigChange::query()->where('kind', 'forwarder_added'), 'detected_at')->count(),
                'countries_refused' => count((array) $this->settings->get('blocked_mail_countries')),
            ],
            'alerts' => [
                'critical' => $between(Alert::query()->where('severity', 'critical'), 'created_at')->count(),
                'warning' => $between(Alert::query()->where('severity', 'warning'), 'created_at')->count(),
                'info' => $between(Alert::query()->where('severity', 'info'), 'created_at')->count(),
                'open_now' => Alert::query()->open()->whereIn('severity', ['critical', 'warning'])->count(),
            ],
            // What still needs someone to look at it, most serious first.
            'pending' => Alert::query()->open()->whereIn('severity', ['critical', 'warning'])->with('mailbox')
                ->orderByRaw("case severity when 'critical' then 0 else 1 end")->latest('id')->limit(15)->get()
                ->map(fn (Alert $a) => [
                    'severity' => $a->severity,
                    'title' => $a->title,
                    'when' => $a->created_at->copy()->timezone(config('guard.timezone'))->format('j M, H:i'),
                    'done' => $a->action_taken,
                    'url' => $a->mailbox ? MailboxResource::getUrl('view', ['record' => $a->mailbox]) : AlertResource::getUrl('index'),
                ])->all(),
            'health' => [
                'checks' => HealthCheck::query()->count(),
                'failing' => HealthCheck::query()->where('status', 'fail')->pluck('check')->all(),
                'warnings' => HealthCheck::query()->where('status', 'warn')->pluck('check')->all(),
            ],
        ];
    }
}
