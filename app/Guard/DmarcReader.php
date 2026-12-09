<?php

namespace App\Guard;

use App\Models\DmarcRecord;
use App\Models\DmarcReport;
use App\Models\Mailbox;
use Illuminate\Support\Carbon;
use RuntimeException;
use SimpleXMLElement;
use Throwable;
use ZipArchive;

/**
 * Reads the DMARC reports that mail providers send to the reports mailbox each day: which servers sent mail
 * claiming to be from the company's domain, how much, and whether it passed. Raises an alert when someone
 * sends mail pretending to be the company, or when the company's own mail fails the checks somewhere.
 */
class DmarcReader
{
    /** The company's own mail servers (the new one, and the old one while it is still in use). */

    /** A report unpacks to a few kilobytes; anything bigger than this is refused (a "zip bomb"). */
    private const MAX_BYTES = 20 * 1024 * 1024;

    /** Fewer fakes than this from one address in one report is left to the list, without an alert. */
    private const ALERT_AT = 3;

    public function __construct(private MessageMover $mover, private Geo $geo, private Alerts $alerts) {}

    /** @return int reports read */
    public function scan(): int
    {
        $mailbox = Mailbox::query()->active()->where('email', config('guard.dmarc_mailbox'))->first();
        if ($mailbox === null) {
            return 0;
        }
        // Nobody logs in to this mailbox: keep it out of the password rule and the unused-account list.
        $mailbox->forceFill(['is_shared' => true, 'rotation_exempt' => true])->save();

        $read = 0;
        $maildir = $this->mover->maildir($mailbox);
        foreach (['new', 'cur'] as $folder) {
            foreach (glob("{$maildir}/{$folder}/*") ?: [] as $file) {
                if (! is_file($file)) {
                    continue;
                }
                $key = sha1($mailbox->id.'|'.$this->mover->baseName($file));
                if (DmarcReport::query()->where('message_key', $key)->exists()) {
                    continue;
                }
                $this->readFile($file, $key, (string) $mailbox->cpanel_user);
                $read++;
                // Opened: moved out of "new", as a mail app would, so the mailbox never looks abandoned (as the account).
                if ($folder === 'new' && is_dir("{$maildir}/cur")) {
                    try {
                        $this->mover->moveToFolder($mailbox, $file, "{$maildir}/cur");
                    } catch (Throwable) {
                        // Left in "new": read again next time is harmless (the report is already kept).
                    }
                }
            }
        }

        return $read;
    }

    /** Reads one report email (any problem is kept with it, and the next one is read). */
    public function readFile(string $file, string $key, ?string $cpanelUser = null): DmarcReport
    {
        try {
            $raw = $cpanelUser === null ? (string) file_get_contents($file, false, null, 0, self::MAX_BYTES)
                : (app(AccountFiles::class)->read($cpanelUser, $file, self::MAX_BYTES) ?? throw new RuntimeException('Not a file of the mailbox\'s own.'));
            $xml = $this->reportXml($raw);

            return $this->store($xml, $key);
        } catch (Throwable $e) {
            return DmarcReport::query()->create(['message_key' => $key, 'status' => 'unreadable', 'problem' => mb_substr($e->getMessage(), 0, 250)]);
        }
    }

    /** The report's XML: from a .zip or .gz attachment, or attached as XML. */
    public function reportXml(string $raw): string
    {
        foreach ($this->parts($raw) as [$type, $name, $data]) {
            $type = strtolower($type);
            $name = strtolower($name);
            if (str_contains($type, 'zip') && ! str_contains($type, 'gzip') || str_ends_with($name, '.zip')) {
                return $this->unzip($data);
            }
            if (str_contains($type, 'gzip') || str_ends_with($name, '.gz')) {
                $xml = @gzdecode($data, self::MAX_BYTES);
                if ($xml === false) {
                    throw new RuntimeException('The .gz attachment could not be unpacked (or was too big).');
                }

                return $xml;
            }
            if (str_contains($type, 'xml') || str_ends_with($name, '.xml')) {
                return $data;
            }
        }

        throw new RuntimeException('No report attached.');
    }

    /**
     * The parts of an email (nested multiparts flattened), decoded.
     *
     * @return list<array{0: string, 1: string, 2: string}> content type, file name, data
     */
    private function parts(string $raw, int $depth = 0): array
    {
        [$head, $body] = array_pad(preg_split("/\r?\n\r?\n/", $raw, 2), 2, '');
        $head = preg_replace("/\r?\n[ \t]+/", ' ', $head);
        preg_match('/^content-type:\s*([^;\r\n]+)(.*)$/im', $head, $type);
        preg_match('/^content-transfer-encoding:\s*(\S+)/im', $head, $encoding);
        preg_match('/(?:file)?name\*?="?([^";\r\n]+)"?/i', $head, $name);
        $contentType = trim($type[1] ?? 'text/plain');

        if ($depth < 5 && preg_match('/boundary="?([^";\s]+)"?/i', $type[2] ?? '', $boundary)) {
            $parts = [];
            foreach (array_slice(explode('--'.$boundary[1], $body), 1) as $chunk) {
                if (str_starts_with($chunk, '--')) {
                    break;
                }
                $parts = [...$parts, ...$this->parts(ltrim($chunk, "\r\n"), $depth + 1)];
            }

            return $parts;
        }

        $data = match (strtolower($encoding[1] ?? '')) {
            'base64' => (string) base64_decode(preg_replace('/[^A-Za-z0-9+\/=]/', '', $body)),
            'quoted-printable' => quoted_printable_decode($body),
            default => $body,
        };

        return [[$contentType, trim($name[1] ?? ''), $data]];
    }

