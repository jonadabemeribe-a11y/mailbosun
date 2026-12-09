<?php

namespace Tests\Feature;

use App\Filament\Widgets\CommandHeader;
use App\Guard\SecurityScore;
use App\Guard\Settings;
use App\Models\Alert;
use App\Models\GuardState;
use App\Models\HealthCheck;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class SecurityScoreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        GuardState::write('runner:last_run', ['at' => now()->toDateTimeString(), 'errors' => []]);
        app(Settings::class)->save(['rotation_enabled' => true]);
    }

    public function test_with_every_protection_on_and_nothing_waiting_the_grade_is_a(): void
    {
        $this->assertSame(['score' => 100, 'grade' => 'A', 'items' => []], app(SecurityScore::class)->calculate());
    }

    public function test_each_weakness_costs_points_worst_first_with_what_to_do(): void
    {
        app(Settings::class)->save(['auto_lock' => false]);
        Alert::create(['severity' => 'critical', 'type' => 'mass_sending', 'title' => 'Mass sending', 'status' => 'open']);
        HealthCheck::create(['check' => 'DKIM record', 'group' => 'Records', 'status' => 'fail', 'detail' => 'No DKIM record', 'checked_at' => now()]);

        $result = app(SecurityScore::class)->calculate();

        $this->assertSame([72, 'C'], [$result['score'], $result['grade']]);
        $this->assertSame([10, 10, 8], array_column($result['items'], 'points'));
        $this->assertStringContainsString('Lock accounts automatically', collect($result['items'])->firstWhere('area', 'Protection')['fix']);
        $this->assertSame('F', SecurityScore::grade(59));
    }

    public function test_the_dashboard_shows_the_grade_and_the_page_lists_every_deduction(): void
    {
        app(Settings::class)->save(['greylisting_enabled' => false]);
        app(SecurityScore::class)->remember();
        $this->assertSame([now('Africa/Lagos')->toDateString() => 95], GuardState::read('score:history'));

        $user = User::factory()->create(['two_factor_secret' => app(Google2FA::class)->generateSecretKey(), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($user)->withSession(['two_factor_passed' => $user->id]);

        Livewire::test(CommandHeader::class)->assertSee('Security score')->assertSee('95')->assertSee('Greylisting is off');
        $this->get('/security-score')->assertOk()->assertSee('Switch on Greylisting in Settings.');
    }
}
