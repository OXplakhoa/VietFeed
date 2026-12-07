<?php

namespace App\Http\Controllers;

use App\Content\ArticleCounts;
use App\Content\CategoryList;
use App\Interaction\Trending;
use App\Models\Article;
use App\Models\Bookmark;
use App\Models\Boost;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Source;
use App\Models\Story;
use App\Models\User;
use App\StoryLens\StoryLens;
use App\Support\MongoCounts;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Throwable;

class HomeController extends Controller
{
    private const CATALOG_KEY = 'home:v2:catalog';

    private const SHARED_KEY = 'home:v2:shared';

    private const TTL = 60;

    /**
     * Active source metadata and active category ids, cached briefly: every home/feed request needs them.
     *
     * @return array{sources: array<string, array{name: string, prestige: int}>, categories: list<string>}
     */
    private function catalog(): array
    {
        return Cache::flexible(self::CATALOG_KEY, [self::TTL, self::TTL * 2], fn () => [
            'sources' => Source::active()->get(['_id', 'name', 'prestige'])
                ->mapWithKeys(fn (Source $source) => [
                    (string) $source->getKey() => [
                        'name' => (string) ($source->name ?? ''),
                        'prestige' => (int) ($source->prestige ?? 3),
                    ],
                ])->all(),
            'categories' => Category::active()->pluck('id')->all(),
        ]);
    }

