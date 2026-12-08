<?php

namespace App\Http\Controllers;

use App\Content\ArticleCounts;
use App\Content\CategoryList;
use App\Content\HomeEdition;
use App\Content\LeadCompanions;
use App\Content\PublisherPreferences;
use App\Models\Article;
use App\Models\Category;
use App\Models\User;
use App\ReadingHistory\ReadingHistory;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;
use Throwable;

class HomeController extends Controller
{
    public function __construct(private HomeEdition $edition) {}

    public function index(ReadingHistory $readingHistory)
    {
        /** @var User|null $user */
        $user = Auth::user();
        // The reader's own papers: boosted, hidden ones dropped (shared cache stays shared).
        $publisherPrefs = PublisherPreferences::for($user);
        $shared = $publisherPrefs->apply($this->edition->shared());
        // Trending keeps its own ranking; the lead and side column take the best stories not already in it,
        // so no story is printed twice on the page.
        $trendingIds = $shared['trending'];
        $leadId = collect($shared['ranked'])->pluck('id')
            ->first(fn ($id) => ! in_array($id, $trendingIds, true)) ?? $shared['lead'];
        $taken = fn ($id) => $id === $leadId || in_array($id, $trendingIds, true);

        $favoriteCatIds = $user
            ? array_values(array_intersect($user->favorite_category_ids ?? [], $shared['categories']))
            : [];

        $historySignal = ($user && $user->readingHistoryEnabled())
            ? $this->readingSignal($readingHistory, (string) $user->id)
            : ['read_ids' => [], 'category_ids' => []];

        $userCatIds = $favoriteCatIds;
        if ($user && $user->readingHistoryEnabled() && count($favoriteCatIds) < 3) {
            $historyCatIds = array_values(array_intersect($historySignal['category_ids'], $shared['categories']));
            $userCatIds = array_values(array_unique(array_merge($favoriteCatIds, $historyCatIds)));
        }

        $alreadyRead = array_flip($historySignal['read_ids']);
        $skipForSide = fn ($id) => $taken($id) || isset($alreadyRead[$id]);

        if (! empty($userCatIds)) {
            $sideHeading = __('Dành cho bạn');
            $sideIds = collect($userCatIds)
                ->flatMap(fn ($id) => $shared['byCategory'][$id] ?? [])
                ->sortByDesc('score')
                ->pluck('id')
                ->reject($skipForSide)
                ->unique()
                ->take(5)
                ->values()
                ->all();

            if (count($sideIds) < 5) {
                foreach ($shared['ranked'] as $row) {
                    if (! $skipForSide($row['id']) && ! in_array($row['id'], $sideIds, true)) {
                        $sideIds[] = $row['id'];
                        if (count($sideIds) >= 5) {
                            break;
                        }
                    }
                }
            }
        } else {
            $sideHeading = __('Đáng chú ý');
            $sideIds = collect($shared['ranked'])
                ->pluck('id')
                ->reject($skipForSide)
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

        // Up to 6 per row: the major (mosaic) variant shows 1 lead + 5 side items; the others take 4.
        $catRowIdMap = [];
        foreach ($orderedCategories as $category) {
            $catId = (string) $category->getKey();
            $pool = $shared['categoryRows'][$catId] ?? [];
            $picked = [];
            foreach ($pool as $id) {
                if (! in_array($id, $usedIds, true)) {
                    $picked[] = $id;
                    $usedIds[] = $id;
                    if (count($picked) >= 6) {
                        break;
                    }
                }
            }
            if (count($picked) < 6) {
                foreach ($pool as $id) {
                    if (! in_array($id, $picked, true)) {
                        $picked[] = $id;
                        if (count($picked) >= 6) {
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

        $leadCompanionsData = $lead
            ? app(LeadCompanions::class)->forWithLabel($lead, $usedIds)
            : ['items' => collect(), 'label' => __(LeadCompanions::LABEL_STORY)];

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
            'leadCompanions' => $leadCompanionsData['items']->reject(
                fn ($article) => $publisherPrefs->level($article->source?->publisher) === PublisherPreferences::HIDDEN,
            )->values(),
            'leadCompanionsLabel' => $leadCompanionsData['label'],
        ]);
    }

    /**
     * @return array{read_ids: list<string>, category_ids: list<string>}
     */
    private function readingSignal(ReadingHistory $readingHistory, string $userId): array
    {
        try {
            return Cache::remember(
                ReadingHistory::signalCacheKey($userId),
                ReadingHistory::SIGNAL_CACHE_TTL,
                function () use ($readingHistory, $userId): array {
                    $recentReads = $readingHistory->recentReads($userId, 50);
                    $readIds = $recentReads->pluck('article_id')->values()->all();

                    $cutoff = CarbonImmutable::now('UTC')->subDays(30);
                    $recent30Ids = $recentReads
                        ->filter(fn (array $row) => $row['read_at']->gte($cutoff))
                        ->pluck('article_id')
                        ->values()
                        ->all();

                    $categoryCounts = [];
                    if ($recent30Ids !== []) {
                        $articles = Article::whereIn('_id', $recent30Ids)->get(['_id', 'category_id']);
                        foreach ($articles as $article) {
                            $catId = (string) ($article->category_id ?? '');
                            if ($catId !== '') {
                                $categoryCounts[$catId] = ($categoryCounts[$catId] ?? 0) + 1;
                            }
                        }
                        arsort($categoryCounts);
                    }

                    return [
                        'read_ids' => $readIds,
                        'category_ids' => array_values(array_map('strval', array_keys($categoryCounts))),
                    ];
                },
            );
        } catch (Throwable) {
            return ['read_ids' => [], 'category_ids' => []];
        }
    }

    public function latest()
    {
        $catalog = $this->edition->catalog();

        /** @var User|null $user */
        $user = Auth::user();
        $userCatIds = $user
            ? array_values(array_intersect($user->favorite_category_ids ?? [], $catalog['categories']))
            : [];
        $isPersonalized = ! empty($userCatIds);
        $publisherPrefs = PublisherPreferences::for($user);
        $hasFavoritePublishers = $publisherPrefs->hasFavorites();
        $onlyMine = $hasFavoritePublishers && request()->boolean('mine');

        $query = Article::with(['source', 'category'])
            ->whereIn('source_id', $this->latestSourceIds($catalog['sources'], $publisherPrefs, $onlyMine))
            ->whereIn('category_id', $catalog['categories']);

        if ($isPersonalized) {
            $query->whereIn('category_id', $userCatIds);
        }

        $articles = $query->latest('published_at')->paginate(12)->withQueryString();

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
            'hasFavoritePublishers',
            'onlyMine',
        ));
    }

    public function loadMore(Request $request)
    {
        $page = max(1, (int) $request->get('page', 2));

        // Resolve Mongo configuration and attach MongoDB interaction counts per page.
        $catalog = $this->edition->catalog();
        /** @var User|null $user */
        $user = Auth::user();
        $publisherPrefs = PublisherPreferences::for($user);
        $query = Article::with(['source', 'category'])
            ->whereIn('category_id', $catalog['categories'])
            ->whereIn('source_id', $this->latestSourceIds($catalog['sources'], $publisherPrefs, $publisherPrefs->hasFavorites() && $request->boolean('mine')));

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

    /**
     * Sources for Tin mới nhất: the edition's papers minus the ones the reader hid,
     * or only their primary/extra papers when they ask for "Nguồn của tôi".
     *
     * @return list<string>
     */
    private function latestSourceIds(array $sources, PublisherPreferences $prefs, bool $onlyMine): array
    {
        if ($onlyMine) {
            return $prefs->sourceIds($sources, [PublisherPreferences::PRIMARY, PublisherPreferences::EXTRA]);
        }

        return array_values(array_diff(array_map('strval', array_keys($sources)), $prefs->sourceIds($sources, [PublisherPreferences::HIDDEN])));
    }
}
