<?php

namespace Tests\Feature;

use App\Guard\DmarcReader;
use App\Models\Alert;
use App\Models\DmarcRecord;
use App\Models\DmarcReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;
use ZipArchive;

/** DMARC reports: who sends mail claiming to be from the company, and whether it passed. */
class DmarcReaderTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = storage_path('framework/testing/dmarc-'.uniqid());
        config(['guard.paths.home' => $this->root, 'guard.dmarc_mailbox' => 'dmarc-reports@example-co.test']);
        $this->places(['185.220.101.4' => ['country' => 'RU', 'network' => null, 'city' => 'Moscow', 'latitude' => 55.76, 'longitude' => 37.62]]);
        $this->mailbox('dmarc-reports');
        foreach (['new', 'cur', 'tmp'] as $dir) {
            File::ensureDirectoryExists("{$this->root}/exampleco/mail/example-co.test/dmarc-reports/{$dir}");
        }
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function xml(string $domain = 'example-co.test'): string
    {
        return <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<feedback>
  <report_metadata><org_name>google.com</org_name><report_id>1234567890</report_id>
    <date_range><begin>1794355200</begin><end>1794441599</end></date_range></report_metadata>
  <policy_published><domain>{$domain}</domain><p>quarantine</p></policy_published>
  <record><row><source_ip>203.0.113.10</source_ip><count>40</count>
    <policy_evaluated><disposition>none</disposition><dkim>pass</dkim><spf>pass</spf></policy_evaluated></row>
    <identifiers><header_from>example-co.test</header_from></identifiers>
    <auth_results><dkim><domain>example-co.test</domain><result>pass</result></dkim><spf><domain>example-co.test</domain><result>pass</result></spf></auth_results></record>
  <record><row><source_ip>185.220.101.4</source_ip><count>12</count>
    <policy_evaluated><disposition>quarantine</disposition><dkim>fail</dkim><spf>fail</spf></policy_evaluated></row>
    <identifiers><header_from>example-co.test</header_from></identifiers>
    <auth_results><spf><domain>fake-sender.example</domain><result>fail</result></spf></auth_results></record>
  <record><row><source_ip>198.51.100.20</source_ip><count>5</count>
    <policy_evaluated><disposition>none</disposition><dkim>pass</dkim><spf>fail</spf></policy_evaluated></row>
    <identifiers><header_from>example-co.test</header_from></identifiers>
    <auth_results><dkim><domain>example-co.test</domain><result>pass</result></dkim></auth_results></record>
</feedback>
XML;
    }

    /** A report email as Google sends it: the report zipped or gzipped and attached in base64. */
    private function email(string $name, string $type, string $attachment): string
    {
        return implode("\r\n", [
            'From: noreply-dmarc-support@google.com',
            'To: dmarc-reports@example-co.test',
            'Subject: Report domain: example-co.test Submitter: google.com',
            'Content-Type: multipart/mixed; boundary="b1"',
            '',
            '--b1',
            'Content-Type: text/plain',
            '',
            'This is an aggregate report.',
            '--b1',
            "Content-Type: {$type}; name=\"{$name}\"",
            'Content-Transfer-Encoding: base64',
            "Content-Disposition: attachment; filename=\"{$name}\"",
            '',
            chunk_split(base64_encode($attachment)),
            '--b1--',
        ]);
    }

    private function deliver(string $file, string $raw): void
    {
        File::put("{$this->root}/exampleco/mail/example-co.test/dmarc-reports/new/{$file}", $raw);
    }

    public function test_a_zipped_report_is_read_each_server_gets_a_verdict_and_an_impersonation_raises_an_alert(): void
    {
        $zipPath = "{$this->root}/r.zip";
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::CREATE);
        $zip->addFromString('google.com!example-co.test!1794355200!1794441599.xml', $this->xml());
        $zip->close();
        $this->deliver('1.M1.server', $this->email('report.zip', 'application/zip', (string) file_get_contents($zipPath)));

        $this->assertSame(1, app(DmarcReader::class)->scan());
        $this->assertSame(0, app(DmarcReader::class)->scan());

        $report = DmarcReport::query()->sole();
        $this->assertSame(['google.com', 'example-co.test', 'quarantine', 'read'], [$report->org, $report->domain, $report->policy, $report->status]);
        $this->assertSame(['ours' => 40, 'failed' => 12, 'passed' => 5], DmarcRecord::query()->pluck('count', 'verdict')->all());
        $this->assertSame(['Moscow', 'RU'], [DmarcRecord::query()->where('verdict', 'failed')->value('city'), DmarcRecord::query()->where('verdict', 'failed')->value('country')]);

        $alert = Alert::query()->sole();
        $this->assertSame('impersonation', $alert->type);
        $this->assertSame('12 emails pretending to be from example-co.test were sent from Moscow, Russia (185.220.101.4); google.com put them in Spam', $alert->title);
        // Read like a mail app would: out of "new", so the reports mailbox never looks abandoned.
        $this->assertFileExists("{$this->root}/exampleco/mail/example-co.test/dmarc-reports/cur/1.M1.server");
    }

    public function test_a_gzipped_report_is_read_and_reports_for_other_domains_or_with_booby_traps_are_set_aside(): void
    {
        $this->deliver('2.M2.server', $this->email('report.xml.gz', 'application/gzip', gzencode($this->xml())));
        $this->deliver('3.M3.server', $this->email('report.xml.gz', 'application/gzip', gzencode($this->xml('someone-else.example'))));
        $trap = '<?xml version="1.0"?><!DOCTYPE feedback [<!ENTITY x SYSTEM "file:///etc/passwd">]><feedback>&x;</feedback>';
        $this->deliver('4.M4.server', $this->email('report.xml', 'text/xml', $trap));

        app(DmarcReader::class)->scan();

        $this->assertSame(['read', 'other_domain', 'unreadable'], DmarcReport::query()->orderBy('id')->pluck('status')->all());
        $this->assertSame(3, DmarcRecord::query()->count());
        $this->assertStringContainsString('document type', DmarcReport::query()->where('status', 'unreadable')->value('problem'));
    }
}
