<?php

namespace App\Guard;

use App\Models\Alert;
use App\Models\ConfigChange;
use App\Models\Forwarder;
use App\Models\GuardAction;
use App\Models\Mailbox;
use App\Models\PhishingMessage;
use Throwable;

/**
 * Carries out the actions requested on the screen. Everything is checked again
 * here, on the server side, so a request can only ever touch a watched account,
 * a valid IP address or a message inside a watched mailbox.
 */
class ActionRunner
{
    public function __construct(private Server $server, private Locker $locker, private MessageMover $mover, private IpDefense $ipDefense) {}

    public function runPending(): int
    {
        $count = 0;
        // A request claimed by a process that was stopped part-way (a restart) is not left hanging.
        GuardAction::query()->where('status', 'running')->where('updated_at', '<', now()->subMinutes(5))
            ->update(['status' => 'failed', 'result' => 'Stopped part-way (MailBosun restarted). Try again.', 'executed_at' => now()]);
        foreach (GuardAction::query()->where('status', 'pending')->oldest('id')->limit(50)->get() as $action) {
            // Claimed first, so the live watcher and the minute runner never both carry out the same request.
            if (GuardAction::query()->whereKey($action->id)->where('status', 'pending')->update(['status' => 'running']) !== 1) {
                continue;
            }
            try {
                $result = $this->run($action);
                $action->forceFill(['status' => 'done', 'result' => $result, 'executed_at' => now()])->save();
            } catch (Throwable $e) {
                $action->forceFill(['status' => 'failed', 'result' => mb_substr($e->getMessage(), 0, 1000), 'executed_at' => now()])->save();
            }
            $count++;
        }

        return $count;
    }

    private function run(GuardAction $action): string
    {
        $mailbox = $action->mailbox;
        $payload = (array) $action->payload;

        return match ($action->type) {
            'lock' => $this->locker->lock($this->watched($mailbox), $action->reason ?: 'Locked from the MailBosun screen', automatic: false) ? 'Locked and logged out everywhere' : 'Not locked',
            'unlock' => $this->unlock($this->watched($mailbox), (string) ($payload['keep'] ?? 'week')),
            'change_password' => $this->changePassword($this->watched($mailbox), $action),
            'kick' => tap('Logged out everywhere', fn () => $this->server->kick($this->watched($mailbox)->email)),
            'stop_receiving' => $this->receiving($this->watched($mailbox), false),
            'resume_receiving' => $this->receiving($this->watched($mailbox), true),
            'suspend_all' => $this->suspendCompletely($this->watched($mailbox), $action->reason),
            'restore' => $this->restore($this->watched($mailbox)),
            'remove_forwarder' => $this->removeForwarder($mailbox, (string) ($payload['address'] ?? $mailbox?->email ?? ''), (string) ($payload['target'] ?? '')),
            'move_to_spam', 'release', 'mark_safe' => $this->moveMessage($action->type, (int) ($payload['phishing_message_id'] ?? 0)),
            'block_ip' => $this->blockIp($this->ip($payload), $action),
            'unblock_ip' => tap('Unblocked', fn () => $this->ipDefense->unblock($this->ip($payload))),
            'block_sender' => $this->mover->blockSender((string) ($payload['sender'] ?? '')),
            'release_spam' => $this->mover->releaseFromSpam($this->watched($mailbox), (string) ($payload['file'] ?? '')),
            default => throw new \RuntimeException("Unknown action {$action->type}"),
        };
    }

    private function watched(?Mailbox $mailbox): Mailbox
    {
        if ($mailbox === null || ! app(Accounts::class)->isWatched((string) $mailbox->cpanel_user, (string) $mailbox->domain)) {
            throw new \RuntimeException('That account is not one MailBosun watches.');
        }

        return $mailbox;
    }

    /**
     * A person's unlock. "keep" says how long MailBosun must leave it unlocked: day, week, month or forever
     * ("week" when not given, e.g. an approved AI agent proposal). Locking it on the screen ends that early.
     */
    private function unlock(Mailbox $mailbox, string $keep): string
    {
        $until = match ($keep) {
            'day' => now()->addDay(),
            'month' => now()->addDays(30),
            'forever' => null,
            default => now()->addDays(7),
        };
        $this->locker->unlockByPerson($mailbox, $until, $keep === 'forever');

        return 'Unlocked. MailBosun will not lock it again by itself '.($keep === 'forever' ? 'unless you lock it' : 'before '.$until->format('j M Y, H:i'));
    }

