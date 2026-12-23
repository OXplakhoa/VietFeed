<?php

namespace App\Content;

use App\Interaction\Trending;
use App\Models\Article;
use App\Models\Bookmark;
use App\Models\Boost;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Source;
use App\Models\Story;
use App\StoryLens\StoryLens;
use App\Support\MongoCounts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Throwable;

class HomeEdition
{
    public const CATALOG_KEY = 'home:v2:catalog';

    public const SHARED_KEY = 'home:v2:shared';

    public const STORYLENS_KEY = 'home:v3:storylens';

    public const TTL = 60;

    public const STORYLENS_TTL = 600;

    public function __construct(private Trending $ranking, private StoryLens $storyLens, private Edition $edition) {}

    /**
     * Cache key for one edition. Việt Nam keeps the original keys; other editions get a suffix.
     */
    public static function key(string $base, string $edition): string
    {
        return $edition === Edition::VIET_NAM ? $base : "{$base}:{$edition}";
    }

    /**
     * Active source metadata and the active categories those sources cover, for one edition,
     * cached briefly: every home/feed request (and the section nav) needs them.
     *
     * @return array{sources: array<string, array{name: string, prestige: int}>, categories: list<string>, sections: list<string>}
     */
    public function catalog(?string $edition = null): array
    {
        $edition ??= $this->edition->current();

        return Cache::flexible(self::key(self::CATALOG_KEY, $edition), [self::TTL, self::TTL * 2], fn () => $this->buildCatalog($edition));
    }

    /**
     * Pick and cache the featured StoryLens item for 10 minutes so derived-store reads stay off the hot path.
     *
     * @param  array<string, array{name: string, prestige: int}>|null  $sources
     * @return ?array{id: string, title: string, publishers: list<string>, items: list<array{article_id: string, time: ?string, source: string, title: string}>}
     */
    public function storyLens(?array $sources = null): ?array
    {
        // Wrapped so "no story today" (null) is cached too; flexible() treats a bare null as a miss.
        return Cache::flexible(
            self::STORYLENS_KEY,
            [self::STORYLENS_TTL, self::STORYLENS_TTL * 2],
            fn () => ['story' => $this->pickStoryLens($sources ?? $this->catalog()['sources'])],
        )['story'];
    }

    /**
     * The non-user-specific part of the home page, computed once per minute and cached as plain
     * ids/scalars (no models): lead, ranked pools, category rows, morning strip, trending, StoryLens and counts.
     */
    public function shared(?string $edition = null): array
    {
        $edition ??= $this->edition->current();

        // flexible(): serve the stale copy for up to another minute while one request rebuilds (no stampede).
        return Cache::flexible(self::key(self::SHARED_KEY, $edition), [self::TTL, self::TTL * 2], function () use ($edition) {
            $catalog = $this->catalog($edition);

            // StoryLens follows Vietnamese stories only.
            $storyLens = $edition === Edition::VIET_NAM ? $this->storyLens($catalog['sources']) : null;

            return $this->buildShared($catalog, $storyLens);
        });
    }

    /**
     * Unconditionally rebuild all home page caches and mark them fresh for flexible().
     */
    public function warm(): void
    {
        $catalog = $this->buildCatalog(Edition::VIET_NAM);
        $this->putFlexible(self::CATALOG_KEY, $catalog, self::TTL * 2);

        // StoryLens reads the slower derived stores: refresh it only once its 10 minutes are up.
        $created = Cache::get('illuminate:cache:flexible:created:'.self::STORYLENS_KEY);
        $cached = Cache::get(self::STORYLENS_KEY);
        if (is_array($cached) && $created !== null && $created + self::STORYLENS_TTL > now()->getTimestamp()) {
            $storyLens = $cached['story'];
        } else {
            $storyLens = $this->pickStoryLens($catalog['sources']);
            $this->putFlexible(self::STORYLENS_KEY, ['story' => $storyLens], self::STORYLENS_TTL * 2);
        }

        $shared = $this->buildShared($catalog, $storyLens);
        $this->putFlexible(self::SHARED_KEY, $shared, self::TTL * 2);

        foreach (array_keys(Edition::LABELS) as $edition) {
            if ($edition === Edition::VIET_NAM) {
                continue;
            }

            $editionCatalog = $this->buildCatalog($edition);
            $this->putFlexible(self::key(self::CATALOG_KEY, $edition), $editionCatalog, self::TTL * 2);
            $this->putFlexible(self::key(self::SHARED_KEY, $edition), $this->buildShared($editionCatalog, null), self::TTL * 2);
        }
    }

