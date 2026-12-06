<?php

namespace App\Http\Controllers;

use App\Content\ArticleCounts;
use App\Interaction\Trending;
use App\Models\Article;
use App\Models\Bookmark;
use App\Models\Boost;
use App\Models\Category;
use App\Models\Comment;
use App\Models\Source;
use App\Models\User;
use App\Support\MongoCounts;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Cache;

class HomeController extends Controller
{
    private const SHARED_KEY = 'home:v1:shared';

    private const TTL = 60;

    /**
     * Active source prestige and active category ids, cached briefly: every home/feed request needs them.
     *
     * @return array{sources: array<string, int>, categories: list<string>}
     */
    private function catalog(): array
    {
        return Cache::remember('home:v1:catalog', self::TTL, fn () => [
            'sources' => Source::active()->pluck('prestige', 'id')->all(),
            'categories' => Category::active()->pluck('id')->all(),
        ]);
    }

    /**
     * The non-user-specific part of the home page, computed once per minute and cached as plain
     * ids/numbers (no models): ranked candidates, breaking pool, community-boosted, trending and bookmark/boost counts.
     */
    private function shared(Trending $ranking): array
    {
        // flexible(): serve the stale copy for up to another minute while one request rebuilds (no stampede).
        return Cache::flexible(self::SHARED_KEY, [self::TTL, self::TTL * 2], function () use ($ranking) {
            $catalog = $this->catalog();
            $sourceIds = array_keys($catalog['sources']);
            $active = fn () => Article::whereIn('source_id', $sourceIds)->whereIn('category_id', $catalog['categories']);

            // Gate 3: articles live on Mongo — SQL score subqueries/joins can't run, so the
            // same formula (bookmarks×5 + comments×2 + prestige×4 − age_hours×0.5) is scored
            // in PHP over per-store counts. Only the top candidates are kept (ids + score).
            // ponytail: full candidate scan on a cache miss; pre-aggregated counters when volume demands it.
            $bmCounts = MongoCounts::group(Bookmark::class, 'article_id');
            // Gate 9.5: comments live on Mongo — one native $group per rebuild.
            $cmCounts = MongoCounts::group(Comment::class, 'article_id');
            $boostCounts = MongoCounts::group(Boost::class, 'article_id');
            $now = now();
            $ranked = $active()->whereNotNull('image_url')->get(['_id', 'category_id', 'source_id', 'published_at'])
                ->map(function ($article) use ($bmCounts, $cmCounts, $catalog, $now) {
                    $hoursOld = max(0, ($now->timestamp - ($article->published_at?->timestamp ?? $now->timestamp)) / 3600);

                    return [
                        'id' => $article->getKey(),
                        'category_id' => $article->category_id,
                        'score' => (($bmCounts[$article->getKey()] ?? 0) * 5)
                            + (($cmCounts[$article->getKey()] ?? 0) * 2)
                            + (($catalog['sources'][$article->source_id] ?? 3) * 4)
                            - ($hoursOld * 0.5),
                    ];
                })->sortByDesc('score')->values();
            // Favourite categories may be quiet ones missing from the global top: keep each category's best few too.
            $byCategory = $ranked->groupBy('category_id')->map(fn ($rows) => $rows->take(6)->values()->all())->all();
            $ranked = $ranked->take(150)->all();

            // Latest articles: pool for the diverse breaking list and every "fill with latest" fallback.
            $latest = $active()->latest('published_at')->take(50)->get(['_id', 'category_id'])
                ->map(fn ($a) => ['id' => $a->getKey(), 'category_id' => $a->category_id])->all();
            $latestIds = array_column($latest, 'id');

            $recent = $active()->where('published_at', '>=', now()->subHours(72))->get(['_id', 'published_at'])
                ->map(fn ($a) => ['id' => $a->getKey(), 'at' => $a->published_at?->timestamp ?? 0, 'boosts' => (int) ($boostCounts[$a->getKey()] ?? 0)]);

            $community = $recent->sortBy([['boosts', 'desc'], ['at', 'desc']])->take(6)->pluck('id')->all();
            if (count($community) < 6) {
                $community = array_merge($community, array_slice(array_values(array_diff($latestIds, $community)), 0, 6 - count($community)));
            }

            $scores = $ranking->forHome();
            $trending = $recent->sortBy([
                fn ($a, $b) => ($scores[$b['id']] ?? 5 * $b['boosts']) <=> ($scores[$a['id']] ?? 5 * $a['boosts']),
                ['at', 'desc'],
            ])->take(5)->pluck('id')->all();
            if (count($trending) < 5) {
                $trending = array_merge($trending, array_slice(array_values(array_diff($latestIds, $trending)), 0, 5 - count($trending)));
            }

            return [
                'categories' => $catalog['categories'],
                'ranked' => $ranked,
                'byCategory' => $byCategory,
                'latest' => $latest,
                'community' => $community,
                'trending' => $trending,
                // Sparse (only articles with at least one interaction), so cheap to keep whole: cards of every feed page read it.
                'bookmarks' => $bmCounts->all(),
                'boosts' => $boostCounts->all(),
            ];
        });
    }

