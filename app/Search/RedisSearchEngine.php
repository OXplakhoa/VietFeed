<?php

namespace App\Search;

use App\Content\Edition;
use App\Models\Article;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Redis 8.4 Query Engine search implementation (BM25STD + FT.HYBRID RRF + KNN related).
 */
class RedisSearchEngine implements SearchEngine
{
    private const RANKED_POOL = 100;

    private const RELATED_HALF_LIFE_DAYS = 7.0;

    public function __construct(
        private RedisSearchIndex $index,
        private EmbeddingService $embeddings,
    ) {}

    public function enabled(): bool
    {
        return true;
    }

    public function driver(): string
    {
        return 'redis';
    }

    public function supportsHybrid(): bool
    {
        return $this->embeddings->enabled();
    }

    public function defaultRanker(): string
    {
        return $this->supportsHybrid() ? 'hybrid' : 'bm25';
    }

    public function compareColumns(): array
    {
        return $this->supportsHybrid()
            ? ['like' => 'Cũ (LIKE)', 'bm25' => 'BM25', 'hybrid' => 'Hybrid']
            : ['like' => 'Cũ (LIKE)', 'bm25' => 'BM25'];
    }

    public function search(string $query, string $mode, int $k, ?string $edition = null): ?array
    {
        $started = microtime(true);
        $built = TextNormalizer::buildQuery($query, $edition);
        if ($built === null) {
            return [
                'results' => [],
                'took_ms' => round((microtime(true) - $started) * 1000, 1),
                'version' => null,
                'terms' => [],
            ];
        }

        $pool = max($k, self::RANKED_POOL);
        $hits = null;

        if ($mode === 'hybrid' && $this->supportsHybrid()) {
            $qvec = $this->embeddings->embedQuery($query);
            if ($qvec !== null) {
                try {
                    $hits = $this->runHybrid($built['query'], $qvec, $edition, $pool);
                } catch (Throwable $e) {
                    if (RedisSearchIndex::isMissingIndexError($e)) {
                        $this->healMissingIndex('FT.HYBRID', $e);

                        return null;
                    }

                    Log::warning('Redis FT.HYBRID failed; falling back to BM25STD', [
                        'error' => class_basename($e),
                    ]);
                    $hits = null;
                }
            }
        }

        if ($hits === null) {
            try {
                $hits = $this->runBm25($built['query'], $pool);
            } catch (Throwable $e) {
                if (RedisSearchIndex::isMissingIndexError($e)) {
                    $this->healMissingIndex('FT.SEARCH', $e);
                } else {
                    Log::warning('Redis FT.SEARCH unavailable; falling back to LIKE', [
                        'error' => class_basename($e),
                    ]);
                }

                return null;
            }
        }

        $halfLife = (float) config('search.fresh_half_life', 3.0);
        $reranked = FreshnessDecay::rerank($hits, $halfLife);
        $sliced = array_slice($reranked, 0, $k);

        return [
            'results' => array_map(
                static fn (array $hit): array => ['doc_id' => $hit['doc_id'], 'score' => $hit['score']],
                $sliced,
            ),
            'took_ms' => round((microtime(true) - $started) * 1000, 1),
            'version' => null,
            'terms' => $built['terms'],
        ];
    }

    public function related(Article $article, int $k): ?array
    {
        $started = microtime(true);
        $articleId = (string) $article->getKey();
        $edition = $article->source?->edition;
        $editionTag = Edition::isValid($edition) ? $edition : Edition::VIET_NAM;
        $dim = $this->embeddings->dim();
        $fetch = max($k + 6, 16);

        try {
            $vec = $this->index->getEmbedding($articleId);
            if ($vec !== null && strlen($vec) === $dim * 2) {
                $hits = $this->runKnnRelated($vec, $editionTag, $fetch);
            } else {
                $hits = $this->runBm25Related($article, $editionTag, $fetch);
            }
        } catch (Throwable $e) {
            if (RedisSearchIndex::isMissingIndexError($e)) {
                $this->healMissingIndex('related', $e);
            } else {
                Log::warning('Redis related search failed; falling back to category', [
                    'article_id' => $articleId,
                    'error' => class_basename($e),
                ]);
            }

            return null;
        }

        $filtered = array_values(array_filter(
            $hits,
            static fn (array $hit): bool => $hit['doc_id'] !== $articleId,
        ));
        if ($filtered === []) {
            return null;
        }

        $reranked = FreshnessDecay::rerank($filtered, self::RELATED_HALF_LIFE_DAYS);
        $sliced = array_slice($reranked, 0, $k);

        return [
            'results' => array_map(
                static fn (array $hit): array => ['doc_id' => $hit['doc_id'], 'score' => $hit['score']],
                $sliced,
            ),
            'took_ms' => round((microtime(true) - $started) * 1000, 1),
            'version' => null,
        ];
    }

