<?php

namespace App\Guard;

use App\Models\Mailbox;
use Illuminate\Support\Carbon;

/**
 * The 2-month email password rule (period changeable in Settings). In the last
 * week before the deadline the person gets a daily reminder in their own inbox;
 * at the deadline the account is locked and logged out. ICT then sets a new
 * password in cPanel, and the config scan unlocks it within minutes.
 * Shared, exempt and already-locked (old hack) accounts are left alone.
 */
class PasswordRule
{
    public function __construct(private Settings $settings, private Locker $locker, private Alerts $alerts, private Server $server) {}

    /** @return array{reminded: int, locked: int} */
    public function apply(): array
    {
        if (! $this->settings->get('rotation_enabled')) {
            return ['reminded' => 0, 'locked' => 0];
        }
        if (! $this->settings->get('rotation_started_on')) {
            $this->settings->save(['rotation_started_on' => today()->toDateString()]);
        }

        $reminded = $locked = 0;
        foreach (Mailbox::query()->active()->get() as $mailbox) {
            if (! $mailbox->followsPasswordRule() || $mailbox->locked_by_guard) {
                continue;
            }
            $deadline = $mailbox->passwordDeadline();
            $daysLeft = (int) today()->diffInDays($deadline, false);

            if ($daysLeft <= 0) {
                // A person unlocked it and asked MailBosun to leave it unlocked: no daily re-lock.
                if ($mailbox->keptUnlocked()) {
                    continue;
                }
                $alert = $this->alerts->raise('info', 'password_expired', $mailbox, "{$mailbox->email} was locked: its password was not changed in time", ['deadline' => $deadline->toDateString()]);
                $this->locker->lock($mailbox, 'Password expired (not changed in time)', $alert, automatic: false);
                $locked++;
            } elseif ($daysLeft <= (int) $this->settings->get('rotation_reminder_days') && ! $mailbox->last_reminder_on?->isToday()) {
                $this->server->sendMail($mailbox->email, "Change your email password by {$deadline->format('j M Y')}", $this->reminder($mailbox, $deadline, $daysLeft));
                $mailbox->forceFill(['last_reminder_on' => today()])->save();
                $reminded++;
            }
        }

        return ['reminded' => $reminded, 'locked' => $locked];
    }

    private function reminder(Mailbox $mailbox, Carbon $deadline, int $daysLeft): string
    {
        return view('mail.password-reminder', [
            'mailbox' => $mailbox,
            'deadline' => $deadline,
            'daysLeft' => $daysLeft,
            'company' => config('guard.company'),
            'from' => config('guard.from_address'),
            'days' => (int) $this->settings->get('rotation_days'),
        ])->render();
    }
}
