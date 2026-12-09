<?php

namespace Tests\Feature;

use App\Filament\Resources\AlertResource\Pages\ListAlerts;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\Alert;
use App\Models\GuardAction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class RolesTest extends TestCase
{
    use RefreshDatabase;

    private function signedIn(string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($user)->withSession(['two_factor_passed' => $user->id]);

        return $user;
    }

    public function test_a_viewer_can_look_but_no_button_that_changes_something_works(): void
    {
        $this->signedIn('viewer');
        $alert = Alert::create(['severity' => 'warning', 'type' => 'new_country', 'mailbox_id' => $this->mailbox()->id, 'title' => 'New country']);

        $this->get('/alerts')->assertOk();
        $this->get('/live')->assertOk();
        $this->get('/settings')->assertForbidden();
        $this->get('/users')->assertForbidden();

        Livewire::test(ListAlerts::class)->assertTableActionHidden('lock', $alert)
            ->call('mountTableAction', 'lock', (string) $alert->getKey())->call('callMountedTableAction');
        $this->assertSame(0, GuardAction::query()->count(), 'a hidden button cannot be pressed by sending the request by hand');

        $this->postJson(route('map.attacker.block'), ['ip' => '45.1.1.1', 'for' => 'day'])->assertForbidden();
        $this->postJson(route('map.test-email'), ['to' => 'me@gmail.com', 'reply_to' => 'ada.obi@example-co.test'])->assertForbidden();
    }

    public function test_a_responder_acts_on_threats_but_cannot_change_settings_or_users(): void
    {
        $this->signedIn('responder');
        $alert = Alert::create(['severity' => 'warning', 'type' => 'new_country', 'mailbox_id' => $this->mailbox()->id, 'title' => 'New country']);

        Livewire::test(ListAlerts::class)->callTableAction('lock', $alert);
        $this->assertSame('lock', GuardAction::query()->sole()->type);

        $this->get('/settings')->assertForbidden();
        $this->get('/users')->assertForbidden();
    }

    public function test_an_admin_adds_a_person_with_a_role_and_they_are_emailed_a_set_password_link(): void
    {
        $admin = $this->signedIn('admin');

        Livewire::test(ListUsers::class)
            ->callAction('invite', ['name' => 'Ngozi ICT', 'email' => 'Ngozi@example-co.test', 'role' => 'responder'])
            ->assertHasNoActionErrors()
            ->assertTableActionHidden('role', $admin);

        $user = User::query()->where('email', 'ngozi@example-co.test')->sole();
        $this->assertSame('responder', $user->role);
        $this->assertFalse($user->hasTwoFactor());
        $this->assertSame('ngozi@example-co.test', $this->server->mails[0]['to']);
        $this->assertStringContainsString('/set-password/'.$user->id, $this->server->mails[0]['html']);
    }

    public function test_the_command_line_sets_the_role_too(): void
    {
        $this->artisan('guard:user', ['email' => 'viewer@example-co.test', 'name' => 'Viewer', '--role' => 'viewer'])->assertSuccessful();
        $this->assertSame('viewer', User::query()->sole()->role);

        $this->artisan('guard:user', ['email' => 'x@example-co.test', 'name' => 'X', '--role' => 'boss'])->assertFailed();
    }
}
