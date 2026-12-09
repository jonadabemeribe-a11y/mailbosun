<?php

namespace App\Guard;

/**
 * Scores one received email for phishing. Each rule that matches adds points
 * and a plain-English reason; 50 or more (changeable in Settings) is flagged.
 */
class PhishingRules
{
    public const FREEMAIL = ['gmail.com', 'yahoo.com', 'yahoo.co.uk', 'outlook.com', 'hotmail.com', 'live.com', 'aol.com', 'proton.me', 'protonmail.com', 'gmx.com', 'gmx.net', 'mail.com', 'yandex.com', 'icloud.com', 'zoho.com'];

    private const RISKY_TLDS = ['shop', 'xyz', 'top', 'click', 'icu', 'buzz', 'rest', 'cfd', 'sbs', 'monster', 'lol', 'quest', 'bond', 'cyou', 'zip', 'mov', 'beauty', 'hair', 'skin', 'makeup', 'boats', 'autos', 'motorcycles', 'yachts', 'ru', 'su'];

    private const SUBJECT_TRAPS = [
        'salary, payroll or payment' => '/\b(salary|salaries|payroll|payslip|pay\s?slip|bonus|increment|remuneration|arrears)\b/i',
        'password or account warning' => '/\b(password|passcode|expir|verif|validat|suspend|deactivat|re-?activat|mailbox (is )?full|quota|storage (is )?full|unusual (sign|log)|locked)\w*/i',
        'invoice or bank details' => '/\b(invoice|remittance|swift|wire transfer|bank details|payment (advice|confirmation|notification)|proforma|overdue)\b/i',
        'shared document or message' => '/\b(shared (a )?(document|file)|view (the )?document|docusign|sharepoint|onedrive|voice ?mail|fax|e-?signature|secure message)\b/i',
    ];

    /** The reason given when an email asks for money to go to new or changed bank details. */
    public const BANK_CHANGE = 'It asks for payment to new or changed bank details. Call the sender on a number you already have before paying anything';

    private const BANK_CHANGE_PATTERNS = [
        '/\bchange[sd]?\s+(of|in|to)\s+(our|my|the|your)?\s*(company\s+)?(bank|account|payment|banking|remittance)\s+(details|information|info|account|instructions?)\b/i',
        '/\b(new|updated?|alternative|alternate|different)\s+(bank|banking|payment|account|remittance)\s+(details|account|information|info|instructions?)\b/i',
        '/\b(bank|account|payment)\s+(details|information)\s+(has|have)\s+(been\s+)?(changed|updated)\b/i',
        '/\b(our|my)\s+(old|previous|former|usual)\s+(bank\s+)?account\s+(is|has been|was)\s+(closed|blocked|frozen|under (audit|review)|no longer)\b/i',
        '/\b(pay|payment|transfer|remit)\s+(in)?to\s+(this|the|our|my)\s+new\s+(bank\s+)?account\b/i',
        '/\bdo\s+not\s+(pay|remit|transfer)\s+(in)?to\s+(the|our|my)\s+(old|previous|former)\b/i',
    ];

    /** The reason given when a director's name is on an outside address (CEO fraud). */
    public const EXECUTIVE = 'pretends to be';

    /** The reason given when the sender's domain is one or two letters off a company the staff already email. */
    public const SUPPLIER_LOOKALIKE = 'a company the staff already exchange email with';

    /** "Are you available?", gift cards, "keep this between us": the opening moves of CEO fraud. */
    private const URGENT_REQUEST_PATTERNS = [
        '/\b(are|r)\s+(you|u)\s+(available|free|at\s+your\s+desk|in\s+the\s+office|around)\b/i',
        '/\b(gift|itunes|google\s+play|steam|amazon)\s*cards?\b/i',
        '/\bkeep\s+(this|it)\s+(confidential|private|between\s+(us|you\s+and\s+me)|to\s+yourself)\b/i',
        '/\b(urgent|immediate|quick|swift)\s+(wire|bank\s+)?(transfer|payment|remittance)\b/i',
        '/\bi\s+need\s+you\s+to\s+(make|process|handle|arrange|send)\s+(a|an|the|some)?\s*(urgent\s+)?(payment|transfer|wire)\b/i',
        '/\b(send|give)\s+me\s+your\s+(whatsapp|phone|mobile|cell)\s*(number|no\.?)?\b/i',
        '/\b(in\s+a\s+meeting|can\'?t\s+talk|cannot\s+(take|receive)\s+calls?)\b.{0,80}\b(payment|transfer|favou?r|task)\b/i',
    ];

