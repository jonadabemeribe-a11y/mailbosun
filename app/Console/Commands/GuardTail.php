<?php

namespace App\Console\Commands;

use App\Guard\ActionRunner;
use App\Guard\LogParser;
use App\Guard\MailFlow;
use App\Guard\OutgoingFlow;
use App\Models\GuardState;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * The live watcher: follows the mail server's log as it is written and records
 * each incoming email within a second or two, for the live map. Runs as a
 * service (mailbosun-tail); restarts itself every few hours to stay fresh.
 * While it runs, the minute runner leaves incoming mail to it.
 */
#[Signature('guard:tail {--hours=6 : Stop after this long; the service starts it again}')]
#[Description('Follow the mail log and record incoming mail in real time (service)')]
class GuardTail extends Command
{
    public function handle(LogParser $parser, MailFlow $flow, OutgoingFlow $outgoing, ActionRunner $actions): int
    {
        $lastActions = 0.0;
        if (! config('guard.runner')) {
            $this->error('This copy is not the server runner (GUARD_RUNNER is off).');

            return self::FAILURE;
        }

        $path = config('guard.paths.exim_log');
        $stopAt = now()->addSeconds((int) max(1, round((float) $this->option('hours') * 3600)));
        $handle = null;
        $inode = null;
        $lastBeat = 0;

        while (now()->lt($stopAt)) {
            clearstatcache(true, $path);
            $currentInode = @fileinode($path);
            // Rotated (new file) or truncated: start reading the new one from the top.
            if ($handle === null || $currentInode !== $inode || ftell($handle) > (int) @filesize($path)) {
                if ($handle !== null) {
                    fclose($handle);
                }
                $handle = @fopen($path, 'rb');
                if ($handle === false) {
                    $handle = null;
                    sleep(5);

                    continue;
                }
                if ($inode === null) {
                    // First open: carry on from where the last run stopped (same file), or start at the end.
                    $saved = GuardState::read('tail:position');
                    $resume = is_array($saved) && ($saved['inode'] ?? null) === $currentInode && ($saved['offset'] ?? 0) <= (int) filesize($path);
                    $resume ? fseek($handle, (int) $saved['offset']) : fseek($handle, 0, SEEK_END);
                }
                $inode = $currentInode;
            }

            // PHP keeps a file "at its end" once reached; seeking to the current place lets new lines be read.
            fseek($handle, ftell($handle));
            $read = false;
            while (($line = fgets($handle)) !== false) {
                if (! str_ends_with($line, "\n")) {
                    // Half-written line: go back and read it whole next time.
                    fseek($handle, -strlen($line), SEEK_CUR);
                    break;
                }
                $read = true;
                $line = rtrim($line, "\n");
                try {
                    if (($event = $parser->eximIncoming($line)) !== null) {
                        $flow->record($event);
                    }
                    if (($event = $parser->eximOutgoing($line)) !== null) {
                        $outgoing->record($event);
                    }
                } catch (\Throwable $e) {
                    report($e);
                }
            }

            if (time() - $lastBeat >= 10 || $read) {
                GuardState::write('tail:heartbeat', now()->toDateTimeString());
                GuardState::write('tail:position', ['inode' => $inode, 'offset' => ftell($handle)]);
                $lastBeat = time();
            }
            // Buttons pressed on the screen (lock, block, move to Spam...) are carried out within a couple of
            // seconds here, instead of waiting for the minute runner.
            if (microtime(true) - $lastActions >= 2) {
                try {
                    $actions->runPending();
                } catch (\Throwable $e) {
                    report($e);
                }
                $lastActions = microtime(true);
            }
            if (! $read) {
                usleep(700_000);
            }
        }

        return self::SUCCESS;
    }
}
