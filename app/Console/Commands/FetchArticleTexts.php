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

    protected $description = 'Queue full-text and reading-time fetches for recent articles without stored text or with excluded URLs';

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

                $existingStatuses = ArticleText::whereIn('_id', $ids)
                    ->get(['_id', 'status'])
                    ->mapWithKeys(fn (ArticleText $text): array => [(string) $text->getKey() => $text->status])
                    ->all();

                foreach ($articles as $article) {
                    if (MeasureReadingTime::feedTextHost($article->original_url) !== null) {
                        continue; // its text comes with the feed
                    }

                    $articleId = (string) $article->getKey();

                    if (array_key_exists($articleId, $existingStatuses)) {
                        $status = $existingStatuses[$articleId];

                        if (
                            $status === ArticleText::STATUS_UNSUPPORTED
                            || MeasureReadingTime::fetchableHost($article->original_url) !== null
                        ) {
                            continue;
                        }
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