    private const DANGEROUS_ATTACHMENTS = [
        'a web page (.html) attachment, a common way to show a fake login page' => '/\.(s?html?|xhtml|svg)$/i',
        'a program or disk image attachment' => '/\.(exe|scr|js|jse|vbs|vbe|hta|lnk|bat|cmd|jar|iso|img|vhd|msi|ps1|wsf)$/i',
        'an Office file with macros or an old-format Excel file' => '/\.(xlsm|xlsb|docm|pptm|xls|xll)$/i',
    ];

    /**
     * @param  array<string, string>  $headers  lower-case header name => value
     * @param  list<string>  $attachments  file names
     * @param  list<string>  $links  URLs found in the body
     * @param  list<string>  $ourDomains
     * @param  list<string>  $staffNames  lower-case "first last" names
     * @param  list<string>  $relatedDomains  sister companies' domains: never look-alikes, their staff names are expected
     * @param  string  $text  the start of the email's text, decoded
     * @param  list<string>  $executives  directors' and managers' names, as typed in Settings
     * @param  list<string>  $knownDomains  outside domains the staff exchange email with (suppliers, clients)
     * @return array{score: int, reasons: list<string>, kinds: list<string>}
     */
    public function score(array $headers, array $attachments, array $links, array $ourDomains, array $staffNames, array $relatedDomains = [], string $text = '', array $executives = [], array $knownDomains = []): array
    {
        $score = 0;
        $reasons = [];
        $kinds = [];
        $add = function (int $points, string $reason, ?string $kind = null) use (&$score, &$reasons, &$kinds) {
            $score += $points;
            $reasons[] = $reason;
            if ($kind !== null) {
                $kinds[] = $kind;
            }
        };

        [$fromName, $fromAddress] = $this->address($headers['from'] ?? '');
        $fromDomain = $this->domain($fromAddress);
        [, $replyTo] = $this->address($headers['reply-to'] ?? '');
        $replyDomain = $this->domain($replyTo);
        $subject = $headers['subject'] ?? '';
        $ours = in_array($fromDomain, $ourDomains, true);
        $related = $fromDomain !== null && collect($relatedDomains)->contains(fn (string $d) => $fromDomain === $d || str_ends_with($fromDomain, '.'.$d));

        // Claims to be from us but did not come from a logged-in account on our server.
        if ($ours && ! $this->sentByUs($headers)) {
            $add(60, "It claims to be from {$fromAddress} but was not sent from the company's own email server");
        }

        $known = $fromDomain !== null && in_array($fromDomain, $knownDomains, true);
        if (! $ours && ! $related && $fromDomain !== null) {
            $name = $this->plainName($fromName);
            $boss = collect($executives)->map(fn (string $e) => [$e, $this->plainName($e)])
                ->first(fn (array $e) => strlen($e[1]) > 4 && $name !== '' && str_contains(' '.$name.' ', ' '.$e[1].' '));
            if ($boss !== null) {
                $add(60, 'It '.self::EXECUTIVE." {$boss[0]} (\"{$fromName}\") but was sent from {$fromAddress}, an outside address", 'executive');
            }
            foreach ($boss === null ? $staffNames : [] as $staff) {
                if ($staff !== '' && strlen($staff) > 4 && $name !== '' && (str_contains($name, $staff) || str_contains($staff, $name) && strlen($name) > 6)) {
                    $add(40, "The sender's name \"{$fromName}\" matches a staff member, but the address is {$fromAddress}");
                    break;
                }
            }

            foreach ($ourDomains as $domain) {
                if ($this->looksLike($fromDomain, $domain)) {
                    $add(50, "{$fromDomain} looks like the company's own domain {$domain} but is not");
                    break;
                }
            }

            if (! $known && ! in_array($fromDomain, self::FREEMAIL, true)) {
                foreach ($knownDomains as $domain) {
                    if ($this->imitates($fromDomain, $domain)) {
                        $add(50, "{$fromDomain} looks like {$domain}, ".self::SUPPLIER_LOOKALIKE.', but is not', 'supplier_lookalike');
                        break;
                    }
                }
            }

            if (in_array(substr(strrchr($fromDomain, '.') ?: '', 1), self::RISKY_TLDS, true)) {
                $add(20, 'Sent from a .'.substr(strrchr($fromDomain, '.'), 1).' address, a kind often used for scams');
            }
        }

        if ($replyDomain !== null && $replyDomain !== $fromDomain && in_array($replyDomain, self::FREEMAIL, true) && ! in_array($fromDomain, self::FREEMAIL, true)) {
            $add(25, "Replies would go to a different, free address ({$replyTo})");
        } elseif ($replyDomain !== null && $replyDomain !== $fromDomain && ! in_array($replyDomain, self::FREEMAIL, true)
            && ! in_array($replyDomain, $ourDomains, true) && ! in_array($replyDomain, $relatedDomains, true)) {
            // A hidden Reply-To on a look-alike domain: the email shows the real sender, the answer goes to the fraudster.
            $copied = collect([...$ourDomains, ...$knownDomains])->first(fn (string $d) => $replyDomain !== $d && ($this->looksLike($replyDomain, $d) || $this->imitates($replyDomain, $d)));
            if ($copied !== null) {
                $add(50, "Replies would go to {$replyTo}, a look-alike of {$copied}", 'reply_lookalike');
            } elseif ($this->orgName($replyDomain) !== $this->orgName((string) $fromDomain)) {
                $add(15, "Replies would go to another organisation ({$replyTo})");
            }
        }

        // Payment-diversion fraud: "we have changed banks, pay the invoice into this new account".
        if (! $this->sentByUs($headers)) {
            foreach (self::BANK_CHANGE_PATTERNS as $pattern) {
                if (preg_match($pattern, $subject.' '.$text)) {
                    $add(50, self::BANK_CHANGE, 'bank_change');
                    break;
                }
            }

            // From inside a logged-in account this is a colleague; from a supplier the staff already know, ordinary talk.
            if (! $known) {
                foreach (self::URGENT_REQUEST_PATTERNS as $pattern) {
                    if (preg_match($pattern, $subject.' '.$text)) {
                        $add(30, 'It asks for an urgent or secret payment or favour, the way fake "boss" emails do. Check with the person by phone first', 'urgent_request');
                        break;
                    }
                }
            }
        }

        $subjectPoints = 0;
        foreach (self::SUBJECT_TRAPS as $label => $pattern) {
            if ($subjectPoints < 30 && preg_match($pattern, $subject)) {
                $subjectPoints += 15;
                $add(15, "The subject is about {$label}");
            }
        }

        foreach ($attachments as $file) {
            foreach (self::DANGEROUS_ATTACHMENTS as $label => $pattern) {
                if (preg_match($pattern, $file)) {
                    $add(str_contains($label, 'Office') ? 15 : 35, "It has {$label}: {$file}");
                    break 2;
                }
            }
        }

        $auth = strtolower(($headers['authentication-results'] ?? '').' '.($headers['received-spf'] ?? ''));
        if (preg_match('/\b(spf=(fail|softfail)|dkim=fail|dmarc=fail)\b|^\s*(fail|softfail)\b/', $auth)) {
            $add(20, 'It failed the checks that prove who sent it (SPF/DKIM/DMARC)');
        }

        if (preg_match('/score=([\d.]+)/', $headers['x-spam-status'] ?? '', $spam) && (float) $spam[1] >= 5) {
            $add(15, "The spam filter scored it {$spam[1]}");
        }

        foreach ($links as $url) {
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            if ($host !== '' && filter_var($host, FILTER_VALIDATE_IP)) {
                $add(15, "It links to a bare IP address ({$host})");
                break;
            }
            if ($host !== '' && in_array(substr(strrchr($host, '.') ?: '', 1), self::RISKY_TLDS, true)) {
                $add(15, "It links to {$host}");
                break;
            }
        }

        return ['score' => $score, 'reasons' => $reasons, 'kinds' => array_values(array_unique($kinds))];
    }

