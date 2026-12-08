<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Throwable;

/**
 * Runs a group of Redis Stream consumers in one long-lived process for about a minute.
 *
 * The scheduler used to start a fresh `php artisan` process for every consume tick (6 commands every
 * 5–10 s ≈ 54 framework boots per minute, ~1/3 of a CPU core spent on booting). Now it starts one
 * process per group each minute; the process calls the same consume commands in-process on the same
 * cadence. Groups stay separate so a slow CQL call in one cannot delay the others. A hung CQL call is
 * still ended by the consumers' own SIGALRM budget, which terminates this process; the scheduler starts
 * a new one on the next minute.
 */
class StreamsWork extends Command
{
    protected $signature = 'streams:work
        {group : core|history|projections}
        {--max-time=57 : Seconds to keep running (each due task runs at least once)}';

    protected $description = 'Run a group of stream consumers on their 5/10-second cadence for about a minute';

    /** @var array<string, list<array{0: string, 1: array<string, mixed>, 2: int}>> command, arguments, interval in seconds */
    public const GROUPS = [
        'core' => [
            ['interactions', ['action' => 'consume', '--consumer' => 'scheduler', '--limit' => 100], 5],
            ['reading-pass', ['action' => 'consume', '--consumer' => 'scheduler', '--limit' => 100], 5],
        ],
        'history' => [
            ['sources:history-manage', ['action' => 'consume', '--consumer' => 'scheduler', '--limit' => 100], 5],
        ],
        'projections' => [
            ['storylens', ['action' => 'consume', '--section' => 'timeline', '--consumer' => 'scheduler', '--limit' => 100], 10],
            ['storylens', ['action' => 'consume', '--section' => 'graph', '--consumer' => 'scheduler', '--limit' => 100], 10],
            ['moderation:audit', ['action' => 'consume', '--consumer' => 'scheduler', '--limit' => 100], 10],
        ],
    ];

    public function handle(): int
    {
        $group = (string) $this->argument('group');
        $tasks = self::GROUPS[$group] ?? null;
        if ($tasks === null) {
            $this->error('Choose one of: '.implode(', ', array_keys(self::GROUPS)).'.');

            return self::FAILURE;
        }

        $maxTime = max(0, (int) $this->option('max-time'));
        $start = microtime(true);
        $nextDue = array_fill(0, count($tasks), $start);

        do {
            foreach ($tasks as $i => [$command, $arguments, $interval]) {
                if (microtime(true) < $nextDue[$i]) {
                    continue;
                }
                $nextDue[$i] = microtime(true) + $interval;
                try {
                    $this->callSilently($command, $arguments);
                } catch (Throwable $e) {
                    // One failing consumer must not stop the others; the exception reaches the log.
                    report($e);
                }
            }

            $sleep = min($nextDue) - microtime(true);
            $left = $start + $maxTime - microtime(true);
            if ($left <= 0) {
                break;
            }
            if ($sleep > 0) {
                usleep((int) (min($sleep, $left) * 1_000_000));
            }
        } while (microtime(true) - $start < $maxTime);

        return self::SUCCESS;
    }
}
