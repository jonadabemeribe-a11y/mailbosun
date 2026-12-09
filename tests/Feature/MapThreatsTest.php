<?php

namespace Tests\Feature;

use App\Guard\MailMapData;
use App\Models\BlockedIp;
use App\Models\IncomingMessage;
use App\Models\LoginEvent;
use App\Models\PhishingMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Attacks and dangers on the live map: wrong passwords, logins from abroad, blocked addresses, phishing and viruses. */
class MapThreatsTest extends TestCase
{
    use RefreshDatabase;

    public function test_attacks_since_the_last_look_are_placed_where_they_come_from_and_ordinary_logins_are_left_out(): void
    {
        $this->travelTo(Carbon::parse('2026-11-12 10:00:00'));
        $this->places([
            '185.220.101.4' => ['country' => 'RU', 'network' => null, 'city' => 'Moscow', 'latitude' => 55.76, 'longitude' => 37.62],
            '91.12.4.7' => ['country' => 'DE', 'network' => null, 'city' => 'Frankfurt am Main', 'latitude' => 50.11, 'longitude' => 8.68],
        ]);
        $ada = $this->mailbox('ada.obi');
        $before = now()->subMinute()->getTimestamp();
        $seen = fn (string $ip, bool $success, string $country) => LoginEvent::create([
            'mailbox_id' => $ada->id, 'email' => $ada->email, 'service' => 'imap', 'success' => $success, 'ip' => $ip, 'country' => $country,
            'attempts' => $success ? 1 : 12, 'first_seen_at' => now()->subSeconds(30), 'last_seen_at' => now()->subSeconds(20),
        ]);
        $seen('185.220.101.4', false, 'RU');
        $seen('91.12.4.7', true, 'DE');
        $seen('102.89.1.1', true, 'NG');
        BlockedIp::create(['ip' => '185.220.101.4', 'country' => 'RU', 'reason' => 'Guessing passwords', 'level' => 1, 'source' => 'auto', 'blocked_at' => now()->subSeconds(10)]);
        $last = (int) app(MailMapData::class)->lastIds()['in'];

        $data = app(MailMapData::class)->since($last, 0, $before);
        $threats = collect($data['mail'])->where('dir', 'threat')->values();

        $this->assertSame([['guess', 'Moscow, Russia'], ['abroad', 'Frankfurt am Main, Germany'], ['blocked', 'Moscow, Russia']],
            $threats->map(fn ($t) => [$t['status'], $t['place']])->all());
        $this->assertSame('12 wrong passwords for ada.obi@example-co.test (imap)', $threats[0]['subject']);
        // The plane's tag shows the country: its code (for the flag) and its name.
        $this->assertSame(['RU', 'Russia'], [$threats[0]['country'], $threats[0]['countryName']]);
        $this->assertSame(55.76, $threats[0]['latitude']);
        $this->assertSame(now()->subSeconds(10)->getTimestamp(), $data['last']['threat']);
        $this->assertSame([12, 1], [$data['counters']['guesses'], $data['counters']['blocked']]);

        // Asked again from where it stopped: only the newest second comes again (the page drops what it has seen).
        $again = collect(app(MailMapData::class)->since($last, 0, $data['last']['threat'])['mail'])->where('dir', 'threat');
        $this->assertSame(['blocked'], $again->pluck('status')->values()->all());
    }

    public function test_phishing_is_placed_where_that_sender_mail_came_from_and_a_virus_refusal_is_marked_as_a_danger(): void
    {
        $this->travelTo(Carbon::parse('2026-11-12 10:00:00'));
        $ada = $this->mailbox('ada.obi');
        IncomingMessage::create(['ip' => '179.254.186.16', 'from_address' => 'hr@fake-payroll.com', 'status' => 'inbox', 'country' => 'BR', 'city' => 'São Paulo',
            'latitude' => -23.55, 'longitude' => -46.63, 'received_at' => now()->subMinutes(3)]);
        $virus = IncomingMessage::create(['ip' => '1.2.3.4', 'from_address' => 'x@invoices.example', 'status' => 'rejected', 'received_at' => now()->subMinutes(2),
            'reason' => 'This message contains a virus or other harmful content (Eicar-Signature)']);
        PhishingMessage::create(['mailbox_id' => $ada->id, 'path' => '/tmp/x', 'message_key' => 'k1', 'from_address' => 'hr@fake-payroll.com',
            'subject' => 'Salary increase approval', 'score' => 90, 'reasons' => []]);

        $mail = collect(app(MailMapData::class)->since($virus->id - 1, 0, now()->subMinute()->getTimestamp())['mail']);

        $phishing = $mail->firstWhere('status', 'phishing');
        $this->assertSame(['phishing', 'ada.obi@example-co.test', 'São Paulo, Brazil', -23.55], [$phishing['danger'], $phishing['to'], $phishing['place'], $phishing['latitude']]);
        $this->assertSame('virus', $mail->firstWhere('key', 'i'.$virus->id)['danger']);
    }
}
