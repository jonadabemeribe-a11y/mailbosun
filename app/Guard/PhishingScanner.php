<?php

namespace App\Guard;

use App\Models\Alert;
use App\Models\GuardAction;
use App\Models\GuardState;
use App\Models\IncomingMessage;
use App\Models\Mailbox;
use App\Models\OutgoingDelivery;
use App\Models\PhishingMessage;

/**
 * Looks at emails that arrived in each staff Inbox since the last scan, reads
 * their headers (and the start of the body for links and attachment names),
 * and records the ones that look like phishing.
 */
class PhishingScanner
{
    private const READ_BYTES = 65536;

    /** What each kind of payment fraud is called in its alert's title. */
    private const FRAUD_TITLES = [
        'bank_change' => 'New bank details in an email to ',
        'executive' => 'Fake email from a director to ',
        'supplier_lookalike' => 'Email from a look-alike of a known company to ',
        'reply_lookalike' => 'Replies would go to a look-alike address, email to ',
        'urgent_request' => 'Urgent payment or favour asked of ',
    ];

    /** @var list<string>|null */
    private ?array $knownDomains = null;

    public function __construct(private Settings $settings, private PhishingRules $rules, private Alerts $alerts, private MessageMover $mover) {}

    public function scan(): int
    {
        $since = (int) GuardState::read('phishing:last_scan', now()->subDays(2)->timestamp);
        $startedAt = now()->timestamp;
        $domains = app(Accounts::class)->domains();
        $trusted = array_map('strtolower', (array) $this->settings->get('trusted_sender_domains'));
        $staffNames = Mailbox::query()->active()->where('is_shared', false)->get()
            ->map(fn (Mailbox $m) => strtolower(trim($m->owner_name ?: str_replace(['.', '_', '-'], ' ', $m->localPart()))))
            ->filter(fn (string $n) => str_contains($n, ' '))->values()->all();

        $flagged = 0;
        foreach (Mailbox::query()->active()->get() as $mailbox) {
            foreach (['new', 'cur'] as $folder) {
                $dir = $this->mover->maildir($mailbox).'/'.$folder;
                if (! is_dir($dir)) {
                    continue;
                }
                foreach (new \DirectoryIterator($dir) as $file) {
                    if (! $file->isFile() || $file->getMTime() < $since - 300) {
                        continue;
                    }
                    $flagged += (int) $this->check($mailbox, $file->getPathname(), $domains, $trusted, $staffNames);
                }
            }
        }
        GuardState::write('phishing:last_scan', $startedAt);
        $this->followUp();

        return $flagged;
    }

    /**
     * Finds each flagged email again, wherever the person put it. Reading it renames the file
     * (Maildir adds flags such as ":2,S"), deleting removes it or moves it to Trash, and
     * dragging it to Junk moves it. Deleted or junked emails close their alert by themselves.
     */
    public function followUp(): void
    {
        foreach (PhishingMessage::query()->with('mailbox')->whereIn('status', ['flagged', 'released'])->get() as $message) {
            $found = $this->mover->locate($message);
            $folder = $found === null ? null : basename(dirname($found, 2));
            $where = match (true) {
                $found === null, in_array(strtolower(ltrim((string) $folder, '.')), ['trash', 'deleted items', 'deleted messages'], true) => 'deleted',
                in_array(strtolower(ltrim((string) $folder, '.')), ['spam', 'junk', 'junk e-mail', 'junk email'], true) => 'moved_to_spam',
                default => null,
            };

            if ($found !== null && $found !== $message->path) {
                $message->path = $found;
            }
            if ($where !== null) {
                $message->status = $where;
                Alert::query()->open()->where('type', 'phishing')->where('mailbox_id', $message->mailbox_id)
                    ->get()->filter(fn (Alert $alert) => (int) ($alert->details['phishing_message_id'] ?? 0) === $message->id)
                    ->each(fn (Alert $alert) => $alert->forceFill([
                        'status' => 'resolved',
                        'resolved_at' => now(),
                        'action_taken' => $where === 'deleted' ? 'The email was deleted from the mailbox' : 'The email was moved to Spam/Junk in the mailbox',
                    ])->save());
            }
            $message->save();
        }
    }

