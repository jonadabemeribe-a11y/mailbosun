<?php

namespace App\Guard;

use App\Models\HealthCheck as Check;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * Watches the room left on the main disk and in the server's temporary storage (/tmp, often a small
 * separate area). When one is 80% full it raises a warning saying what takes the space, so a slow
 * build-up is seen days before MySQL, mail or the screen start failing. Not in Lite: a shared
 * server's disks belong to the host.
 */
class StorageWatch
{
    public const WARN_AT = 0.80;

    public const FAIL_AT = 0.95;

    public function __construct(private Alerts $alerts) {}

    /** @return array<string, float> label => share used */
    public function check(): array
    {
        $used = [];
        foreach ($this->areas() as $label => $path) {
            $total = @disk_total_space($path);
            $free = @disk_free_space($path);
            if (! $total || $free === false) {
                continue;
            }
            $share = 1 - $free / $total;
            $used[$label] = $share;
            $status = $share >= self::FAIL_AT ? 'fail' : ($share >= (float) config('guard.storage_warn_at', self::WARN_AT) ? 'warn' : 'ok');
            $detail = round($share * 100).'% full, '.$this->size($free).' free of '.$this->size($total);
            Check::query()->updateOrCreate(['check' => $label], ['group' => 'Server', 'status' => $status, 'detail' => mb_substr($detail, 0, 490), 'checked_at' => now()]);

            if ($status !== 'ok') {
                $biggest = $this->biggest($path);
                $this->alerts->raise($status === 'fail' ? 'critical' : 'warning', 'storage', null,
                    mb_substr("{$label} is {$detail}".($biggest ? ". Biggest: {$biggest}" : ''), 0, 250),
                    ['path' => $path, 'used_percent' => round($share * 100), 'biggest' => $biggest], null, null, "storage:{$path}:{$status}", 24);
            }
        }

        return $used;
    }

    /** @return array<string, string> */
    private function areas(): array
    {
        $areas = (array) config('guard.paths.storage_areas', ['Disk space' => '/', 'Temporary storage' => '/tmp']);

        // /tmp on the main disk is the same area: check it once.
        return collect($areas)->filter(fn ($path) => is_dir($path))
            ->unique(fn ($path) => @stat($path)['dev'] ?? $path)->all();
    }

    /**
     * The three largest things directly inside the area. Loose files are grouped by the start of their
     * name, so thousands of small leftovers show up as one line: "/tmp/mb-rcube* (232834 files) 3.7 GB".
     */
    private function biggest(string $path): ?string
    {
        $base = rtrim($path, '/');
        $sizes = $this->folders($path);
        $files = [];
        try {
            foreach (new \FilesystemIterator($path) as $entry) {
                if ($entry->isLink() || ! $entry->isFile()) {
                    continue;
                }
                preg_match('/^[a-z]+(?:[-_.][a-z]{1,5})?/i', $entry->getFilename(), $start);
                $group = $start[0] ?? 'other files';
                $files[$group] = ['count' => ($files[$group]['count'] ?? 0) + 1, 'bytes' => ($files[$group]['bytes'] ?? 0) + $entry->getSize()];
            }
        } catch (Throwable) {
            // A file vanished while being counted: report what was seen.
        }
        foreach ($files as $group => $sum) {
            $sizes["{$base}/{$group}* ({$sum['count']} files)"] = $sum['bytes'];
        }
        arsort($sizes);

        return $sizes === [] ? null : collect($sizes)->take(3)->map(fn ($bytes, $name) => "{$name} ".$this->size($bytes))->implode(', ');
    }

    /** @return array<string, int> folder => bytes */
    private function folders(string $path): array
    {
        try {
            $output = Process::timeout(120)->env(['PATH' => '/usr/sbin:/usr/bin:/sbin:/bin'])
                ->run(['du', '-xk', '--max-depth=1', $path])->output();
        } catch (Throwable) {
            return [];
        }
        $sizes = [];
        foreach (preg_split('/\R/', trim($output)) as $line) {
            [$kilobytes, $folder] = explode("\t", $line, 2) + [1 => ''];
            if ($folder !== '' && rtrim($folder, '/') !== rtrim($path, '/')) {
                $sizes[$folder] = (int) $kilobytes * 1024;
            }
        }

        return $sizes;
    }

    private function size(float $bytes): string
    {
        return $bytes >= 1e9 ? round($bytes / 1e9, 1).' GB' : round($bytes / 1e6).' MB';
    }
}
