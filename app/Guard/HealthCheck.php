<?php

namespace App\Guard;

use App\Models\HealthCheck as Check;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * The daily health check: is the server on a spam blocklist, are the email
 * security records (SPF, DKIM, DMARC, MX, reverse DNS) right, are the
 * certificates current, and is there room and a clear mail queue. Anything
 * failing raises a warning alert the same day.
 */
class HealthCheck
{
    /** Public blocklists that answer through ordinary DNS (Spamhaus needs its own key). */
    private const BLOCKLISTS = [
        'bl.spamcop.net' => 'SpamCop', 'b.barracudacentral.org' => 'Barracuda', 'dnsbl.sorbs.net' => 'SORBS', 'psbl.surriel.com' => 'PSBL',
        'dnsbl-1.uceprotect.net' => 'UCEPROTECT', 'ix.dnsbl.manitu.net' => 'Manitu', 'bl.mailspike.net' => 'Mailspike',
        'all.spamrats.com' => 'SpamRATS', 'dnsbl.dronebl.org' => 'DroneBL', 'bl.0spam.org' => '0spam',
    ];

    public function __construct(private Alerts $alerts) {}

    /** @return array<string, string> check => status */
    public function run(?string $domain = null, ?string $serverIp = null): array
    {
        $domain ??= Company::domain();
        $serverIp ??= Company::serverIps()[0] ?? '127.0.0.1';
        $results = [];
        $record = function (string $check, string $group, string $status, string $detail) use (&$results) {
            Check::query()->updateOrCreate(['check' => $check], ['group' => $group, 'status' => $status, 'detail' => mb_substr($detail, 0, 490), 'checked_at' => now()]);
            $results[$check] = $status;
        };

        // 1. Blocklists: is the server's address listed anywhere?
        $reversed = implode('.', array_reverse(explode('.', $serverIp)));
        foreach (self::BLOCKLISTS as $zone => $name) {
            $answer = $this->a("{$reversed}.{$zone}");
            $listed = $answer !== null && str_starts_with($answer, '127.') && ! in_array($answer, ['127.255.255.254', '127.255.255.255'], true);
            $record("Blocklist: {$name}", 'Reputation', $listed ? 'fail' : 'ok', $listed ? "Server {$serverIp} is LISTED ({$answer}). Mail may be refused by others." : 'Not listed');
        }

        // 2. Email security records.
        $txt = fn (string $name) => collect($this->txt($name));
        $spf = $txt($domain)->first(fn ($t) => str_starts_with($t, 'v=spf1'));
        $record('SPF record', 'Records', $spf && str_contains($spf, $serverIp) ? 'ok' : ($spf ? 'warn' : 'fail'),
            $spf ? ($spf.(str_contains($spf, $serverIp) ? '' : " (does not list {$serverIp})")) : 'No SPF record');
        $dkim = $txt("default._domainkey.{$domain}")->first(fn ($t) => str_contains($t, 'p='));
        $record('DKIM record', 'Records', $dkim ? 'ok' : 'fail', $dkim ? 'Published (default._domainkey)' : 'No DKIM record: mail is not signed in a way others can check');
        $dmarc = $txt("_dmarc.{$domain}")->first(fn ($t) => str_starts_with($t, 'v=DMARC1'));
        preg_match('/p=(\w+)/', (string) $dmarc, $policy);
        $record('DMARC record', 'Records', $dmarc ? (($policy[1] ?? 'none') === 'none' ? 'warn' : 'ok') : 'fail',
            $dmarc ? 'Policy: '.($policy[1] ?? 'none').(str_contains($dmarc, 'rua=') ? ', reports on' : ', no reports address') : 'No DMARC record');
        $mx = collect(@dns_get_record($domain, DNS_MX) ?: [])->pluck('target')->all();
        $mxIps = collect($mx)->map(fn ($h) => $this->a($h))->filter()->all();
        $record('MX record', 'Records', in_array($serverIp, $mxIps, true) ? 'ok' : 'fail', $mx ? 'Mail goes to '.implode(', ', $mx).' ('.implode(', ', $mxIps).')' : 'No MX record');
        $ptr = (string) @gethostbyaddr($serverIp);
        $back = $ptr !== '' && $ptr !== $serverIp ? $this->a($ptr) : null;
        $record('Reverse DNS', 'Records', $back === $serverIp ? 'ok' : 'fail', $ptr !== $serverIp ? "{$serverIp} is {$ptr}".($back === $serverIp ? ', which points back' : ', which does NOT point back') : 'No reverse DNS name');

        // 3. Certificates.
        // MailBosun's own address is the one chosen at install (APP_URL), not always security.<domain>.
        $screen = parse_url((string) config('app.url'), PHP_URL_HOST) ?: "security.{$domain}";
        $screen = in_array($screen, ['localhost', '127.0.0.1'], true) ? "security.{$domain}" : $screen;
        foreach (["mail.{$domain}:993" => 'Mail certificate (phones/Outlook)', "{$screen}:443" => 'MailBosun certificate', "{$domain}:443" => 'Website certificate'] as $target => $label) {
            [$status, $detail] = $this->certificate($target);
            $record($label, 'Certificates', $status, $detail);
        }

        // 4. The server itself (not in Lite: a shared server's disk and queue belong to the host).
        if (! Edition::lite()) {
            $free = @disk_free_space('/');
            $total = @disk_total_space('/');
            if ($free !== false && $total) {
                $share = $free / $total;
                $record('Disk space', 'Server', $share < 0.05 ? 'fail' : ($share < 0.15 ? 'warn' : 'ok'), round($free / 1e9).' GB free ('.round($share * 100).'%)');
            }
            try {
                $queue = (int) trim(Process::timeout(30)->env(['PATH' => '/usr/sbin:/usr/bin:/sbin:/bin'])->run(['exim', '-bpc'])->output());
                $record('Mail queue', 'Server', $queue > 200 ? 'fail' : ($queue > 50 ? 'warn' : 'ok'), "{$queue} emails waiting to go out");
            } catch (Throwable) {
                // Not on a mail server (tests).
            }
        }

        foreach (Check::query()->where('status', 'fail')->get() as $failed) {
            $this->alerts->raise('warning', 'health', null, "Health check: {$failed->check}: {$failed->detail}", [], null, null, 'health:'.$failed->check);
        }

        return $results;
    }

