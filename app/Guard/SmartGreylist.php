<?php

namespace App\Guard;

use App\Models\GuardState;
use App\Models\IncomingMessage;

/**
 * Smart greylisting: a sending server that proved it is genuine (it came back
 * after being delayed, and its mail was delivered with a low spam score) is
 * added to the greylisting trusted list, so it is never delayed again.
 */
class SmartGreylist
{
    private const MAX_TRUSTED = 500;

    public function __construct(private Settings $settings, private Server $server) {}

    public function trustProven(): int
    {
        if (! $this->settings->get('smart_greylisting') || ! $this->settings->get('greylisting_enabled')) {
            return 0;
        }

        $trusted = (array) GuardState::read('greylist:trusted', []);
        $delayed = IncomingMessage::query()->where('status', 'delayed')->where('received_at', '>=', now()->subDays(7))->distinct()->pluck('ip')->all();
        $proven = IncomingMessage::query()->where('status', 'inbox')->where('received_at', '>=', now()->subDays(7))
            ->whereIn('ip', $delayed)->where(fn ($q) => $q->whereNull('spam_score')->orWhere('spam_score', '<', 3))
            ->get(['ip', 'from_domain'])->unique('ip');

        $added = 0;
        foreach ($proven as $message) {
            if (isset($trusted[$message->ip]) || count($trusted) >= self::MAX_TRUSTED) {
                continue;
            }
            $this->server->trustGreylistHost($message->ip, 'MailBosun: proven sender '.($message->from_domain ?? ''));
            $trusted[$message->ip] = now()->toDateString();
            $added++;
        }
        GuardState::write('greylist:trusted', $trusted);

        return $added;
    }
}
