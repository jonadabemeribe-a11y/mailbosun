<?php

namespace Tests\Feature;

use App\Guard\Scratch;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ScratchTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->folder = storage_path('framework/testing/scratch-'.uniqid());
        config(['guard.paths.scratch' => $this->folder]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);
        parent::tearDown();
    }

    public function test_each_run_clears_leftovers_but_keeps_files_still_in_use(): void
    {
        $leftover = Scratch::file('mb-rcube');
        touch($leftover.'-shm', time() - 3600);
        touch($leftover, time() - 3600);
        $inUse = Scratch::file('dmarc');

        $this->assertSame(2, Scratch::clear());

        $this->assertFileDoesNotExist($leftover);
        $this->assertFileDoesNotExist($leftover.'-shm');
        $this->assertFileExists($inUse);
    }

    public function test_deleting_a_scratch_file_removes_the_side_files_beside_it(): void
    {
        $file = Scratch::file('mb-rcube');
        touch($file.'-shm');
        touch($file.'-wal');

        Scratch::delete($file);

        $this->assertSame([], glob($this->folder.'/*'));
    }
}
