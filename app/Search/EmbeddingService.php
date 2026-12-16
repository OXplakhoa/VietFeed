<?php

namespace App\Search;

use App\Models\Article;
use App\Models\ArticleEmbedding;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use MongoDB\BSON\Binary;
use Throwable;

/**
 * Gemini embedding client (`gemini-embedding-2`) with MongoDB document caching,
 * Redis query caching, daily call cap, and strict query timeout fallback.
 */
class EmbeddingService
{
    private const API_BASE = 'https://generativelanguage.googleapis.com/v1beta/models/';

    private const MAX_DOC_CHARS = 1500;

    private const BATCH_SIZE = 50;

    public function enabled(): bool
    {
        return config('ai.provider') === 'gemini'
            && $this->apiKey() !== ''
            && $this->model() !== ''
            && $this->dim() > 0;
    }

    public function model(): string
    {
        return trim((string) config('ai.gemini.embedding_model', 'gemini-embedding-2'));
    }

    public function dim(): int
    {
        return max(64, (int) config('ai.gemini.embedding_dim', 768));
    }

    public function contentHash(string $title, ?string $description): string
    {
        return hash('sha256', trim($title)."\n".trim((string) $description));
    }

    public function formatDocumentText(string $title, ?string $description): string
    {
        $title = trim($title);
        $description = trim((string) $description);
        $text = $description !== '' ? "title: {$title} | text: {$description}" : "title: {$title}";

        return mb_substr($text, 0, self::MAX_DOC_CHARS, 'UTF-8');
    }

    public function formatQueryText(string $query): string
    {
        return 'task: search result | query: '.trim($query);
    }

    public function embedQuery(string $query): ?string
    {
        $normalized = TextNormalizer::normalizeForCache($query);
        if ($normalized === '' || ! $this->enabled()) {
            return null;
        }

        $model = $this->model();
        $dim = $this->dim();
        $ttl = max(0, (int) config('ai.embedding.query_cache_ttl_seconds', 600));
        $cacheKey = 'search:qvec:'.sha1($model.'|'.$dim.'|'.$normalized);

        if ($ttl > 0) {
            try {
                $cached = Cache::get($cacheKey);
                if (is_string($cached) && $cached !== '') {
                    $decoded = base64_decode($cached, true);
                    if (is_string($decoded) && strlen($decoded) === $dim * 2) {
                        return $decoded;
                    }
                }
            } catch (Throwable) {
                // Cache outage must never block search.
            }
        }

        if (! $this->reserveDailyQuota(1)) {
            Log::warning('Search query embedding daily cap reached; falling back to BM25');

            return null;
        }

        $timeoutSeconds = max(0.05, ((int) config('ai.embedding.query_timeout_ms', 400)) / 1000.0);
        $connectTimeout = min(0.25, $timeoutSeconds);

        try {
            $response = Http::withHeaders(['x-goog-api-key' => $this->apiKey()])
                ->acceptJson()
                ->withoutRedirecting()
                ->connectTimeout($connectTimeout)
                ->timeout($timeoutSeconds)
                ->post(self::API_BASE.rawurlencode($model).':embedContent', [
                    'model' => 'models/'.$model,
                    'content' => ['parts' => [['text' => $this->formatQueryText($query)]]],
                    'outputDimensionality' => $dim,
                ]);
        } catch (Throwable $e) {
            Log::warning('Search query embedding request failed; falling back to BM25', [
                'error' => class_basename($e),
            ]);

            return null;
        }

        if (! $response->successful()) {
            Log::warning('Search query embedding HTTP error; falling back to BM25', [
                'status' => $response->status(),
            ]);

            return null;
        }

        $values = $response->json('embedding.values');
        if (! is_array($values) || count($values) !== $dim) {
            return null;
        }

        $packed = Float16::pack($values);
        if ($ttl > 0) {
            try {
                Cache::put($cacheKey, base64_encode($packed), $ttl);
            } catch (Throwable) {
                // Best-effort cache write.
            }
        }

        return $packed;
    }