    /**
     * @param  list<string>  $domains
     * @param  list<string>  $trusted
     * @param  list<string>  $staffNames
     */
    public function check(Mailbox $mailbox, string $path, array $domains, array $trusted, array $staffNames): bool
    {
        $key = sha1($mailbox->id.'|'.$this->mover->baseName($path));
        if (PhishingMessage::query()->where('message_key', $key)->exists()) {
            return false;
        }

        // Only the account's own files: a link it planted to a system file is not read (and not shown on screen).
        $raw = app(AccountFiles::class)->read((string) $mailbox->cpanel_user, $path, self::READ_BYTES);
        if ($raw === null) {
            return false;
        }
        [$headerText, $body] = array_pad(preg_split("/\r?\n\r?\n/", $raw, 2), 2, '');
        $headers = $this->headers($headerText);
        [$fromName, $fromAddress] = $this->rules->address($headers['from'] ?? '');
        $fromDomain = $this->rules->domain($fromAddress);
        if ($fromDomain !== null && in_array($fromDomain, $trusted, true)) {
            return false;
        }

        preg_match_all('/(?:file)?name\*?="?([^";\r\n]+)"?/i', $body, $names);
        preg_match_all('#https?://[^\s"\'<>)]+#i', $body, $links);
        $related = array_map('strtolower', (array) $this->settings->get('related_domains'));
        $result = $this->rules->score($headers, array_values(array_unique($names[1])), array_slice(array_values(array_unique($links[0])), 0, 50), $domains, $staffNames, $related, $this->text($headers, $body),
            array_values((array) $this->settings->get('executive_names')), $this->knownDomains($domains, $related));
        if ($result['score'] < (int) $this->settings->get('phishing_threshold')) {
            return false;
        }

        $message = PhishingMessage::create([
            'mailbox_id' => $mailbox->id,
            'path' => $path,
            'message_key' => $key,
            'from_address' => $fromAddress,
            'from_name' => mb_substr($fromName, 0, 250),
            'reply_to' => $this->rules->address($headers['reply-to'] ?? '')[1],
            'subject' => mb_substr($headers['subject'] ?? '', 0, 250),
            'received_at' => isset($headers['date']) && strtotime($headers['date']) ? date('Y-m-d H:i:s', strtotime($headers['date'])) : date('Y-m-d H:i:s', (int) filemtime($path)),
            'score' => min(999, $result['score']),
            'reasons' => $result['reasons'],
        ]);

        $fraud = collect(array_keys(self::FRAUD_TITLES))->first(fn (string $kind) => in_array($kind, $result['kinds'], true));
        $this->alerts->raise($result['score'] >= 80 || $fraud !== null ? 'warning' : 'info', 'phishing', $mailbox,
            ($fraud !== null ? self::FRAUD_TITLES[$fraud] : 'Phishing email to ')."{$mailbox->email}: \"".mb_strimwidth($message->subject ?? '', 0, 80, '…').'"',
            ['from' => $fromAddress, 'score' => $result['score'], 'phishing_message_id' => $message->id],
            null, null, 'phishing:'.($fromDomain ?? 'unknown').':'.md5((string) $message->subject));

        $autoBlock = $this->settings->get('phishing_auto_block') && $result['score'] >= 80;
        if ($autoBlock || $this->settings->get('phishing_mode') === 'move') {
            try {
                $this->mover->toSpam($message);
            } catch (\Throwable) {
                // Left in the Inbox and flagged; the screen shows it.
            }
        }

        // Very likely phishing: block the sender's domain, or just the address for free-mail and our own/sister domains.
        // Never for our own domain: a fake of a real colleague's address would send their genuine mail to Spam
        // (the server already rejects fakes of our domain at the door).
        if ($autoBlock && $fromAddress !== null && ! in_array($fromDomain, $domains, true)) {
            $shared = ['gmail.com', 'yahoo.com', 'outlook.com', 'hotmail.com', 'live.com', 'aol.com', 'icloud.com', 'proton.me', 'protonmail.com', 'gmx.com', 'yandex.com', 'mail.com'];
            $keepDomain = $fromDomain === null || in_array($fromDomain, $shared, true) || in_array($fromDomain, $domains, true) || in_array($fromDomain, $related, true);
            $sender = $keepDomain ? $fromAddress : '*@'.$fromDomain;
            try {
                $this->mover->blockSender($sender);
                GuardAction::create(['type' => 'block_sender', 'payload' => ['sender' => $sender], 'reason' => 'Automatic: very likely phishing', 'status' => 'done', 'result' => "Mail from {$sender} now goes to Spam", 'executed_at' => now()]);
            } catch (\Throwable) {
                // Not blocked; the alert still shows the email.
            }
        }

        return true;
    }

