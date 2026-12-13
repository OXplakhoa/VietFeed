<?php

namespace App\Console\Commands;

use App\Jobs\MeasureReadingTime;
use App\Models\Article;
use App\Models\ArticleText;
use Illuminate\Console\Command;

class FetchArticleTexts extends Command
{
    protected $signature = 'articles:fetch-text
        {--days=3 : Look back this many days}
        {--limit=300 : Maximum number of articles to queue}';

    protected $description = 'Queue full-text and reading-time fetches for recent articles without stored text';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $limit = max(0, (int) $this->option('limit'));

        if ($limit === 0) {
            $this->info('Queued 0 articles.');

            return self::SUCCESS;
        }

        $cutoff = now()->subDays($days);
        $queued = 0;

        Article::where('published_at', '>=', $cutoff)
            ->orderByDesc('published_at')
            ->select(['_id', 'published_at'])
            ->chunk(200, function ($articles) use (&$queued, $limit): bool {
                $ids = $articles
                    ->map(fn (Article $article): string => (string) $article->getKey())
                    ->values()
                    ->all();

                if ($ids === []) {
                    return true;
                }

                $existingIds = ArticleText::whereIn('_id', $ids)
                    ->pluck('_id')
                    ->map(fn ($id): string => (string) $id)
                    ->flip()
                    ->all();

                foreach ($ids as $articleId) {
                    if (isset($existingIds[$articleId])) {
                        continue;
                    }

                    MeasureReadingTime::dispatch($articleId);
                    $queued++;

                    if ($queued >= $limit) {
                        return false;
                    }
                }

                return true;
            });

        $this->info("Queued {$queued} ".($queued === 1 ? 'article' : 'articles').'.');

        return self::SUCCESS;
    }
}
