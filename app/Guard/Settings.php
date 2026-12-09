<?php

namespace App\Guard;

use App\Models\GuardSetting;

/** The choices made on the Settings page, with sensible defaults until someone changes them. */
class Settings
{
    /** @var array<string, mixed> */
    public const DEFAULTS = [
        // Filled from the install's .env by defaults(): alert_emails, home_countries, allowed_countries, related_domains.
        'alert_emails' => [],
        'home_countries' => [],
        // Logins that come through these networks are email services fetching mail for the person (Outlook.com, Gmail), not a stranger.
        'trusted_networks' => ['outlook.com', 'office365.com', 'google.com', 'googleusercontent.com', 'apple.com', 'icloud.com', 'yahoo.com'],
        'auto_lock' => true,
        // "Was this you?" emails to the person after an unusual sign-in to their account.
        'login_check_enabled' => true,
        'send_limit_per_hour' => 100,
        'external_recipients_per_hour' => 200,
        'failed_logins_per_ip' => 10,
        'failed_logins_per_account' => 20,
        'phishing_mode' => 'report',
        'phishing_threshold' => 50,
        'trusted_sender_domains' => [],
        // Directors and managers whose names fraudsters put on outside addresses ("CEO fraud").
        'executive_names' => [],
        // Sister companies on the same server: their domains look like ours on purpose.
        'related_domains' => [],
        'rotation_enabled' => false,
        'rotation_days' => 60,
        'rotation_reminder_days' => 7,
        'rotation_grace_days' => 14,
        'rotation_started_on' => null,
        'country_blocking_enabled' => false,
        'allowed_countries' => [],
        // Server protections the watcher keeps in line with these switches (only while manage_protections is on;
        // a new install starts with it off, so the server's own spam settings are left as they were).
        'manage_protections' => true,
        'greylisting_enabled' => true,
        'spam_score_line' => 4,
        // Very likely phishing (score 80+) goes to Spam by itself and its sender's domain is blocked.
        'phishing_auto_block' => true,
        // Automatic IP blocking: 24 hours, then 7 days, then for good.
        'auto_block_ips' => true,
        'block_after_failed_logins' => 10,
        'block_after_accounts_tried' => 3,
        'block_after_refusals_per_hour' => 8,
        // Senders that proved genuine (retried after greylisting, delivered, low spam score) are never delayed again.
        'smart_greylisting' => true,
        // Domains that send nearly only junk are blocked; regular genuine senders are trusted.
        'reputation_auto_block' => true,
        'reputation_auto_trust' => true,
        // Countries whose mail is refused at the door (never the home countries).
        'blocked_mail_countries' => [],
        'daily_report_hour' => 7,
        'spam_digest_enabled' => true,
        'unused_after_days' => 60,
        'bounce_alert_min' => 5,
        'bounce_alert_rate' => 20,
        'keep_days' => 90,
        // Text messages through Termii (an SMS provider for Nigeria and other African countries): off until a key and numbers are set.
        'sms_enabled' => false,
        'sms_numbers' => [],
        'sms_warnings' => false,
        'sms_per_hour' => 10,
        'termii_api_key' => '',
        'termii_sender_id' => '',
        'termii_channel' => 'dnd',
        'termii_base_url' => 'https://v3.api.termii.com',
        // The AI agent (Claude): off until a key is saved. It fixes safe things alone and proposes the rest.
        'agent_enabled' => false,
        'anthropic_api_key' => '',
        'agent_model' => 'claude-opus-5-5',
        // A ceiling on spending: at most this many investigations in any 24 hours.
        'agent_runs_per_day' => 24,
        // For a server looked after by an IT support company: their central dashboard's address and this server's key.
        'hub_url' => '',
        'hub_token' => '',
    ];

    /** @var array<string, mixed>|null */
    private ?array $cache = null;

    public function get(string $key): mixed
    {
        return $this->all()[$key] ?? null;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return $this->cache ??= array_merge(self::defaults(), GuardSetting::query()->pluck('value', 'key')->all());
    }

    /**
     * The defaults, with the parts that depend on the install (who gets alerts, the home country) filled in.
     *
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        $home = array_filter([Company::homeCountry()]);

        return array_merge(self::DEFAULTS, [
            'alert_emails' => (array) config('guard.alert_emails'),
            'home_countries' => $home,
            'allowed_countries' => $home,
            'related_domains' => (array) config('guard.related_domains'),
        ]);
    }

    /** @param  array<string, mixed>  $values */
    public function save(array $values): void
    {
        foreach ($values as $key => $value) {
            if (array_key_exists($key, self::DEFAULTS)) {
                GuardSetting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
            }
        }
        $this->cache = null;
    }

    public function fresh(): self
    {
        $this->cache = null;

        return $this;
    }
}
