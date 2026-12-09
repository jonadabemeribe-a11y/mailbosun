<?php

namespace App\Guard;

use App\Models\Alert;
use App\Models\ConfigChange;
use App\Models\Forwarder;
use App\Models\GuardState;
use App\Models\Mailbox;
use Illuminate\Support\Carbon;
use PDO;
use Throwable;

/**
 * Keeps the list of email accounts up to date and spots changes an intruder
 * might make: forwarders to outside addresses, mail filters, webmail reply-to
 * and BCC addresses. Also unlocks an account MailBosun locked as soon as its
 * password is changed (ICT resetting it in cPanel is the way back in).
 *
 * The very first scan only learns how things are, but still reports anything
 * already pointing outside the company.
 */
class ConfigScanner
{
    public function __construct(private Server $server, private Alerts $alerts, private Locker $locker) {}

    public function scan(): void
    {
        foreach (app(Accounts::class)->watched() as [$user, $domain]) {
            // A domain switched on later is learnt quietly on its first scan, like the very first one.
            $account = "{$user}:{$domain}";
            $first = GuardState::read("scanned:{$account}") === null;
            $this->mailboxes($user, $domain, $first);
            $this->forwarders($domain, $first);
            $this->filters($user, $domain, $first);
            $this->identities($user, $domain, $first);
            GuardState::write("scanned:{$account}", now()->toDateTimeString());
        }
    }

