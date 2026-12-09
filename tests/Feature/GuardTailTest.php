<?php

namespace Tests\Feature;

use App\Models\GuardState;
use App\Models\IncomingMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class GuardTailTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_live_watcher_picks_up_lines_written_after_it_reached_the_end_and_resumes_where_it_stopped(): void
    {
        $log = storage_path('framework/testing/exim-'.uniqid().'.log');
        File::ensureDirectoryExists(dirname($log));
        File::put($log, "2026-11-11 10:00:00 H=(old) [9.9.9.1]:1 rejected MAIL <old@spam.example>: before the watcher started\n");
        config(['guard.paths.exim_log' => $log]);

        // A real run reads to the end, waits, then must still see a line another process appends 1.5 s later.
        $writer = proc_open([PHP_BINARY, '-r', 'usleep(1500000); file_put_contents($argv[1], "2026-11-11 10:00:05 H=(new) [9.9.9.2]:1 rejected MAIL <new@spam.example>: Access denied - Invalid HELO name\n", FILE_APPEND);', $log], [], $pipes);

        $this->artisan('guard:tail', ['--hours' => 0.001])->assertSuccessful();
        proc_close($writer);

        $this->assertSame(['new@spam.example'], IncomingMessage::query()->pluck('from_address')->all(), 'the line written later is recorded; the one from before is not');
        $this->assertSame(filesize($log), GuardState::read('tail:position')['offset']);

        // Restarted: it carries on from the saved place, so a line written while it was down is not missed.
        file_put_contents($log, "2026-11-11 10:00:09 H=(gap) [9.9.9.3]:1 rejected MAIL <gap@spam.example>: Access denied - Invalid HELO name\n", FILE_APPEND);
        $this->artisan('guard:tail', ['--hours' => 0.0003])->assertSuccessful();
        $this->assertContains('gap@spam.example', IncomingMessage::query()->pluck('from_address')->all());

        File::delete($log);
    }
}