    private function putFlexible(string $key, mixed $value, int $staleTtl): void
    {
        Cache::putMany([
            $key => $value,
            "illuminate:cache:flexible:created:{$key}" => now()->getTimestamp(),
        ], $staleTtl);
    }

    /**
     * @return array{sources: array<string, array{name: string, prestige: int}>, categories: list<string>, sections: list<string>}
     */
    private function buildCatalog(string $edition): array
    {
        $sources = Source::active()->ofEdition($edition)->get(['_id', 'name', 'prestige', 'category_id']);
        $categories = Category::active()->pluck('id')->map(fn ($id) => (string) $id)->all();
        $covered = $sources->pluck('category_id')->map(fn ($id) => (string) $id)->unique()->all();

        return [
            'sources' => $sources
                ->mapWithKeys(fn (Source $source) => [
                    (string) $source->getKey() => [
                        'name' => (string) ($source->name ?? ''),
                        'prestige' => (int) ($source->prestige ?? 3),
                    ],
                ])->all(),
            'categories' => $categories,
            // Sections offered in the nav. Non-Việt Nam editions list only those their papers cover,
            // so the nav never leads to an empty page; Việt Nam keeps every active section.
            'sections' => $edition === Edition::VIET_NAM
                ? $categories
                : array_values(array_intersect($categories, $covered)),
        ];
    }