    /**
     * Sets the password typed (or generated) on the screen. The password travels encrypted in the request
     * and is wiped from it as soon as the server has used it, whether that worked or not. A new password
     * also unlocks an account MailBosun had locked, as setting one in cPanel does.
     */
    private function changePassword(Mailbox $mailbox, GuardAction $action): string
    {
        $payload = (array) $action->payload;
        try {
            $password = decrypt((string) ($payload['password'] ?? ''));
            if (mb_strlen($password) < 12) {
                throw new \RuntimeException('The password must be at least 12 characters.');
            }
            $this->server->setPassword($mailbox->cpanel_user, $mailbox->email, $password);
        } finally {
            $action->forceFill(['payload' => ['password' => '(removed)', 'kick' => (bool) ($payload['kick'] ?? false)]])->save();
        }

        $before = $mailbox->password_changed_on?->toDateString();
        $mailbox->forceFill(['password_changed_on' => today()])->save();
        ConfigChange::create(['mailbox_id' => $mailbox->id, 'kind' => 'password_changed', 'subject' => $mailbox->email, 'before' => $before, 'after' => today()->toDateString().' (set in MailBosun)', 'detected_at' => now()]);

        $done = ['Password changed'];
        if ($mailbox->locked_by_guard) {
            $this->locker->unlock($mailbox);
            Alert::query()->open()->where('mailbox_id', $mailbox->id)->update(['status' => 'resolved', 'resolved_at' => now(), 'action_taken' => 'Unlocked: the password was changed']);
            $done[] = 'unlocked';
        }
        if ($payload['kick'] ?? false) {
            $this->server->kick($mailbox->email);
            $done[] = 'logged out everywhere';
        }

        return implode(', ', $done);
    }

    /** Suspending receiving makes new mail to the account bounce; its old mail is kept. */
    private function receiving(Mailbox $mailbox, bool $on): string
    {
        $on ? $this->server->unsuspendIncoming($mailbox->cpanel_user, $mailbox->email) : $this->server->suspendIncoming($mailbox->cpanel_user, $mailbox->email);
        $mailbox->forceFill(['incoming_suspended' => ! $on])->save();

        return $on ? 'Receiving mail again' : 'No longer receives mail (senders get a bounce)';
    }

    /** For accounts that are finished with: no login, no sending, no receiving. Everything already in it is kept. */
    private function suspendCompletely(Mailbox $mailbox, ?string $reason): string
    {
        $this->locker->lock($mailbox, $reason ?: 'Suspended from the MailBosun screen', automatic: false);
        $this->receiving($mailbox, false);

        return 'Suspended completely: no login, sending or receiving';
    }

    /** Back to normal in one step: logging in, sending and receiving all allowed again. */
    private function restore(Mailbox $mailbox): string
    {
        $this->locker->unlock($mailbox);
        $this->receiving($mailbox, true);

        return 'Restored: logging in, sending and receiving all work again';
    }

    /** Removes one forwarder. The address may be a mailbox or a forwarding-only address, but it must be on a watched domain. */
    private function removeForwarder(?Mailbox $mailbox, string $address, string $target): string
    {
        $address = strtolower($address);
        $account = app(Accounts::class)->forAddress($address);
        if ($account === null || ! filter_var($address, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('That address is not on a domain MailBosun watches.');
        }
        if ($target === '' || preg_match('/[\s,;|"\'`$]/', $target)) {
            throw new \RuntimeException('Not a valid forwarding address.');
        }
        $this->server->deleteForwarder($account[0], $address, $target);
        Forwarder::query()->where('address', $address)->where('target', $target)->delete();

        return "Stopped forwarding {$address} to {$target}";
    }

    /**
     * A block asked for on the screen: for 24 hours, 7 days or for good ("for" in the request; for good
     * when not given), never our own servers or staff addresses.
     */
    private function blockIp(string $ip, GuardAction $action): string
    {
        $disownedBy = isset($action->payload['disowned_by']) ? (int) $action->payload['disowned_by'] : null;
        if ($this->ipDefense->protected($ip, $disownedBy)) {
            throw new \RuntimeException("{$ip} was not blocked: staff logged in from it in the last 30 days, or it is a mail service or our own server.");
        }
        $for = (string) (((array) $action->payload)['for'] ?? 'forever');
        $until = match ($for) {
            'day' => now()->addDay(),
            'week' => now()->addDays(7),
            default => null,
        };
        $this->ipDefense->block($ip, $action->reason ?: 'Blocked from the screen', 'manual', $action->requested_by, $until);

        return 'Blocked in the firewall '.match ($for) {
            'day' => 'for 24 hours',
            'week' => 'for 7 days',
            default => 'for good',
        };
    }

    private function moveMessage(string $type, int $id): string
    {
        $message = PhishingMessage::query()->with('mailbox')->findOrFail($id);
        $this->watched($message->mailbox);

        return match ($type) {
            'move_to_spam' => $this->mover->toSpam($message),
            'mark_safe' => $this->mover->markSafe($message),
            default => $this->mover->toInbox($message),
        };
    }

    /** @param  array<string, mixed>  $payload */
    private function ip(array $payload): string
    {
        $ip = (string) ($payload['ip'] ?? '');
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            throw new \RuntimeException('Not a public IP address.');
        }

        return $ip;
    }
}
