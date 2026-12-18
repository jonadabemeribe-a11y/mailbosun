<?php

namespace App\Guard;

/**
 * MailBosun's own scratch folder for short-lived copies (webmail databases, DMARC zips), kept out of the
 * server's shared /tmp. Each run empties it of anything older than a few minutes, so whatever a crash or
 * a forgotten side file leaves behind can never pile up.
 */
class Scratch
{
    /** Files younger than this may still be in use by another run (the live watcher, a screen request). */
    private const KEEP_SECONDS = 600;

    public static function directory(): string
    {
        $directory = (string) config('guard.paths.scratch', storage_path('app/scratch'));
        if (! is_dir($directory)) {
            @mkdir($directory, 0700, true);
        }

        return $directory;
    }

    /** A new empty file in the scratch folder. */
    public static function file(string $prefix): string
    {
        $file = tempnam(self::directory(), $prefix);
        if ($file === false) {
            throw new \RuntimeException('No room for a temporary file.');
        }

        return $file;
    }

    /** Deletes a scratch file and the side files SQLite and others leave beside it. */
    public static function delete(string $file): void
    {
        foreach (['', '-shm', '-wal', '-journal'] as $suffix) {
            @unlink($file.$suffix);
        }
    }

    /** Empties the folder of files older than a few minutes. Returns how many were removed. */
    public static function clear(): int
    {
        $removed = 0;
        $cutoff = time() - self::KEEP_SECONDS;
        foreach (new \DirectoryIterator(self::directory()) as $entry) {
            if ($entry->isFile() && ! $entry->isLink() && $entry->getMTime() < $cutoff && @unlink($entry->getPathname())) {
                $removed++;
            }
        }

        return $removed;
    }
}
