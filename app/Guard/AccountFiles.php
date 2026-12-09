<?php

namespace App\Guard;

/**
 * Reads files inside a cPanel account's home (emails, mail filters, spam settings) for the root watcher.
 * The account owner controls everything in there and could swap a file for a link to /etc/shadow, so a
 * file is only read when the opened file itself belongs to the account: checked on the open handle,
 * after any link was followed, so swapping the file between a check and the read does not help.
 */
class AccountFiles
{
    /** @var array<string, int|null> */
    private array $owners = [];

    /** The file's contents (at most $maxBytes), or null when it is missing, not a plain file, or not the account's own. */
    public function read(string $cpanelUser, string $path, int $maxBytes): ?string
    {
        $owner = $this->ownerOf($cpanelUser);
        // is_file first: opening a named pipe the account planted would hang the watcher.
        if ($owner === null || ! is_file($path)) {
            return null;
        }
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return null;
        }
        try {
            $stat = fstat($handle);
            if ($stat === false || ($stat['mode'] & 0170000) !== 0100000 || $stat['uid'] !== $owner) {
                return null;
            }

            return (string) stream_get_contents($handle, $maxBytes);
        } finally {
            fclose($handle);
        }
    }

    /** The account's home folder: /home/<account>, for a valid account name only. */
    public function home(string $cpanelUser): ?string
    {
        if (! self::validUser($cpanelUser)) {
            return null;
        }

        return rtrim((string) config('guard.paths.home'), '/').'/'.$cpanelUser;
    }

    /** A cPanel account name: lower-case letters and digits (never "..", a slash or a leading dash). */
    public static function validUser(string $cpanelUser): bool
    {
        return (bool) preg_match('/^[a-z][a-z0-9_]{0,31}$/', $cpanelUser);
    }

    /** Who owns the account's home folder (the folder itself, not where a link would lead). */
    private function ownerOf(string $cpanelUser): ?int
    {
        if (! array_key_exists($cpanelUser, $this->owners)) {
            $home = $this->home($cpanelUser);
            $stat = $home === null ? false : @lstat($home);
            $this->owners[$cpanelUser] = $stat === false || is_link($home) ? null : $stat['uid'];
        }

        return $this->owners[$cpanelUser];
    }
}
