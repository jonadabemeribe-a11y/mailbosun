<?php

namespace Tests\Feature;

use App\Mail\MapTestMail;
use App\Models\GuardAction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/** The live map's "Send a real test email" button. */
class MapTestEmailTest extends TestCase
{
    use RefreshDatabase;

    private function signedIn(): User
    {
        $user = User::factory()->create(['name' => 'ICT', 'two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($user)->withSession(['two_factor_passed' => $user->id]);

        return $user;
    }

    public function test_a_test_email_goes_to_the_outside_address_with_replies_to_the_chosen_mailbox_and_is_recorded(): void
    {
        Mail::fake();
        $user = $this->signedIn();
        $this->mailbox('chidi.eze');

        $this->postJson(route('map.test-email'), ['to' => 'me@gmail.com', 'reply_to' => 'chidi.eze@example-co.test'])
            ->assertOk()->assertJsonPath('message', fn (string $m) => str_contains($m, "gmail.com's mail server"));

        Mail::assertSent(MapTestMail::class, fn (MapTestMail $mail) => $mail->hasTo('me@gmail.com')
            && $mail->hasReplyTo('chidi.eze@example-co.test') && $mail->hasFrom(config('guard.from_address')));
        $action = GuardAction::query()->sole();
        $this->assertSame(['test_email', $user->id, 'done'], [$action->type, $action->requested_by, $action->status]);
    }

    public function test_it_refuses_a_company_address_and_a_reply_mailbox_that_cannot_receive(): void
    {
        Mail::fake();
        $this->signedIn();
        $this->mailbox('chidi.eze');
        $this->mailbox('old.staff', ['incoming_suspended' => true]);

        $this->postJson(route('map.test-email'), ['to' => 'ada.obi@example-co.test', 'reply_to' => 'chidi.eze@example-co.test'])->assertJsonValidationErrors('to');
        $this->postJson(route('map.test-email'), ['to' => 'me@gmail.com', 'reply_to' => 'old.staff@example-co.test'])->assertJsonValidationErrors('reply_to');
        $this->postJson(route('map.test-email'), ['to' => 'me@gmail.com', 'reply_to' => 'nobody@example.com'])->assertJsonValidationErrors('reply_to');

        Mail::assertNothingSent();
        $this->assertSame(0, GuardAction::query()->count());
    }

    public function test_the_map_asking_for_new_mail_does_not_use_up_the_test_email_limit_of_three_per_ten_minutes(): void
    {
        Mail::fake();
        $this->signedIn();
        $this->mailbox('info');
        foreach (range(1, 10) as $poll) {
            $this->getJson(route('map.since', ['in' => 0, 'out' => 0]))->assertOk();
        }
        $this->getJson(route('alerts.latest'))->assertOk();

        foreach (range(1, 3) as $sent) {
            $this->postJson(route('map.test-email'), ['to' => 'me@gmail.com', 'reply_to' => 'info@example-co.test'])->assertOk();
        }
        $this->postJson(route('map.test-email'), ['to' => 'me@gmail.com', 'reply_to' => 'info@example-co.test'])->assertTooManyRequests();
        Mail::assertSentCount(3);
    }

    public function test_it_needs_a_login(): void
    {
        Mail::fake();

        $this->postJson(route('map.test-email'), ['to' => 'me@gmail.com', 'reply_to' => 'x@example-co.test'])->assertUnauthorized();
        Mail::assertNothingSent();
    }
}
