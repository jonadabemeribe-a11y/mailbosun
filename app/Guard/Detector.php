<?php

namespace App\Guard;

use App\Models\KnownCountry;
use App\Models\LoginEvent;
use App\Models\Mailbox;
use App\Models\SentMessage;
use Illuminate\Support\Carbon;

/**
 * Records each login and sent email, and decides what looks like an intruder:
 * a login from a new country, a login from abroad followed by sending, mass
 * sending, and password guessing. Critical findings lock the account when
 * automatic locking is on.
 */
class Detector
{
    /** Logins needed before a mailbox has a "usual" country to compare against. */
    private const BASELINE_LOGINS = 5;

    /** Impossible travel: further than this between two logins in different countries... */
    private const TRAVEL_MIN_KM = 1000;

    /**
     * ...or further than this inside one country. Mobile networks share a few addresses across the whole
     * country, so their city is often far out: an Airtel phone in Port Harcourt can show as Maiduguri.
     */
    private const TRAVEL_MIN_KM_SAME_COUNTRY = 1500;

    /** ...and faster than an airliner flies. */
    private const TRAVEL_MAX_KMH = 900;

    public function __construct(private Settings $settings, private Geo $geo, private Alerts $alerts, private Locker $locker) {}

    /** @param  array<string, mixed>  $event */
    public function handle(array $event): void
    {
        match ($event['kind']) {
            'login' => $event['success'] ? $this->login($event) : $this->failedLogin($event),
            'sent' => $this->sent($event),
            default => null,
        };
    }

    /** @param  array<string, mixed>  $event */
    private function login(array $event): void
    {
        $mailbox = $this->mailbox($event['email']);
        ['country' => $country, 'network' => $network] = $this->geo->locate($event['ip']);
        $this->record($event, $mailbox, $country, $network);
        if ($mailbox === null) {
            return;
        }

        $mailbox->forceFill(['last_login_at' => $event['at'], 'last_login_ip' => $event['ip'], 'last_login_country' => $country])->save();

        // Outlook.com, Gmail and similar fetching mail for the person, or the server itself: not a stranger.
        if ($network !== null || $country === 'LOCAL' || $country === null) {
            return;
        }

        $home = array_map('strtoupper', (array) $this->settings->get('home_countries'));
        $abroad = ! in_array($country, $home, true);

        if ($abroad && $this->settings->get('country_blocking_enabled') && ! $mailbox->country_block_exempt
            && ! in_array($country, array_map('strtoupper', (array) $this->settings->get('allowed_countries')), true)) {
            $alert = $this->alerts->raise('critical', 'blocked_country', $mailbox, "{$mailbox->email} logged in from {$country}, which is not an allowed country", ['service' => $event['service']], $event['ip'], $country, "blocked_country:{$mailbox->id}:{$country}");
            $this->locker->lock($mailbox, 'Login from a country that is not allowed', $alert);

            return;
        }

        $known = KnownCountry::query()->where('mailbox_id', $mailbox->id)->where('country', $country)->first();
        $established = KnownCountry::query()->where('mailbox_id', $mailbox->id)->sum('logins') >= self::BASELINE_LOGINS;

        if ($known === null) {
            KnownCountry::create(['mailbox_id' => $mailbox->id, 'country' => $country, 'logins' => 1, 'first_seen_at' => $event['at'], 'last_seen_at' => $event['at']]);
            if ($established || $abroad) {
                $this->alerts->raise($abroad ? 'warning' : 'info', 'new_country', $mailbox,
                    "{$mailbox->email} logged in from {$country} for the first time",
                    ['service' => $event['service'], 'usual' => $mailbox->knownCountries()->where('country', '!=', $country)->orderByDesc('logins')->pluck('country')->take(3)->all()],
                    $event['ip'], $country, "new_country:{$mailbox->id}:{$country}");
            }
        } else {
            $known->increment('logins', 1, ['last_seen_at' => $event['at']]);
        }

        // Two logins further apart than anyone could travel in the time between them.
        if ($this->impossibleTravel($mailbox, $event)) {
            return;
        }

        // The same account in two different countries within two hours (and neither is a mail service).
        $elsewhere = LoginEvent::query()->where('mailbox_id', $mailbox->id)->where('success', true)->whereNull('network')
            ->whereNotIn('country', [$country, 'LOCAL'])->whereNotNull('country')
            ->where('last_seen_at', '>=', Carbon::parse($event['at'])->subHours(2))->latest('last_seen_at')->first();
        if ($elsewhere !== null) {
            $this->alerts->raise('warning', 'two_places', $mailbox,
                "{$mailbox->email} was used from {$elsewhere->country} and {$country} within two hours",
                ['other_ip' => $elsewhere->ip], $event['ip'], $country, "two_places:{$mailbox->id}:".collect([$elsewhere->country, $country])->sort()->implode('-'));
        }

        // A successful login from an address that was just guessing this account's password.
        $guessed = LoginEvent::query()->where('email', $event['email'])->where('ip', $event['ip'])->where('success', false)
            ->where('last_seen_at', '>=', Carbon::parse($event['at'])->subHour())->sum('attempts');
        // A phone still holding an old password fails a few times then succeeds once updated: from a home
        // country, a device seen before or a password changed in the last 3 days is not an intruder.
        $knownDevice = LoginEvent::query()->where('mailbox_id', $mailbox->id)->where('ip', $event['ip'])->where('success', true)
            ->where('first_seen_at', '<', Carbon::parse($event['at'])->subHour())->exists();
        $justChanged = $mailbox->password_changed_on !== null && $mailbox->password_changed_on->gte(today()->subDays(3));
        if ($guessed >= 3 && ($abroad || ! ($knownDevice || $justChanged))) {
            $alert = $this->alerts->raise('critical', 'guessed_password', $mailbox,
                "{$mailbox->email} was logged into after {$guessed} wrong passwords from the same address",
                ['service' => $event['service']], $event['ip'], $country, "guessed:{$mailbox->id}:{$event['ip']}");
            $this->locker->lock($mailbox, 'Password guessed after repeated failures', $alert);
        }
    }

