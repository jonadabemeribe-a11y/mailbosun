<?php

namespace App\Guard;

use App\Models\SenderRule;

/**
 * Writes the sender rules into each watched account's SpamAssassin settings, in
 * one block MailBosun manages ("blacklist_from" sends mail to Spam;
 * "whitelist_auth" trusts a sender only when SPF/DKIM prove it really is them).
 * Older single "blacklist_from" lines outside the block are taken into it once.
 */
class SpamPrefs
{
    private const BEGIN = '# --- MailBosun sender rules (managed: change them on the MailBosun screen) ---';

    private const END = '# --- end of MailBosun sender rules ---';

    /** Takes MailBosun's block out of every watched account's SpamAssassin settings (used when uninstalling). */
    public function removeAll(): int
    {
        $changed = 0;
        foreach (app(Accounts::class)->users() as $user) {
            $file = rtrim(config('guard.paths.home'), '/')."/{$user}/.spamassassin/user_prefs";
            if (! is_file($file)) {
                continue;
            }
            $text = (string) file_get_contents($file);
            $new = (string) preg_replace('/'.preg_quote(self::BEGIN, '/').'.*?'.preg_quote(self::END, '/').'
?/s', '', $text);
            if ($new !== $text) {
                file_put_contents($file, $new);
                $changed++;
            }
        }

        return $changed;
    }

    public function sync(): void
    {
        foreach (app(Accounts::class)->users() as $user) {
            $file = rtrim(config('guard.paths.home'), '/')."/{$user}/.spamassassin/user_prefs";
            $text = is_file($file) ? (string) file_get_contents($file) : '';

            // Take earlier single blocks into the managed list.
            $outside = preg_replace('/'.preg_quote(self::BEGIN, '/').'.*?'.preg_quote(self::END, '/').'\n?/s', '', $text);
            if (preg_match_all('/^blacklist_from\s+(\S+)\s*$/m', $outside, $m)) {
                foreach ($m[1] as $pattern) {
                    SenderRule::query()->firstOrCreate(['pattern' => strtolower($pattern)], ['kind' => 'block', 'source' => 'manual', 'reason' => 'Blocked earlier']);
                }
                $outside = preg_replace('/^blacklist_from\s+\S+\s*\n?/m', '', $outside);
            }

            $lines = SenderRule::query()->orderBy('pattern')->get()
                ->map(fn (SenderRule $r) => ($r->kind === 'block' ? 'blacklist_from ' : 'whitelist_auth ').$r->pattern)->all();
            $block = $lines === [] ? '' : self::BEGIN."\n".implode("\n", $lines)."\n".self::END."\n";
            $new = rtrim($outside, "\n").($outside === '' ? '' : "\n").$block;

            if ($new !== $text) {
                if (! is_dir(dirname($file))) {
                    mkdir(dirname($file), 0700, true);
                    @chown(dirname($file), $user);
                }
                file_put_contents($file, $new);
                @chown($file, $user);
            }
        }
    }
}
