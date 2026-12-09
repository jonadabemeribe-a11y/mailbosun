<?php

namespace App\Guard;

use App\Models\SenderRule;

/**
 * Writes the sender rules into each watched account's SpamAssassin settings, in
 * one block MailBosun manages ("blacklist_from" sends mail to Spam;
 * "whitelist_auth" trusts a sender only when SPF/DKIM prove it really is them).
 * Older single "blacklist_from" lines outside the block are taken into it once.
 * The account owns this file and could swap it for a link to a system file, so root
 * never writes it itself: it is read only when it is the account's own file and
 * written as the account. A rule can never add a line of its own.
 */
class SpamPrefs
{
    private const BEGIN = '# --- MailBosun sender rules (managed: change them on the MailBosun screen) ---';

    private const END = '# --- end of MailBosun sender rules ---';

    private const MAX_BYTES = 1024 * 1024;

    public function __construct(private AccountFiles $files, private Server $server) {}

    /** Takes MailBosun's block out of every watched account's SpamAssassin settings (used when uninstalling). */
    public function removeAll(): int
    {
        $changed = 0;
        foreach (app(Accounts::class)->users() as $user) {
            $file = $this->file($user);
            $text = $this->files->read($user, $file, self::MAX_BYTES);
            if ($text === null) {
                continue;
            }
            $new = $this->withoutBlock($text);
            if ($new !== $text) {
                $this->server->writeAsAccount($user, $file, $new);
                $changed++;
            }
        }

        return $changed;
    }

    public function sync(): void
    {
        foreach (app(Accounts::class)->users() as $user) {
            $file = $this->file($user);
            $text = $this->files->read($user, $file, self::MAX_BYTES) ?? '';

            // Take earlier single blocks into the managed list.
            $outside = $this->withoutBlock($text);
            if (preg_match_all('/^blacklist_from\s+(\S+)\s*$/m', $outside, $m)) {
                foreach ($m[1] as $pattern) {
                    SenderRule::query()->firstOrCreate(['pattern' => strtolower($pattern)], ['kind' => 'block', 'source' => 'manual', 'reason' => 'Blocked earlier']);
                }
                $outside = preg_replace('/^blacklist_from\s+\S+\s*\n?/m', '', $outside);
            }

            $lines = SenderRule::query()->orderBy('pattern')->get()
                ->filter(fn (SenderRule $r) => preg_match('/^[^\s#]+$/', (string) $r->pattern) === 1)
                ->map(fn (SenderRule $r) => ($r->kind === 'block' ? 'blacklist_from ' : 'whitelist_auth ').$r->pattern)->all();
            $block = $lines === [] ? '' : self::BEGIN."\n".implode("\n", $lines)."\n".self::END."\n";
            $new = rtrim($outside, "\n").($outside === '' ? '' : "\n").$block;

            if ($new !== $text) {
                $this->server->writeAsAccount($user, $file, $new);
            }
        }
    }

    private function file(string $user): string
    {
        return rtrim(config('guard.paths.home'), '/')."/{$user}/.spamassassin/user_prefs";
    }

    private function withoutBlock(string $text): string
    {
        return (string) preg_replace('/'.preg_quote(self::BEGIN, '/').'.*?'.preg_quote(self::END, '/').'\n?/s', '', $text);
    }
}
