<?php

namespace App\Guard;

use App\Models\Alert;
use App\Models\BlockedIp;
use App\Models\IncomingMessage;
use App\Models\LoginEvent;
use App\Models\Mailbox;
use Illuminate\Support\Carbon;

/**
 * Blocks attacking addresses at the firewall by itself, with escalation: the
 * first offence 24 hours, the second 7 days, the third for good. Never blocks
 * an address staff logged in from in the last 30 days, an address the
 * administrators used for SSH, WHM/cPanel or MailBosun in the last 30 days, a
 * mail service such as Outlook.com or Gmail, or the company's own servers.
 * A home-country address that keeps failing on just ONE mailbox is not
 * blocked either: mobile networks share one address between many customers,
 * and that pattern is almost always a phone with an old saved password, so
 * MailBosun raises an alert naming the mailbox instead. Blocks expire by themselves.
 */
class IpDefense
{
    /** Never blocked: this machine, whatever its addresses. The server's public ones come from Company::serverIps(). */
    private const OWN = ['127.0.0.1', '::1'];

    public function __construct(private Settings $settings, private Server $server, private Geo $geo, private Alerts $alerts, private AdminAddresses $admins) {}

    /** @return int how many addresses were blocked */
    public function evaluate(): int
    {
        if (! $this->settings->get('auto_block_ips')) {
            return 0;
        }

        $since = now()->subMinutes(15);
        $candidates = [];

        // Password guessing: many wrong passwords, or several accounts tried, from one address.
        $guessers = LoginEvent::query()->where('success', false)->where('last_seen_at', '>=', $since)
            ->selectRaw('ip, sum(attempts) as tries, count(distinct email) as accounts')->groupBy('ip')->get();
        foreach ($guessers as $row) {
            if ($row->tries >= (int) $this->settings->get('block_after_failed_logins') || $row->accounts >= (int) $this->settings->get('block_after_accounts_tried')) {
                if ((int) $row->accounts === 1 && $this->isHomeCountry($row->ip)) {
                    $this->warnOldPassword($row->ip, (int) $row->tries, $since);

                    continue;
                }
                $candidates[$row->ip] = "Guessing passwords: {$row->tries} wrong tries on {$row->accounts} account(s) in 15 minutes";
            }
        }

        // A server the mail system keeps refusing (not greylisting: that is only a delay).
        $refused = IncomingMessage::query()->where('status', 'rejected')->where('received_at', '>=', now()->subHour())->whereNotNull('ip')
            ->selectRaw('ip, count(*) as refusals')->groupBy('ip')->havingRaw('count(*) >= ?', [(int) $this->settings->get('block_after_refusals_per_hour')])->get();
        foreach ($refused as $row) {
            $candidates[$row->ip] ??= "Sending junk: refused {$row->refusals} times in an hour";
        }

        $blocked = 0;
        foreach ($candidates as $ip => $reason) {
            if ($this->protected($ip) || BlockedIp::query()->active()->where('ip', $ip)->exists()) {
                continue;
            }
            $this->block($ip, $reason, 'auto');
            $blocked++;
        }

        return $blocked;
    }

