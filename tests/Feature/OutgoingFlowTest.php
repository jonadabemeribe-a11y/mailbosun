<?php

namespace Tests\Feature;

use App\Guard\LogParser;
use App\Guard\OutgoingFlow;
use App\Models\OutgoingDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Outgoing mail for the live map and delivery health, from real Exim line formats on the Example Co server. */
class OutgoingFlowTest extends TestCase
{
    use RefreshDatabase;

    private function feed(string ...$lines): void
    {
        $parser = new LogParser;
        $flow = app(OutgoingFlow::class);
        foreach ($lines as $line) {
            if (($event = $parser->eximOutgoing($line)) !== null) {
                $flow->record($event);
            }
        }
    }

    public function test_mail_sent_by_staff_is_recorded_with_where_the_receiving_server_is(): void
    {
        $ada = $this->mailbox('ada.obi');
        $this->places(['52.101.91.162' => ['country' => 'IE', 'network' => null, 'city' => 'Dublin', 'latitude' => 53.34, 'longitude' => -6.26]]);
        $this->feed(
            '2026-11-11 14:47:40 1xR9bw-00000004c7O-15q2 <= ada.obi@example-co.test H=(laptop) [102.89.1.1]:51234 P=esmtpsa X=TLS1.3 A=dovecot_login:ada.obi@example-co.test S=9000 id=x@y T="=?UTF-8?Q?Quotation_for_pumps_=E2=80=93_LF?=" for buyer@axamansard.com bisi.ade@example-co.test',
            '2026-11-11 14:47:45 1xR9bw-00000004c7O-15q2 => buyer@axamansard.com R=dkim_lookuphost T=dkim_remote_smtp H=axamansard-com.mail.protection.outlook.com [52.101.91.162]* X=TLS1.3:TLS_AES_256_GCM_SHA384:256:secp384r1 CV=yes C="250 2.6.0 <x@y> Queued mail for delivery"',
            '2026-11-11 14:47:45 1xR9bw-00000004c7O-15q2 => bisi.ade <bisi.ade@example-co.test> R=virtual_user T=dovecot_virtual_delivery C="250 2.0.0 <bisi.ade@example-co.test> Saved"',
        );

        $row = OutgoingDelivery::query()->sole();
        $this->assertSame(['ada.obi@example-co.test', $ada->id, 'buyer@axamansard.com', 'axamansard.com', 'Quotation for pumps – LF', 'sent', 'IE', 'Dublin'],
            [$row->sender, $row->mailbox_id, $row->recipient, $row->recipient_domain, $row->subject, $row->status, $row->country, $row->city]);
        $this->assertSame('axamansard-com.mail.protection.outlook.com', $row->host);
    }

    public function test_a_delivery_that_is_retried_then_goes_through_is_one_row_and_a_bounce_keeps_its_reason(): void
    {
        $this->feed(
            '2026-11-12 08:00:00 1xRQAA-00000006Abc-0001 <= ada.obi@example-co.test H=localhost [127.0.0.1] P=esmtpa A=dovecot_login:ada.obi@example-co.test T="Invoice" for a@slow.example b@gone.example',
            '2026-11-12 08:00:05 1xRQAA-00000006Abc-0001 == a@slow.example R=dkim_lookuphost T=dkim_remote_smtp defer (-44) H=mx.slow.example [203.0.113.5]: SMTP error from remote mail server after RCPT TO:<a@slow.example>: 451 4.7.1 Try again later',
            '2026-11-12 08:00:06 1xRQAA-00000006Abc-0001 ** b@gone.example R=dkim_lookuphost T=dkim_remote_smtp H=mx.gone.example [203.0.113.9]: SMTP error from remote mail server after RCPT TO:<b@gone.example>: 550 5.1.1 User unknown',
            '2026-11-12 08:20:00 1xRQAA-00000006Abc-0001 => a@slow.example R=dkim_lookuphost T=dkim_remote_smtp H=mx.slow.example [203.0.113.5] C="250 OK"',
            '2026-11-12 08:20:01 1xRQAA-00000006Abc-0001 == a@slow.example R=dkim_lookuphost T=dkim_remote_smtp defer (-44) H=mx.slow.example [203.0.113.5]: late duplicate',
        );

        $slow = OutgoingDelivery::query()->where('recipient', 'a@slow.example')->sole();
        $this->assertSame(['sent', 2], [$slow->status, $slow->attempts]);
        $this->assertTrue($slow->first_tried_at->lt($slow->delivered_at));

        $gone = OutgoingDelivery::query()->where('recipient', 'b@gone.example')->sole();
        $this->assertSame(['bounced', '550 5.1.1 User unknown'], [$gone->status, $gone->reason]);
    }

    public function test_forwarded_mail_counts_as_outgoing_but_mail_from_other_companies_on_the_server_does_not(): void
    {
        $this->feed(
            '2026-11-12 09:00:00 1xRQBB-00000006Abc-0002 <= news@shop.example H=mx.shop.example [198.51.100.7] P=esmtps T="Sale" for info@example-co.test',
            '2026-11-12 09:00:01 1xRQBB-00000006Abc-0002 => boss@gmail.com <info@example-co.test> R=dkim_lookuphost T=dkim_remote_smtp H=gmail-smtp-in.l.google.com [142.251.127.26] C="250 OK"',
            '2026-11-12 09:01:00 1xRQCC-00000006Abc-0003 <= hr@othercompany.ng U=other P=local T="Payslip" for staff@gmail.com',
            '2026-11-12 09:01:01 1xRQCC-00000006Abc-0003 => staff@gmail.com R=dkim_lookuphost T=dkim_remote_smtp H=gmail-smtp-in.l.google.com [142.251.127.26] C="250 OK"',
        );

        $row = OutgoingDelivery::query()->sole();
        $this->assertSame(['news@shop.example', 'info@example-co.test', 'boss@gmail.com'], [$row->sender, $row->forwarded_for, $row->recipient]);
    }
}
