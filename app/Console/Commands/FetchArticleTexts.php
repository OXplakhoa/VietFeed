<?php

namespace App\Console\Commands;

use App\Jobs\MeasureReadingTime;
use App\Models\Article;
use App\Models\ArticleText;
use Illuminate\Console\Command;

class FetchArticleTexts extends Command
{
    private const MAX_RETRIES = 3;

    private const RETRY_AFTER_HOURS = 6;

    protected $signature = 'articles:fetch-text
        {--days=3 : Look back this many days}
        {--limit=300 : Maximum number of articles to queue}';

    protected $description = 'Queue full-text and reading-time fetches for recent articles without stored text, with excluded URLs or whose last fetch failed';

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
            ->select(['_id', 'published_at', 'original_url'])
            ->chunk(200, function ($articles) use (&$queued, $limit): bool {
                $ids = $articles
                    ->map(fn (Article $article): string => (string) $article->getKey())
                    ->values()
                    ->all();

                if ($ids === []) {
                    return true;
                }

                $existingTexts = ArticleText::whereIn('_id', $ids)
                    ->get(['_id', 'status', 'retries', 'updated_at'])
                    ->keyBy(fn (ArticleText $text): string => (string) $text->getKey());

                foreach ($articles as $article) {
                    if (MeasureReadingTime::feedTextHost($article->original_url) !== null) {
                        continue; // its text comes with the feed
                    }

                    $articleId = (string) $article->getKey();

                    $existing = $existingTexts->get($articleId);

                    if ($existing?->status === ArticleText::STATUS_UNSUPPORTED) {
                        continue;
                    }

                    if ($existing !== null && MeasureReadingTime::fetchableHost($article->original_url) !== null) {
                        if (! $this->mayRetry($existing)) {
                            continue;
                        }

                        ArticleText::whereKey($articleId)->increment('retries');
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

    /**
     * Retries have their own counter: the job resets `attempts` to its number of tries whenever a fetch throws, so
     * `attempts` never reaches a cap. Both the fetch and the counter touch updated_at, so a retry
     * that is still queued is not counted again within the wait.
     */
    private function mayRetry(ArticleText $text): bool
    {
        return $text->status === ArticleText::STATUS_FAILED
            && (int) $text->retries < self::MAX_RETRIES
            && $text->updated_at?->lte(now()->subHours(self::RETRY_AFTER_HOURS));
    }
}
