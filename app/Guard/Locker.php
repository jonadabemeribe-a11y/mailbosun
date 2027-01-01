<?php

namespace App\Guard;

use App\Models\Alert;
use App\Models\Mailbox;

/**
 * Locks and unlocks accounts. A lock stops logging in and sending, and logs the
 * account out everywhere; mail still arrives. Automatic locks only happen when
 * automatic locking is switched on; a lock asked for on the screen always happens.
 */
class Locker
{
    public function __construct(private Settings $settings, private Server $server) {}

    public function lock(Mailbox $mailbox, string $reason, ?Alert $alert = null, bool $automatic = true): bool
    {
        if ($automatic && ! $this->settings->get('auto_lock')) {
            $alert?->forceFill(['action_taken' => 'Not locked: automatic locking is off'])->save();

            return false;
        }
        if ($automatic && $mailbox->keptUnlocked()) {
            $alert?->forceFill(['action_taken' => 'Not locked: a person unlocked this account and asked MailBosun to keep it unlocked ('.$mailbox->keptUnlockedLabel().')'])->save();

            return false;
        }
        if ($mailbox->locked_by_guard) {
            // A break-in seen on an account already locked for a routine reason: it now deserves attention.
            if (Mailbox::lockKind($reason) === 'break_in' && Mailbox::lockKind($mailbox->locked_reason) !== 'break_in') {
                $mailbox->forceFill(['locked_reason' => $reason, 'locked_at' => now()])->save();
            }

            return true;
        }

        $this->server->suspendLogin($mailbox->cpanel_user, $mailbox->email);
        $this->server->suspendOutgoing($mailbox->cpanel_user, $mailbox->email);
        $this->server->kick($mailbox->email);

        $mailbox->forceFill([
            'login_suspended' => true,
            'outgoing_suspended' => true,
            'locked_by_guard' => true,
            'locked_reason' => $reason,
            'locked_at' => now(),
            // Locking always ends a "keep unlocked" choice: the next unlock asks again.
            'keep_unlocked_until' => null,
            'keep_unlocked_forever' => false,
        ])->save();
        $alert?->forceFill(['action_taken' => 'Account locked and logged out everywhere'])->save();

        return true;
    }

    /**
     * A person's unlock: MailBosun then leaves the account unlocked until $until, or always when
     * $forever is true. Its alerts still arrive; only the locking by MailBosun itself stops.
     */
    public function unlockByPerson(Mailbox $mailbox, ?\DateTimeInterface $until, bool $forever = false): void
    {
        $this->unlock($mailbox);
        $mailbox->forceFill(['keep_unlocked_until' => $forever ? null : $until, 'keep_unlocked_forever' => $forever])->save();
    }

    public function unlock(Mailbox $mailbox): void
    {
        $this->server->unsuspendLogin($mailbox->cpanel_user, $mailbox->email);
        $this->server->unsuspendOutgoing($mailbox->cpanel_user, $mailbox->email);

        $mailbox->forceFill([
            'login_suspended' => false,
            'outgoing_suspended' => false,
            'locked_by_guard' => false,
            'locked_reason' => null,
            'locked_at' => null,
        ])->save();
    }
}
