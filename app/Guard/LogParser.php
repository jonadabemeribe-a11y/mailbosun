<?php

namespace App\Guard;

use Illuminate\Support\Carbon;

/**
 * Turns mail-server log lines into events. Each parse method returns null for
 * lines that are not about logins or sending.
 *
 * Event shapes:
 *  login: {kind: 'login', email, service, success, ip, at, attempts}
 *  sent:  {kind: 'sent', email, ip, via, recipients: list<string>, subject, at}
 */
class LogParser
{
    /** Dovecot (/var/log/maillog): phone and Outlook logins, and failed ones. */
    public function maillog(string $line, ?Carbon $now = null): ?array
    {
        if (! preg_match('/(imap|pop3)-login: (Logged in|Login aborted|Disconnected)[^:]*: (.*)$/', $line, $m)) {
            return null;
        }
        $fields = $m[3];
        if (! preg_match('/user=<([^>]+)>/', $fields, $user) || ! preg_match('/rip=([0-9a-fA-F:.]+)/', $fields, $ip)) {
            return null;
        }

        $success = $m[2] === 'Logged in';
        if (! $success && ! preg_match('/auth failed, (\d+) attempts?/', $fields.$line, $failed)) {
            return null;
        }

        return [
            'kind' => 'login',
            'email' => strtolower($user[1]),
            'service' => $m[1],
            'success' => $success,
            'ip' => $ip[1],
            'attempts' => $success ? 1 : (int) $failed[1],
            'at' => $this->syslogTime($line, $now),
        ];
    }

    /** Exim (/var/log/exim_mainlog): mail sent by a logged-in account, and failed SMTP logins. */
    public function exim(string $line): ?array
    {
        if (preg_match('/^(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)\S* .*authenticator failed for .*\[([0-9a-fA-F:.]+)\]:\d+: 535 .*set_id=([^)\s]+)\)/', $line, $m)) {
            return ['kind' => 'login', 'email' => strtolower($m[3]), 'service' => 'smtp', 'success' => false, 'ip' => $m[2], 'attempts' => 1, 'at' => Carbon::parse($m[1])];
        }

        if (! preg_match('/^(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)\S* .* <= \S+ .*A=dovecot_(?:login|plain):(\S+@\S+)/', $line, $m)) {
            return null;
        }
        preg_match('/ H=.*?\[([0-9a-fA-F:.]+)\]/', $line, $host);
        preg_match('/ T="((?:[^"\\\\]|\\\\.)*)"/', $line, $subject);
        preg_match('/ for (.+)$/', $line, $for);
        $ip = $host[1] ?? null;

        return [
            'kind' => 'sent',
            'email' => strtolower($m[2]),
            'ip' => $ip,
            'via' => in_array($ip, ['127.0.0.1', '::1'], true) ? 'webmail' : 'smtp',
            'recipients' => array_values(array_filter(array_map('strtolower', preg_split('/\s+/', trim($for[1] ?? ''))), fn ($r) => str_contains($r, '@'))),
            'subject' => isset($subject[1]) ? $this->subject($subject[1]) : null,
            'at' => Carbon::parse($m[1]),
        ];
    }

