<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Starts real PHP processes and lets them all go at the same moment. They queue up behind a
 * PostgreSQL lock that this process holds, and it only lets go once every one of them is waiting.
 */
final class Race
{
    public const int GATE = 4242;

    /**
     * @param  list<list<string|int>>  $runners  each one is an action of racer.php and its arguments
     * @return list<string> what each one printed
     */
    public static function run(array $runners): array
    {
        DB::select('SELECT pg_advisory_lock(?)', [self::GATE]);
        try {
            $processes = array_map(function (array $runner) {
                $process = new Process([PHP_BINARY, __DIR__.'/racer.php', ...array_map(strval(...), $runner)], timeout: 60);
                $process->start();

                return $process;
            }, $runners);
            self::waitForAll($processes);
        } finally {
            DB::select('SELECT pg_advisory_unlock(?)', [self::GATE]);
        }

        return array_map(function (Process $process) {
            // Not wait(), which objects when a process was killed, and one test does that on purpose.
            while ($process->isRunning()) {
                Sleep::for(5)->milliseconds();
            }

            return trim($process->getOutput().$process->getErrorOutput());
        }, $processes);
    }

    /** @param list<Process> $processes */
    private static function waitForAll(array $processes): void
    {
        for ($tries = 0; $tries < 1500; $tries++) {
            $waiting = DB::scalar("SELECT count(*) FROM pg_locks WHERE locktype = 'advisory' AND NOT granted
                AND objid = ? AND database = (SELECT oid FROM pg_database WHERE datname = current_database())", [self::GATE]);
            if ((int) $waiting === count($processes)) {
                return;
            }
            Sleep::for(10)->milliseconds();
        }
        throw new RuntimeException('Not everyone reached the start: '.implode("\n", array_map(
            fn (Process $process) => $process->getOutput().$process->getErrorOutput(), $processes,
        )));
    }
}
