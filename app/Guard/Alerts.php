<?php

namespace App\Guard;

use App\Models\Alert;
use App\Models\AlertMute;
use App\Models\Mailbox;

/** Raises alerts without repeating the same one again and again while it is still open. */
class Alerts
{
    /** @param  array<string, mixed>  $details */
    public function raise(string $severity, string $type, ?Mailbox $mailbox, string $title, array $details = [], ?string $ip = null, ?string $country = null, ?string $dedupeKey = null, int $dedupeHours = 24): Alert
    {
        if ($dedupeKey !== null) {
            $existing = Alert::query()->where('dedupe_key', $dedupeKey)->where('created_at', '>=', now()->subHours($dedupeHours))->latest('id')->first();
            if ($existing !== null) {
                $existing->details = [...(array) $existing->details, 'repeats' => (int) ($existing->details['repeats'] ?? 1) + 1, 'last_seen' => now()->toDateTimeString()];
                $existing->save();

                return $existing;
            }
        }

        // Muted by a rule ("don't alert me about this again"): still recorded, but no email, push or banner.
        // Whatever MailBosun does about it (locking an account, blocking an address) still happens.
        $mute = AlertMute::matching($type, $mailbox?->id, $ip);
        if ($mute !== null) {
            $mute->forceFill(['hits' => $mute->hits + 1, 'last_hit_at' => now()])->save();
        }

        return Alert::create([
            'severity' => $severity,
            'type' => $type,
            'mailbox_id' => $mailbox?->id,
            'title' => $title,
            'details' => $mute ? [...$details, 'muted_by' => $mute->id] : $details,
            'ip' => $ip,
            'country' => $country,
            'dedupe_key' => $dedupeKey,
            'status' => $mute ? 'muted' : 'open',
            'notified_at' => $mute ? now() : null,
            'pushed_at' => $mute ? now() : null,
        ]);
    }
}