    /**
     * Exim: mail arriving from outside, the spam filter's verdict on it, and mail refused at the door.
     *  incoming:     {kind: 'incoming', id, from, ip, host, subject, recipients: list<string>, at}
     *  spam_verdict: {kind: 'spam_verdict', id, spam, score, at}
     *  rejected:     {kind: 'rejected', id: ?string, from: ?string, ip, host, to: ?string, reason, delayed, at}
     */
    public function eximIncoming(string $line): ?array
    {
        if (! preg_match('/^(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)\S*(?: \[\d+\])? (.*)$/', $line, $m)) {
            return null;
        }
        $at = Carbon::parse($m[1]);
        $rest = $m[2];
        $hostPattern = '/H=(\S+)?\s*(?:\([^)]*\)\s*)?\[([0-9a-fA-F:.]+)\]/';

        if (preg_match('/^(\S{16,}) H=.*Warning: "SpamAssassin as \S+ detected message as (NOT )?spam \(([-\d.]+)\)"/', $rest, $v)) {
            return ['kind' => 'spam_verdict', 'id' => $v[1], 'spam' => $v[2] === '', 'score' => (float) $v[3], 'at' => $at];
        }

        // Accepted from another server: no login (A=), not made on this server (U=), not from ourselves.
        if (preg_match('/^(\S{16,}) <= (\S+) (.*)$/', $rest, $r) && str_contains($r[3], ' P=esmtp') && ! str_contains($r[3], ' A=') && ! preg_match('/^U=|\sU=/', $r[3])) {
            if (! preg_match($hostPattern, $r[3], $h) || in_array($h[2], ['127.0.0.1', '::1'], true)) {
                return null;
            }
            preg_match('/ T="((?:[^"\\\\]|\\\\.)*)"/', $r[3], $subject);
            preg_match('/ for (.+)$/', $r[3], $for);

            return [
                'kind' => 'incoming',
                'id' => $r[1],
                'from' => $r[2] === '<>' ? null : strtolower($r[2]),
                'ip' => $h[2],
                'host' => $h[1] ?: null,
                'subject' => isset($subject[1]) ? $this->subject($subject[1]) : null,
                'recipients' => array_values(array_filter(array_map('strtolower', preg_split('/\s+/', trim($for[1] ?? ''))), fn ($a) => str_contains($a, '@'))),
                'at' => $at,
            ];
        }

        if (preg_match('/(temporarily )?rejected (RCPT|MAIL|connection|after DATA|EHLO|HELO)\b(.*)$/', $rest, $x)) {
            if (str_contains($rest, ' A=') || ! preg_match($hostPattern, $rest, $h) || in_array($h[2], ['127.0.0.1', '::1'], true)) {
                return null;
            }
            preg_match('/^(\S{16,}) H=/', $rest, $id);
            preg_match('/ F=<([^>]*)>/', $rest, $from);
            if (! isset($from[1]) && $x[2] === 'MAIL') {
                preg_match('/^ <([^>]*)>/', $x[3], $from);
            }
            preg_match('/^ <([^>]*)>/', $x[2] === 'RCPT' ? $x[3] : '', $to);
            $reason = trim(preg_replace('/^ <[^>]*>/', '', $x[3]), ' :"');

            return [
                'kind' => 'rejected',
                'id' => $id[1] ?? null,
                'from' => ($from[1] ?? '') !== '' ? strtolower($from[1]) : null,
                'ip' => $h[2],
                'host' => $h[1] ?: null,
                'to' => ($to[1] ?? '') !== '' ? strtolower($to[1]) : null,
                'reason' => mb_substr($reason, 0, 250),
                'delayed' => $x[1] !== '',
                'at' => $at,
            ];
        }

        return null;
    }