    private function a(string $name): ?string
    {
        $records = @dns_get_record($name, DNS_A) ?: [];

        return $records[0]['ip'] ?? null;
    }

    /** @return list<string> */
    private function txt(string $name): array
    {
        return collect(@dns_get_record($name, DNS_TXT) ?: [])->map(fn ($r) => $r['txt'] ?? implode('', (array) ($r['entries'] ?? [])))->all();
    }

    /** @return array{0: string, 1: string} */
    private function certificate(string $target): array
    {
        [$host, $port] = explode(':', $target);
        $context = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false, 'SNI_enabled' => true, 'peer_name' => $host]]);
        $client = @stream_socket_client("ssl://{$host}:{$port}", $errno, $error, 10, STREAM_CLIENT_CONNECT, $context);
        if ($client === false) {
            return ['fail', "Could not connect to {$host}:{$port}"];
        }
        $cert = openssl_x509_parse(stream_context_get_params($client)['options']['ssl']['peer_certificate'] ?? '');
        fclose($client);
        if (! $cert) {
            return ['fail', 'No certificate'];
        }
        $days = (int) floor(($cert['validTo_time_t'] - time()) / 86400);
        $names = (string) ($cert['extensions']['subjectAltName'] ?? '');
        $covers = str_contains($names, 'DNS:'.$host) || str_contains($names, 'DNS:*.'.substr($host, strpos($host, '.') + 1));

        return [match (true) {
            $days < 7 || ! $covers => 'fail', $days < 20 => 'warn', default => 'ok'
        },
            ($covers ? '' : "Does not cover {$host}. ")."Expires in {$days} days (".date('j M Y', $cert['validTo_time_t']).')'];
    }
}
