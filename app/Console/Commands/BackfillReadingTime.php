<?php

namespace App\Console\Commands;

use App\Jobs\MeasureReadingTime;
use App\Models\Article;
use Illuminate\Console\Command;

class BackfillReadingTime extends Command
{
    protected $signature = 'articles:reading-time {--days=7} {--limit=500}';

    protected $description = 'Queue reading time measurements for recent articles missing a value';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $limit = max(1, (int) $this->option('limit'));

        $articles = Article::query()
            ->whereNull('reading_minutes')
            ->where('published_at', '>=', now()->subDays($days))
            ->latest('published_at')
            ->take($limit)
            ->get(['_id']);

        foreach ($articles as $article) {
            MeasureReadingTime::dispatch((string) $article->getKey());
        }

        $count = $articles->count();
        $this->info("Dispatched {$count} reading time job(s).");

        return self::SUCCESS;
    }
}
