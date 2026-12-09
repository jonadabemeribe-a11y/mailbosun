<?php

namespace App\Guard;

use App\Filament\Resources\BlockedIpResource;
use App\Filament\Resources\IncomingMessageResource;
use App\Filament\Resources\LoginEventResource;
use App\Filament\Resources\OutgoingDeliveryResource;
use App\Filament\Resources\PhishingMessageResource;
use App\Models\BlockedIp;
use App\Models\IncomingMessage;
use App\Models\LoginEvent;
use App\Models\Mailbox;
use App\Models\OutgoingDelivery;
use App\Models\PhishingMessage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * What the live mail map shows: each email coming in (sender's city to the company)
 * and going out (the company to the receiving mail server's city), the last hour's
 * counts, the routes summed up over a period, and the last 24 hours for the replay.
 */
class MailMapData
{
    public function __construct(private Geo $geo) {}

    /** @return array<string, mixed> what the map needs to start */
    public function initial(): array
    {
        return [
            'home' => Company::homePoint(),
            'last' => $this->lastIds(),
            'feed' => $this->recent(40),
            'counters' => $this->counters(),
            // For "Send a real test email": where it can go (the first alert address) and the mailboxes replies can come back to.
            'test' => [
                'to' => (string) (app(Settings::class)->get('alert_emails')[0] ?? ''),
                'mailboxes' => Mailbox::query()->active()->where('login_suspended', false)->where('incoming_suspended', false)->orderBy('email')->pluck('email')->all(),
            ],
        ];
    }

    /** @return array{in: int, out: int, threat: int} the newest incoming id; the time (unix seconds) of the newest outgoing attempt and of now, for threats */
    public function lastIds(): array
    {
        $newestOut = OutgoingDelivery::query()->max('delivered_at');

        return ['in' => (int) IncomingMessage::query()->max('id'), 'out' => $newestOut ? Carbon::parse($newestOut)->getTimestamp() : 0, 'threat' => now()->getTimestamp()];
    }

    /**
     * Everything since what the page last saw, oldest first. Incoming mail is followed by id; outgoing
     * mail and threats by time, because their rows change (a retried delivery goes through, more wrong
     * passwords are counted on the same row): the same second is sent again and the page drops repeats.
     *
     * @return array{mail: list<array<string, mixed>>, last: array{in: int, out: int, threat: int}, counters: array<string, mixed>}
     */
    public function since(int $afterIn, int $outSince, int $threatSince = 0): array
    {
        $in = IncomingMessage::query()->where('id', '>', $afterIn)->orderBy('id')->limit(60)->get();
        $out = OutgoingDelivery::query()->where('delivered_at', '>=', date('Y-m-d H:i:s', $outSince))->orderBy('delivered_at')->limit(60)->get();
        $threatSince = $threatSince > 0 ? $threatSince : now()->getTimestamp();
        $threats = $this->threatsBetween(Carbon::createFromTimestamp($threatSince), now(), 60);

        return [
            'mail' => $in->map(fn (IncomingMessage $m) => $this->incoming($m))
                ->concat($out->map(fn (OutgoingDelivery $d) => $this->outgoing($d)))
                ->concat($threats)
                ->sortBy('at')->values()->all(),
            'last' => [
                'in' => $in->isEmpty() ? $afterIn : (int) $in->last()->id,
                'out' => $out->isEmpty() ? $outSince : $out->last()->delivered_at->getTimestamp(),
                'threat' => $threats->isEmpty() ? $threatSince : intdiv((int) $threats->max('at'), 1000),
            ],
            'counters' => $this->counters(),
        ];
    }

    /** @return list<array<string, mixed>> the newest $count emails both ways and threats, newest first */
    public function recent(int $count): array
    {
        return IncomingMessage::query()->latest('id')->limit($count)->get()->map(fn (IncomingMessage $m) => $this->incoming($m))
            ->concat(OutgoingDelivery::query()->latest('id')->limit($count)->get()->map(fn (OutgoingDelivery $d) => $this->outgoing($d)))
            ->concat($this->threatsBetween(now()->subDay(), now(), 10))
            ->sortByDesc('at')->take($count)->values()->all();
    }

    /** @return list<array<string, mixed>> the last 24 hours both ways and the threats, oldest first, for the replay */
    public function replay(): array
    {
        $since = now()->subDay();

        return IncomingMessage::query()->where('received_at', '>=', $since)->orderBy('received_at')->limit(3000)->get()
            ->map(fn (IncomingMessage $m) => $this->incoming($m))
            ->concat(OutgoingDelivery::query()->where('delivered_at', '>=', $since)->orderBy('delivered_at')->limit(1000)->get()
                ->map(fn (OutgoingDelivery $d) => $this->outgoing($d)))
            ->concat($this->threatsBetween($since, now(), 500))
            ->sortBy('at')->values()->all();
    }

    /**
     * Attacks and warnings for the map: wrong passwords (from where, on which account), staff logins from
     * abroad, addresses blocked at the firewall, and phishing emails found in an inbox (placed where that
     * sender's mail came from, when known).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function threatsBetween(\DateTimeInterface $from, \DateTimeInterface $to, int $limit): Collection
    {
        $home = array_map('strtoupper', (array) app(Settings::class)->get('home_countries'));
        $logins = LoginEvent::query()->whereBetween('last_seen_at', [$from, $to])
            ->where(fn (Builder $q) => $q->where('success', false)
                ->orWhere(fn (Builder $abroad) => $abroad->whereNull('network')->whereNotNull('country')->whereNotIn('country', [...$home, 'LOCAL'])))
            ->orderBy('last_seen_at')->limit($limit)->get();
        $blocks = BlockedIp::query()->whereBetween('blocked_at', [$from, $to])->orderBy('blocked_at')->limit($limit)->get();
        $phishing = PhishingMessage::query()->with('mailbox')->whereBetween('created_at', [$from, $to])->orderBy('created_at')->limit($limit)->get();

        return $logins->map(fn (LoginEvent $e) => $this->threat($e->success ? 'abroad' : 'guess', 'l'.$e->id, $e->last_seen_at, $e->ip, [
            'from' => $e->ip, 'to' => $e->email, 'label' => $e->ip,
            'subject' => $e->success ? "{$e->email} logged in from ".Countries::name($e->country)
                : $e->attempts.' wrong password'.($e->attempts === 1 ? '' : 's')." for {$e->email} ({$e->service})",
            'url' => LoginEventResource::getUrl('index', ['tableSearch' => $e->ip]),
            // Clicking an attack on the map opens the attacker's card (not for staff logging in from abroad).
            'attacker' => $e->success ? null : $e->ip,
        ]))->concat($blocks->map(fn (BlockedIp $b) => $this->threat('blocked', 'b'.$b->id, $b->blocked_at, $b->ip, [
            'from' => $b->ip, 'to' => 'firewall', 'label' => $b->ip, 'subject' => 'Blocked: '.$b->reason,
            'url' => BlockedIpResource::getUrl('index', ['tableSearch' => $b->ip]),
            'attacker' => $b->ip,
        ])))->concat($phishing->map(function (PhishingMessage $p) {
            $origin = IncomingMessage::query()->where('from_address', $p->from_address)->whereNotNull('latitude')->latest('id')->first();

            return $this->threat('phishing', 'p'.$p->id, $p->created_at, $origin?->ip, [
                'from' => $p->from_address, 'to' => $p->mailbox?->email, 'label' => $p->from_address ? substr(strrchr($p->from_address, '@'), 1) : null,
                'subject' => $p->subject, 'danger' => 'phishing',
                'url' => PhishingMessageResource::getUrl('index', ['tableSearch' => $p->subject ?: (string) $p->from_address]),
                'attacker' => $origin?->ip,
            ], $origin);
        }));
    }

    /**
     * @param  array<string, mixed>  $fields
     * @return array<string, mixed>
     */
    private function threat(string $status, string $key, \DateTimeInterface $at, ?string $ip, array $fields, ?IncomingMessage $origin = null): array
    {
        $place = $origin !== null
            ? ['country' => $origin->country, 'city' => $origin->city, 'latitude' => $origin->latitude, 'longitude' => $origin->longitude]
            : ($ip !== null ? $this->geo->place($ip) : ['country' => null, 'city' => null, 'latitude' => null, 'longitude' => null]);
        $when = Carbon::instance($at);

        return [
            'key' => $key,
            'dir' => 'threat',
            'at' => $when->getTimestamp() * 1000,
            'time' => $when->copy()->timezone(config('guard.timezone'))->format('H:i:s'),
            'status' => $status,
            'reason' => null,
            'danger' => null,
            ...$fields,
            'country' => $place['country'],
            'countryName' => Countries::name($place['country']),
            'place' => $this->place($place['city'], $place['country']),
            'latitude' => $place['latitude'],
            'longitude' => $place['longitude'],
        ];
    }

    /** @return array{in: list<int>, out: list<int>} emails per minute over the last hour, oldest first */
    public function perMinute(): array
    {
        $start = now()->subHour()->startOfMinute();
        $bucket = function (Collection $times) use ($start): array {
            $counts = array_fill(0, 60, 0);
            foreach ($times as $time) {
                $minute = (int) floor(($time->getTimestamp() - $start->getTimestamp()) / 60);
                if ($minute >= 0 && $minute < 60) {
                    $counts[$minute]++;
                }
            }

            return $counts;
        };

        return [
            'in' => $bucket(IncomingMessage::query()->where('received_at', '>=', $start)->pluck('received_at')->map(fn ($t) => Carbon::parse($t))),
            'out' => $bucket(OutgoingDelivery::query()->where('delivered_at', '>=', $start)->pluck('delivered_at')->map(fn ($t) => Carbon::parse($t))),
        ];
    }

    /** @return list<array<string, mixed>> routes summed over the last $days days, both ways */
    public function routes(int $days): array
    {
        $days = in_array($days, [1, 7, 30], true) ? $days : 1;

        return Cache::remember("mail-map-routes-v2-{$days}", 60, function () use ($days) {
            $since = now()->subDays($days);
            $in = IncomingMessage::query()->where('received_at', '>=', $since)->whereNotNull('latitude')
                ->get(['country', 'city', 'latitude', 'longitude', 'status', 'from_domain']);
            $out = OutgoingDelivery::query()->where('delivered_at', '>=', $since)->whereNotNull('latitude')
                ->get(['country', 'city', 'latitude', 'longitude', 'status', 'recipient_domain']);

            return [
                ...$this->group($in, 'in', ['inbox', 'spam', 'rejected', 'delayed'], 'from_domain'),
                ...$this->group($out, 'out', ['sent', 'retrying', 'bounced'], 'recipient_domain'),
            ];
        });
    }

    /** @return array<string, int|list<string>> the last 60 minutes, both ways */
    public function counters(): array
    {
        $in = IncomingMessage::query()->where('received_at', '>=', now()->subHour())->get(['status', 'country']);
        $out = OutgoingDelivery::query()->where('delivered_at', '>=', now()->subHour())->get(['status']);

        return [
            'inbox' => $in->where('status', 'inbox')->count(),
            'spam' => $in->where('status', 'spam')->count(),
            'rejected' => $in->where('status', 'rejected')->count(),
            'delayed' => $in->where('status', 'delayed')->count(),
            'sent' => $out->where('status', 'sent')->count(),
            'retrying' => $out->where('status', 'retrying')->count(),
            'bounced' => $out->where('status', 'bounced')->count(),
            'guesses' => (int) LoginEvent::query()->where('success', false)->where('last_seen_at', '>=', now()->subHour())->sum('attempts'),
            'blocked' => BlockedIp::query()->where('blocked_at', '>=', now()->subHour())->count(),
            'phishing' => PhishingMessage::query()->where('created_at', '>=', now()->subHour())->count(),
            'countries' => $in->pluck('country')->filter(fn ($c) => $c && $c !== 'LOCAL')->countBy()->sortDesc()->keys()->take(3)
                ->map(fn ($c) => Countries::name($c))->values()->all(),
            'minutes' => $this->perMinute(),
        ];
    }

    /** @return array<string, mixed> one incoming email as the map and the feed show it */
    public function incoming(IncomingMessage $m): array
    {
        return [
            'key' => 'i'.$m->id,
            'dir' => 'in',
            'at' => $m->received_at->getTimestamp() * 1000,
            'time' => $m->received_at->copy()->timezone(config('guard.timezone'))->format('H:i:s'),
            'status' => $m->status,
            'from' => $m->from_address ?? $m->host ?? $m->ip,
            'to' => $m->to,
            'label' => $m->from_domain ?? $m->host ?? $m->ip,
            'subject' => $m->subject,
            'reason' => $m->reason,
            // Refused by the antivirus: shown as a danger, not as ordinary junk.
            'danger' => $m->status === 'rejected' && preg_match('/virus|malware|harmful content/i', (string) $m->reason) ? 'virus' : null,
            'country' => $m->country,
            'countryName' => Countries::name($m->country),
            'place' => $this->place($m->city, $m->country),
            'latitude' => $m->latitude,
            'longitude' => $m->longitude,
            'url' => IncomingMessageResource::getUrl('index', array_filter(['tableSearch' => $m->from_address ?? $m->ip])),
        ];
    }

    /** @return array<string, mixed> one outgoing email as the map and the feed show it */
    public function outgoing(OutgoingDelivery $d): array
    {
        return [
            'key' => 'o'.$d->id,
            'dir' => 'out',
            'at' => $d->delivered_at->getTimestamp() * 1000,
            'time' => $d->delivered_at->copy()->timezone(config('guard.timezone'))->format('H:i:s'),
            'status' => $d->status,
            'from' => $d->forwarded_for ? "{$d->forwarded_for} (forwarded)" : $d->sender,
            'to' => $d->recipient,
            'label' => $d->recipient_domain,
            'subject' => $d->subject,
            'reason' => $d->reason,
            'danger' => null,
            'country' => $d->country,
            'countryName' => Countries::name($d->country),
            'place' => $this->place($d->city, $d->country),
            'latitude' => $d->latitude,
            'longitude' => $d->longitude,
            'url' => OutgoingDeliveryResource::getUrl('index', ['tableSearch' => $d->recipient]),
        ];
    }

    private function place(?string $city, ?string $country): string
    {
        return trim(($city ? $city.', ' : '').Countries::name($country));
    }

    /**
     * @param  Collection<int, IncomingMessage|OutgoingDelivery>  $rows
     * @param  list<string>  $statuses
     * @return list<array<string, mixed>>
     */
    private function group(Collection $rows, string $dir, array $statuses, string $domainColumn): array
    {
        return $rows->groupBy(fn ($r) => round($r->latitude, 1).','.round($r->longitude, 1))
            ->map(function (Collection $group) use ($dir, $statuses, $domainColumn) {
                $first = $group->first();
                $route = [
                    'key' => $dir.round($first->latitude, 1).','.round($first->longitude, 1),
                    'dir' => $dir,
                    'place' => $this->place($first->city, $first->country),
                    'latitude' => round($first->latitude, 3),
                    'longitude' => round($first->longitude, 3),
                    'total' => $group->count(),
                    'domains' => $group->pluck($domainColumn)->filter()->countBy()->sortDesc()->keys()->take(3)->values()->all(),
                    'url' => $dir === 'in'
                        ? IncomingMessageResource::getUrl('index', array_filter(['tableFilters' => ['country' => ['value' => $first->country]], 'tableSearch' => $first->city]))
                        : OutgoingDeliveryResource::getUrl('index', array_filter(['tableSearch' => $group->pluck($domainColumn)->filter()->countBy()->sortDesc()->keys()->first()])),
                ];
                foreach ($statuses as $status) {
                    $route[$status] = $group->where('status', $status)->count();
                }

                return $route;
            })->values()->all();
    }
}