    /**
     * @param  array{sources: array<string, array{name: string, prestige: int}>, categories: list<string>}  $catalog
     * @param  ?array{id: string, title: string, publishers: list<string>, items: list<array{article_id: string, time: ?string, source: string, title: string}>}  $storyLens
     */
    private function buildShared(array $catalog, ?array $storyLens): array
    {
        $sourceIds = array_keys($catalog['sources']);
        $active = fn () => Article::whereIn('source_id', $sourceIds)->whereIn('category_id', $catalog['categories']);

        $bmCounts = MongoCounts::group(Bookmark::class, 'article_id');
        $cmCounts = MongoCounts::group(Comment::class, 'article_id');
        $boostCounts = MongoCounts::group(Boost::class, 'article_id');

        $now = now();
        $rankedAll = $active()->whereNotNull('image_url')->get(['_id', 'category_id', 'source_id', 'published_at'])
            ->map(function ($article) use ($bmCounts, $cmCounts, $catalog, $now) {
                $hoursOld = max(0, ($now->timestamp - ($article->published_at?->timestamp ?? $now->timestamp)) / 3600);

                return [
                    'id' => (string) $article->getKey(),
                    'category_id' => (string) $article->category_id,
                    'source_id' => (string) $article->source_id,
                    'score' => (($bmCounts[$article->getKey()] ?? 0) * 5)
                        + (($cmCounts[$article->getKey()] ?? 0) * 2)
                        + (($catalog['sources'][$article->source_id]['prestige'] ?? 3) * 4)
                        - ($hoursOld * 0.5),
                ];
            })->sortByDesc('score')->values();

        // Favourite categories may be quiet ones missing from the global top: keep each category's best few too.
        $byCategory = $rankedAll->groupBy('category_id')->map(fn ($rows) => $rows->take(8)->values()->all())->all();
        $ranked = $rankedAll->take(150)->all();

        $latest = $active()->latest('published_at')->take(200)->get(['_id', 'category_id', 'source_id', 'published_at'])
            ->map(fn ($a) => [
                'id' => (string) $a->getKey(),
                'category_id' => (string) $a->category_id,
                'source_id' => (string) $a->source_id,
                'at' => $a->published_at?->timestamp ?? 0,
            ])->all();
        $latestIds = array_column($latest, 'id');

        $leadId = $ranked[0]['id'] ?? $latestIds[0] ?? null;

        $morning = $this->buildMorningPool($catalog['sources'], $latest, $leadId);
        $categoryRows = $this->buildCategoryRows($catalog['categories'], $byCategory, $latest, $leadId);

        $recent = $active()->where('published_at', '>=', now()->subHours(72))->get(['_id', 'published_at', 'source_id'])
            ->map(fn ($a) => [
                'id' => (string) $a->getKey(),
                'source_id' => (string) $a->source_id,
                'at' => $a->published_at?->timestamp ?? 0,
                'boosts' => (int) ($boostCounts[$a->getKey()] ?? 0),
            ]);

        $scores = $this->ranking->forHome();
        $trending = $recent->sortBy([
            fn ($a, $b) => ($scores[$b['id']] ?? 5 * $b['boosts']) <=> ($scores[$a['id']] ?? 5 * $a['boosts']),
            ['at', 'desc'],
        ])->take(5)->pluck('id')->all();

        if (count($trending) < 5) {
            // Trending is a plain ranking ("most read"), so it may repeat the lead story.
            $trending = array_merge($trending, array_slice(array_values(array_diff($latestIds, $trending)), 0, 5 - count($trending)));
        }

        // Publisher of every candidate id, so per-reader publisher preferences can
        // re-rank this shared list without another query (PublisherPreferences).
        $sourceOf = $rankedAll->pluck('source_id', 'id')->all()
            + array_column($latest, 'source_id', 'id')
            + $recent->pluck('source_id', 'id')->all();
        $candidates = array_unique(array_merge(
            array_column($ranked, 'id'),
            $trending,
            ...array_map(fn ($rows) => array_column($rows, 'id'), array_values($byCategory)),
            ...array_values($categoryRows),
            ...array_map(fn ($entry) => $entry['ids'], $morning),
        ));
        $publishers = [];
        foreach ($candidates as $id) {
            $name = $catalog['sources'][$sourceOf[$id] ?? '']['name'] ?? null;
            if ($name !== null) {
                $publishers[$id] = Source::publisherOf($name);
            }
        }

        return [
            'categories' => $catalog['categories'],
            'publishers' => $publishers,
            'lead' => $leadId,
            'ranked' => $ranked,
            'byCategory' => $byCategory,
            'categoryRows' => $categoryRows,
            'morning' => $morning,
            'trending' => $trending,
            'storyLens' => $storyLens,
            // Sparse (only articles with at least one interaction), so cheap to keep whole.
            'bookmarks' => $bmCounts->all(),
            'boosts' => $boostCounts->all(),
        ];
    }

