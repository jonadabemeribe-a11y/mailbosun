<?php

namespace Tests\Feature;

use App\Guard\LogParser;
use App\Guard\MailFlow;
use App\Guard\MailMapData;
use App\Guard\OutgoingFlow;
use App\Guard\Protections;
use App\Guard\Settings;
use App\Models\IncomingMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/** Incoming mail for the map, from real Exim line formats on the Example Co server, and the spam switches. */
class MailFlowTest extends TestCase
{
    use RefreshDatabase;

    private function feed(string ...$lines): void
    {
        $parser = new LogParser;
        foreach ($lines as $line) {
            if (($event = $parser->eximIncoming($line)) !== null) {
                app(MailFlow::class)->record($event);
            }
        }
    }

    public function test_the_spam_verdict_and_the_arrival_make_one_row(): void
    {
        $this->places(['159.135.228.59' => ['country' => 'US', 'network' => null, 'city' => 'San Antonio', 'latitude' => 29.4241, 'longitude' => -98.4936]]);
        $this->feed(
            '2026-11-11 02:02:29 1xQxfQ-00000003Jte-2bTs H=v559.v524e8ec4.use4.send.mailgun.net [159.135.228.59]:48956 Warning: "SpamAssassin as exampleco detected message as spam (5.1)"',
            '2026-11-11 02:02:29 1xQxfQ-00000003Jte-2bTs <= bounce@mg.example.com H=v559.v524e8ec4.use4.send.mailgun.net [159.135.228.59]:48956 P=esmtps X=TLS1.3:TLS_AES_256_GCM_SHA384:256 S=4812 id=abc@example.com T="You won" for ada.obi@example-co.test',
        );

        $row = IncomingMessage::query()->sole();
        $this->assertSame(['spam', 5.1, 'US', 'San Antonio', 29.4241, -98.4936], [$row->status, $row->spam_score, $row->country, $row->city, $row->latitude, $row->longitude]);

        // The map draws one route from that city to Example Co, with the email counted as Spam.
        $this->travelTo($row->received_at->copy()->addMinutes(10));
        $route = app(MailMapData::class)->routes(7)[0];
        $this->assertSame(['San Antonio, United States', 0, 1, 0, ['mg.example.com']], [$route['place'], $route['inbox'], $route['spam'], $route['rejected'], $route['domains']]);
        $this->assertSame(['bounce@mg.example.com', 'mg.example.com', 'You won', 'ada.obi@example-co.test'], [$row->from_address, $row->from_domain, $row->subject, $row->to]);
    }

    public function test_refused_mail_is_recorded_with_its_reason_but_local_and_logged_in_mail_is_not(): void
    {
        $this->feed(
            '2026-11-10 03:56:44 H=(saba) [31.57.219.86]:53531 rejected MAIL <spameri@tiscali.it>: Access denied - Invalid HELO name (See RFC2821 4.1.1.1)',
            '2026-11-11 07:10:00 1xR2KW-00000003o5E-1Y8Q H=mail.uabreybrown.com.au [179.254.186.16]:44927 F=<propertygo@uabreybrown.com.au> rejected after DATA: Rejected: this message claims to be from example-co.test but was not sent through its mail server.',
            '2026-11-08 07:32:58 H=34.227.210.35.bc.googleusercontent.com [35.210.227.34]:45126 temporarily rejected connection in "connect" ACL: "Host is ratelimited (1.3/1h max:1.2)"',
            '2026-11-11 02:47:55 H=(localhost.localdomain) [127.0.0.1]:55558 F=<cpanel@server> A=dovecot_plain:__cpanel__service__auth rejected RCPT <root@server>: root cannot accept local mail deliveries',
            '2026-11-10 08:58:12 1xQpAg-00000004CIp-0LKA <= ada.obi@example-co.test H=(LAPTOP) [102.90.0.143]:65095 P=essmtpa A=dovecot_login:ada.obi@example-co.test S=10 T="Offer" for client@example.com',
        );

        $rows = IncomingMessage::query()->orderBy('id')->get();
        $this->assertSame(['rejected', 'rejected', 'delayed'], $rows->pluck('status')->all());
        $this->assertSame('spameri@tiscali.it', $rows[0]->from_address);
        $this->assertStringContainsString('claims to be from example-co.test', $rows[1]->reason);
        $this->assertSame('uabreybrown.com.au', $rows[1]->from_domain);
    }

