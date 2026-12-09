<?php

namespace App\Guard;

use App\Models\IncomingMessage;

/**
 * Records every email arriving from outside and every one refused at the
 * door, with the sending country, for the "Where mail comes from" map.
 * The spam verdict line comes just before the arrival line; both update the
 * same row by Exim's message id.
 */
class MailFlow
{
    public function __construct(private Geo $geo) {}

    /** @param  array<string, mixed>  $event */
    public function record(array $event): void
    {
        match ($event['kind']) {
            'incoming' => $this->incoming($event),
            'spam_verdict' => $this->verdict($event),
            'rejected' => $this->rejected($event),
            default => null,
        };
    }

    /** @param  array<string, mixed>  $event */
    private function incoming(array $event): void
    {
        $ours = $this->watchedDomains();
        $local = array_values(array_filter($event['recipients'], fn (string $r) => in_array(substr(strrchr($r, '@'), 1), $ours, true)));
        if ($local === []) {
            return;
        }

        $row = IncomingMessage::query()->firstOrNew(['exim_id' => $event['id']]);
        $row->fill([
            'from_address' => $event['from'],
            'from_domain' => $this->domainOf($event['from']),
            'ip' => $event['ip'],
            'host' => $this->host($event['host']),
            ...$this->geo->place($event['ip']),
            'subject' => mb_substr((string) $event['subject'], 0, 250),
            'to' => mb_substr(implode(', ', $local), 0, 250),
            'recipients' => count($local),
            'received_at' => $event['at'],
        ]);
        $row->status = $row->exists && $row->status === 'spam' ? 'spam' : ($row->status ?: 'inbox');
        $row->save();
    }

    /** @param  array<string, mixed>  $event */
    private function verdict(array $event): void
    {
        $row = IncomingMessage::query()->firstOrNew(['exim_id' => $event['id']]);
        $row->spam_score = $event['score'];
        $row->status = $event['spam'] ? 'spam' : 'inbox';
        $row->received_at ??= $event['at'];
        $row->save();
    }

    /** @param  array<string, mixed>  $event */
    private function rejected(array $event): void
    {
        $attributes = [
            'from_address' => $event['from'],
            'from_domain' => $this->domainOf($event['from']),
            'ip' => $event['ip'],
            'host' => $this->host($event['host']),
            ...$this->geo->place($event['ip']),
            'to' => $event['to'],
            'status' => $event['delayed'] ? 'delayed' : 'rejected',
            'reason' => $event['reason'],
            'received_at' => $event['at'],
        ];

        // Without a message id, the same refusal (address, second, reason) is one email, kept once, so the live
        // watcher and the minute runner can both read a line without doubling it. An email refused for several
        // recipients is logged once per recipient: they are all listed on the one row.
        $row = $event['id'] !== null
            ? IncomingMessage::query()->firstOrNew(['exim_id' => $event['id']])
            : IncomingMessage::query()->firstOrNew(['ip' => $event['ip'], 'received_at' => $event['at'], 'reason' => $event['reason']]);
        $recipients = array_values(array_filter(array_unique([...explode(', ', (string) $row->to), (string) $event['to']])));
        $row->fill([...$attributes, 'to' => mb_substr(implode(', ', $recipients), 0, 250) ?: null]);
        $row->recipients = max(1, count($recipients));
        $row->save();
    }

    private function domainOf(?string $address): ?string
    {
        return $address && str_contains($address, '@') ? strtolower(substr(strrchr($address, '@'), 1)) : null;
    }

    private function host(?string $host): ?string
    {
        return $host === null || str_starts_with($host, '(') ? null : mb_substr($host, 0, 250);
    }

    /** @return list<string> */
    private function watchedDomains(): array
    {
        return app(Accounts::class)->domains();
    }
}
