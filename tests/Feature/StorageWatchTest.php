<?php

namespace Tests\Feature;

use App\Guard\StorageWatch;
use App\Models\Alert;
use App\Models\HealthCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class StorageWatchTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_storage_area_is_recorded_once_with_how_full_it_is(): void
    {
        // Two names for the same disk: checked once.
        config(['guard.paths.storage_areas' => ['Disk space' => base_path(), 'Temporary storage' => storage_path()]]);

        $used = app(StorageWatch::class)->check();

        $this->assertSame(['Disk space'], array_keys($used));
        $this->assertMatchesRegularExpression('/^\d+% full, .+ free of .+$/', HealthCheck::query()->sole()->detail);
    }

    public function test_a_missing_area_is_skipped(): void
    {
        config(['guard.paths.storage_areas' => ['Temporary storage' => base_path('no-such-folder')]]);

        $this->assertSame([], app(StorageWatch::class)->check());
        $this->assertSame(0, HealthCheck::query()->count());
    }

    public function test_the_warning_names_a_pile_of_small_leftover_files(): void
    {
        $folder = storage_path('framework/testing/storage-'.uniqid());
        File::ensureDirectoryExists($folder);
        foreach (range(1, 5) as $n) {
            File::put("{$folder}/mb-rcube{$n}-shm", str_repeat('x', 1000));
        }
        Process::fake(['*' => Process::result("8\t{$folder}/small\n12\t{$folder}\n")]);
        config(['guard.paths.storage_areas' => ['Temporary storage' => $folder], 'guard.storage_warn_at' => 0]);

        app(StorageWatch::class)->check();
        app(StorageWatch::class)->check();
        File::deleteDirectory($folder);

        $alert = Alert::query()->sole();
        $this->assertSame('storage', $alert->type);
        $this->assertStringContainsString('mb-rcube* (5 files)', $alert->title);
    }
}