    /**
     * A login from a place so far from the account's previous login that nobody could have travelled
     * between them in the time (faster than an airliner): the password is being used by two people.
     * Only distances over 1,000 km count between countries, and over 1,500 km inside one country,
     * because an address's city is often far out (a Nigerian mobile network's address can show
     * Maiduguri for someone in Port Harcourt).
     *
     * @param  array<string, mixed>  $event
     */
    private function impossibleTravel(Mailbox $mailbox, array $event): bool
    {
        $here = LoginEvent::query()->where('mailbox_id', $mailbox->id)->where('ip', $event['ip'])->where('success', true)->latest('id')->first();
        if ($here?->latitude === null) {
            return false;
        }
        $at = Carbon::parse($event['at']);
        $before = LoginEvent::query()->where('mailbox_id', $mailbox->id)->where('success', true)->whereNull('network')
            ->where('ip', '!=', $event['ip'])->whereNotNull('latitude')
            ->whereBetween('last_seen_at', [$at->copy()->subHours(12), $at->copy()->addMinutes(5)])->latest('last_seen_at')->first();
        if ($before === null) {
            return false;
        }

        $km = self::distanceKm((float) $before->latitude, (float) $before->longitude, (float) $here->latitude, (float) $here->longitude);
        $minutes = max(1, (int) round(abs($at->diffInSeconds($before->last_seen_at)) / 60));
        $speed = $km / ($minutes / 60);
        $minimum = $before->country === $here->country ? self::TRAVEL_MIN_KM_SAME_COUNTRY : self::TRAVEL_MIN_KM;
        if ($km < $minimum || $speed < self::TRAVEL_MAX_KMH) {
            return false;
        }

        $place = fn (LoginEvent $login) => trim(($login->city ? $login->city.', ' : '').Countries::name($login->country), ', ');
        $point = fn (LoginEvent $login) => ['ip' => $login->ip, 'city' => $login->city, 'country' => $login->country, 'latitude' => (float) $login->latitude, 'longitude' => (float) $login->longitude, 'at' => $login->last_seen_at->toIso8601String()];
        $this->alerts->raise('warning', 'impossible_travel', $mailbox,
            "{$mailbox->email} logged in from {$place($before)} and {$place($here)} ".self::duration($minutes).' apart: '.number_format($km).' km, too far to travel',
            ['from' => $point($before), 'to' => [...$point($here), 'at' => $at->toIso8601String()], 'km' => (int) round($km), 'minutes' => $minutes, 'speed_kmh' => (int) round($speed), 'service' => $event['service']],
            $event['ip'], $here->country, 'impossible:'.$mailbox->id.':'.collect([$before->ip, $here->ip])->sort()->implode('-'));

        return true;
    }

