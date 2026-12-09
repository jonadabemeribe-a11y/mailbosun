<?php

namespace App\Guard;

use App\Models\GuardState;

/**
 * Reads only the lines added to a log since the last run. When the log has
 * been rotated (a new file, or smaller than where we stopped) it starts again
 * from the top. The first time it sees a log it starts at the end, so years of
 * old lines are not replayed as new alerts.
 */
class LogReader
{
    /** The most read in one run, so a huge backlog cannot stall the runner. */
    private const MAX_BYTES = 20 * 1024 * 1024;

    /** @return list<string> */
    public function newLines(string $path): array
    {
        if (! is_readable($path)) {
            return [];
        }

        $key = 'log:'.$path;
        $cursor = GuardState::read($key);
        $inode = (int) @fileinode($path);
        $size = (int) @filesize($path);

        if ($cursor === null) {
            GuardState::write($key, ['inode' => $inode, 'offset' => $size]);

            return [];
        }

        $offset = ($cursor['inode'] ?? null) === $inode && ($cursor['offset'] ?? 0) <= $size ? (int) $cursor['offset'] : 0;
        if ($offset === $size) {
            return [];
        }

        $handle = fopen($path, 'rb');
        fseek($handle, $offset);
        $chunk = (string) fread($handle, min(self::MAX_BYTES, $size - $offset));
        fclose($handle);

        // Only hand over complete lines; a half-written last line is read next time.
        $end = strrpos($chunk, "\n");
        if ($end === false) {
            return [];
        }
        $chunk = substr($chunk, 0, $end + 1);
        GuardState::write($key, ['inode' => $inode, 'offset' => $offset + strlen($chunk)]);

        return array_values(array_filter(explode("\n", $chunk), fn (string $line) => $line !== ''));
    }
}
