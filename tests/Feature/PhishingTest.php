<?php

namespace Tests\Feature;

use App\Guard\MessageMover;
use App\Guard\PhishingRules;
use App\Guard\PhishingScanner;
use App\Models\Alert;
use App\Models\GuardSetting;
use App\Models\OutgoingDelivery;
use App\Models\PhishingMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class PhishingTest extends TestCase
{
    use RefreshDatabase;

    private const OURS = ['example-co.test'];

    /** @param  array<string, string>  $headers */
    private function score(array $headers, array $attachments = [], array $links = []): array
    {
        return app(PhishingRules::class)->score(
            array_change_key_case([...['Received' => 'from mta.example.net by server with esmtps'], ...$headers]),
            $attachments, $links, self::OURS, ['evans ejim', 'ada obi'],
        );
    }

    public function test_mail_pretending_to_be_from_our_own_domain_is_flagged(): void
    {
        $result = $this->score(['From' => 'HR <hr@example-co.test>', 'Subject' => 'Approved Salary for October']);

        $this->assertGreaterThanOrEqual(60, $result['score']);
        $this->assertStringContainsString('not sent from the company', $result['reasons'][0]);
    }

    public function test_mail_from_a_logged_in_colleague_is_not_treated_as_spoofed(): void
    {
        $result = $this->score(['Received' => 'from [102.90.1.1] by server-883312 with esmtpsa (TLS1.3)', 'From' => 'Ada Obi <ada.obi@example-co.test>', 'Subject' => 'Salary schedule']);

        $this->assertLessThan(50, $result['score']);
    }

    public function test_a_staff_name_on_an_outside_address_and_a_lookalike_domain_are_flagged(): void
    {
        $this->assertGreaterThanOrEqual(50, $this->score(['From' => 'Evans Ejim <evans.payroll@gmail.com>', 'Subject' => 'Urgent: update your salary account'])['score']);
        $this->assertGreaterThanOrEqual(50, $this->score(['From' => 'IT <support@examp1e-co.test>', 'Subject' => 'Notice'])['score']);
    }

    public function test_an_email_the_person_deleted_or_junked_closes_its_alert_and_a_read_one_is_still_found(): void
    {
        $root = storage_path('framework/testing/follow-'.uniqid());
        config(['guard.paths.home' => $root]);
        $ada = $this->mailbox();
        $maildir = "{$root}/exampleco/mail/example-co.test/ada.obi";
        foreach (['cur', '.Trash/cur', '.Junk/cur'] as $dir) {
            File::ensureDirectoryExists("{$maildir}/{$dir}");
        }
        $flag = function (string $file) use ($ada, $maildir) {
            File::put("{$maildir}/cur/{$file}", 'x');
            $message = PhishingMessage::create(['mailbox_id' => $ada->id, 'path' => "{$maildir}/cur/{$file}", 'message_key' => sha1($file), 'subject' => $file, 'score' => 75, 'reasons' => []]);
            Alert::create(['severity' => 'info', 'type' => 'phishing', 'mailbox_id' => $ada->id, 'title' => $file, 'details' => ['phishing_message_id' => $message->id]]);

            return $message;
        };
        $deleted = $flag('1.M1.server');
        $trashed = $flag('2.M2.server');
        $junked = $flag('3.M3.server');
        $read = $flag('4.M4.server');

        File::delete("{$maildir}/cur/1.M1.server");
        File::move("{$maildir}/cur/2.M2.server", "{$maildir}/.Trash/cur/2.M2.server");
        File::move("{$maildir}/cur/3.M3.server", "{$maildir}/.Junk/cur/3.M3.server");
        // Reading it adds flags to the file name (":2,S" on Linux; "!2,S" where ":" is not allowed, as on this Windows test machine).
        File::move("{$maildir}/cur/4.M4.server", "{$maildir}/cur/4.M4.server!2,S");

        app(PhishingScanner::class)->followUp();

        $this->assertSame(['deleted', 'deleted', 'moved_to_spam', 'flagged'], [$deleted->refresh()->status, $trashed->refresh()->status, $junked->refresh()->status, $read->refresh()->status]);
        $this->assertSame(['resolved', 'resolved', 'resolved', 'open'], Alert::query()->orderBy('id')->pluck('status')->all());
        $this->assertSame('The email was deleted from the mailbox', Alert::query()->first()->action_taken);
        $this->assertSame("{$maildir}/cur/4.M4.server!2,S", $read->path);

        File::deleteDirectory($root);
    }

    public function test_move_to_spam_finds_an_email_that_was_read_since_it_was_flagged_and_reports_a_deleted_one(): void
    {
        $root = storage_path('framework/testing/read-'.uniqid());
        config(['guard.paths.home' => $root]);
        $ada = $this->mailbox();
        $cur = "{$root}/exampleco/mail/example-co.test/ada.obi/cur";
        File::ensureDirectoryExists($cur);
        File::put("{$cur}/5.M5.server", 'x');
        $read = PhishingMessage::create(['mailbox_id' => $ada->id, 'path' => "{$cur}/5.M5.server", 'message_key' => 'k5', 'score' => 70, 'reasons' => []]);
        $gone = PhishingMessage::create(['mailbox_id' => $ada->id, 'path' => "{$cur}/6.M6.server", 'message_key' => 'k6', 'score' => 70, 'reasons' => []]);
        File::move("{$cur}/5.M5.server", "{$cur}/5.M5.server!2,S");

        app(MessageMover::class)->toSpam($read);
        $this->assertFileExists("{$root}/exampleco/mail/example-co.test/ada.obi/.spam/cur/5.M5.server!2,S");

        try {
            app(MessageMover::class)->toSpam($gone);
            $this->fail('A deleted email cannot be moved.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('deleted', $e->getMessage());
        }
        $this->assertSame('deleted', $gone->refresh()->status);

        File::deleteDirectory($root);
    }

    public function test_very_likely_phishing_is_moved_to_spam_and_its_domain_blocked_but_never_our_own_domain(): void
    {
        $root = storage_path('framework/testing/auto-'.uniqid());
        config(['guard.paths.home' => $root]);
        $this->mailbox();
        $inbox = "{$root}/exampleco/mail/example-co.test/ada.obi/new";
        File::ensureDirectoryExists($inbox);
        $scam = fn (string $from) => implode("\r\n", ['Received: from mx.evil.example by server with esmtps', "From: \"HR\" <{$from}>", 'Subject: Approved salary increase', '', 'name="Salary_Review.html"', 'https://login-verify.top/x']);
        File::put("{$inbox}/1.M1.server", $scam('payroll@evil-payroll.shop'));
        File::put("{$inbox}/2.M2.server", $scam('hr@example-co.test'));

        app(PhishingScanner::class)->scan();

        $this->assertSame(['moved_to_spam', 'moved_to_spam'], PhishingMessage::query()->orderBy('id')->pluck('status')->all());
        $prefs = (string) file_get_contents("{$root}/exampleco/.spamassassin/user_prefs");
        $this->assertStringContainsString('blacklist_from *@evil-payroll.shop', $prefs);
        $this->assertStringNotContainsString('example-co.test', $prefs);
        $this->assertContains('learn spam 1.M1.server', $this->server->calls);

        File::deleteDirectory($root);
    }

    public function test_internal_mail_handed_to_the_mailbox_over_lmtp_and_sister_company_mail_are_not_flagged(): void
    {
        // As stored on the Example Co server: the delivery hop first, then how it really arrived.
        $internal = $this->score([
            'Received' => 'from vps.example-co.test by vps.example-co.test with LMTP',
            'Received-All' => "from vps.example-co.test by vps.example-co.test with LMTP\nfrom localhost ([127.0.0.1]:51986 helo=vps.example-co.test) by vps.example-co.test with esmtpa (Exim 4.100.1)",
            'From' => 'kalu.james@example-co.test',
            'Subject' => 'Re: TIMESHEET FOR OCTOBER 2026',
        ]);
        $this->assertSame(0, $internal['score']);

        // Outlook on a laptop sending over port 465 shows as "essmtpa".
        $laptop = $this->score([
            'Received-All' => "from vps.example-co.test by vps.example-co.test with LMTP\nfrom [102.90.0.143] (port=65095 helo=LAPTOPDJT4MGJ5) by vps.example-co.test with essmtpa (TLS1.2)",
            'From' => 'eze.daniel@example-co.test',
            'Subject' => 'COMMERCIAL OFFER',
        ]);
        $this->assertSame(0, $laptop['score']);

        // The real one caught on the server: another company's server sending as "HR - ExampleCo".
        $spoof = $this->score([
            'Received-All' => "from server by server with LMTP\nfrom mail.uabreybrown.com.au ([179.254.186.16]:44927) by server with esmtps (TLS1.3)\nfrom [130.131.6.83] by mail.uabreybrown.com.au with esmtpsa (TLS1.3)",
            'From' => '"HR - ExampleCo " <hr-notice@example-co.test>',
            'Subject' => 'Salary Increase approval !',
        ]);
        $this->assertGreaterThanOrEqual(60, $spoof['score']);

        $sister = app(PhishingRules::class)->score(['from' => 'Samuel Ojo <ojo.samuel@sister-energy.test>', 'subject' => 'Weekly report'], [], [], self::OURS, ['ojo samuel'], ['sister-energy.test']);
        $this->assertSame(0, $sister['score']);
    }

    public function test_an_ordinary_bank_alert_is_not_flagged(): void
    {
        $result = $this->score(['From' => 'Access Bank <alerts@accessbankplc.com>', 'Subject' => 'AccessAlert Transaction Alert [Debit: 49,104.00 NGN]', 'Authentication-Results' => 'spf=pass dkim=pass']);

        $this->assertLessThan(50, $result['score']);
    }

    public function test_a_request_to_pay_into_new_bank_details_is_flagged_but_ordinary_payment_talk_and_our_own_staff_are_not(): void
    {
        $vendor = ['From' => 'Accounts <accounts@steelsupplies.com.ng>', 'Subject' => 'Re: Invoice 2231', 'Authentication-Results' => 'spf=pass dkim=pass'];
        $score = fn (array $headers, string $text) => app(PhishingRules::class)->score(
            array_change_key_case([...['Received' => 'from mta.example.net by server with esmtps'], ...$headers]), [], [], self::OURS, [], [], $text);

        foreach ([
            'Please note our new bank details for this and future payments.',
            'Due to a change of our bank account, kindly pay into this new account: Zenith 1234567890.',
            'Our previous account is under audit, do not pay into the old account.',
        ] as $text) {
            $result = $score($vendor, $text);
            $this->assertGreaterThanOrEqual(50, $result['score'], $text);
            $this->assertContains(PhishingRules::BANK_CHANGE, $result['reasons']);
        }

        $this->assertLessThan(50, $score($vendor, 'Attached is invoice 2231. Payment to the account on the invoice as usual. Thanks.')['score']);
        $this->assertLessThan(50, $score(['From' => 'Ada Obi <ada.obi@example-co.test>', 'Received' => 'from [10.0.0.5] by server with esmtpsa', 'Subject' => 'Staff bank details'],
            'HR: send your new bank details for payroll.')['score']);
    }

    public function test_the_scanner_reads_bank_details_requests_from_encoded_emails_and_raises_a_warning(): void
    {
        $root = storage_path('framework/testing/mail-'.uniqid());
        config(['guard.paths.home' => $root]);
        $ada = $this->mailbox();
        $inbox = "{$root}/exampleco/mail/example-co.test/ada.obi/new";
        File::ensureDirectoryExists($inbox);
        File::put("{$inbox}/1731300001.M1.server", implode("\r\n", [
            'Received: from mta.steelsupplies.com.ng by server with esmtps',
            'From: Accounts <accounts@steelsupplies.com.ng>',
            'Subject: Payment for invoice 2231',
            'Content-Type: multipart/alternative; boundary="b1"',
            '',
            '--b1',
            'Content-Type: text/plain; charset=utf-8',
            'Content-Transfer-Encoding: base64',
            '',
            base64_encode('Good day. Kindly note that our bank details have changed. Use the account below for invoice 2231.'),
            '--b1--',
        ]));

        app(PhishingScanner::class)->scan();

        $alert = Alert::query()->sole();
        $this->assertSame('warning', $alert->severity);
        $this->assertStringStartsWith('New bank details in an email to ada.obi@example-co.test', $alert->title);
        $this->assertContains(PhishingRules::BANK_CHANGE, PhishingMessage::query()->sole()->reasons);
        $this->assertSame($ada->id, $alert->mailbox_id);

        File::deleteDirectory($root);
    }

    /**
     * @param  array<string, string>  $headers
     * @param  list<string>  $knownDomains
     * @return array{score: int, reasons: list<string>, kinds: list<string>}
     */
    private function scoreFraud(array $headers, string $text = '', array $knownDomains = []): array
    {
        return app(PhishingRules::class)->score(
            array_change_key_case([...['Received' => 'from mta.example.net by server with esmtps', 'Authentication-Results' => 'spf=pass dkim=pass'], ...$headers]),
            [], [], self::OURS, ['ada obi'], ['sister-energy.test'], $text, ['Chidi Eze'], $knownDomains,
        );
    }

    public function test_a_directors_name_on_an_outside_address_is_flagged_and_an_urgent_favour_adds_to_a_staff_name(): void
    {
        $boss = $this->scoreFraud(['From' => 'Chidi Eze <chidi.eze.md@gmail.com>', 'Subject' => 'Hello']);
        $this->assertGreaterThanOrEqual(50, $boss['score']);
        $this->assertSame(['executive'], $boss['kinds']);

        $staff = $this->scoreFraud(['From' => 'Ada Obi <ada.obi.office@gmail.com>', 'Subject' => 'Quick one'], 'Are you at your desk? I need you to make a payment today. Keep this between us.');
        $this->assertGreaterThanOrEqual(50, $staff['score']);
        $this->assertContains('urgent_request', $staff['kinds']);

        $this->assertLessThan(50, $this->scoreFraud(['From' => 'Tunde <tunde@gmail.com>', 'Subject' => 'Hi'], 'Are you available for a call tomorrow?')['score']);
        $this->assertSame([], $this->scoreFraud(['From' => 'Accounts <accounts@steelsupplies.com.ng>', 'Subject' => 'Invoice'], 'Kindly make an urgent payment of the overdue balance.', ['steelsupplies.com.ng'])['kinds']);
        $this->assertSame(0, $this->scoreFraud(['From' => 'Chidi Eze <chidi.eze@example-co.test>', 'Received' => 'from [10.0.0.5] by server with esmtpsa', 'Subject' => 'Payment'], 'I need you to make a payment today.')['score']);
    }

    public function test_a_lookalike_of_a_known_supplier_or_a_reply_to_a_lookalike_address_is_flagged(): void
    {
        $known = ['steelsupplies.com.ng', 'acme.com'];

        foreach (['steelsuppiles.com.ng', 'steel-supplies.com.ng', 'steelsupplies.com'] as $fake) {
            $result = $this->scoreFraud(['From' => "Accounts <accounts@{$fake}>", 'Subject' => 'Invoice 2231'], '', $known);
            $this->assertGreaterThanOrEqual(50, $result['score'], $fake);
            $this->assertSame(['supplier_lookalike'], $result['kinds'], $fake);
        }
        $this->assertSame(0, $this->scoreFraud(['From' => 'Accounts <accounts@steelsupplies.com.ng>', 'Subject' => 'Statement'], '', $known)['score']);
        $this->assertSame(0, $this->scoreFraud(['From' => 'Sales <sales@acne.com>', 'Subject' => 'Catalogue'], '', $known)['score'], 'short names are too easy to hit by chance');

        $hijack = $this->scoreFraud(['From' => 'Accounts <accounts@steelsupplies.com.ng>', 'Reply-To' => 'accounts@steelsuppiles.com.ng', 'Subject' => 'Statement'], '', $known);
        $this->assertGreaterThanOrEqual(50, $hijack['score']);
        $this->assertSame(['reply_lookalike'], $hijack['kinds']);
        $this->assertSame(['reply_lookalike'], $this->scoreFraud(['From' => 'Bank <info@bank.test>', 'Reply-To' => 'ops@examp1e-co.test', 'Subject' => 'Notice'])['kinds']);

        $newsletter = $this->scoreFraud(['From' => 'News <news@magazine.test>', 'Reply-To' => 'reply@mailer.test', 'Subject' => 'This week'], '', $known);
        $this->assertSame(15, $newsletter['score']);
    }

    public function test_the_scanner_learns_suppliers_from_sent_mail_and_names_the_fraud_in_the_alert(): void
    {
        $root = storage_path('framework/testing/mail-'.uniqid());
        config(['guard.paths.home' => $root]);
        $ada = $this->mailbox();
        GuardSetting::query()->create(['key' => 'executive_names', 'value' => ['Chidi Eze']]);
        OutgoingDelivery::query()->create(['exim_id' => '1abc', 'mailbox_id' => $ada->id, 'sender' => $ada->email, 'recipient' => 'accounts@steelsupplies.com.ng',
            'recipient_domain' => 'steelsupplies.com.ng', 'status' => 'delivered', 'first_tried_at' => now()->subWeek(), 'delivered_at' => now()->subWeek()]);
        $inbox = "{$root}/exampleco/mail/example-co.test/ada.obi/new";
        File::ensureDirectoryExists($inbox);
        $email = fn (string $from, string $subject) => implode("\r\n", ['Received: from mta.example.net by server with esmtps', "From: {$from}", "Subject: {$subject}", '', 'Please see attached.']);
        File::put("{$inbox}/1731300010.M1.server", $email('Accounts <accounts@steel-supplies.com.ng>', 'Invoice 2231'));
        File::put("{$inbox}/1731300011.M1.server", $email('Chidi Eze <ceo.office@gmail.com>', 'Quick request'));

        app(PhishingScanner::class)->scan();

        $titles = Alert::query()->orderBy('id')->get()->map(fn (Alert $a) => $a->severity.': '.$a->title)->sort()->values()->all();
        $this->assertSame([
            'warning: Email from a look-alike of a known company to ada.obi@example-co.test: "Invoice 2231"',
            'warning: Fake email from a director to ada.obi@example-co.test: "Quick request"',
        ], $titles);

        File::deleteDirectory($root);
    }

    public function test_the_scanner_records_a_new_phishing_email_once_and_can_move_it_to_spam(): void
    {
        $root = storage_path('framework/testing/mail-'.uniqid());
        config(['guard.paths.home' => $root]);
        $ada = $this->mailbox();
        $inbox = "{$root}/exampleco/mail/example-co.test/ada.obi/new";
        File::ensureDirectoryExists($inbox);
        // New mail has no ":2," flags yet (and Windows, where tests may run, does not allow ":" in names).
        File::put("{$inbox}/1731300000.M1.server", implode("\r\n", [
            'Received: from mta.roviajes.my by server with esmtps',
            'From: "Mail Admin" <admin@roviajes.shop>',
            'Reply-To: helpdesk.verify@gmail.com',
            'Subject: Password Expiration Notice',
            'Date: Tue, 10 Nov 2026 09:00:00 +0000',
            '',
            'Keep your password: https://login-verify.top/owa',
        ]));

        app(PhishingScanner::class)->scan();
        app(PhishingScanner::class)->scan();

        $message = PhishingMessage::query()->sole();
        $this->assertSame($ada->id, $message->mailbox_id);
        $this->assertSame('admin@roviajes.shop', $message->from_address);
        $this->assertSame('phishing', Alert::query()->sole()->type);

        app(MessageMover::class)->toSpam($message);
        $this->assertFileExists("{$root}/exampleco/mail/example-co.test/ada.obi/.spam/cur/1731300000.M1.server");
        $this->assertSame('moved_to_spam', $message->refresh()->status);

        File::deleteDirectory($root);
    }
}
