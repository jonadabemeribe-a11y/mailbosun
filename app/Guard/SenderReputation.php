<?php

namespace App\Guard;

use App\Models\IncomingMessage;
use App\Models\PhishingMessage;
use App\Models\SenderRule;
use Illuminate\Support\Collection;

/**
 * Each sending domain's record over 30 days: delivered, Spam, refused, phishing.
 * Domains that send nearly only junk are blocked; regular genuine senders
 * (bank alerts, clients) are trusted so they never land in Spam by mistake.
 * Free-mail providers (Gmail and similar) and the company's own and sister
 * domains are never blocked or trusted as a whole.
 */
class SenderReputation
{
    public const SHARED = ['gmail.com', 'googlemail.com', 'yahoo.com', 'yahoo.co.uk', 'outlook.com', 'hotmail.com', 'live.com', 'msn.com', 'aol.com', 'icloud.com', 'me.com', 'proton.me', 'protonmail.com', 'gmx.com', 'gmx.net', 'mail.com', 'yandex.com', 'yandex.ru', 'zoho.com', 'qq.com', '163.com', 'foxmail.com'];

    public function __construct(private Settings $settings, private SpamPrefs $prefs, private Alerts $alerts) {}

    /** @return Collection<int, array{domain: string, total: int, inbox: int, spam: int, rejected: int, delayed: int, phishing: int, junk_share: float, rule: ?string}> */
    public function domains(int $days = 30): Collection
    {
        $phishing = PhishingMessage::query()->where('created_at', '>=', now()->subDays($days))->whereNotNull('from_address')->get(['from_address'])
            ->map(fn ($p) => strtolower(substr(strrchr($p->from_address, '@') ?: '@', 1)))->countBy();
        $rules = SenderRule::query()->where('pattern', 'like', '*@%')->pluck('kind', 'pattern');

        return IncomingMessage::query()->where('received_at', '>=', now()->subDays($days))->whereNotNull('from_domain')
            ->selectRaw("from_domain,
                count(*) as total,
                sum(case when status = 'inbox' then 1 else 0 end) as inbox,
                sum(case when status = 'spam' then 1 else 0 end) as spam,
                sum(case when status = 'rejected' then 1 else 0 end) as rejected,
                sum(case when status = 'delayed' then 1 else 0 end) as delayed_count")
            ->groupBy('from_domain')->orderByDesc('total')->get()
            ->map(function ($row) use ($phishing, $rules) {
                $domain = strtolower($row->from_domain);
                $decided = (int) $row->inbox + (int) $row->spam + (int) $row->rejected;
                $junk = (int) $row->spam + (int) $row->rejected + (int) ($phishing[$domain] ?? 0);

                return [
                    'domain' => $domain,
                    'total' => (int) $row->total,
                    'inbox' => (int) $row->inbox,
                    'spam' => (int) $row->spam,
                    'rejected' => (int) $row->rejected,
                    'delayed' => (int) $row->delayed_count,
                    'phishing' => (int) ($phishing[$domain] ?? 0),
                    'junk_share' => $decided > 0 ? round(min(1, $junk / $decided), 2) : 0.0,
                    'rule' => $rules['*@'.$domain] ?? null,
                ];
            });
    }

    /** Applies the automatic rules, then writes all rules into the spam filter. @return array{blocked: int, trusted: int} */
    public function evaluate(): array
    {
        $ours = array_merge(
            app(Accounts::class)->domains(),
            array_map('strtolower', (array) $this->settings->get('related_domains')),
        );
        $blocked = $trusted = 0;

        foreach ($this->domains() as $d) {
            if ($d['rule'] !== null || in_array($d['domain'], self::SHARED, true) || in_array($d['domain'], $ours, true)) {
                continue;
            }
            $decided = $d['inbox'] + $d['spam'] + $d['rejected'];

            // Only hard evidence blocks a whole domain: mail the server refused, or phishing. Landing in Spam alone is
            // not enough (bank and newsletter mail often scores high), so those domains are never blocked automatically.
            $hardJunk = $d['rejected'] + $d['phishing'];
            if ($this->settings->get('reputation_auto_block') && $hardJunk >= 5 && $hardJunk >= 0.9 * $decided && $d['inbox'] === 0 && $d['spam'] <= $hardJunk) {
                SenderRule::create(['pattern' => '*@'.$d['domain'], 'kind' => 'block', 'source' => 'auto', 'reason' => "{$d['spam']} to Spam, {$d['rejected']} refused, {$d['phishing']} phishing of {$decided} in 30 days"]);
                $this->alerts->raise('info', 'sender_blocked', null, "Blocked mail from {$d['domain']}: nearly all of it was junk ({$d['spam']} spam, {$d['rejected']} refused, {$d['phishing']} phishing)", [], null, null, "sender_blocked:{$d['domain']}");
                $blocked++;
            } elseif ($this->settings->get('reputation_auto_trust') && $d['inbox'] >= 5 && $d['spam'] === 0 && $d['phishing'] === 0 && $d['rejected'] === 0) {
                SenderRule::create(['pattern' => '*@'.$d['domain'], 'kind' => 'trust', 'source' => 'auto', 'reason' => "{$d['inbox']} genuine emails and no junk in 30 days"]);
                $trusted++;
            }
        }

        $this->prefs->sync();

        return ['blocked' => $blocked, 'trusted' => $trusted];
    }
}
