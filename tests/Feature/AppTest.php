<?php

namespace Tests\Feature;

use App\Guard\Notifier;
use App\Models\Alert;
use App\Models\User;
use App\Notifications\AlertPushed;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/** The installable app: its manifest, saving a device for notifications, and pushing new alerts. */
class AppTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_app_can_be_installed(): void
    {
        $this->get('/manifest.webmanifest')->assertOk()->assertJsonPath('short_name', 'MailBosun')->assertJsonPath('display', 'standalone');
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('icons/icon-512.png'));
    }

    public function test_a_device_is_saved_for_notifications_only_after_the_full_login(): void
    {
        $subscription = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc', 'keys' => ['p256dh' => 'BPk', 'auth' => 'xyz'], 'contentEncoding' => 'aes128gcm'];
        $user = User::factory()->create(['two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);

        $this->actingAs($user)->postJson('/push-subscriptions', $subscription)->assertRedirect(route('two-factor.challenge'));
        $this->assertSame(0, $user->pushSubscriptions()->count());

        $this->actingAs($user)->withSession(['two_factor_passed' => $user->id])->postJson('/push-subscriptions', $subscription)->assertOk();
        $this->assertSame(1, $user->pushSubscriptions()->count());
    }

    public function test_new_critical_and_warning_alerts_are_pushed_once_but_info_is_not(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $user->updatePushSubscription('https://fcm.googleapis.com/fcm/send/abc', 'BPk', 'xyz', 'aes128gcm');
        Alert::create(['severity' => 'critical', 'type' => 'mass_sending', 'title' => 'Mass sending']);
        Alert::create(['severity' => 'warning', 'type' => 'new_country', 'title' => 'New country']);
        Alert::create(['severity' => 'info', 'type' => 'phishing', 'title' => 'Phishing']);

        $this->assertSame(2, app(Notifier::class)->pushNew());
        $this->assertSame(0, app(Notifier::class)->pushNew());

        Notification::assertSentToTimes($user, AlertPushed::class, 2);
    }

    public function test_the_open_page_gets_only_new_critical_and_warning_alerts(): void
    {
        $user = User::factory()->create(['two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $old = Alert::create(['severity' => 'critical', 'type' => 'mass_sending', 'title' => 'Old']);

        $this->get('/alerts/latest')->assertRedirect('/login');
        $first = $this->actingAs($user)->withSession(['two_factor_passed' => $user->id])->getJson('/alerts/latest')->assertOk();
        $this->assertSame(['last_id' => $old->id, 'alerts' => []], $first->json(), 'the first look only learns where things stand');

        Alert::create(['severity' => 'info', 'type' => 'phishing', 'title' => 'Info']);
        $new = Alert::create(['severity' => 'warning', 'type' => 'new_country', 'title' => 'New country']);
        $next = $this->getJson('/alerts/latest?after='.$old->id)->assertOk();
        $this->assertSame([$new->id], array_column($next->json('alerts'), 'id'));
    }
}
