<?php

namespace App\Observers;

use App\Jobs\SyncArticleSearch;
use App\Models\Article;
use Illuminate\Support\Facades\Log;
use Throwable;

class ArticleObserver
{
    private const INDEXED_FIELDS = [
        'title',
        'description',
        'category_id',
        'source_id',
        'published_at',
    ];

    public function saved(Article $article): void
    {
        if (config('search.driver') !== 'redis') {
            return;
        }

        if (! $article->wasRecentlyCreated && ! $article->wasChanged(self::INDEXED_FIELDS)) {
            return;
        }

        try {
            SyncArticleSearch::dispatch((string) $article->getKey(), SyncArticleSearch::ACTION_UPSERT);
        } catch (Throwable $e) {
            Log::warning('Failed to dispatch search upsert job', [
                'article_id' => (string) $article->getKey(),
                'error' => class_basename($e),
            ]);
        }
    }

    public function deleted(Article $article): void
    {
        if (config('search.driver') !== 'redis') {
            return;
        }

        try {
            SyncArticleSearch::dispatch((string) $article->getKey(), SyncArticleSearch::ACTION_DELETE);
        } catch (Throwable $e) {
            Log::warning('Failed to dispatch search delete job', [
                'article_id' => (string) $article->getKey(),
                'error' => class_basename($e),
            ]);
        }
    }
}