    private function unzip(string $data): string
    {
        $temp = tempnam(sys_get_temp_dir(), 'dmarc');
        file_put_contents($temp, $data);
        $zip = new ZipArchive;
        try {
            if ($zip->open($temp) !== true) {
                throw new RuntimeException('The .zip attachment could not be opened.');
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                if ($stat === false || ! str_ends_with(strtolower($stat['name']), '.xml')) {
                    continue;
                }
                if ($stat['size'] > self::MAX_BYTES) {
                    throw new RuntimeException('The report inside the .zip is too big.');
                }

                return (string) $zip->getFromIndex($i, self::MAX_BYTES);
            }
            throw new RuntimeException('No report inside the .zip.');
        } finally {
            $zip->close();
            @unlink($temp);
        }
    }

    private function store(string $xml, string $key): DmarcReport
    {
        // No document types: a report never needs one, and they are how XML files are booby-trapped.
        if (preg_match('/<!(DOCTYPE|ENTITY)/i', $xml)) {
            throw new RuntimeException('The report contained a document type, which is not allowed.');
        }
        $doc = @simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        if ($doc === false) {
            throw new RuntimeException('The report is not valid XML.');
        }

        $ours = app(Accounts::class)->domains();
        $domain = strtolower(trim((string) $doc->policy_published->domain));
        $report = DmarcReport::query()->create([
            'message_key' => $key,
            'org' => mb_substr(trim((string) $doc->report_metadata->org_name), 0, 250) ?: null,
            'report_id' => mb_substr(trim((string) $doc->report_metadata->report_id), 0, 250) ?: null,
            'domain' => $domain ?: null,
            'policy' => mb_substr(trim((string) $doc->policy_published->p), 0, 16) ?: null,
            'begin_at' => ($begin = (int) $doc->report_metadata->date_range->begin) ? Carbon::createFromTimestamp($begin) : null,
            'end_at' => ($end = (int) $doc->report_metadata->date_range->end) ? Carbon::createFromTimestamp($end) : null,
            'status' => in_array($domain, $ours, true) ? 'read' : 'other_domain',
        ]);
        if ($report->status !== 'read') {
            return $report;
        }

        foreach ($doc->record as $row) {
            $ip = trim((string) $row->row->source_ip);
            if (! filter_var($ip, FILTER_VALIDATE_IP)) {
                continue;
            }
            $dkim = strtolower(trim((string) $row->row->policy_evaluated->dkim));
            $spf = strtolower(trim((string) $row->row->policy_evaluated->spf));
            $verdict = in_array($ip, Company::serverIps(), true) ? 'ours' : ($dkim === 'pass' || $spf === 'pass' ? 'passed' : 'failed');
            $place = $this->geo->place($ip);
            $record = $report->records()->create([
                'source_ip' => $ip,
                'count' => max(0, (int) $row->row->count),
                'header_from' => mb_substr(strtolower(trim((string) $row->identifiers->header_from)), 0, 250) ?: null,
                'disposition' => mb_substr(strtolower(trim((string) $row->row->policy_evaluated->disposition)), 0, 16) ?: null,
                'dkim' => mb_substr($dkim, 0, 8) ?: null,
                'spf' => mb_substr($spf, 0, 8) ?: null,
                'dkim_domain' => mb_substr(strtolower(trim((string) $row->auth_results->dkim->domain)), 0, 250) ?: null,
                'spf_domain' => mb_substr(strtolower(trim((string) $row->auth_results->spf->domain)), 0, 250) ?: null,
                'verdict' => $verdict,
                'country' => $place['country'],
                'city' => $place['city'],
            ]);
            $this->alertFor($report, $record);
        }

        return $report;
    }

    private function alertFor(DmarcReport $report, DmarcRecord $record): void
    {
        $day = ($report->end_at ?? now())->copy()->timezone(config('guard.timezone'))->toDateString();
        $where = trim(($record->city ? $record->city.', ' : '').Countries::name($record->country));
        $what = ['quarantine' => 'put them in Spam', 'reject' => 'refused them', 'none' => 'still delivered them'][$record->disposition] ?? 'handled them';
        if ($record->verdict === 'failed' && $record->count >= self::ALERT_AT) {
            $this->alerts->raise('warning', 'impersonation', null,
                "{$record->count} emails pretending to be from {$report->domain} were sent from {$where} ({$record->source_ip}); {$report->org} {$what}",
                ['why' => 'Someone is sending mail in the company\'s name, often fake invoices or payment requests to clients and suppliers. Warn the people it may have reached. If it is a service you use (a newsletter or invoicing tool), it needs setting up to send as the company.',
                    'reporter' => $report->org, 'source' => $record->source_ip],
                $record->source_ip, $record->country, "dmarc:{$record->source_ip}:{$day}");
        }
        if ($record->verdict === 'ours' && $record->dkim !== 'pass' && $record->spf !== 'pass') {
            $this->alerts->raise('warning', 'own_mail_failing', null,
                "{$record->count} of the company's own emails failed the authentication checks at {$report->org}",
                ['why' => 'Genuine mail from the company\'s server is failing the checks, so it may land in the recipients\' Spam. Check the SPF and DKIM records on the Health page.'],
                $record->source_ip, null, "dmarc-own:{$report->org}:{$day}");
        }
    }
}