    /** @return array{0: string, 1: ?string} display name and address */
    public function address(string $value): array
    {
        if (preg_match('/^\s*"?([^"<]*)"?\s*<([^>]+)>/', $value, $m)) {
            return [trim($m[1]), strtolower(trim($m[2]))];
        }
        $value = trim($value);

        return ['', str_contains($value, '@') ? strtolower($value) : null];
    }

    public function domain(?string $address): ?string
    {
        return $address && str_contains($address, '@') ? strtolower(substr(strrchr($address, '@'), 1)) : null;
    }

    /**
     * The top Received line is the one our own server added. It says "with esmtpsa"/"esmtpa"
     * when a logged-in account sent it, or "with local" for mail made on the server itself.
     *
     * @param  array<string, string>  $headers
     */
    private function sentByUs(array $headers): bool
    {
        // Skip the server's own hand-over into the mailbox ("with LMTP"); the next line says how the mail arrived.
        foreach (explode("\n", $headers['received-all'] ?? $headers['received'] ?? '') as $line) {
            if (preg_match('/\bwith LMTP\b/i', $line)) {
                continue;
            }

            // Exim's names for a logged-in send: esmtpa, esmtpsa, essmtpa (port 465), ssmtpa; "local" for mail made on the server.
            return (bool) preg_match('/\bwith (e?s?smtps?a|local)\b/i', $line);
        }

        return false;
    }