    /**
     * Outside domains the company really deals with: ones the staff sent mail to, and ones with
     * at least 3 emails that reached an Inbox, over the history kept. Free-mail, our own and sister
     * domains are left out. Look-alikes of these are how invoice fraud gets in.
     *
     * @param  list<string>  $ours
     * @param  list<string>  $related
     * @return list<string>
     */
    public function knownDomains(array $ours, array $related = []): array
    {
        if ($this->knownDomains !== null) {
            return $this->knownDomains;
        }
        $skip = [...$ours, ...$related, ...PhishingRules::FREEMAIL];
        $sent = OutgoingDelivery::query()->whereNotNull('recipient_domain')->distinct()->pluck('recipient_domain');
        $received = IncomingMessage::query()->where('status', 'inbox')->whereNotNull('from_domain')
            ->groupBy('from_domain')->havingRaw('count(*) >= 3')->pluck('from_domain');

        return $this->knownDomains = $sent->merge($received)->map(fn ($d) => strtolower((string) $d))
            ->reject(fn (string $d) => $d === '' || in_array($d, $skip, true))->unique()->values()->all();
    }

    /**
     * The readable text at the start of the email: the first plain-text (or HTML) part,
     * decoded from base64 or quoted-printable, tags removed.
     *
     * @param  array<string, string>  $headers
     */
    public function text(array $headers, string $body): string
    {
        $type = strtolower($headers['content-type'] ?? 'text/plain');
        $parts = [[$type, strtolower($headers['content-transfer-encoding'] ?? ''), $body]];
        if (preg_match('/boundary="?([^";\s]+)"?/i', $type, $b)) {
            $parts = [];
            foreach (explode('--'.$b[1], $body) as $chunk) {
                [$partHead, $partBody] = array_pad(preg_split("/\r?\n\r?\n/", ltrim($chunk), 2), 2, '');
                if (preg_match('/content-type:\s*(text\/(plain|html))/i', $partHead, $t)) {
                    preg_match('/content-transfer-encoding:\s*([\w-]+)/i', $partHead, $e);
                    $parts[] = [strtolower($t[1]), strtolower($e[1] ?? ''), $partBody];
                }
            }
            usort($parts, fn ($a, $b) => str_contains($a[0], 'plain') <=> str_contains($b[0], 'plain'));
            $parts = array_reverse($parts);
        }
        [$partType, $encoding, $content] = $parts[0] ?? ['', '', ''];
        $content = match ($encoding) {
            'base64' => (string) base64_decode(preg_replace('/[^A-Za-z0-9+\/=]/', '', $content)),
            'quoted-printable' => quoted_printable_decode($content),
            default => $content,
        };
        if (str_contains($partType, 'html')) {
            $content = html_entity_decode(strip_tags(preg_replace('#<(style|script)[^>]*>.*?</\1>#is', ' ', $content)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', mb_convert_encoding($content, 'UTF-8', 'UTF-8'))), 0, 4000);
    }

    /** @return array<string, string> lower-case header name => decoded value (first occurrence, so "received" is the line our own server added) */
    private function headers(string $text): array
    {
        $headers = [];
        $text = preg_replace("/\r?\n[ \t]+/", ' ', $text);
        foreach (preg_split("/\r?\n/", (string) $text) as $line) {
            if (! str_contains($line, ':')) {
                continue;
            }
            [$name, $value] = explode(':', $line, 2);
            $name = strtolower(trim($name));
            $value = trim((string) @iconv_mime_decode($value, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8') ?: $value);
            if ($name === 'received') {
                $headers['received-all'] = isset($headers['received-all']) ? $headers['received-all']."\n".$value : $value;
            }
            if (! isset($headers[$name])) {
                $headers[$name] = $value;
            }
        }

        return $headers;
    }
}