    /** @return list<array{doc_id: string, score: float, published_at: ?int}> */
    private function runHybrid(string $lexicalQuery, string $qvec, ?string $edition, int $pool): array
    {
        $knn = max($pool, (int) config('search.redis.vsim_knn', 50));
        $rrfConst = max(1, (int) config('search.redis.rrf_constant', 60));
        $rrfWindow = max($pool, (int) config('search.redis.rrf_window', 100));

        $args = [
            $this->index->alias(),
            'SEARCH',
            $lexicalQuery,
            'SCORER',
            'BM25STD',
            'VSIM',
            '@embedding',
            '$qvec',
            'KNN',
            '2',
            'K',
            (string) $knn,
        ];

        if ($edition !== null && Edition::isValid($edition)) {
            $args[] = 'FILTER';
            $args[] = "@edition:{{$edition}}";
        }

        array_push(
            $args,
            'COMBINE',
            'RRF',
            '4',
            'CONSTANT',
            (string) $rrfConst,
            'WINDOW',
            (string) $rrfWindow,
            'LOAD',
            '3',
            '@__key',
            '@__score',
            '@published_at',
            'LIMIT',
            '0',
            (string) $pool,
            'PARAMS',
            '2',
            'qvec',
            $qvec,
        );

        $raw = $this->index->raw('FT.HYBRID', ...$args);

        return is_array($raw) ? $this->parseHybridReply($raw) : [];
    }

    /** @return list<array{doc_id: string, score: float, published_at: ?int}> */
    private function runBm25(string $lexicalQuery, int $pool): array
    {
        $raw = $this->index->raw(
            'FT.SEARCH',
            $this->index->alias(),
            $lexicalQuery,
            'SCORER',
            'BM25STD',
            'WITHSCORES',
            'RETURN',
            '1',
            'published_at',
            'LIMIT',
            '0',
            (string) $pool,
            'DIALECT',
            '2',
        );

        return is_array($raw) ? $this->parseSearchReply($raw, withScores: true) : [];
    }

    /** @return list<array{doc_id: string, score: float, published_at: ?int}> */
    private function runKnnRelated(string $vec, string $editionTag, int $k): array
    {
        $raw = $this->index->raw(
            'FT.SEARCH',
            $this->index->alias(),
            "(@edition:{{$editionTag}})=>[KNN {$k} @embedding \$vec AS dist]",
            'RETURN',
            '2',
            'dist',
            'published_at',
            'SORTBY',
            'dist',
            'ASC',
            'LIMIT',
            '0',
            (string) $k,
            'PARAMS',
            '2',
            'vec',
            $vec,
            'DIALECT',
            '2',
        );

        if (! is_array($raw)) {
            return [];
        }

        $parsed = $this->parseSearchReply($raw, withScores: false, distanceField: 'dist');

        return array_map(static function (array $hit): array {
            $hit['score'] = max(0.0, 1.0 - $hit['score']);

            return $hit;
        }, $parsed);
    }

    /** @return list<array{doc_id: string, score: float, published_at: ?int}> */
    private function runBm25Related(Article $article, string $editionTag, int $k): array
    {
        $terms = TextNormalizer::extractDistinctiveTerms((string) $article->title, $article->description, 8);
        if ($terms === []) {
            return [];
        }

        $asciiTerms = array_values(array_unique(array_filter(
            array_map(static fn (string $t): string => TextNormalizer::foldAscii($t), $terms),
            static fn (string $t): bool => $t !== '',
        )));
        $accExpr = implode(' | ', $terms);
        $ascExpr = implode(' | ', $asciiTerms);
        $query = $ascExpr !== ''
            ? "@edition:{{$editionTag}} (@title:({$accExpr}) | @title_ascii:({$ascExpr}) | @summary:({$accExpr}) | @summary_ascii:({$ascExpr}))"
            : "@edition:{{$editionTag}} (@title:({$accExpr}) | @summary:({$accExpr}))";

        return $this->runBm25($query, $k);
    }