    public function index(Trending $ranking)
    {
        $shared = $this->shared($ranking);
        $ranked = collect($shared['ranked']);

        // Featured: most sensational across ALL categories
        $featuredId = $ranked->first()['id'] ?? null;

        /** @var User|null $user */
        $user = Auth::user();

        // Small cards: personalized to user's favorite categories (embedded ids).
        $userCatIds = $user
            ? array_values(array_intersect($user->favorite_category_ids ?? [], $shared['categories']))
            : [];

        $heroPool = empty($userCatIds)
            ? $ranked
            : collect($userCatIds)->flatMap(fn ($id) => $shared['byCategory'][$id] ?? [])->sortByDesc('score')->values();
        $heroIds = $heroPool
            ->reject(fn ($row) => $row['id'] === $featuredId)
            ->take(5)->pluck('id')->values()->all();

        // Breaking: featured first, then the latest article of each not-yet-used category, then plain latest.
        $breakingIds = $featuredId ? [$featuredId] : [];
        $usedCategories = $featuredId ? [$ranked->first()['category_id']] : [];
        foreach ($shared['latest'] as $row) {
            if (count($breakingIds) >= 5) {
                break;
            }
            if (in_array($row['id'], $heroIds, true) || in_array($row['id'], $breakingIds, true)
                || in_array($row['category_id'], $usedCategories, true)) {
                continue;
            }
            $usedCategories[] = $row['category_id'];
            $breakingIds[] = $row['id'];
        }
        foreach ($shared['latest'] as $row) {
            if (count($breakingIds) >= 5) {
                break;
            }
            if (! in_array($row['id'], $heroIds, true) && ! in_array($row['id'], $breakingIds, true)) {
                $breakingIds[] = $row['id'];
            }
        }

        // One query rehydrates every shared card; cached order is restored below.
        $models = Article::with(['source', 'category'])
            ->whereIn('_id', array_values(array_unique(array_merge(
                $featuredId ? [$featuredId] : [], $heroIds, $breakingIds, $shared['community'], $shared['trending']
            ))))->get()->keyBy(fn ($a) => $a->getKey());
        $pick = fn (array $ids) => collect($ids)->map(fn ($id) => $models[$id] ?? null)->filter()->values();

        $featured = $featuredId ? ($models[$featuredId] ?? null) : null;
        $heroArticles = $pick($heroIds);
        $breakingArticles = $pick($breakingIds);
        $communityBoosted = $pick($shared['community']);
        $trending = $pick($shared['trending']);

        // Main feed; counts for all cards are attached below.
        $query = Article::with(['source', 'category'])
            ->whereIn('source_id', array_keys($this->catalog()['sources']))
            ->whereIn('category_id', $shared['categories']);

        if (! empty($userCatIds)) {
            $query->whereIn('category_id', $userCatIds);
        }

        $articles = $query->whereNotIn('_id', array_merge($featuredId ? [$featuredId] : [], $heroIds))
            ->latest('published_at')
            ->paginate(12);

        $bookmarkedIds = $user
            ? $user->bookmarks()->pluck('article_id')->toArray()
            : [];

        $boostedIds = $user
            ? $user->boosts()->pluck('article_id')->toArray()
            : [];

        // Counts for every card come from the cache (up to 60 s old).
        $sensational = $ranked->pluck('score', 'id');
        foreach (collect([$featured])->filter()->concat($heroArticles)->concat($breakingArticles)
            ->concat($communityBoosted)->concat($trending) as $article) {
            $article->boosts_count = (int) ($shared['boosts'][$article->getKey()] ?? 0);
            $article->bookmarks_count = (int) ($shared['bookmarks'][$article->getKey()] ?? 0);
            if (isset($sensational[$article->getKey()])) {
                $article->sensational_score = $sensational[$article->getKey()];
            }
        }
        foreach ($articles as $article) {
            $article->boosts_count = (int) ($shared['boosts'][$article->getKey()] ?? 0);
            $article->bookmarks_count = (int) ($shared['bookmarks'][$article->getKey()] ?? 0);
        }
        $categories = Category::active()->get();

        return view('home.index', compact(
            'featured', 'heroArticles', 'breakingArticles', 'communityBoosted', 'articles', 'trending', 'bookmarkedIds', 'boostedIds', 'categories'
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

        // Favorites are embedded UUIDs; configuration is queried on MongoDB.
        if ($user && ! empty($user->favorite_category_ids)) {
            $query->whereIn('category_id', array_values(array_intersect($user->favorite_category_ids, $catalog['categories'])));
        }

        $articles = $query->latest('published_at')->paginate(12, ['*'], 'page', $page);
        ArticleCounts::attach($articles->getCollection());

        $html = '';
        foreach ($articles->items() as $article) {
            $html .= '<div class="col-sm-6 col-lg-4 mb-4">'
                .Blade::render(
                    '<x-article-card :article="$article" :bookmarked="$bm" :boosted="$boosted" />',
                    ['article' => $article, 'bm' => false, 'boosted' => false]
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