    /**
     * The non-user-specific part of the home page, computed once per minute and cached as plain
     * ids/scalars (no models): lead, ranked pools, category rows, morning strip, trending, StoryLens and counts.
     */
    private function shared(Trending $ranking, StoryLens $storyLens): array
    {
        // flexible(): serve the stale copy for up to another minute while one request rebuilds (no stampede).
        return Cache::flexible(self::SHARED_KEY, [self::TTL, self::TTL * 2], function () use ($ranking, $storyLens) {
            $catalog = $this->catalog();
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

            $recent = $active()->where('published_at', '>=', now()->subHours(72))->get(['_id', 'published_at'])
                ->map(fn ($a) => [
                    'id' => (string) $a->getKey(),
                    'at' => $a->published_at?->timestamp ?? 0,
                    'boosts' => (int) ($boostCounts[$a->getKey()] ?? 0),
                ]);

            $scores = $ranking->forHome();
            $trending = $recent->sortBy([
                fn ($a, $b) => ($scores[$b['id']] ?? 5 * $b['boosts']) <=> ($scores[$a['id']] ?? 5 * $a['boosts']),
                ['at', 'desc'],
            ])->take(5)->pluck('id')->all();

            if (count($trending) < 5) {
                // Trending is a plain ranking ("most read"), so it may repeat the lead story.
                $trending = array_merge($trending, array_slice(array_values(array_diff($latestIds, $trending)), 0, 5 - count($trending)));
            }

            return [
                'categories' => $catalog['categories'],
                'lead' => $leadId,
                'ranked' => $ranked,
                'byCategory' => $byCategory,
                'categoryRows' => $categoryRows,
                'morning' => $morning,
                'trending' => $trending,
                // StoryLens reads derived stores (slower, changes rarely): its own 10-minute cache.
                'storyLens' => Cache::flexible('home:v2:storylens', [600, 1200], fn () => $this->pickStoryLens($storyLens, $catalog['sources'])),
                // Sparse (only articles with at least one interaction), so cheap to keep whole.
                'bookmarks' => $bmCounts->all(),
                'boosts' => $boostCounts->all(),
            ];
        });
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
    private function pickStoryLens(StoryLens $storyLens, array $sources): ?array
    {
        try {
            $stories = Story::orderByDesc('updated_at')->take(5)->get(['_id', 'title', 'source_count', 'updated_at']);

            foreach ($stories as $story) {
                try {
                    $read = $storyLens->readForPage((string) $story->getKey());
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
                    'at' => $this->parseVietnamTime($row['occurred_at'] ?? null),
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

    public function index(Trending $ranking, StoryLens $storyLens)
    {
        $shared = $this->shared($ranking, $storyLens);
        // Trending keeps its own ranking; the lead and side column take the best stories not already in it,
        // so no story is printed twice on the page.
        $trendingIds = $shared['trending'];
        $leadId = collect($shared['ranked'])->pluck('id')
            ->first(fn ($id) => ! in_array($id, $trendingIds, true)) ?? $shared['lead'];
        $taken = fn ($id) => $id === $leadId || in_array($id, $trendingIds, true);

        /** @var User|null $user */
        $user = Auth::user();
        $userCatIds = $user
            ? array_values(array_intersect($user->favorite_category_ids ?? [], $shared['categories']))
            : [];

        if (! empty($userCatIds)) {
            $sideHeading = 'Dành cho bạn';
            $sideIds = collect($userCatIds)
                ->flatMap(fn ($id) => $shared['byCategory'][$id] ?? [])
                ->sortByDesc('score')
                ->pluck('id')
                ->reject($taken)
                ->unique()
                ->take(5)
                ->values()
                ->all();

            if (count($sideIds) < 5) {
                foreach ($shared['ranked'] as $row) {
                    if (! $taken($row['id']) && ! in_array($row['id'], $sideIds, true)) {
                        $sideIds[] = $row['id'];
                        if (count($sideIds) >= 5) {
                            break;
                        }
                    }
                }
            }
        } else {
            $sideHeading = 'Đáng chú ý';
            $sideIds = collect($shared['ranked'])
                ->pluck('id')
                ->reject($taken)
                ->take(5)
                ->values()
                ->all();
        }

        $usedIds = array_values(array_filter(array_merge($leadId ? [$leadId] : [], $sideIds, $trendingIds)));

        $morningPicks = [];
        foreach ($shared['morning'] as $entry) {
            $picked = null;
            foreach ($entry['ids'] as $candidateId) {
                if (! in_array($candidateId, $usedIds, true)) {
                    $picked = $candidateId;
                    break;
                }
            }
            $picked ??= $entry['ids'][0] ?? null;
            if ($picked !== null) {
                $morningPicks[] = ['publisher' => $entry['publisher'], 'id' => $picked];
                $usedIds[] = $picked;
            }
        }

        $usedIds = array_values(array_unique(array_merge($usedIds, $trendingIds)));

        $activeCategories = app(CategoryList::class)->active();
        if (! empty($userCatIds)) {
            $byId = $activeCategories->keyBy(fn (Category $c) => (string) $c->getKey());
            $favCats = collect($userCatIds)->map(fn ($id) => $byId[$id] ?? null)->filter();
            $restCats = $activeCategories->reject(fn (Category $c) => in_array((string) $c->getKey(), $userCatIds, true));
            $orderedCategories = $favCats->concat($restCats)->values();
        } else {
            $orderedCategories = $activeCategories->values();
        }

        $catRowIdMap = [];
        foreach ($orderedCategories as $category) {
            $catId = (string) $category->getKey();
            $pool = $shared['categoryRows'][$catId] ?? [];
            $picked = [];
            foreach ($pool as $id) {
                if (! in_array($id, $usedIds, true)) {
                    $picked[] = $id;
                    $usedIds[] = $id;
                    if (count($picked) >= 4) {
                        break;
                    }
                }
            }
            if (count($picked) < 4) {
                foreach ($pool as $id) {
                    if (! in_array($id, $picked, true)) {
                        $picked[] = $id;
                        if (count($picked) >= 4) {
                            break;
                        }
                    }
                }
            }
            $catRowIdMap[$catId] = $picked;
        }

        $storyLensItemIds = array_column($shared['storyLens']['items'] ?? [], 'article_id');
        $allUniqueIds = array_values(array_unique(array_filter(array_merge(
            $leadId ? [$leadId] : [],
            $sideIds,
            array_column($morningPicks, 'id'),
            $trendingIds,
            ...array_values($catRowIdMap),
            ...[$storyLensItemIds],
        ))));

        $models = $allUniqueIds === []
            ? collect()
            : Article::with(['source', 'category'])
                ->whereIn('_id', $allUniqueIds)
                ->get()
                ->keyBy(fn ($a) => (string) $a->getKey());

        foreach ($models as $article) {
            $article->bookmarks_count = (int) ($shared['bookmarks'][$article->getKey()] ?? 0);
        }

        $lead = $leadId ? ($models[$leadId] ?? null) : null;
        $sideArticles = collect($sideIds)->map(fn ($id) => $models[$id] ?? null)->filter()->values();
        $morningItems = collect($morningPicks)
            ->map(fn ($row) => ($article = $models[$row['id']] ?? null)
                ? ['publisher' => $row['publisher'], 'article' => $article]
                : null)
            ->filter()
            ->values();
        $trending = collect($trendingIds)->map(fn ($id) => $models[$id] ?? null)->filter()->values();

        $storyLensData = null;
        if ($shared['storyLens'] !== null) {
            $hydratedItems = [];
            foreach ($shared['storyLens']['items'] as $item) {
                $article = $models[$item['article_id']] ?? null;
                if ($article !== null) {
                    $hydratedItems[] = [
                        'article' => $article,
                        'time' => $item['time'],
                        'source' => $item['source'],
                        'title' => $item['title'],
                    ];
                }
            }
            if (count($hydratedItems) >= 2) {
                $storyLensData = [
                    'id' => $shared['storyLens']['id'],
                    'title' => $shared['storyLens']['title'],
                    'publishers' => $shared['storyLens']['publishers'],
                    'items' => $hydratedItems,
                ];
            }
        }

        $categoryRows = $orderedCategories->map(function (Category $category) use ($catRowIdMap, $models) {
            $articles = collect($catRowIdMap[(string) $category->getKey()] ?? [])
                ->map(fn ($id) => $models[$id] ?? null)
                ->filter()
                ->values();

            return $articles->isNotEmpty()
                ? ['category' => $category, 'articles' => $articles]
                : null;
        })->filter()->values();

        $bookmarkedIds = $user
            ? $user->bookmarks()->pluck('article_id')->map(fn ($id) => (string) $id)->values()->all()
            : [];
        $isPro = (bool) $user?->isPro();

        return view('home.index', [
            'lead' => $lead,
            'sideArticles' => $sideArticles,
            'sideHeading' => $sideHeading,
            'morningItems' => $morningItems,
            'storyLens' => $storyLensData,
            'trending' => $trending,
            'categoryRows' => $categoryRows,
            'bookmarkedIds' => $bookmarkedIds,
            'isPro' => $isPro,
        ]);
    }

    public function latest()
    {
        $catalog = $this->catalog();

        /** @var User|null $user */
        $user = Auth::user();
        $userCatIds = $user
            ? array_values(array_intersect($user->favorite_category_ids ?? [], $catalog['categories']))
            : [];
        $isPersonalized = ! empty($userCatIds);

        $query = Article::with(['source', 'category'])
            ->whereIn('source_id', array_keys($catalog['sources']))
            ->whereIn('category_id', $catalog['categories']);

        if ($isPersonalized) {
            $query->whereIn('category_id', $userCatIds);
        }

        $articles = $query->latest('published_at')->paginate(12);

        ArticleCounts::attach($articles->getCollection());

        $bookmarkedIds = $user
            ? $user->bookmarks()->pluck('article_id')->map(fn ($id) => (string) $id)->values()->all()
            : [];
        $boostedIds = $user
            ? $user->boosts()->pluck('article_id')->map(fn ($id) => (string) $id)->values()->all()
            : [];

        return view('home.latest', compact(
            'articles',
            'bookmarkedIds',
            'boostedIds',
            'isPersonalized',
        ));
    }

    public function loadMore(Request $request)
    {
        $page = max(1, (int) $request->get('page', 2));

        // Resolve Mongo configuration and attach MongoDB interaction counts per page.
        $catalog = $this->catalog();
        $query = Article::with(['source', 'category'])
            ->whereIn('category_id', $catalog['categories'])
            ->whereIn('source_id', array_keys($catalog['sources']));

        /** @var User|null $user */
        $user = Auth::user();
        $userCatIds = $user
            ? array_values(array_intersect($user->favorite_category_ids ?? [], $catalog['categories']))
            : [];

        // Favorites are embedded UUIDs; configuration is queried on MongoDB.
        if (! empty($userCatIds)) {
            $query->whereIn('category_id', $userCatIds);
        }

        $articles = $query->latest('published_at')->paginate(12, ['*'], 'page', $page);
        ArticleCounts::attach($articles->getCollection());

        $pageIds = $articles->getCollection()->map(fn ($a) => (string) $a->getKey())->all();
        $bookmarkedIds = $user && $pageIds !== []
            ? $user->bookmarks()->whereIn('article_id', $pageIds)->pluck('article_id')->map(fn ($id) => (string) $id)->all()
            : [];
        $boostedIds = $user && $pageIds !== []
            ? $user->boosts()->whereIn('article_id', $pageIds)->pluck('article_id')->map(fn ($id) => (string) $id)->all()
            : [];

        $html = '';
        foreach ($articles->items() as $article) {
            $id = (string) $article->getKey();
            $html .= '<div class="col-sm-6 col-lg-4 mb-4">'
                .Blade::render(
                    '<x-article-card :article="$article" :bookmarked="$bm" :boosted="$boosted" />',
                    [
                        'article' => $article,
                        'bm' => in_array($id, $bookmarkedIds, true),
                        'boosted' => in_array($id, $boostedIds, true),
                    ]
                )
                .'</div>';
        }

        return response()->json([
            'html' => $html,
            'hasMore' => $articles->hasMorePages(),
            'nextPage' => $page + 1,
        ]);
    }
}
