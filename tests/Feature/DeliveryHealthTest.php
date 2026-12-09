<?php

namespace Tests\Feature;

use App\Guard\DeliveryHealth;
use App\Models\Alert;
use App\Models\OutgoingDelivery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Bounce warnings from the Deliveries list. */
class DeliveryHealthTest extends TestCase
{
    use RefreshDatabase;

    private function delivery(?int $mailboxId, string $status, string $domain, ?string $reason = null, int $hoursAgo = 1, int $firstTriedHoursAgo = 1): void
    {
        static $n = 0;
        $n++;
        OutgoingDelivery::create([
            'exim_id' => "1xTEST-0000000{$n}-0001", 'mailbox_id' => $mailboxId, 'sender' => 'ada.obi@example-co.test',
            'recipient' => "person{$n}@{$domain}", 'recipient_domain' => $domain, 'status' => $status, 'reason' => $reason,
            'first_tried_at' => now()->subHours($firstTriedHoursAgo), 'delivered_at' => now()->subHours($hoursAgo),
        ]);
    }

    public function test_an_account_with_many_bounces_is_reported_but_one_with_a_few_is_not(): void
    {
        $ada = $this->mailbox('ada.obi');
        $bisi = $this->mailbox('bisi.ade');
        foreach (range(1, 6) as $i) {
            $this->delivery($ada->id, 'bounced', "old{$i}.example", '550 5.1.1 User unknown');
        }
        foreach (range(1, 4) as $i) {
            $this->delivery($ada->id, 'sent', 'client.example');
        }
        $this->delivery($bisi->id, 'bounced', 'typo.example', '550 5.1.1 User unknown');
        foreach (range(1, 20) as $i) {
            $this->delivery($bisi->id, 'sent', 'client.example');
        }

        app(DeliveryHealth::class)->check();
        app(DeliveryHealth::class)->check();

        $alert = Alert::query()->where('type', 'bounces')->sole();
        $this->assertSame($ada->id, $alert->mailbox_id);
        $this->assertSame('ada.obi@example-co.test: 6 of 10 emails bounced in the last 24 hours (60%)', $alert->title);
    }

    public function test_being_refused_as_spam_by_other_servers_and_mail_stuck_for_hours_are_reported(): void
    {
        $this->delivery(null, 'bounced', 'gmail.example', '550 5.7.1 Our system has detected that this message is likely unsolicited mail (spam)');
        $this->delivery(null, 'retrying', 'outlook.example', '451 4.7.1 Service unavailable; Client host blocked using Spamhaus');
        $this->delivery(null, 'bounced', 'other.example', '550 5.1.1 No such user here');
        $this->delivery(null, 'retrying', 'slow.example', '451 Try again later', hoursAgo: 1, firstTriedHoursAgo: 8);

        app(DeliveryHealth::class)->check();

        $reputation = Alert::query()->where('type', 'reputation')->sole();
        $this->assertStringStartsWith('Other mail servers refused our mail as spam 2 times', $reputation->title);
        $this->assertSame('Mail to slow.example has not gone through for over 6 hours (1 email)', Alert::query()->where('type', 'delivery_stuck')->sole()->title);
    }
}