    public function forArticle(Article $article, bool $allowRemote = true): ?string
    {
        $articleId = (string) $article->getKey();
        $model = $this->model();
        $dim = $this->dim();
        $hash = $this->contentHash((string) $article->title, $article->description);

        $existing = ArticleEmbedding::find($articleId);
        if (
            $existing !== null
            && $existing->model === $model
            && (int) $existing->dim === $dim
            && $existing->content_hash === $hash
        ) {
            $bytes = $existing->vectorBytes();
            if ($bytes !== null && strlen($bytes) === $dim * 2) {
                return $bytes;
            }
        }

        if (! $allowRemote || ! $this->enabled()) {
            return null;
        }

        if (! $this->reserveDailyQuota(1)) {
            Log::warning('Search document embedding daily cap reached', ['article_id' => $articleId]);

            return null;
        }

        $timeout = max(1, (int) config('ai.embedding.doc_timeout_seconds', 10));
        try {
            $response = Http::withHeaders(['x-goog-api-key' => $this->apiKey()])
                ->acceptJson()
                ->withoutRedirecting()
                ->connectTimeout(min(3, $timeout))
                ->timeout($timeout)
                ->post(self::API_BASE.rawurlencode($model).':embedContent', [
                    'model' => 'models/'.$model,
                    'content' => ['parts' => [['text' => $this->formatDocumentText((string) $article->title, $article->description)]]],
                    'outputDimensionality' => $dim,
                ]);
        } catch (Throwable $e) {
            Log::warning('Article embedding request failed', ['article_id' => $articleId, 'error' => class_basename($e)]);

            return null;
        }

        if (! $response->successful()) {
            Log::warning('Article embedding HTTP error', ['article_id' => $articleId, 'status' => $response->status()]);

            return null;
        }

        $values = $response->json('embedding.values');
        if (! is_array($values) || count($values) !== $dim) {
            return null;
        }

        $packed = Float16::pack($values);
        $this->storeEmbedding($articleId, $model, $dim, $hash, $packed);

        return $packed;
    }

    /**
     * Batch-embed articles via `batchEmbedContents` (one Content per article).
     *
     * @param  Collection<int, Article>  $articles
     * @return array<string, string> article_id => packed FLOAT16 bytes
     */
    public function embedBatchForArticles(Collection $articles): array
    {
        if ($articles->isEmpty() || ! $this->enabled()) {
            return [];
        }

        $model = $this->model();
        $dim = $this->dim();
        $timeout = max(1, (int) config('ai.embedding.doc_timeout_seconds', 10));
        $results = [];

        foreach ($articles->chunk(self::BATCH_SIZE) as $chunk) {
            $chunkList = $chunk->values();
            if (! $this->reserveDailyQuota($chunkList->count())) {
                Log::warning('Search batch embedding stopped: daily cap reached');
                break;
            }

            $requests = [];
            foreach ($chunkList as $article) {
                $requests[] = [
                    'model' => 'models/'.$model,
                    'content' => ['parts' => [['text' => $this->formatDocumentText((string) $article->title, $article->description)]]],
                    'outputDimensionality' => $dim,
                ];
            }

            try {
                $response = Http::withHeaders(['x-goog-api-key' => $this->apiKey()])
                    ->acceptJson()
                    ->withoutRedirecting()
                    ->connectTimeout(min(3, $timeout))
                    ->timeout($timeout)
                    ->post(self::API_BASE.rawurlencode($model).':batchEmbedContents', [
                        'requests' => $requests,
                    ]);
            } catch (Throwable $e) {
                Log::warning('Search batch embedding failed', ['error' => class_basename($e)]);

                continue;
            }

            if (! $response->successful()) {
                Log::warning('Search batch embedding HTTP error', ['status' => $response->status()]);

                continue;
            }

            $embeddings = $response->json('embeddings');
            if (! is_array($embeddings)) {
                continue;
            }

            foreach ($chunkList as $idx => $article) {
                $values = $embeddings[$idx]['values'] ?? null;
                if (! is_array($values) || count($values) !== $dim) {
                    continue;
                }
                $articleId = (string) $article->getKey();
                $hash = $this->contentHash((string) $article->title, $article->description);
                $packed = Float16::pack($values);
                $this->storeEmbedding($articleId, $model, $dim, $hash, $packed);
                $results[$articleId] = $packed;
            }
        }

        return $results;
    }

    private function storeEmbedding(string $articleId, string $model, int $dim, string $hash, string $packed): void
    {
        ArticleEmbedding::updateOrCreate(
            ['_id' => $articleId],
            [
                'model' => $model,
                'dim' => $dim,
                'content_hash' => $hash,
                'vector_bin' => new Binary($packed, Binary::TYPE_GENERIC),
                'updated_at' => now(),
            ],
        );
    }

    private function reserveDailyQuota(int $calls): bool
    {
        if ($calls <= 0) {
            return true;
        }

        $cap = (int) config('ai.embedding.daily_cap', 5000);
        if ($cap <= 0) {
            return false;
        }

        $key = 'search:embed:calls:'.now('UTC')->format('Y-m-d');

        try {
            $redis = Redis::connection('nosql');
            $total = (int) $redis->incrby($key, $calls);
            if ($total === $calls) {
                $redis->expire($key, 90000);
            }
            if ($total > $cap) {
                $redis->decrby($key, $calls);

                return false;
            }

            return true;
        } catch (Throwable) {
            // Fail closed when quota counter is unreachable so spend cannot go unbounded.
            return false;
        }
    }

    private function apiKey(): string
    {
        return trim((string) config('ai.gemini.key', ''));
    }
}