    /** Blocks an address; automatic blocks escalate with each offence, manual ones last until $until (or for good). */
    public function block(string $ip, string $reason, string $source = 'manual', ?int $userId = null, ?\DateTimeInterface $until = null): BlockedIp
    {
        $offences = BlockedIp::query()->where('ip', $ip)->where('source', 'auto')->where('blocked_at', '>=', now()->subDays(90))->count();
        $level = $source === 'auto' ? min(3, $offences + 1) : 3;
        $expires = match (true) {
            $source !== 'auto' => $until === null ? null : Carbon::instance($until),
            $level === 1 => now()->addDay(),
            $level === 2 => now()->addDays(7),
            default => null,
        };

        $this->server->blockIp($ip);
        $country = $this->geo->country($ip);
        // A newer block replaces any earlier one for the same address, so an expiring one cannot lift it.
        BlockedIp::query()->active()->where('ip', $ip)->update(['unblocked_at' => now()]);
        $record = BlockedIp::create([
            'ip' => $ip, 'country' => $country, 'reason' => mb_substr($reason, 0, 250), 'source' => $source, 'level' => $level,
            'blocked_at' => now(), 'expires_at' => $expires, 'requested_by' => $userId,
        ]);

        $how = $expires === null ? 'permanently' : 'for '.(now()->diffInHours($expires) <= 25 ? '24 hours' : round(now()->diffInDays($expires)).' days');
        if ($source === 'auto') {
            $this->alerts->raise('info', 'ip_blocked', null, "Blocked {$ip} ({$country}) {$how}: {$reason}", ['level' => $level], $ip, $country, "ip_blocked:{$ip}:{$level}");
        }
        // The attack is dealt with: close its alerts, saying how.
        Alert::query()->open()->where('ip', $ip)->update([
            'status' => 'resolved', 'resolved_at' => now(), 'resolved_by' => $userId,
            'action_taken' => 'Address blocked '.$how.($source === 'auto' ? ' by MailBosun' : ''),
        ]);

        return $record;
    }

    public function unblock(string $ip): void
    {
        $this->server->unblockIp($ip);
        BlockedIp::query()->active()->where('ip', $ip)->update(['unblocked_at' => now()]);
    }

    /** Lifts automatic blocks whose time is up. */
    public function expire(): int
    {
        $due = BlockedIp::query()->active()->whereNotNull('expires_at')->where('expires_at', '<=', now())->get();
        foreach ($due as $record) {
            $record->forceFill(['unblocked_at' => now()])->save();
            // Only lift the firewall rule if no other block for this address is still in force.
            if (! BlockedIp::query()->active()->where('ip', $record->ip)->exists()) {
                $this->server->unblockIp($record->ip);
            }
        }

        return $due->count();
    }

    /** Never block our own servers, mail services, or an address staff really use. */
    /**
     * @param  int|null  $disownedBy  a mailbox whose owner said a sign-in from this address was not them:
     *                                that account's own logins from it then do not protect it
     */
    public function protected(string $ip, ?int $disownedBy = null): bool
    {
        if (in_array($ip, [...self::OWN, ...Company::serverIps()], true) || ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return true;
        }
        if ($this->geo->trustedNetwork($ip) !== null) {
            return true;
        }

        if ($this->admins->includes($ip)) {
            return true;
        }

        return LoginEvent::query()->where('ip', $ip)->where('success', true)->where('last_seen_at', '>=', Carbon::now()->subDays(30))
            ->when($disownedBy !== null, fn ($query) => $query->where(fn ($q) => $q->whereNull('mailbox_id')->orWhere('mailbox_id', '!=', $disownedBy)))->exists();
    }

    private function isHomeCountry(string $ip): bool
    {
        return in_array($this->geo->country($ip), (array) $this->settings->get('home_countries'), true);
    }

    /** One home-country address, one mailbox, many wrong passwords: tell the admin which mailbox to fix instead of blocking. */
    private function warnOldPassword(string $ip, int $tries, \DateTimeInterface $since): void
    {
        $event = LoginEvent::query()->where('ip', $ip)->where('success', false)->where('last_seen_at', '>=', $since)->latest('last_seen_at')->first();
        $email = (string) ($event?->email ?? 'a mailbox');
        $mailbox = $event?->mailbox_id ? Mailbox::query()->find($event->mailbox_id) : null;

        $this->alerts->raise(
            'warning',
            'old_password_device',
            $mailbox,
            "A device keeps using a wrong password for {$email} ({$tries} tries in 15 minutes from {$ip}). Probably a phone or computer with an old saved password: ask the owner to update it. Not blocked, because addresses in this country are often shared by many people.",
            ['tries' => $tries, 'email' => $email],
            $ip,
            $this->geo->country($ip),
            "old_password:{$email}:{$ip}",
            6,
        );
    }
}