    /**
     * Group active sources by normalised publisher name, rank by prestige then freshness,
     * and pick up to 2 freshest article IDs (excluding $leadId) for the top 5 publishers.
     *
     * @param  array<string, array{name: string, prestige: int}>  $sources
     * @param  list<array{id: string, category_id: string, source_id: string, at: int}>  $latest
     * @return list<array{publisher: string, ids: list<string>}>
     */
    private function buildMorningPool(array $sources, array $latest, ?string $leadId): array
    {
        $publishers = [];
        foreach ($sources as $meta) {
            $publisher = Source::publisherOf($meta['name']);
            if ($publisher === '') {
                continue;
            }
            $key = mb_strtolower($publisher);
            if (! isset($publishers[$key]) || $meta['prestige'] > $publishers[$key]['prestige']) {
                $publishers[$key]['publisher'] = $publisher;
                $publishers[$key]['prestige'] = $meta['prestige'];
            }
            $publishers[$key]['ids'] ??= [];
            $publishers[$key]['freshest'] ??= 0;
        }

        foreach ($latest as $row) {
            if ($row['id'] === $leadId) {
                continue;
            }
            $meta = $sources[$row['source_id']] ?? null;
            if ($meta === null) {
                continue;
            }
            $key = mb_strtolower(Source::publisherOf($meta['name']));
            if (! isset($publishers[$key]) || count($publishers[$key]['ids']) >= 2) {
                continue;
            }
            $publishers[$key]['ids'][] = $row['id'];
            if ($publishers[$key]['freshest'] === 0) {
                $publishers[$key]['freshest'] = $row['at'];
            }
        }

        $qualified = array_values(array_filter($publishers, fn (array $p) => $p['ids'] !== []));
        if (count($qualified) < 2) {
            return [];
        }

        usort($qualified, fn (array $a, array $b) => $b['prestige'] <=> $a['prestige']
            ?: $b['freshest'] <=> $a['freshest']);

        return array_map(
            fn (array $p) => ['publisher' => $p['publisher'], 'ids' => $p['ids']],
            array_slice($qualified, 0, 5),
        );
    }

    /**
     * Up to 8 candidate IDs per active category (top ranked imaged articles, backfilled from latest).
     *
     * @param  list<string>  $categoryIds
     * @param  array<string, list<array{id: string, category_id: string, score: float}>>  $byCategory
     * @param  list<array{id: string, category_id: string, source_id: string, at: int}>  $latest
     * @return array<string, list<string>>
     */
    private function buildCategoryRows(array $categoryIds, array $byCategory, array $latest, ?string $leadId): array
    {
        $latestByCategory = [];
        foreach ($latest as $row) {
            if ($row['id'] !== $leadId) {
                $latestByCategory[$row['category_id']][] = $row['id'];
            }
        }

        $rows = [];
        foreach ($categoryIds as $catId) {
            $ids = array_values(array_filter(
                array_column($byCategory[$catId] ?? [], 'id'),
                fn (string $id) => $id !== $leadId,
            ));

            if (count($ids) < 8 && ! empty($latestByCategory[$catId])) {
                foreach ($latestByCategory[$catId] as $id) {
                    if (! in_array($id, $ids, true)) {
                        $ids[] = $id;
                        if (count($ids) >= 8) {
                            break;
                        }
                    }
                }
            }

            $rows[$catId] = array_slice($ids, 0, 8);
        }

        return $rows;
    }