    private function mailboxes(string $user, string $domain, bool $first): void
    {
        $shadow = $this->home($user)."/etc/{$domain}/shadow";
        $changedOn = [];
        foreach (is_readable($shadow) ? file($shadow, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line) {
            $fields = explode(':', $line);
            // Skip comment lines (cPanel can leave a "# domain …" line at the top).
            if (preg_match('/^[A-Za-z0-9._%+\-]+$/', $fields[0] ?? '') === 1) {
                $days = (int) ($fields[2] ?? 0);
                $changedOn[strtolower($fields[0]).'@'.$domain] = $days > 0 ? Carbon::createFromTimestampUTC($days * 86400)->toDateString() : null;
            }
        }

        $states = collect($this->server->listMailboxes($user))->keyBy('email');
        $seen = [];
        foreach ($changedOn as $email => $date) {
            $seen[] = $email;
            $state = $states->get($email, ['suspended_login' => false, 'suspended_incoming' => false, 'suspended_outgoing' => null]);
            $mailbox = Mailbox::query()->firstOrNew(['email' => $email]);
            $isNew = ! $mailbox->exists;
            $oldDate = $mailbox->password_changed_on?->toDateString();

            $mailbox->fill(['domain' => $domain, 'cpanel_user' => $user, 'password_changed_on' => $date, 'removed_at' => null]);
            $mailbox->login_suspended = $state['suspended_login'];
            $mailbox->incoming_suspended = (bool) ($state['suspended_incoming'] ?? false);
            if ($state['suspended_outgoing'] !== null) {
                $mailbox->outgoing_suspended = $state['suspended_outgoing'];
            }
            if ($mailbox->locked_by_guard && ! $state['suspended_login']) {
                // Someone unlocked it in cPanel.
                $mailbox->forceFill(['locked_by_guard' => false, 'locked_reason' => null, 'locked_at' => null]);
                $this->change($mailbox, 'lock_changed', $email, 'locked by MailBosun', 'unlocked in cPanel');
            }
            $mailbox->save();

            if ($isNew && ! $first) {
                $this->change($mailbox, 'mailbox_added', $email, null, $email);
                $this->alerts->raise('warning', 'mailbox_added', $mailbox, "A new email account was created: {$email}", [], null, null, "added:{$email}");
            }
            if (! $isNew && $date !== null && $date !== $oldDate) {
                $this->change($mailbox, 'password_changed', $email, $oldDate, $date);
                if ($mailbox->locked_by_guard && $mailbox->locked_at !== null && Carbon::parse($date)->gte($mailbox->locked_at->copy()->startOfDay())) {
                    $this->locker->unlock($mailbox);
                    Alert::query()->open()->where('mailbox_id', $mailbox->id)->update(['status' => 'resolved', 'resolved_at' => now(), 'action_taken' => 'Unlocked: the password was changed']);
                    $this->alerts->raise('info', 'unlocked', $mailbox, "{$email} was unlocked because its password was changed");
                }
            }
        }

        foreach (Mailbox::query()->where('cpanel_user', $user)->where('domain', $domain)->active()->whereNotIn('email', $seen)->get() as $gone) {
            $gone->forceFill(['removed_at' => now()])->save();
            $this->change($gone, 'mailbox_removed', $gone->email, $gone->email, null);
        }
    }

    /** Keeps the Forwarders page in line with the server: every forwarder and auto-reply, outside ones marked. */
    private function forwarderList(string $domain, string $file): void
    {
        $now = [];
        foreach (is_readable($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line) {
            if (! preg_match('/^([^:\s]+@[^:\s]+):\s*(.+)$/', $line, $m)) {
                continue;
            }
            foreach (array_map('trim', explode(',', $m[2])) as $target) {
                $target = trim($target, '"');
                $kind = match (true) {
                    str_starts_with($target, '|') && str_contains($target, 'autorespond') => 'autoreply',
                    str_starts_with($target, '|') => 'program',
                    str_starts_with($target, ':fail:'), str_starts_with($target, ':blackhole:') => 'discard',
                    default => 'forward',
                };
                $address = strtolower($m[1]);
                $now[$address.'|'.$target] = true;
                Forwarder::query()->firstOrCreate(['address' => $address, 'target' => $target], [
                    'kind' => $kind,
                    'outside' => $kind === 'forward' && ! $this->isOurs($target),
                    'mailbox_id' => Mailbox::query()->where('email', $address)->value('id'),
                    'first_seen_at' => now(),
                ]);
            }
        }
        Forwarder::query()->where('address', 'like', '%@'.$domain)->get()
            ->reject(fn ($f) => isset($now[$f->address.'|'.$f->target]))->each->delete();
    }

    private function forwarders(string $domain, bool $first): void
    {
        $file = rtrim(config('guard.paths.valiases'), '/').'/'.$domain;
        $this->forwarderList($domain, $file);
        $current = [];
        foreach (is_readable($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [] as $line) {
            if (! preg_match('/^([^:\s]+@[^:\s]+):\s*(.+)$/', $line, $m)) {
                continue;
            }
            foreach (array_map('trim', explode(',', $m[2])) as $target) {
                $target = trim($target, '"');
                if ($target !== '' && ! str_starts_with($target, '|') && ! str_starts_with($target, ':')) {
                    $current[] = strtolower($m[1]).' -> '.strtolower($target);
                }
            }
        }

        $key = "forwarders:{$domain}";
        $previous = GuardState::read($key, []);
        $added = $first ? $current : array_diff($current, $previous);
        foreach ($added as $pair) {
            [$address, $target] = explode(' -> ', $pair);
            $mailbox = Mailbox::query()->where('email', $address)->first();
            if (! $first) {
                $this->change($mailbox, 'forwarder_added', $address, null, $target);
            }
            if (! $this->isOurs($target)) {
                $this->alerts->raise('critical', 'external_forwarder', $mailbox,
                    "{$address} is forwarding its mail outside the company, to {$target}",
                    ['target' => $target, 'address' => $address], null, null, "fwd:{$pair}", 24 * 30);
            }
        }
        if (! $first) {
            foreach (array_diff($previous, $current) as $pair) {
                [$address, $target] = explode(' -> ', $pair);
                $this->change(Mailbox::query()->where('email', $address)->first(), 'forwarder_removed', $address, $target, null);
            }
        }
        GuardState::write($key, array_values($current));
    }

    private function filters(string $user, string $domain, bool $first): void
    {
        foreach (Mailbox::query()->where('cpanel_user', $user)->where('domain', $domain)->active()->get() as $mailbox) {
            $file = $this->home($user)."/etc/{$domain}/{$mailbox->localPart()}/filter";
            // The account's own file only: a link to a system file would put its text on the screen.
            $content = app(AccountFiles::class)->read($user, $file, 64 * 1024) ?? '';
            $key = "filter:{$mailbox->email}";
            $previous = GuardState::read($key);
            if ($previous !== null && $previous !== sha1($content)) {
                $this->change($mailbox, 'filter_changed', $mailbox->email, null, mb_substr($content, 0, 4000));
            }
            if (($first || ($previous !== null && $previous !== sha1($content))) && $this->riskyFilter($content)) {
                $this->alerts->raise('warning', 'risky_filter', $mailbox,
                    "{$mailbox->email} has a mail filter that sends mail outside the company or throws it away",
                    ['filter' => mb_substr($content, 0, 1000)], null, null, "filter:{$mailbox->email}:".sha1($content), 24 * 30);
            }
            GuardState::write($key, sha1($content));
        }
    }

    private function identities(string $user, string $domain, bool $first): void
    {
        foreach (Mailbox::query()->where('cpanel_user', $user)->where('domain', $domain)->active()->get() as $mailbox) {
            // Copied first, and only when it is the account's own file (not a link to someone else's webmail).
            $data = app(AccountFiles::class)->read($user, $this->home($user)."/etc/{$domain}/{$mailbox->localPart()}.rcube.db", 20 * 1024 * 1024);
            if ($data === null) {
                continue;
            }
            $db = tempnam(sys_get_temp_dir(), 'mb-rcube');
            try {
                file_put_contents($db, $data);
                $pdo = new PDO('sqlite:'.$db, null, null, [PDO::SQLITE_ATTR_OPEN_FLAGS => PDO::SQLITE_OPEN_READONLY, PDO::ATTR_TIMEOUT => 2]);
                $rows = $pdo->query('SELECT name, email, "reply-to" AS reply_to, bcc FROM identities WHERE del = 0 ORDER BY identity_id')->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable) {
                continue;
            } finally {
                $pdo = null;
                @unlink($db);
            }

            $summary = collect($rows)->map(fn (array $r) => trim("{$r['name']} <{$r['email']}>".($r['reply_to'] ? " reply-to {$r['reply_to']}" : '').($r['bcc'] ? " bcc {$r['bcc']}" : '')))->implode("\n");
            $key = "identity:{$mailbox->email}";
            $previous = GuardState::read($key);
            $changed = $previous !== null && $previous !== $summary;
            if ($changed) {
                $this->change($mailbox, 'identity_changed', $mailbox->email, $previous, $summary);
            }
            if ($previous === null || $changed) {
                $outside = collect($rows)->flatMap(fn (array $r) => [$r['email'], $r['reply_to'], $r['bcc']])
                    ->flatMap(fn ($v) => preg_split('/[,;\s]+/', (string) $v))->filter(fn ($v) => str_contains($v, '@') && ! $this->isOurs($v))->unique()->values();
                if ($outside->isNotEmpty()) {
                    $this->alerts->raise('warning', 'outside_identity', $mailbox,
                        "{$mailbox->email}'s webmail sends or copies replies to {$outside->implode(', ')}",
                        ['identities' => $summary], null, null, "identity:{$mailbox->email}:".sha1($summary), 24 * 30);
                }
            }
            GuardState::write($key, $summary);
        }
    }

    private function riskyFilter(string $content): bool
    {
        if (preg_match('#save\s+"?/dev/null#i', $content)) {
            return true;
        }
        preg_match_all('/\b(?:deliver|redirect|unseen deliver)\s+"?([^\s"]+@[^\s"]+)/i', $content, $m);

        return collect($m[1])->contains(fn (string $address) => ! $this->isOurs($address));
    }

    private function isOurs(string $address): bool
    {
        $domain = strtolower(substr(strrchr($address, '@') ?: '', 1));
        $ours = app(Accounts::class)->domains();

        return in_array($domain, $ours, true);
    }

    private function change(?Mailbox $mailbox, string $kind, string $subject, ?string $before, ?string $after): void
    {
        ConfigChange::create(['mailbox_id' => $mailbox?->id, 'kind' => $kind, 'subject' => $subject, 'before' => $before, 'after' => $after, 'detected_at' => now()]);
    }

    private function home(string $user): string
    {
        return rtrim(config('guard.paths.home'), '/').'/'.$user;
    }
}
