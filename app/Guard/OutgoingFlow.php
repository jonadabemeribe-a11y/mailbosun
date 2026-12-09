<?php

namespace App\Guard;

use App\Models\Mailbox;
use App\Models\OutgoingDelivery;

/**
 * Records each email the company's accounts send (or forward) to an outside
 * address: the receiving mail server, where it is, and whether it took the email.
 * Exim logs who sent a message when it takes it in and the delivery later, by
 * the same message id, so the sender is remembered between the two lines.
 */
class OutgoingFlow
{
    private const REMEMBER = 5000;

    /** @var array<string, array{from: ?string, subject: ?string}> */
    private array $queued = [];

    public function __construct(private Geo $geo) {}

    /** @param  array<string, mixed>  $event */
    public function record(array $event): void
    {
        if ($event['kind'] === 'queued') {
            $this->queued[$event['id']] = ['from' => $event['from'], 'subject' => $event['subject']];
            if (count($this->queued) > self::REMEMBER) {
                $this->queued = array_slice($this->queued, -intdiv(self::REMEMBER, 2), null, true);
            }

            return;
        }
        if ($event['kind'] !== 'delivery') {
            return;
        }

        $ours = $this->watchedDomains();
        if (in_array($this->domainOf($event['to']), $ours, true)) {
            return;
        }
        $row = OutgoingDelivery::query()->firstOrNew(['exim_id' => $event['id'], 'recipient' => mb_substr($event['to'], 0, 250)]);
        $earlier = $row->exists ? $row : OutgoingDelivery::query()->where('exim_id', $event['id'])->first();
        $sender = $this->queued[$event['id']]['from'] ?? $earlier?->sender;
        $forwardedFor = $event['original'] !== null && $event['original'] !== $event['to'] && in_array($this->domainOf($event['original']), $ours, true)
            ? $event['original'] : ($earlier?->forwarded_for);
        if (! in_array($this->domainOf($sender), $ours, true) && $forwardedFor === null) {
            return;
        }
        // A delivery that already went through or bounced is not undone by a late retry line.
        if ($row->exists && $row->status !== 'retrying' && $event['status'] === 'retrying') {
            return;
        }

        $ownAddress = in_array($this->domainOf($sender), $ours, true) ? $sender : $forwardedFor;
        $row->fill([
            'mailbox_id' => Mailbox::query()->where('email', $ownAddress)->value('id'),
            'sender' => $sender === null ? null : mb_substr($sender, 0, 250),
            'forwarded_for' => $forwardedFor,
            'recipient_domain' => $this->domainOf($event['to']),
            'subject' => mb_substr((string) ($this->queued[$event['id']]['subject'] ?? $earlier?->subject), 0, 250) ?: null,
            'status' => $event['status'],
            'reason' => $event['reason'],
            'delivered_at' => $event['at'],
        ]);
        if ($event['ip'] !== null) {
            $row->fill(['host' => mb_substr((string) $event['host'], 0, 250), 'ip' => $event['ip'], ...$this->geo->place($event['ip'])]);
        }
        $row->first_tried_at ??= $event['at'];
        $row->attempts = $row->exists ? $row->attempts + 1 : 1;
        $row->save();
    }

    private function domainOf(?string $address): ?string
    {
        return $address && str_contains($address, '@') ? strtolower(substr(strrchr($address, '@'), 1)) : null;
    }

    /** @return list<string> */
    private function watchedDomains(): array
    {
        return app(Accounts::class)->domains();
    }
}
