<?php

namespace App\StoryProcessing;

use App\Models\Story;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Laudis\Neo4j\Types\CypherList;
use Laudis\Neo4j\Types\CypherMap;

/**
 * Read-only Neo4j traversal for related Stories, filtered against canonical MongoDB visibility.
 */
class RelatedStories
{
    public const MAX_ITEMS = 5;

    public const CANDIDATE_LIMIT = 20;

    public const CACHE_TTL_SECONDS = 600;

    public const CACHE_PREFIX = 'stories:related:v1:';

    public const WEIGHT_ARTICLE = 5;

    public const WEIGHT_SOURCE = 3;

    public const WEIGHT_CATEGORY = 2;

    public function __construct(private Neo4jClient $client) {}

    public static function cacheKey(string $storyId, int $limit = self::MAX_ITEMS): string
    {
        $limit = max(1, min($limit, self::MAX_ITEMS));

        return $limit === self::MAX_ITEMS
            ? self::CACHE_PREFIX.$storyId
            : self::CACHE_PREFIX.$storyId.':'.$limit;
    }

    /**
     * Read-only parameterized Cypher query over the Story–Article–Source–Category graph.
     */
    public static function cypherQuery(): string
    {
        return <<<'CYPHER'
MATCH (s:Story {uuid: $id})
CALL {
    WITH s
    MATCH (s)<-[:PART_OF]-(a:Article)-[:PART_OF]->(other:Story)
    WHERE other.uuid <> s.uuid
    RETURN other, a.uuid AS item_id, 'article' AS kind, null AS label
    UNION
    WITH s
    MATCH (s)<-[:PART_OF]-(:Article)-[:FROM]->(src:Source)
    WITH DISTINCT s, src
    MATCH (src)<-[:FROM]-(:Article)-[:PART_OF]->(other:Story)
    WHERE other.uuid <> s.uuid
    RETURN other, src.uuid AS item_id, 'source' AS kind, src.name AS label
    UNION
    WITH s
    MATCH (s)<-[:PART_OF]-(:Article)-[:IN]->(cat:Category)
    WITH DISTINCT s, cat
    MATCH (cat)<-[:IN]-(:Article)-[:PART_OF]->(other:Story)
    WHERE other.uuid <> s.uuid
    RETURN other, cat.uuid AS item_id, 'category' AS kind, cat.name AS label
}
WITH other,
     count(DISTINCT CASE WHEN kind = 'article' THEN item_id END) AS shared_articles,
     count(DISTINCT CASE WHEN kind = 'source' THEN item_id END) AS shared_sources,
     count(DISTINCT CASE WHEN kind = 'category' THEN item_id END) AS shared_categories,
     collect(DISTINCT CASE WHEN kind = 'source' THEN label END) AS source_names,
     collect(DISTINCT CASE WHEN kind = 'category' THEN label END) AS category_names
WITH other,
     shared_articles,
     shared_sources,
     shared_categories,
     [name IN source_names WHERE name IS NOT NULL][0..3] AS shared_source_names,
     [name IN category_names WHERE name IS NOT NULL][0..3] AS shared_category_names,
     (shared_articles * $article_weight + shared_sources * $source_weight + shared_categories * $category_weight) AS graph_score
WHERE graph_score > 0
RETURN other.uuid AS uuid,
       other.title AS title,
       shared_articles,
       shared_sources,
       shared_categories,
       shared_source_names,
       shared_category_names,
       graph_score
ORDER BY graph_score DESC, other.uuid DESC
LIMIT $candidate_limit
CYPHER;
    }

    /**
     * @return array{id: string, article_weight: int, source_weight: int, category_weight: int, candidate_limit: int}
     */
    public static function cypherParameters(string $storyId, int $candidateLimit = self::CANDIDATE_LIMIT): array
    {
        return [
            'id' => $storyId,
            'article_weight' => self::WEIGHT_ARTICLE,
            'source_weight' => self::WEIGHT_SOURCE,
            'category_weight' => self::WEIGHT_CATEGORY,
            'candidate_limit' => max(1, $candidateLimit),
        ];
    }

