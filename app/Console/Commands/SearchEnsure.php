<?php

namespace App\Console\Commands;

use App\Search\RedisSearchIndex;
use Illuminate\Console\Command;

class SearchEnsure extends Command
{
    protected $signature = 'search:ensure';

    protected $description = 'Ensure the Redis 8 Query Engine article search index exists over existing document hashes';

    public function handle(RedisSearchIndex $index): int
    {
        if (config('search.driver') !== 'redis') {
            $this->line('Search driver is not redis; skipping.');

            return self::SUCCESS;
        }

        $result = $index->ensureIndexIfMissing();

        match ($result['status']) {
            'present' => $this->info("Search index [{$index->alias()}] is present ({$result['index']})."),
            'recreated' => $this->warn("Recreated search index [{$index->alias()}] -> {$result['index']} over existing hashes."),
            'locked' => $this->line("Search index [{$index->alias()}] recovery is already running in another process."),
        };

        return self::SUCCESS;
    }
}
