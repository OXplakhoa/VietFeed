<?php

namespace App\Console\Commands;

use App\Models\User;
use App\ReadingHistory\ReadingHistory;
use Illuminate\Console\Command;
use Throwable;

class ReadingHistoryCommand extends Command
{
    protected $signature = 'reading-history {action : bootstrap|erase}
        {--user= : User ID whose reading history should be erased}';

    protected $description = 'Bootstrap Cassandra reading history schema or erase a user\'s reading history';

    public function handle(ReadingHistory $history): int
    {
        try {
            switch ($this->argument('action')) {
                case 'bootstrap':
                    $history->bootstrap();
                    $this->info('Reading history schema ready.');
                    break;
                case 'erase':
                    $userId = trim((string) $this->option('user'));
                    if ($userId === '') {
                        $this->error('Provide a non-empty --user ID to erase.');

                        return self::INVALID;
                    }
                    $user = User::find($userId);
                    $since = $user?->created_at ?? now()->subMonths(59);
                    $history->erase($userId, $since);
                    $this->info('Reading history erased.');
                    break;
                default:
                    $this->error('Choose bootstrap or erase.');

                    return self::INVALID;
            }

            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Reading history operation failed ('.$e::class.').');

            return self::FAILURE;
        }
    }
}