    /**
     * @return array{
     *     items: list<array{id: string, title: string, url: string, reason: string, score: int}>,
     *     graph: array{
     *         nodes: list<array{id: string, title: string, url: string, current: bool}>,
     *         edges: list<array{source: string, target: string, weight: int, score: int, label: string}>
     *     }
     * }
     */
    public function forStory(Story $story, int $limit = self::MAX_ITEMS): array
    {
        $storyId = (string) $story->getKey();
        $limit = max(1, min($limit, self::MAX_ITEMS));
        $cacheKey = self::cacheKey($storyId, $limit);

        $cached = $this->readCache($cacheKey, $storyId);
        if (is_array($cached) && isset($cached['items'], $cached['graph'])) {
            return $cached;
        }

        try {
            $rows = $this->client->runRead(
                self::cypherQuery(),
                self::cypherParameters($storyId, max(self::CANDIDATE_LIMIT, $limit * 4)),
            );
        } catch (\Throwable $e) {
            Log::warning('Related stories query unavailable.', [
                'story_id' => $storyId,
                'exception' => ($e->getPrevious() ?? $e)::class,
            ]);

            return self::emptyPayload();
        }

        $candidates = [];
        foreach ($rows as $row) {
            $data = $row instanceof CypherMap ? $row->toArray() : (is_array($row) ? $row : []);
            $uuid = isset($data['uuid']) && is_string($data['uuid']) ? trim($data['uuid']) : '';
            if ($uuid === '' || $uuid === $storyId) {
                continue;
            }

            $candidates[] = [
                'id' => $uuid,
                'shared_articles' => max(0, (int) ($data['shared_articles'] ?? 0)),
                'shared_sources' => max(0, (int) ($data['shared_sources'] ?? 0)),
                'shared_categories' => max(0, (int) ($data['shared_categories'] ?? 0)),
                'shared_source_names' => self::toStringList($data['shared_source_names'] ?? []),
                'shared_category_names' => self::toStringList($data['shared_category_names'] ?? []),
            ];
        }

        if ($candidates === []) {
            $empty = self::emptyPayload();
            $this->writeCache($cacheKey, $empty, $storyId);

            return $empty;
        }

        $candidateIds = array_values(array_unique(array_column($candidates, 'id')));
        $publicStories = [];
        foreach (
            Story::whereIn('_id', $candidateIds)
                ->where(static function ($query): void {
                    // Public Story pages serve both active Stories (ContentCatalog) and legacy Stories without status.
                    $query->where('status', 'active')->orWhereNull('status');
                })
                ->get(['_id', 'title', 'status', 'updated_at', 'created_at']) as $doc
        ) {
            $id = (string) $doc->getKey();
            $timestamp = $doc->updated_at ?? $doc->created_at;
            $publicStories[$id] = [
                'id' => $id,
                'title' => (string) $doc->title,
                'updated_at' => $timestamp ? CarbonImmutable::parse($timestamp) : null,
            ];
        }

        $ranked = self::rankCandidates($candidates, $publicStories, CarbonImmutable::now(), $limit);
        $payload = self::buildPayload($storyId, (string) $story->title, $ranked);

        $this->writeCache($cacheKey, $payload, $storyId);

        return $payload;
    }

    /**
     * Filter candidates to canonical public Stories, compute weighted score + recency bonus, and sort.
     *
     * @param  list<array{
     *     id: string,
     *     shared_articles: int,
     *     shared_sources: int,
     *     shared_categories: int,
     *     shared_source_names?: list<string>,
     *     shared_category_names?: list<string>
     * }>  $candidates
     * @param  array<string, array{id: string, title: string, updated_at: ?CarbonImmutable}>  $publicStories
     * @return list<array{
     *     id: string,
     *     title: string,
     *     url: string,
     *     reason: string,
     *     score: int,
     *     shared_count: int,
     *     graph_score: int,
     *     timestamp: int
     * }>
     */
    public static function rankCandidates(
        array $candidates,
        array $publicStories,
        ?CarbonImmutable $now = null,
        int $limit = self::MAX_ITEMS,
    ): array {
        $now ??= CarbonImmutable::now();
        $limit = max(1, min($limit, self::MAX_ITEMS));
        $seen = [];
        $ranked = [];

        foreach ($candidates as $candidate) {
            $id = $candidate['id'] ?? '';
            if ($id === '' || isset($seen[$id]) || ! isset($publicStories[$id])) {
                continue;
            }
            $seen[$id] = true;

            $sharedArticles = max(0, (int) ($candidate['shared_articles'] ?? 0));
            $sharedSources = max(0, (int) ($candidate['shared_sources'] ?? 0));
            $sharedCategories = max(0, (int) ($candidate['shared_categories'] ?? 0));

            $graphScore = ($sharedArticles * self::WEIGHT_ARTICLE)
                + ($sharedSources * self::WEIGHT_SOURCE)
                + ($sharedCategories * self::WEIGHT_CATEGORY);

            if ($graphScore <= 0) {
                continue;
            }

            $meta = $publicStories[$id];
            $updatedAt = $meta['updated_at'] ?? null;
            $recencyBonus = self::recencyBonus($updatedAt, $now);
            $sharedCount = $sharedArticles + $sharedSources + $sharedCategories;

            $ranked[] = [
                'id' => $id,
                'title' => $meta['title'],
                'url' => '/stories/'.$id,
                'reason' => self::formatReason(
                    $sharedArticles,
                    $sharedSources,
                    $sharedCategories,
                    $candidate['shared_category_names'] ?? [],
                ),
                'score' => $graphScore + $recencyBonus,
                'shared_count' => $sharedCount,
                'graph_score' => $graphScore,
                'timestamp' => $updatedAt?->getTimestamp() ?? 0,
            ];
        }

        usort($ranked, static function (array $a, array $b): int {
            return [$b['score'], $b['graph_score'], $b['timestamp'], $b['id']]
                <=> [$a['score'], $a['graph_score'], $a['timestamp'], $a['id']];
        });

        return array_slice($ranked, 0, $limit);
    }

