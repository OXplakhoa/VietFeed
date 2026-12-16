<?php

namespace App\Jobs;

use App\Models\Article;
use App\Search\EmbeddingService;
use App\Search\RedisSearchIndex;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncArticleSearch implements ShouldQueue
{
    use Queueable;

    public const ACTION_UPSERT = 'upsert';

    public const ACTION_DELETE = 'delete';

    public int $tries = 3;

    public array $backoff = [10, 60, 300];

    public function __construct(
        public string $articleId,
        public string $action = self::ACTION_UPSERT,
    ) {
        $this->onQueue((string) config('search.queue', 'search'));
    }

    public function handle(RedisSearchIndex $index, EmbeddingService $embeddings): void
    {
        if (config('search.driver') !== 'redis') {
            return;
        }

        if ($this->action === self::ACTION_DELETE) {
            $index->deleteArticle($this->articleId);

            return;
        }

        $article = Article::with('source')->find($this->articleId);
        if ($article === null) {
            $index->deleteArticle($this->articleId);

            return;
        }

        $vectorBin = $embeddings->forArticle($article, allowRemote: true);
        $index->upsertArticle($article, $vectorBin);
    }
}
