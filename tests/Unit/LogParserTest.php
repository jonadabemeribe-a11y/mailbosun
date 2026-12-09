<?php

namespace Tests\Unit;

use App\Guard\LogParser;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\TestCase;

/** The parsers against real line formats from the Example Co mail server (addresses changed). */
class LogParserTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        date_default_timezone_set('UTC');
    }

    public function test_dovecot_login_and_failed_login(): void
    {
        $parser = new LogParser;
        $now = Carbon::parse('2026-11-11 08:00:00');

        $ok = $parser->maillog('Nov 10 22:58:49 server-883312 dovecot[723170]: imap-login: Logged in: user=<Ada.Obi@example-co.test>, method=PLAIN, rip=40.99.156.197, lip=203.0.113.10, mpid=723679, TLS, session=<w22JBfRfgRgoY5zF>', $now);
        $this->assertSame(['kind' => 'login', 'email' => 'ada.obi@example-co.test', 'service' => 'imap', 'success' => true, 'ip' => '40.99.156.197', 'attempts' => 1], array_diff_key($ok, ['at' => 1]));
        $this->assertSame('2026-11-10 22:58:49', $ok['at']->toDateTimeString());

        $failed = $parser->maillog('Nov 10 14:59:50 vps dovecot[966795]: pop3-login: Login aborted: Connection closed (auth failed, 3 attempts in 2 secs) (auth_failed): user=<info@example-co.test>, method=PLAIN, rip=123.57.207.84, lip=203.0.113.20, session=<uigICfRfzuh7Oc9U>', $now);
        $this->assertFalse($failed['success']);
        $this->assertSame(3, $failed['attempts']);
        $this->assertSame('pop3', $failed['service']);

        $this->assertNull($parser->maillog('Nov 10 22:23:13 server dovecot[1]: imap-login: Login aborted: Connection closed (no auth attempts in 1 secs) (no_auth_attempts): user=<>, rip=198.235.24.53, lip=203.0.113.10, TLS', $now));
    }

    public function test_a_syslog_date_in_the_future_belongs_to_last_year(): void
    {
        $event = (new LogParser)->maillog('Dec 31 23:00:00 vps dovecot[1]: imap-login: Logged in: user=<a@example-co.test>, method=PLAIN, rip=1.2.3.4, lip=5.6.7.8', Carbon::parse('2027-01-01 01:00:00'));

        $this->assertSame('2026-12-31 23:00:00', $event['at']->toDateTimeString());
    }

    public function test_exim_sent_mail_and_failed_smtp_login(): void
    {
        $parser = new LogParser;

        $sent = $parser->exim('2026-11-10 08:58:12.566 [1000607] 1xQpAg-00000004CIp-0LKA <= ada.obi@example-co.test H=(LAPTOPDJT4MGJ5) [102.90.0.143]:65095 I=[203.0.113.20]:465 Ci=1000607 P=essmtpa L.- X=TLS1.2:ECDHE-RSA-AES256-GCM-SHA384:256 SNI=mail.example-co.test A=dovecot_login:ada.obi@example-co.test S=1027888 M8S=0 RT=2.472s id=015201dd7134$aa99d7f0$ffcd87d0$@example-co.test T="COMMERCIAL OFFER" from <ada.obi@example-co.test> for ogaga.stefan@southpawgas.com Bisi.Ade@example-co.test ');
        $this->assertSame('sent', $sent['kind']);
        $this->assertSame('ada.obi@example-co.test', $sent['email']);
        $this->assertSame('102.90.0.143', $sent['ip']);
        $this->assertSame('smtp', $sent['via']);
        $this->assertSame('COMMERCIAL OFFER', $sent['subject']);
        $this->assertSame(['ogaga.stefan@southpawgas.com', 'bisi.ade@example-co.test'], $sent['recipients']);

        $webmail = $parser->exim('2026-11-10 09:00:00 1xQ <= ada.obi@example-co.test H=localhost (server) [127.0.0.1]:4444 P=esmtpsa A=dovecot_login:ada.obi@example-co.test S=100 T="Hi" from <ada.obi@example-co.test> for a@b.com');
        $this->assertSame('webmail', $webmail['via']);

        $failed = $parser->exim('2026-11-10 22:57:58 dovecot_plain authenticator failed for H=(hexcon) [5.164.26.191]:36812: 535 Incorrect authentication data (set_id=admin@example-co.test)');
        $this->assertSame(['kind' => 'login', 'email' => 'admin@example-co.test', 'service' => 'smtp', 'success' => false, 'ip' => '5.164.26.191', 'attempts' => 1], array_diff_key($failed, ['at' => 1]));

        $this->assertNull($parser->exim('2026-11-10 22:45:55 1xQubD <= bank@delivery.example.com H=mta [202.162.253.147]:58138 P=esmtps S=48593 T="Alert" for ada.obi@example-co.test'));
    }

    public function test_cpanel_webmail_login_and_failure(): void
    {
        $parser = new LogParser;

        $login = $parser->sessionLog('[2026-11-10 00:59:30 -0800] info [webmaild] 197.211.0.7 NEW ada.obi%40example-co.test:U3HD6eNR0jo9Su2Q address=197.211.0.7,app=webmaild,creator=ada.obi@example-co.test,method=handle_form_login,path=form,possessed=0');
        $this->assertSame('ada.obi@example-co.test', $login['email']);
        $this->assertSame('webmail', $login['service']);
        $this->assertSame('2026-11-10 08:59:30', $login['at']->toDateTimeString());

        $failed = $parser->loginLog('[2025-02-18 07:42:44 -0800] info [webmaild] 200.62.78.119 - ada.obi@example-co.test "POST /login/?login_only=1 HTTP/1.1" FAILED LOGIN webmaild: user password incorrect');
        $this->assertFalse($failed['success']);
        $this->assertSame('200.62.78.119', $failed['ip']);

        $this->assertNull($parser->loginLog('[2026-11-08 23:00:58 +0000] info [whostmgrd] 85.11.187.35 - root "POST /login/?login_only=1 HTTP/1.1" FAILED LOGIN whostmgrd: user password incorrect'));
    }
}
