<?php

namespace App\Guard;

use App\Models\Alert;
use App\Models\GuardAction;
use App\Models\LoginEvent;
use Illuminate\Support\Facades\URL;

/**
 * "Was this you?": after an unusual login (from abroad for the first time, two places at once,
 * too far to travel), the person whose account it is gets an email with two buttons.
 *
 * The email goes to the very mailbox that may have been broken into, so an intruder can read it too.
 * That is why "No" always wins, even after a "Yes", and a "Yes" only closes the alert with a note of
 * where it was answered from, for the administrators to see.
 */
class LoginCheck
{
    /** The alerts worth asking the person about. */
    public const TYPES = ['new_country', 'impossible_travel', 'two_places'];

    /** How long the buttons in the email keep working. */
    public const LINK_DAYS = 3;

    public function __construct(private Settings $settings, private Server $server, private Alerts $alerts, private Geo $geo) {}

    /** Emails the person about each new unusual login on their account. @return int emails sent */
    public function askPending(): int
    {
        if (! $this->settings->get('login_check_enabled')) {
            return 0;
        }

        $sent = 0;
        $alerts = Alert::query()->with('mailbox')->whereIn('type', self::TYPES)->where('status', 'open')
            ->whereNotNull('mailbox_id')->where('created_at', '>=', now()->subHours(6))->get()
            ->reject(fn (Alert $alert) => isset($alert->details['asked']));

        foreach ($alerts as $alert) {
            $mailbox = $alert->mailbox;
            // A shared mailbox has nobody to answer for it, and a locked one is already with the administrators.
            $skip = $mailbox === null || $mailbox->is_shared || $mailbox->login_suspended || $mailbox->removed_at !== null;
            if (! $skip) {
                $place = $this->place($alert);
                $this->server->sendMail($mailbox->email, "Was this you? A sign-in to your email from {$place}", view('mail.was-this-you', [
                    'mailbox' => $mailbox,
                    'place' => $place,
                    'when' => $alert->created_at->copy()->setTimezone(config('guard.timezone'))->format('j M Y, g:i a').' ('.Company::zoneLabel().' time)',
                    'how' => $this->how((string) ($alert->details['service'] ?? '')),
                    'yes' => $this->link($alert, 'yes'),
                    'no' => $this->link($alert, 'no'),
                    'company' => config('guard.company'),
                ])->render());
                $sent++;
            }
            $alert->details = [...(array) $alert->details, 'asked' => $skip ? 'skipped' : now()->toDateTimeString()];
            $alert->save();
        }

        return $sent;
    }

    /**
     * Records the person's answer. "No" raises a critical alert and, when the protections are on,
     * asks the watcher to lock the account and block the address.
     *
     * @return array{answer: string, locked: bool, blocked: bool}
     */
    public function answer(Alert $alert, string $answer, ?string $fromIp): array
    {
        $details = (array) $alert->details;
        $mailbox = $alert->mailbox;

        if (($details['answer'] ?? null) === 'no') {
            // "No" wins: a later "Yes" (perhaps the intruder, reading the same mailbox) never undoes it.
            return ['answer' => 'no', 'locked' => (bool) ($details['lock_requested'] ?? false), 'blocked' => (bool) ($details['block_requested'] ?? false)];
        }

        if ($answer === 'yes') {
            $where = $fromIp ? "{$fromIp}, ".Countries::name($this->geo->locate($fromIp)['country']) : 'an unknown address';
            $alert->forceFill([
                'details' => [...$details, 'answer' => 'yes', 'answered_at' => now()->toDateTimeString(), 'answered_from' => $fromIp],
                'status' => 'resolved',
                'resolved_at' => now(),
                'action_taken' => "{$mailbox?->email} said it was them (answered from {$where})",
            ])->save();

            return ['answer' => 'yes', 'locked' => false, 'blocked' => false];
        }

        $lock = $mailbox !== null && (bool) $this->settings->get('auto_lock');
        $block = $alert->ip !== null && (bool) $this->settings->get('auto_block_ips') && ! app(IpDefense::class)->protected($alert->ip, $mailbox?->id);
        $place = $this->place($alert);

        $alert->forceFill([
            'details' => [...$details, 'answer' => 'no', 'answered_at' => now()->toDateTimeString(), 'answered_from' => $fromIp, 'lock_requested' => $lock, 'block_requested' => $block],
            'status' => 'open',
            'severity' => 'critical',
            'resolved_at' => null,
            'action_taken' => "{$mailbox?->email} said it was NOT them",
        ])->save();

        $this->alerts->raise('critical', 'not_me', $mailbox,
            "{$mailbox?->email} says the sign-in from {$place} was not them: someone else knows the password",
            ['alert_id' => $alert->id, 'answered_from' => $fromIp], $alert->ip, $alert->country, "not_me:{$alert->id}");

        if ($lock) {
            GuardAction::query()->create(['type' => 'lock', 'mailbox_id' => $mailbox->id, 'payload' => ['alert_id' => $alert->id],
                'reason' => "{$mailbox->email} said a sign-in from {$place} was not them"]);
        }
        if ($block) {
            GuardAction::query()->create(['type' => 'block_ip', 'mailbox_id' => $mailbox?->id, 'payload' => ['ip' => $alert->ip, 'for' => 'week', 'disowned_by' => $mailbox?->id],
                'reason' => "{$mailbox?->email} said a sign-in from this address was not them"]);
        }

        return ['answer' => 'no', 'locked' => $lock, 'blocked' => $block];
    }

    /** Where the login came from, in words: "London, United Kingdom". */
    public function place(Alert $alert): string
    {
        $city = $alert->ip === null ? null : LoginEvent::query()->where('mailbox_id', $alert->mailbox_id)->where('ip', $alert->ip)->whereNotNull('city')->latest('id')->value('city');

        return trim(($city ? $city.', ' : '').($alert->country ? Countries::name($alert->country) : 'an unknown place'), ', ');
    }

    private function how(string $service): string
    {
        return match (strtolower($service)) {
            'webmail' => 'in a web browser (webmail)',
            'smtp' => 'to send email',
            'imap', 'pop3' => 'with an email app on a phone or computer',
            default => 'to read email',
        };
    }

    private function link(Alert $alert, string $answer): string
    {
        return URL::temporarySignedRoute('login-check', now()->addDays(self::LINK_DAYS), ['alert' => $alert->id, 'answer' => $answer]);
    }
}