    /**
     * Exim: mail leaving for other mail servers.
     *  queued:   {kind: 'queued', id, from: ?string, subject: ?string, at}  (every message taken in, to know who sent what)
     *  delivery: {kind: 'delivery', id, to, original: ?string, host: ?string, ip: ?string, status: sent|retrying|bounced, reason: ?string, at}
     * Deliveries into the company's own mailboxes are not "outgoing" and are left out.
     */
    public function eximOutgoing(string $line): ?array
    {
        if (! preg_match('/^(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)\S*(?: \[\d+\])? (\S{16,}) (<=|=>|->|==|\*\*) (\S+)(?: <([^>\s]*)>)?(.*)$/', $line, $m)) {
            return null;
        }
        [, $time, $id, $flag, $address, $original, $rest] = $m;
        $at = Carbon::parse($time);

        if ($flag === '<=') {
            preg_match('/ T="((?:[^"\\\\]|\\\\.)*)"/', $rest, $subject);

            return ['kind' => 'queued', 'id' => $id, 'from' => $address === '<>' ? null : strtolower($address), 'subject' => isset($subject[1]) ? $this->subject($subject[1]) : null, 'at' => $at];
        }

        $remote = preg_match('/ T=\S*remote_smtp\b/', $rest) || preg_match('/ R=\S*lookuphost\b/', $rest) || str_contains($rest, 'Unrouteable address');
        if (! $remote || ! str_contains($address, '@')) {
            return null;
        }
        preg_match('/ H=(\S+) \[([0-9a-fA-F:.]+)\]/', $rest, $host);
        $reason = null;
        if ($flag === '==' || $flag === '**') {
            $reason = preg_match('/\]:\s*(.+)$/', $rest, $r) || preg_match('/(?:defer \([-\d]+\)|T=\S+|R=\S+):\s*(.+)$/', $rest, $r) ? trim($r[1]) : null;
            $reason = $reason === null ? null : mb_substr(preg_replace('/^SMTP error from remote mail server after (?:RCPT TO:<[^>]*>|MAIL FROM:<[^>]*>[^:]*|[^:<]+):\s*/', '', $reason), 0, 250);
        }

        return [
            'kind' => 'delivery',
            'id' => $id,
            'to' => strtolower($address),
            'original' => $original !== '' ? strtolower($original) : null,
            'host' => $host[1] ?? null,
            'ip' => $host[2] ?? null,
            'status' => match ($flag) {
                '==' => 'retrying',
                '**' => 'bounced',
                default => 'sent',
            },
            'reason' => $reason,
            'at' => $at,
        ];
    }

    /** cPanel's session log: a webmail login. */
    public function sessionLog(string $line): ?array
    {
        if (! preg_match('/^\[([^\]]+)\] info \[webmaild\] ([0-9a-fA-F:.]+) NEW ([^:\s]+(?:@|%40)[^:\s]+):/', $line, $m)) {
            return null;
        }

        return ['kind' => 'login', 'email' => strtolower(urldecode($m[3])), 'service' => 'webmail', 'success' => true, 'ip' => $m[2], 'attempts' => 1, 'at' => Carbon::parse($m[1])->utc()];
    }

    /** cPanel's login log: a failed webmail login. */
    public function loginLog(string $line): ?array
    {
        if (! preg_match('/^\[([^\]]+)\] info \[webmaild\] ([0-9a-fA-F:.]+) - (\S+@\S+) .*FAILED LOGIN/', $line, $m)) {
            return null;
        }

        return ['kind' => 'login', 'email' => strtolower(urldecode($m[3])), 'service' => 'webmail', 'success' => false, 'ip' => $m[2], 'attempts' => 1, 'at' => Carbon::parse($m[1])->utc()];
    }

    /** A subject as Exim logs it: backslash-escaped, and often MIME-encoded ("=?UTF-8?Q?...?="), made readable. */
    public function subject(string $logged): string
    {
        $subject = stripslashes($logged);
        if (str_contains($subject, '=?')) {
            $decoded = @iconv_mime_decode($subject, ICONV_MIME_DECODE_CONTINUE_ON_ERROR, 'UTF-8');
            $subject = $decoded !== false && $decoded !== '' ? $decoded : $subject;
        }

        return $subject;
    }

    /** Syslog lines ("Nov 10 22:58:49") have no year: take this year, or last year if that would be in the future. */
    private function syslogTime(string $line, ?Carbon $now): Carbon
    {
        $now ??= Carbon::now();
        if (! preg_match('/^([A-Z][a-z]{2})\s+(\d{1,2}) (\d\d:\d\d:\d\d)/', $line, $m)) {
            return $now->copy();
        }
        $at = Carbon::parse("{$m[1]} {$m[2]} {$now->year} {$m[3]}");

        return $at->gt($now->copy()->addDay()) ? $at->subYear() : $at;
    }
}
