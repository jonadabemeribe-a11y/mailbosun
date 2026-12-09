<?php

namespace App\Guard;

use App\Models\GuardState;
use App\Models\Mailbox;
use Illuminate\Support\Facades\URL;

/**
 * Each morning, every staff member with something new in their Spam folder gets
 * a list of it with a "Not spam: put it back" button, so a genuine email held
 * as spam (a bank notice, a client) is never missed.
 */
class SpamDigest
{
    private const READ_BYTES = 16384;

    public function __construct(private Settings $settings, private Server $server, private MessageMover $mover) {}

    /** Sends the digests once a day, at the daily report hour (company time). @return int digests sent */
    public function sendIfDue(): int
    {
        $local = now(config('guard.timezone'));
        if (! $this->settings->get('spam_digest_enabled') || $local->hour < (int) $this->settings->get('daily_report_hour')
            || GuardState::read('spam_digest:last') === $local->toDateString()) {
            return 0;
        }

        $sent = 0;
        foreach (Mailbox::query()->active()->where('login_suspended', false)->where('incoming_suspended', false)->get() as $mailbox) {
            $items = $this->spamSince($mailbox, now()->subDay()->timestamp);
            if ($items === []) {
                continue;
            }
            $this->server->sendMail($mailbox->email, count($items).' email'.(count($items) === 1 ? '' : 's').' went to your Spam folder: check nothing important is there', view('mail.spam-digest', [
                'mailbox' => $mailbox, 'items' => $items, 'company' => config('guard.company'),
            ])->render());
            $sent++;
        }
        GuardState::write('spam_digest:last', $local->toDateString());

        return $sent;
    }

    /** @return list<array{from: string, subject: string, received: string, release: string}> newest first */
    public function spamSince(Mailbox $mailbox, int $since): array
    {
        $items = [];
        foreach (['new', 'cur'] as $folder) {
            $dir = $this->mover->maildir($mailbox).'/.spam/'.$folder;
            if (! is_dir($dir)) {
                continue;
            }
            foreach (new \DirectoryIterator($dir) as $file) {
                if (! $file->isFile() || $file->getMTime() < $since) {
                    continue;
                }
                $head = app(AccountFiles::class)->read((string) $mailbox->cpanel_user, $file->getPathname(), self::READ_BYTES);
                if ($head === null) {
                    continue;
                }
                $header = fn (string $name) => preg_match('/^'.$name.':\s*(.*(?:\r?\n[ \t].*)*)/mi', $head, $m) ? trim((string) @iconv_mime_decode(preg_replace('/\r?\n[ \t]+/', ' ', $m[1]), ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8')) : '';
                $items[] = [
                    'time' => $file->getMTime(),
                    'from' => mb_strimwidth($header('From') ?: '(unknown sender)', 0, 90, '…'),
                    'subject' => mb_strimwidth($header('Subject') ?: '(no subject)', 0, 120, '…'),
                    'received' => date('j M, H:i', $file->getMTime() + 3600),
                    'release' => URL::temporarySignedRoute('spam.release', now()->addDays(7), ['mailbox' => $mailbox->id, 'file' => $this->mover->baseName($file->getFilename())]),
                ];
            }
        }
        usort($items, fn ($a, $b) => $b['time'] <=> $a['time']);

        return array_map(fn ($i) => array_diff_key($i, ['time' => 1]), array_slice($items, 0, 50));
    }
}
