<?php

namespace Tests\Feature;

use App\Guard\Settings;
use App\Models\GuardState;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GuardRunTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $missing = storage_path('framework/testing/none');
        config(['guard.paths.maillog' => $missing, 'guard.paths.exim_log' => $missing, 'guard.paths.session_log' => $missing, 'guard.paths.login_log' => $missing, 'guard.paths.home' => $missing, 'guard.paths.valiases' => $missing]);
    }

    public function test_the_every_few_minutes_jobs_run_again_once_their_time_has_passed(): void
    {
        app(Settings::class)->save(['greylisting_enabled' => true]);

        $this->artisan('guard:run')->assertSuccessful();
        $firstScan = GuardState::read('every:config');
        $this->assertSame(['greylisting on', 'spam_line exampleco 4'], $this->server->calls);

        $this->travel(2)->minutes();
        $this->artisan('guard:run')->assertSuccessful();
        $this->assertSame($firstScan, GuardState::read('every:config'), 'not yet: the account scan runs every 5 minutes');

        $this->travel(4)->minutes();
        $this->server->greylisting = false;
        $this->artisan('guard:run')->assertSuccessful();
        $this->assertNotSame($firstScan, GuardState::read('every:config'));
        $this->assertSame('greylisting on', end($this->server->calls), 'the switch is applied again after someone turned it off on the server');
    }
}