    public static function recencyBonus(?CarbonImmutable $updatedAt, CarbonImmutable $now): int
    {
        if ($updatedAt === null) {
            return 0;
        }

        $ageHours = max(0, $updatedAt->diffInHours($now, false));

        if ($ageHours <= 24) {
            return 2;
        }

        if ($ageHours <= 168) {
            return 1;
        }

        return 0;
    }

    /**
     * Build a concise Vietnamese explanation for why two Stories are related.
     *
     * @param  list<string>  $sharedCategoryNames
     */
    public static function formatReason(
        int $sharedArticles,
        int $sharedSources,
        int $sharedCategories,
        array $sharedCategoryNames = [],
    ): string {
        $parts = [];

        if ($sharedArticles > 0) {
            $parts[] = "Cùng {$sharedArticles} bài viết";
        }

        if ($sharedSources > 0) {
            $parts[] = "Cùng {$sharedSources} nguồn tin";
        }

        if ($sharedCategories > 0) {
            $firstCategory = $sharedCategoryNames[0] ?? '';
            if ($sharedCategories === 1 && $firstCategory !== '') {
                $parts[] = "Cùng chuyên mục {$firstCategory}";
            } else {
                $parts[] = "Cùng {$sharedCategories} chuyên mục";
            }
        }

        if ($parts === []) {
            return 'Chủ đề liên quan';
        }

        return implode(' · ', array_slice($parts, 0, 2));
    }

    /**
     * @param  list<array{
     *     id: string,
     *     title: string,
     *     url: string,
     *     reason: string,
     *     score: int,
     *     shared_count: int
     * }>  $ranked
     * @return array{
     *     items: list<array{id: string, title: string, url: string, reason: string, score: int}>,
     *     graph: array{
     *         nodes: list<array{id: string, title: string, url: string, current: bool}>,
     *         edges: list<array{source: string, target: string, weight: int, score: int, label: string}>
     *     }
     * }
     */
    public static function buildPayload(string $currentId, string $currentTitle, array $ranked): array
    {
        if ($ranked === []) {
            return self::emptyPayload();
        }

        $items = [];
        $nodes = [[
            'id' => $currentId,
            'title' => $currentTitle,
            'url' => '/stories/'.$currentId,
            'current' => true,
        ]];
        $edges = [];

        foreach ($ranked as $row) {
            $items[] = [
                'id' => $row['id'],
                'title' => $row['title'],
                'url' => $row['url'],
                'reason' => $row['reason'],
                'score' => $row['score'],
            ];

            $nodes[] = [
                'id' => $row['id'],
                'title' => $row['title'],
                'url' => $row['url'],
                'current' => false,
            ];

            $sharedCount = max(1, (int) $row['shared_count']);
            $edges[] = [
                'source' => $currentId,
                'target' => $row['id'],
                'weight' => $sharedCount,
                'score' => $row['score'],
                'label' => "{$sharedCount} điểm chung",
            ];
        }

        return [
            'items' => $items,
            'graph' => [
                'nodes' => $nodes,
                'edges' => $edges,
            ],
        ];
    }

    /**
     * @return array{items: list<never>, graph: array{nodes: list<never>, edges: list<never>}}
     */
    public static function emptyPayload(): array
    {
        return [
            'items' => [],
            'graph' => [
                'nodes' => [],
                'edges' => [],
            ],
        ];
    }

    private function readCache(string $key, string $storyId): mixed
    {
        try {
            return Cache::get($key);
        } catch (\Throwable $e) {
            Log::warning('Related stories cache read unavailable.', [
                'story_id' => $storyId,
                'exception' => ($e->getPrevious() ?? $e)::class,
            ]);

            return null;
        }
    }

    private function writeCache(string $key, array $payload, string $storyId): void
    {
        try {
            Cache::put($key, $payload, self::CACHE_TTL_SECONDS);
        } catch (\Throwable $e) {
            Log::warning('Related stories cache write unavailable.', [
                'story_id' => $storyId,
                'exception' => ($e->getPrevious() ?? $e)::class,
            ]);
        }
    }

    /**
     * @return list<string>
     */
    private static function toStringList(mixed $value): array
    {
        if ($value instanceof CypherList) {
            $value = $value->toArray();
        }
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(
            array_map(static fn ($item) => is_string($item) ? trim($item) : '', $value),
            static fn (string $item) => $item !== '',
        ));
    }
}
