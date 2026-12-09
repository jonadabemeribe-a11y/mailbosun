<?php

namespace App\Guard;

use App\Filament\Resources\OutgoingDeliveryResource;
use App\Models\Mailbox;
use App\Models\OutgoingDelivery;
use Illuminate\Support\Collection;

/**
 * Whether the company's own mail is getting through, from the Deliveries list:
 *  - an account with many bounces in a day (a bad address list, or a hacked account sending junk);
 *  - other mail servers refusing our mail as spam (the server's reputation is in trouble);
 *  - mail to a domain still not delivered after hours of retrying.
 */
class DeliveryHealth
{
    /** Words in a refusal that mean "your server is being treated as spam", not "no such address". */
    private const REPUTATION = '/\b(spamhaus|blocklist|blacklist|block list|black list|listed|blocked|reputation|rbl|dnsbl|spam|5\.7\.1|5\.7\.606|policy)\b/i';

    public function __construct(private Settings $settings, private Alerts $alerts) {}

    /** @return int alerts raised */
    public function check(): int
    {
        $raised = 0;
        $since = now()->subDay();
        $today = now(config('guard.timezone'))->toDateString();
        $minBounces = max(1, (int) $this->settings->get('bounce_alert_min'));
        $minRate = max(1, (int) $this->settings->get('bounce_alert_rate'));

        // 1. Accounts bouncing a lot.
        $perAccount = OutgoingDelivery::query()->where('delivered_at', '>=', $since)->whereNotNull('mailbox_id')
            ->selectRaw("mailbox_id, count(*) as total, sum(case when status = 'bounced' then 1 else 0 end) as bounced")
            ->groupBy('mailbox_id')->get();
        foreach ($perAccount as $row) {
            $bounced = (int) $row->bounced;
            $rate = (int) round(100 * $bounced / max(1, (int) $row->total));
            if ($bounced < $minBounces || $rate < $minRate) {
                continue;
            }
            $mailbox = Mailbox::query()->find($row->mailbox_id);
            $reasons = $this->topReasons(OutgoingDelivery::query()->where('mailbox_id', $row->mailbox_id)->where('status', 'bounced')->where('delivered_at', '>=', $since)->get());
            $this->alerts->raise('warning', 'bounces', $mailbox,
                "{$mailbox?->email}: {$bounced} of {$row->total} emails bounced in the last 24 hours ({$rate}%)",
                ['why' => 'Many bounces mean old or wrong addresses, or that the account is sending mail its owner did not write (a hacked account).',
                    'reasons' => $reasons, 'list' => OutgoingDeliveryResource::getUrl('index', ['tableSearch' => $mailbox?->email])],
                dedupeKey: "bounces:{$row->mailbox_id}:{$today}");
            $raised++;
        }

        // 2. Other servers refusing our mail as spam.
        $refusals = OutgoingDelivery::query()->where('delivered_at', '>=', $since)->whereIn('status', ['bounced', 'retrying'])->whereNotNull('reason')->get()
            ->filter(fn (OutgoingDelivery $d) => preg_match(self::REPUTATION, (string) $d->reason) === 1 && ! preg_match('/user unknown|no such user|does not exist|mailbox unavailable|5\.1\.1/i', (string) $d->reason));
        $domains = $refusals->pluck('recipient_domain')->unique()->values();
        if ($refusals->count() >= 2 && $domains->count() >= 2) {
            $this->alerts->raise('warning', 'reputation', null,
                "Other mail servers refused our mail as spam {$refusals->count()} times in the last 24 hours ({$domains->take(3)->implode(', ')})",
                ['why' => 'The server may be on a blocklist, or an account may be sending junk. Check Health (blocklists) and the accounts that sent these.',
                    'reasons' => $this->topReasons($refusals), 'senders' => $refusals->pluck('sender')->filter()->countBy()->sortDesc()->take(5)->all()],
                dedupeKey: "reputation:{$today}");
            $raised++;
        }

        // 3. Mail stuck: still retrying hours later.
        $stuck = OutgoingDelivery::query()->where('status', 'retrying')->where('first_tried_at', '<', now()->subHours(6))->where('delivered_at', '>=', now()->subDays(3))->get()->groupBy('recipient_domain');
        foreach ($stuck as $domain => $rows) {
            $this->alerts->raise('info', 'delivery_stuck', null,
                "Mail to {$domain} has not gone through for over 6 hours ({$rows->count()} email".($rows->count() === 1 ? '' : 's').')',
                ['reasons' => $this->topReasons($rows), 'senders' => $rows->pluck('sender')->filter()->unique()->values()->take(5)->all()],
                dedupeKey: "stuck:{$domain}:{$today}");
            $raised++;
        }

        return $raised;
    }

    /**
     * @param  Collection<int, OutgoingDelivery>  $rows
     * @return array<string, int>
     */
    private function topReasons(Collection $rows): array
    {
        return $rows->pluck('reason')->filter()->map(fn (string $r) => mb_strimwidth($r, 0, 120, '…'))->countBy()->sortDesc()->take(3)->all();
    }
}
