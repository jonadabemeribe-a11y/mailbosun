<?php

namespace App\Guard;

use App\Models\Mailbox;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Finds email accounts nobody uses. The mail server leaves mail in an Inbox's "new"
 * folder until a phone or computer opens the Inbox, so unopened mail waiting for months
 * means nobody has looked. Unused accounts are what attackers take over unnoticed.
 */
class UnusedAccounts
{
    public function __construct(private Settings $settings, private MessageMover $mover, private Alerts $alerts) {}

    /** Counts the unopened mail in every account that can still log in, then warns once a week about the unused ones. @return int unused accounts */
    public function scan(): int
    {
        foreach (Mailbox::query()->active()->get() as $mailbox) {
            [$count, $oldest] = $mailbox->login_suspended ? [null, null] : $this->backlog($mailbox);
            $mailbox->forceFill(['unread_count' => $count, 'oldest_unread_at' => $oldest === null ? null : Carbon::createFromTimestamp($oldest)])->save();
        }

        $unused = Mailbox::query()->tap(fn (Builder $q) => self::scope($q, $this->days()))->orderBy('oldest_unread_at')->get();
        if ($unused->isNotEmpty()) {
            $this->alerts->raise('info', 'unused_accounts', null,
                $unused->count().' email account'.($unused->count() === 1 ? ' looks' : 's look').' unused: nobody has opened their Inbox for over '.$this->days().' days',
                ['accounts' => $unused->map(fn (Mailbox $m) => "{$m->email}: {$m->unread_count} unopened since ".$m->oldest_unread_at->format('M Y'))->all(),
                    'why' => 'Nobody would notice if one of these were taken over. Suspend completely the ones no longer needed, or forward them to someone.'],
                dedupeKey: 'unused_accounts', dedupeHours: 7 * 24);
        }

        return $unused->count();
    }

    /** Accounts that can still log in but have had mail waiting unopened for longer than $days, with no login seen in that time. */
    public static function scope(Builder $query, int $days): void
    {
        // Plain conditions (not the active() scope): Filament runs table filters on a query without model scopes.
        $query->whereNull('removed_at')->where('login_suspended', false)
            ->where('oldest_unread_at', '<', now()->subDays($days))
            ->where(fn (Builder $q) => $q->whereNull('last_login_at')->orWhere('last_login_at', '<', now()->subDays($days)));
    }

    public function days(): int
    {
        return max(14, (int) $this->settings->get('unused_after_days'));
    }

    /** @return array{0: int, 1: ?int} unopened mail in the Inbox and the oldest one's time */
    private function backlog(Mailbox $mailbox): array
    {
        $dir = $this->mover->maildir($mailbox).'/new';
        if (! is_dir($dir)) {
            return [0, null];
        }
        $count = 0;
        $oldest = null;
        foreach (new \DirectoryIterator($dir) as $file) {
            if ($file->isFile()) {
                $count++;
                $oldest = min($oldest ?? PHP_INT_MAX, $file->getMTime());
            }
        }

        return [$count, $oldest];
    }
}
