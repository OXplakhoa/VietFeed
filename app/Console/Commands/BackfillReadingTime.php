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

        $ids = Article::query()
            ->whereNull('reading_minutes')
            ->where('published_at', '>=', now()->subDays($days))
            ->latest('published_at')
            ->select(['_id', 'original_url', 'published_at'])
            ->cursor()
            ->reject(fn (Article $article): bool => MeasureReadingTime::feedTextHost($article->original_url) !== null)
            ->take($limit)
            ->map(fn (Article $article): string => (string) $article->getKey())
            ->all();

        foreach ($ids as $id) {
            MeasureReadingTime::dispatch($id);
        }

        $count = count($ids);
        $this->info("Dispatched {$count} reading time job(s).");

        return self::SUCCESS;
    }
}