    /**
     * Parse FT.HYBRID reply (supports both RESP2 flat pairs and RESP3 map).
     *
     * @return list<array{doc_id: string, score: float, published_at: ?int}>
     */
    private function parseHybridReply(array $raw): array
    {
        $map = RedisSearchIndex::pairsToMap($raw);
        $rows = $map['results'] ?? [];
        if (! is_array($rows)) {
            return [];
        }

        $hits = [];
        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }
            $fields = RedisSearchIndex::pairsToMap($row);
            $key = $fields['__key'] ?? $fields['id'] ?? null;
            if (! is_string($key) || $key === '') {
                continue;
            }
            $score = (float) ($fields['__score'] ?? $fields['score'] ?? 0.0);
            $pubRaw = $fields['published_at'] ?? $fields['@published_at'] ?? null;
            $hits[] = [
                'doc_id' => $this->index->articleIdFromKey($key),
                'score' => $score,
                'published_at' => is_numeric($pubRaw) ? (int) $pubRaw : null,
            ];
        }

        return $hits;
    }

    /**
     * Parse FT.SEARCH reply (supports RESP2 and RESP3).
     *
     * @return list<array{doc_id: string, score: float, published_at: ?int}>
     */
    private function parseSearchReply(array $raw, bool $withScores, ?string $distanceField = null): array
    {
        // RESP3 associative map
        if (! array_is_list($raw) && isset($raw['results']) && is_array($raw['results'])) {
            $hits = [];
            foreach ($raw['results'] as $row) {
                if (! is_array($row) || ! is_string($row['id'] ?? null)) {
                    continue;
                }
                $attrs = is_array($row['extra_attributes'] ?? null) ? $row['extra_attributes'] : [];
                $score = $distanceField !== null
                    ? (float) ($attrs[$distanceField] ?? 0.0)
                    : (float) ($row['score'] ?? 0.0);
                $pubRaw = $attrs['published_at'] ?? null;
                $hits[] = [
                    'doc_id' => $this->index->articleIdFromKey($row['id']),
                    'score' => $score,
                    'published_at' => is_numeric($pubRaw) ? (int) $pubRaw : null,
                ];
            }

            return $hits;
        }

        // RESP2 flat list: [total, key1, (score1,) [k, v, ...], ...]
        $hits = [];
        $count = count($raw);
        $step = $withScores ? 3 : 2;
        for ($i = 1; $i < $count; $i += $step) {
            $key = $raw[$i] ?? null;
            if (! is_string($key) || $key === '') {
                continue;
            }
            $score = $withScores ? (float) ($raw[$i + 1] ?? 0.0) : 0.0;
            $attrsRaw = $raw[$i + ($withScores ? 2 : 1)] ?? [];
            $attrs = is_array($attrsRaw) ? RedisSearchIndex::pairsToMap($attrsRaw) : [];
            if ($distanceField !== null) {
                $score = (float) ($attrs[$distanceField] ?? 0.0);
            }
            $pubRaw = $attrs['published_at'] ?? null;
            $hits[] = [
                'doc_id' => $this->index->articleIdFromKey($key),
                'score' => $score,
                'published_at' => is_numeric($pubRaw) ? (int) $pubRaw : null,
            ];
        }

        return $hits;
    }

    private function healMissingIndex(string $operation, Throwable $e): void
    {
        try {
            $result = $this->index->ensureIndexIfMissing();
            Log::warning('Redis search index missing; triggered self-heal', [
                'operation' => $operation,
                'alias' => $this->index->alias(),
                'status' => $result['status'],
                'index' => $result['index'],
                'error' => class_basename($e),
            ]);
        } catch (Throwable $healError) {
            Log::warning('Redis search index missing and self-heal failed', [
                'operation' => $operation,
                'alias' => $this->index->alias(),
                'error' => class_basename($healError),
            ]);
        }
    }
}
