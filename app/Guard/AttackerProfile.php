<?php

namespace App\Guard;

use App\Filament\Resources\BlockedIpResource;
use App\Filament\Resources\IncomingMessageResource;
use App\Filament\Resources\LoginEventResource;
use App\Models\BlockedIp;
use App\Models\IncomingMessage;
use App\Models\LoginEvent;
use App\Models\PhishingMessage;
use Illuminate\Support\Carbon;

/**
 * Everything MailBosun knows about one attacking address, for the card that opens when an attack is
 * clicked on the live map: where it is, what it tried in the last 30 days, whether it ever got in,
 * and whether it is blocked now.
 */
class AttackerProfile
{
    public function __construct(private Geo $geo, private IpDefense $defense) {}

    /** @return array<string, mixed> */
    public function for(string $ip): array
    {
        $since = now()->subDays(30);
        $place = $this->geo->place($ip);
        $failed = LoginEvent::query()->where('ip', $ip)->where('success', false)->where('last_seen_at', '>=', $since);
        $accounts = (clone $failed)->selectRaw('email, sum(attempts) as tries')->groupBy('email')->orderByDesc('tries')->limit(6)->get();
        $gotIn = LoginEvent::query()->where('ip', $ip)->where('success', true)->where('last_seen_at', '>=', $since)->distinct()->pluck('email');
        $mail = IncomingMessage::query()->where('ip', $ip)->where('received_at', '>=', $since);
        $senders = (clone $mail)->whereNotNull('from_address')->distinct()->pluck('from_address');
        $phishing = $senders->isEmpty() ? 0 : PhishingMessage::query()->whereIn('from_address', $senders->all())->where('created_at', '>=', $since)->count();
        $times = collect([
            (clone $failed)->min('first_seen_at'), (clone $failed)->max('last_seen_at'),
            (clone $mail)->min('received_at'), (clone $mail)->max('received_at'),
        ])->filter()->map(fn ($t) => Carbon::parse($t));
        $block = BlockedIp::query()->active()->where('ip', $ip)->latest('id')->first();
        $local = fn ($t) => $t?->copy()->timezone(config('guard.timezone'))->format('j M, H:i');

        return [
            'ip' => $ip,
            'country' => $place['country'],
            'countryName' => Countries::name($place['country']),
            'place' => trim(($place['city'] ? $place['city'].', ' : '').Countries::name($place['country']), ', '),
            'firstSeen' => $local($times->min()),
            'lastSeen' => $local($times->max()),
            'wrongPasswords' => (int) (clone $failed)->sum('attempts'),
            'accounts' => $accounts->map(fn ($row) => ['email' => $row->email, 'tries' => (int) $row->tries])->all(),
            'accountsTried' => (clone $failed)->distinct()->count('email'),
            'gotIn' => $gotIn->all(),
            'emails' => (clone $mail)->count(),
            'refused' => (clone $mail)->where('status', 'rejected')->count(),
            'spam' => (clone $mail)->where('status', 'spam')->count(),
            'phishing' => $phishing,
            'senders' => $senders->take(4)->all(),
            'blocked' => $block === null ? null : [
                'since' => $local($block->blocked_at),
                'until' => $block->expires_at ? $local($block->expires_at) : null,
                'reason' => $block->reason,
                'automatic' => $block->source === 'auto',
            ],
            'timesBlocked' => BlockedIp::query()->where('ip', $ip)->count(),
            // Our servers, mail services and addresses staff use are never blocked.
            'protected' => $this->defense->protected($ip),
            'links' => [
                'logins' => LoginEventResource::getUrl('index', ['tableSearch' => $ip]),
                'mail' => IncomingMessageResource::getUrl('index', ['tableSearch' => $ip]),
                'blocks' => BlockedIpResource::getUrl('index', ['tableSearch' => $ip]),
            ],
        ];
    }
}