    /** Letters and single spaces, lower case: "Chidi  Eze (CEO)" becomes "chidi eze ceo". */
    private function plainName(string $name): string
    {
        return strtolower(trim((string) preg_replace('/\s+/', ' ', preg_replace('/[^a-z ]+/i', ' ', $name))));
    }

    /**
     * The organisation part of a domain: "mail.steelsupplies.com.ng" gives "steelsupplies".
     */
    private function orgName(string $domain): string
    {
        $labels = explode('.', strtolower($domain));
        array_pop($labels);
        while (count($labels) > 1 && in_array(end($labels), ['com', 'co', 'org', 'net', 'gov', 'edu', 'ac', 'ltd', 'plc', 'sch'], true)) {
            array_pop($labels);
        }

        return (string) end($labels);
    }

    /**
     * A known company's domain copied with a letter or two changed, added or swapped
     * (steelsuppIies.com, steel-supplies.com), or the same name on another ending (steelsupplies.co).
     */
    private function imitates(string $candidate, string $known): bool
    {
        if ($candidate === $known || str_ends_with($candidate, '.'.$known) || str_ends_with($known, '.'.$candidate)) {
            return false;
        }
        $a = $this->orgName($candidate);
        $b = $this->orgName($known);
        if (strlen($b) < 5) {
            return false;
        }
        $squash = fn (string $s) => str_replace(['-', '_'], '', $s);

        return $a === $b || $squash($a) === $squash($b) || levenshtein($a, $b) <= ($b === '' ? 0 : (strlen($b) >= 8 ? 2 : 1));
    }

    private function looksLike(string $candidate, string $ours): bool
    {
        if ($candidate === $ours || str_ends_with($candidate, '.'.$ours)) {
            return false;
        }
        $name = fn (string $d) => explode('.', $d)[0];
        $a = $name($candidate);
        $b = $name($ours);

        return levenshtein($a, $b) <= 2 || (strlen($b) > 5 && str_contains(str_replace(['-', '_'], '', $candidate), substr($b, 0, -3)));
    }
}
