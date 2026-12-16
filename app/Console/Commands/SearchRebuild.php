<?php

namespace App\Console\Commands;

use App\Models\Article;
use App\Models\ArticleEmbedding;
use App\Search\EmbeddingService;
use App\Search\RedisSearchIndex;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class SearchRebuild extends Command
{
    protected $signature = 'search:rebuild
        {--days= : Retention window in days (defaults to config search.redis.retention_days)}
        {--with-embeddings : Compute missing Gemini embeddings for indexed articles}
        {--chunk=500 : MongoDB chunk size}';

    protected $description = 'Zero-downtime rebuild of the Redis 8 Query Engine article search index';

    public function handle(RedisSearchIndex $index, EmbeddingService $embeddings): int
    {
        $started = microtime(true);
        $days = max(1, (int) ($this->option('days') ?: $index->retentionDays()));
        $chunkSize = max(50, min(2000, (int) $this->option('chunk')));
        $withEmbeddings = (bool) $this->option('with-embeddings');

        $oldIndex = $index->currentIndexName();
        $newIndex = $index->newVersionedIndexName();
        $index->createIndex($newIndex);

        $cutoff = now()->subDays($days);
        $indexedDocs = 0;
        $vectorDocs = 0;
        $model = $embeddings->model();
        $dim = $embeddings->dim();

        Article::with('source')
            ->where('published_at', '>=', $cutoff)
            ->orderBy('_id')
            ->chunk($chunkSize, function (Collection $articles) use (
                $index,
                $embeddings,
                $withEmbeddings,
                $model,
                $dim,
                &$indexedDocs,
                &$vectorDocs,
            ): void {
                $ids = $articles->map(static fn (Article $a): string => (string) $a->getKey())->all();
                $cached = ArticleEmbedding::whereIn('_id', $ids)->get()->keyBy('_id');

                $vectors = [];
                $missing = collect();

                foreach ($articles as $article) {
                    $id = (string) $article->getKey();
                    $hash = $embeddings->contentHash((string) $article->title, $article->description);
                    $doc = $cached->get($id);
                    if (
                        $doc instanceof ArticleEmbedding
                        && $doc->model === $model
                        && (int) $doc->dim === $dim
                        && $doc->content_hash === $hash
                    ) {
                        $bytes = $doc->vectorBytes();
                        if ($bytes !== null && strlen($bytes) === $dim * 2) {
                            $vectors[$id] = $bytes;

                            continue;
                        }
                    }
                    $missing->push($article);
                }

                if ($withEmbeddings && $embeddings->enabled() && $missing->isNotEmpty()) {
                    $vectors += $embeddings->embedBatchForArticles($missing);
                }

                $payloads = [];
                foreach ($articles as $article) {
                    $id = (string) $article->getKey();
                    $vec = $vectors[$id] ?? null;
                    $payload = $index->articlePayload($article, $vec);
                    if ($payload !== null) {
                        $payloads[] = $payload;
                        if ($vec !== null) {
                            $vectorDocs++;
                        }
                    }
                }

                $indexedDocs += $index->upsertBatch($payloads);
            });

        $index->aliasUpdate($newIndex);
        if ($oldIndex !== null && $oldIndex !== $newIndex) {
            $index->dropIndex($oldIndex, deleteDocs: false);
        }

        $elapsed = round(microtime(true) - $started, 2);
        $this->info("Rebuilt {$index->alias()} -> {$newIndex}: {$indexedDocs} docs ({$vectorDocs} vectors) in {$elapsed}s.");

        return self::SUCCESS;
    }
}
