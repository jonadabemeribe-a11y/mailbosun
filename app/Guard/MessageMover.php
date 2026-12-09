<?php

namespace App\Guard;

use App\Models\Mailbox;
use App\Models\PhishingMessage;
use App\Models\SenderRule;
use RuntimeException;

/**
 * Moves a flagged email between the Inbox and the Spam folder, blocks senders
 * through SpamAssassin, and teaches the spam filter from each decision.
 */
class MessageMover
{
    public function __construct(private Server $server) {}

    /**
     * The mailbox's folder. The account, domain and name come from the database, which the screen can
     * write to, so they are checked here: no slashes, no "..", nothing that leads out of /home/<account>/mail.
     */
    public function maildir(Mailbox $mailbox): string
    {
        $user = (string) $mailbox->cpanel_user;
        $domain = (string) $mailbox->domain;
        $local = $mailbox->localPart();
        if (! AccountFiles::validUser($user) || ! preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$/i', $domain)
            || ! preg_match('/^[a-z0-9!#$%&*+=?^_`{|}~-]+(\.[a-z0-9!#$%&*+=?^_`{|}~-]+)*$/i', $local)) {
            throw new RuntimeException('The mailbox name is not valid, so MailBosun will not touch its folder.');
        }

        return rtrim(config('guard.paths.home'), '/')."/{$user}/mail/{$domain}/{$local}";
    }

    /** Moves one file of the mailbox into another of its folders, as the account (see Server::moveAsAccount). */
    public function moveToFolder(Mailbox $mailbox, string $file, string $targetDir): string
    {
        return $this->server->moveAsAccount((string) $mailbox->cpanel_user, $file, $targetDir);
    }

    public function toSpam(PhishingMessage $message): string
    {
        $found = $this->locate($message);
        if ($found !== null && str_contains(str_replace('\\', '/', $found), '/.spam/')) {
            $message->forceFill(['status' => 'moved_to_spam', 'path' => $found])->save();

            return 'Already in the Spam folder';
        }
        $this->move($message, $this->maildir($message->mailbox).'/.spam/cur');
        $message->forceFill(['status' => 'moved_to_spam'])->save();
        $this->server->learn($message->mailbox->cpanel_user, $message->path, spam: true);

        return 'Moved to the Spam folder (and the spam filter learned from it)';
    }

    public function toInbox(PhishingMessage $message): string
    {
        $this->move($message, $this->maildir($message->mailbox).'/cur');
        $message->forceFill(['status' => 'released'])->save();
        $this->server->learn($message->mailbox->cpanel_user, $message->path, spam: false);

        return 'Put back in the Inbox (and the spam filter learned it is genuine)';
    }

    /** "It is genuine": left where it is, and the spam filter learns it was not spam. */
    public function markSafe(PhishingMessage $message): string
    {
        $message->forceFill(['status' => 'safe'])->save();
        if (is_file($message->path)) {
            $this->server->learn($message->mailbox->cpanel_user, $message->path, spam: false);
        }

        return 'Marked genuine (and the spam filter learned from it)';
    }

    /** Adds the sender (an address, or "*@domain") to every watched account's SpamAssassin blocklist, so their mail goes to Spam. */
    public function blockSender(string $sender): string
    {
        $sender = strtolower(trim($sender));
        if (! preg_match('/^(\*|[a-z0-9._%+\-]+)@[a-z0-9.\-]+\.[a-z]{2,}$/', $sender)) {
            throw new RuntimeException('Not a valid sender address or *@domain.');
        }

        SenderRule::query()->updateOrCreate(['pattern' => $sender], ['kind' => 'block', 'source' => 'manual', 'reason' => 'Blocked from the screen']);
        app(SpamPrefs::class)->sync();

        return "Mail from {$sender} now goes to Spam";
    }

    /**
     * "Not spam" from a staff member's daily digest: the email with that file name in the
     * account's Spam folder goes back to the Inbox and the spam filter learns from it.
     */
    public function releaseFromSpam(Mailbox $mailbox, string $base): string
    {
        if (! preg_match('/^[A-Za-z0-9._,=-]+$/', $base) || str_contains($base, '..')) {
            throw new RuntimeException('Not a valid email reference.');
        }
        $maildir = $this->maildir($mailbox);
        foreach (['cur', 'new'] as $sub) {
            foreach (glob("{$maildir}/.spam/{$sub}/{$base}*") ?: [] as $file) {
                if ($this->baseName($file) !== $base) {
                    continue;
                }
                if (! is_dir($maildir.'/cur')) {
                    throw new RuntimeException('The Inbox folder is missing.');
                }
                $target = $this->server->moveAsAccount($mailbox->cpanel_user, $file, $maildir.'/cur');
                $this->server->learn($mailbox->cpanel_user, $target, spam: false);

                return 'Put back in the Inbox (and the spam filter learned it is genuine)';
            }
        }

        return 'Already gone from the Spam folder (moved or deleted by then)';
    }

    /** A Maildir file's lasting name: everything before the flags (":2,S", or "!2,S" where ":" is not allowed). */
    public function baseName(string $path): string
    {
        return preg_split('/[:!]/', basename($path))[0];
    }

    /**
     * The email's file now. Reading it renames the file (flags are added) and the person may have
     * moved it to another folder, so look for the same name before the flags in every folder.
     */
    public function locate(PhishingMessage $message): ?string
    {
        if (is_file($message->path)) {
            return $message->path;
        }
        $base = $this->baseName($message->path);
        $maildir = $this->maildir($message->mailbox);
        foreach ([$maildir, ...(glob($maildir.'/.*', GLOB_ONLYDIR) ?: [])] as $folder) {
            if (in_array(basename($folder), ['.', '..'], true)) {
                continue;
            }
            foreach (['cur', 'new'] as $sub) {
                foreach (glob("{$folder}/{$sub}/{$base}*") ?: [] as $file) {
                    if ($this->baseName($file) === $base) {
                        return $file;
                    }
                }
            }
        }

        return null;
    }

    private function move(PhishingMessage $message, string $targetDir): void
    {
        $maildir = realpath($this->maildir($message->mailbox));
        $found = $this->locate($message);
        if ($found === null) {
            $message->forceFill(['status' => 'deleted'])->save();
            throw new RuntimeException('The email has been deleted from the mailbox, so there is nothing to move.');
        }
        $source = realpath($found);
        if ($maildir === false || $source === false || ! str_starts_with($source, $maildir.DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('The email is no longer where it was (it may have been read and moved or deleted).');
        }

        // As the account itself: a folder it swapped for a link cannot send the file anywhere it could not already write.
        $target = $this->server->moveAsAccount($message->mailbox->cpanel_user, $source, $targetDir);
        $message->forceFill(['path' => $target])->save();
    }
}