    /** Great-circle distance between two points on Earth. */
    public static function distanceKm(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $rad = M_PI / 180;
        $a = sin(($lat2 - $lat1) * $rad / 2) ** 2 + cos($lat1 * $rad) * cos($lat2 * $rad) * sin(($lon2 - $lon1) * $rad / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    private static function duration(int $minutes): string
    {
        return $minutes < 90 ? "{$minutes} minutes" : round($minutes / 60, 1).' hours';
    }

    /** @param  array<string, mixed>  $event */
    private function failedLogin(array $event): void
    {
        $mailbox = $this->mailbox($event['email']);
        ['country' => $country] = $this->geo->locate($event['ip']);
        $this->record($event, $mailbox, $country, null);

        $since = Carbon::parse($event['at'])->subMinutes(15);
        $fromIp = LoginEvent::query()->where('ip', $event['ip'])->where('success', false)->where('last_seen_at', '>=', $since)->sum('attempts');
        if ($fromIp >= (int) $this->settings->get('failed_logins_per_ip')) {
            $accounts = LoginEvent::query()->where('ip', $event['ip'])->where('success', false)->where('last_seen_at', '>=', $since)->distinct()->count('email');
            $this->alerts->raise('warning', 'password_guessing', null,
                "{$event['ip']} ({$country}) is guessing passwords: {$fromIp} wrong tries on {$accounts} account(s)",
                ['accounts' => $accounts, 'tries' => $fromIp], $event['ip'], $country, "guessing_ip:{$event['ip']}");
        }

        if ($mailbox !== null) {
            $onAccount = LoginEvent::query()->where('email', $event['email'])->where('success', false)->where('last_seen_at', '>=', Carbon::parse($event['at'])->subHour())->sum('attempts');
            if ($onAccount >= (int) $this->settings->get('failed_logins_per_account')) {
                $this->alerts->raise('warning', 'account_targeted', $mailbox,
                    "Someone is trying to guess {$mailbox->email}'s password ({$onAccount} wrong tries in an hour)",
                    ['tries' => $onAccount], $event['ip'], $country, "targeted:{$mailbox->id}");
            }
        }
    }

    /** @param  array<string, mixed>  $event */
    private function sent(array $event): void
    {
        $mailbox = $this->mailbox($event['email']);
        $location = $event['ip'] ? $this->geo->locate($event['ip']) : ['country' => null, 'network' => null];
        $domains = $this->domains();
        $external = array_filter($event['recipients'], fn (string $r) => ! in_array(substr(strrchr($r, '@'), 1), $domains, true));

        SentMessage::create([
            'mailbox_id' => $mailbox?->id,
            'email' => $event['email'],
            'ip' => $event['ip'],
            'country' => $location['country'],
            'via' => $event['via'],
            'recipients' => count($event['recipients']),
            'external_recipients' => count($external),
            'subject' => mb_substr((string) $event['subject'], 0, 250),
            'sent_at' => $event['at'],
        ]);
        if ($mailbox === null) {
            return;
        }

        $since = Carbon::parse($event['at'])->subHour();
        $lastHour = SentMessage::query()->where('mailbox_id', $mailbox->id)->where('sent_at', '>=', $since);
        $messages = (clone $lastHour)->count();
        $externalRecipients = (clone $lastHour)->sum('external_recipients');

        if ($messages >= (int) $this->settings->get('send_limit_per_hour') || $externalRecipients >= (int) $this->settings->get('external_recipients_per_hour')) {
            $alert = $this->alerts->raise('critical', 'mass_sending', $mailbox,
                "{$mailbox->email} sent {$messages} emails to {$externalRecipients} outside addresses in the last hour",
                ['messages' => $messages, 'external_recipients' => $externalRecipients, 'last_subject' => $event['subject']],
                $event['ip'], $location['country'], "mass_sending:{$mailbox->id}", 6);
            $this->locker->lock($mailbox, 'Mass sending', $alert);

            return;
        }

        // Sending from abroad, not through webmail on this server or a mail service.
        $home = array_map('strtoupper', (array) $this->settings->get('home_countries'));
        $country = $location['country'];
        if ($event['via'] === 'smtp' && $location['network'] === null && $country !== null && $country !== 'LOCAL' && ! in_array($country, $home, true)) {
            $this->alerts->raise('warning', 'sent_from_abroad', $mailbox,
                "{$mailbox->email} sent email from {$country}",
                ['subject' => $event['subject'], 'recipients' => count($event['recipients'])],
                $event['ip'], $country, "sent_abroad:{$mailbox->id}:{$country}");
        }
    }

    /** @param  array<string, mixed>  $event */
    private function record(array $event, ?Mailbox $mailbox, ?string $country, ?string $network): void
    {
        $at = Carbon::parse($event['at']);
        $row = LoginEvent::query()->where('email', $event['email'])->where('ip', $event['ip'])->where('service', $event['service'])
            ->where('success', $event['success'])->where('last_seen_at', '>=', $at->copy()->subHour())->latest('id')->first();

        if ($row !== null) {
            $row->forceFill(['attempts' => $row->attempts + $event['attempts'], 'last_seen_at' => $at->max($row->last_seen_at)])->save();

            return;
        }

        $place = $this->geo->place($event['ip']);
        LoginEvent::create([
            'mailbox_id' => $mailbox?->id,
            'email' => $event['email'],
            'service' => $event['service'],
            'success' => $event['success'],
            'ip' => $event['ip'],
            'country' => $country,
            'city' => $place['city'] === null ? null : mb_substr($place['city'], 0, 120),
            'latitude' => $place['latitude'],
            'longitude' => $place['longitude'],
            'network' => $network,
            'attempts' => $event['attempts'],
            'first_seen_at' => $at,
            'last_seen_at' => $at,
        ]);
    }

    private function mailbox(string $email): ?Mailbox
    {
        return Mailbox::query()->where('email', $email)->first();
    }

    /** @return list<string> */
    private function domains(): array
    {
        return app(Accounts::class)->domains();
    }
}