    /**
     * Pick the most recently updated Story covered by at least 2 distinct publishers.
     * Any StoryLens or derived-store outage returns null so the home page never breaks.
     *
     * @param  array<string, array{name: string, prestige: int}>  $sources
     * @return ?array{id: string, title: string, publishers: list<string>, items: list<array{article_id: string, time: ?string, source: string, title: string}>}
     */
    private function pickStoryLens(array $sources): ?array
    {
        try {
            // Most covered event of the last day first; older stories only fill in when there is none.
            $since = now()->subDay();
            $stories = Story::whereIn('edition', [null, Edition::VIET_NAM])
                ->orderByDesc('updated_at')->take(50)->get(['_id', 'title', 'source_count', 'article_count', 'updated_at'])
                ->sortByDesc(fn (Story $story) => $story->updated_at?->gte($since) ? [1, (int) $story->article_count] : [0, 0])
                ->take(5);

            foreach ($stories as $story) {
                try {
                    $read = $this->storyLens->readForPage((string) $story->getKey());
                } catch (Throwable) {
                    continue;
                }

                $evidence = $read['evidence'] ?? [];
                if (! is_array($evidence) || $evidence === []) {
                    continue;
                }

                $publishers = [];
                $evidenceById = [];
                foreach ($evidence as $row) {
                    $articleId = (string) ($row['id'] ?? '');
                    if ($articleId === '') {
                        continue;
                    }
                    $publisher = Source::publisherOf($this->extractEvidenceSourceName($row, $sources));
                    if ($publisher !== '' && ! in_array($publisher, $publishers, true)) {
                        $publishers[] = $publisher;
                    }
                    $evidenceById[$articleId] = [
                        'publisher' => $publisher,
                        'title' => (string) ($row['title'] ?? ''),
                        'published_at' => $row['published_at'] ?? null,
                    ];
                }

                if (count($publishers) < 2) {
                    continue;
                }

                $items = $this->buildStoryTimelineItems($read, $evidence, $evidenceById);
                if (count($items) < 2) {
                    continue;
                }

                return [
                    'id' => (string) ($read['story']['id'] ?? $story->getKey()),
                    'title' => (string) ($read['story']['title'] ?? $story->title ?? ''),
                    'publishers' => $publishers,
                    'items' => $items,
                ];
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, array{name: string, prestige: int}>  $sources
     */
    private function extractEvidenceSourceName(array $row, array $sources): string
    {
        return match (true) {
            is_string($row['source'] ?? null) => $row['source'],
            is_array($row['source'] ?? null) => (string) ($row['source']['name'] ?? $sources[$row['source']['uuid'] ?? '']['name'] ?? ''),
            is_string($row['source_name'] ?? null) => $row['source_name'],
            is_string($row['source_id'] ?? null) => (string) ($sources[$row['source_id']]['name'] ?? ''),
            default => '',
        };
    }

    /**
     * @param  array<string, mixed>  $read
     * @param  array<int, array<string, mixed>>  $evidence
     * @param  array<string, array{publisher: string, title: string, published_at: mixed}>  $evidenceById
     * @return list<array{article_id: string, time: ?string, source: string, title: string}>
     */
    private function buildStoryTimelineItems(array $read, array $evidence, array $evidenceById): array
    {
        $timelineSection = $read['sections']['timeline'] ?? null;
        $useTimeline = ($timelineSection['state'] ?? null) === 'ready' && ! empty($timelineSection['data']);

        $raw = [];
        if ($useTimeline) {
            foreach ($timelineSection['data'] as $row) {
                $articleId = (string) ($row['article_id'] ?? '');
                $meta = $evidenceById[$articleId] ?? null;
                $title = (string) ($row['article_title'] ?? $meta['title'] ?? '');
                if ($articleId === '' || $title === '') {
                    continue;
                }
                $raw[] = [
                    'article_id' => $articleId,
                    'source' => $meta['publisher'] ?? '',
                    'title' => $title,
                    // When the newspaper published it, not when the article joined the Story.
                    'at' => $this->parseVietnamTime($meta['published_at'] ?? $row['occurred_at'] ?? null),
                ];
            }
        } else {
            foreach ($evidence as $row) {
                $articleId = (string) ($row['id'] ?? '');
                $meta = $evidenceById[$articleId] ?? null;
                $title = (string) ($row['title'] ?? '');
                if ($articleId === '' || $title === '') {
                    continue;
                }
                $raw[] = [
                    'article_id' => $articleId,
                    'source' => $meta['publisher'] ?? '',
                    'title' => $title,
                    'at' => $this->parseVietnamTime($row['published_at'] ?? null),
                ];
            }
        }

        usort($raw, fn (array $a, array $b) => ($a['at']?->timestamp ?? 0) <=> ($b['at']?->timestamp ?? 0));
        $raw = array_slice($raw, -5);

        $latestDay = null;
        foreach (array_reverse($raw) as $entry) {
            if ($entry['at'] !== null) {
                $latestDay = $entry['at']->format('Y-m-d');
                break;
            }
        }

        return array_map(fn (array $entry) => [
            'article_id' => $entry['article_id'],
            'time' => $entry['at']?->format($entry['at']->format('Y-m-d') === $latestDay ? 'H:i' : 'd/m H:i'),
            'source' => $entry['source'],
            'title' => $entry['title'],
        ], $raw);
    }

    private function parseVietnamTime(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->timezone('Asia/Ho_Chi_Minh');
        } catch (Throwable) {
            return null;
        }
    }
}