    public function test_the_live_map_sends_only_mail_that_moved_since_its_last_look_both_ways_with_last_hour_counters(): void
    {
        $this->places([
            '1.2.3.4' => ['country' => 'DE', 'network' => null, 'city' => 'Frankfurt am Main', 'latitude' => 50.11, 'longitude' => 8.68],
            '142.251.127.26' => ['country' => 'US', 'network' => null, 'city' => 'Mountain View', 'latitude' => 37.4, 'longitude' => -122.1],
        ]);
        $this->feed('2026-11-11 09:00:00 1xAAAA-00000003Jte-2bTs <= a@siemens.example H=mx [1.2.3.4]:4 P=esmtps S=1 T="Invoice 77" for ada.obi@example-co.test');
        $this->travelTo(Carbon::parse('2026-11-11 09:05:00'));
        $user = User::factory()->create(['two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($user)->withSession(['two_factor_passed' => $user->id]);
        $last = app(MailMapData::class)->initial()['last'];

        $this->feed('2026-11-11 09:04:00 H=(saba) [1.2.3.4]:5 rejected MAIL <x@spam.example>: Access denied - Invalid HELO name');
        $parser = new LogParser;
        $outgoing = app(OutgoingFlow::class);
        foreach ([
            '2026-11-11 09:04:10 1xBBBB-00000003Jte-0001 <= ada.obi@example-co.test H=(pc) [102.90.1.1]:5 P=esmtpsa A=dovecot_login:ada.obi@example-co.test T="Re: Invoice 77" for boss@gmail.com',
            '2026-11-11 09:04:12 1xBBBB-00000003Jte-0001 => boss@gmail.com R=dkim_lookuphost T=dkim_remote_smtp H=gmail-smtp-in.l.google.com [142.251.127.26] C="250 OK"',
        ] as $line) {
            $outgoing->record($parser->eximOutgoing($line));
        }

        $response = $this->getJson(route('map.since', ['in' => $last['in'], 'out' => $last['out']]))->assertOk();
        $this->assertSame([['in', 'rejected', 'Frankfurt am Main, Germany'], ['out', 'sent', 'Mountain View, United States']],
            collect($response->json('mail'))->map(fn ($m) => [$m['dir'], $m['status'], $m['place']])->all());
        $this->assertSame('boss@gmail.com', $response->json('mail.1.to'));
        $counters = $response->json('counters');
        $this->assertSame(['inbox' => 1, 'spam' => 0, 'rejected' => 1, 'delayed' => 0, 'sent' => 1, 'retrying' => 0, 'bounced' => 0, 'countries' => ['Germany']],
            array_intersect_key($counters, array_flip(['inbox', 'spam', 'rejected', 'delayed', 'sent', 'retrying', 'bounced', 'countries'])));
        // Emails a minute over the last hour, for the strip in the top bar: the incoming two and the outgoing one, in their minutes.
        $this->assertSame([60, 60, 2, 1], [count($counters['minutes']['in']), count($counters['minutes']['out']), array_sum($counters['minutes']['in']), array_sum($counters['minutes']['out'])]);

        // Nothing new: no incoming mail again; outgoing is followed by time, so its last second may come again and the page drops it.
        $again = $this->getJson(route('map.since', $response->json('last')))->assertOk();
        $this->assertSame([], collect($again->json('mail'))->where('dir', 'in')->all());

        $this->get(route('map.live'))->assertOk()->assertSee('class="mgl mgl-page"', false);
    }

    public function test_the_live_map_and_its_data_need_a_login(): void
    {
        $this->get(route('map.live'))->assertRedirect('/login');
        $this->getJson(route('map.since'))->assertUnauthorized();
        $this->getJson(route('map.replay'))->assertUnauthorized();
    }

    public function test_a_refusal_read_by_both_the_live_watcher_and_the_minute_runner_is_kept_once(): void
    {
        $line = '2026-11-10 03:56:44 H=(saba) [31.57.219.86]:53531 rejected MAIL <spameri@tiscali.it>: Access denied - Invalid HELO name (See RFC2821 4.1.1.1)';
        $this->feed($line, $line);

        $this->assertSame(1, IncomingMessage::query()->count());
    }

    public function test_an_email_refused_for_several_recipients_is_one_row_listing_them_all(): void
    {
        $this->feed(
            '2026-11-11 15:33:55 H=mx.junk.example [203.0.113.7]:4410 F=<x@junk.example> rejected RCPT <ada.obi@example-co.test>: Sender verify failed',
            '2026-11-11 15:33:55 H=mx.junk.example [203.0.113.7]:4410 F=<x@junk.example> rejected RCPT <info@example-co.test>: Sender verify failed',
            '2026-11-11 15:33:55 H=mx.junk.example [203.0.113.7]:4410 F=<x@junk.example> rejected RCPT <info@example-co.test>: Sender verify failed',
        );

        $row = IncomingMessage::query()->sole();
        $this->assertSame(['ada.obi@example-co.test, info@example-co.test', 2, 'rejected'], [$row->to, $row->recipients, $row->status]);
    }

    public function test_mail_for_other_domains_on_the_server_is_not_counted(): void
    {
        $this->feed('2026-11-11 02:02:29 1xQxfQ-00000003Jte-2bTs <= a@example.com H=mx.example.com [1.2.3.4]:4 P=esmtps S=1 T="Hi" for someone@sister-training.test');

        $this->assertSame(0, IncomingMessage::query()->count());
    }

    public function test_the_watcher_applies_the_greylisting_switch_and_spam_line(): void
    {
        app(Settings::class)->save(['greylisting_enabled' => true, 'spam_score_line' => 4]);
        app(Protections::class)->sync();
        $this->assertSame(['greylisting on', 'spam_line exampleco 4'], $this->server->calls);

        app(Settings::class)->save(['greylisting_enabled' => false]);
        app(Protections::class)->sync();
        $this->assertSame('greylisting off', end($this->server->calls));
        $this->assertCount(3, $this->server->calls, 'the unchanged spam line is not set again');
    }
}
