<?php

namespace App\Http\Controllers;

use App\Content\ArticleCounts;
use App\Content\Edition;
use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Models\User;
use App\Search\OrderedArticles;
use App\Search\SearchEngine;
use App\Search\TextNormalizer;
use App\Support\NewsImage;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class SearchController extends Controller
{
    private const PER_PAGE = 12;

    /** Ranked results requested from the engine; active source/category/edition filters are applied afterwards. */
    private const RANKED_POOL = 100;

    private const COMPARE_K = 10;

    private const LIVE_LIMIT = 6;

    public function index(Request $request, SearchEngine $engine, Edition $edition)
    {
        $q = self::text($request, 'q');
        $articles = collect();
        $currentEdition = $edition->current();
        $rankable = $engine->enabled() && ! TextNormalizer::hiraganaOnly($q);
        $rankers = array_map(fn (string $label): string => __($label), $engine->compareColumns());
        $requested = $rankable ? (self::text($request, 'ranker') ?: $engine->defaultRanker()) : 'like';
        $ranker = array_key_exists($requested, $rankers) ? $requested : ($rankable ? $engine->defaultRanker() : 'like');
        $compare = $rankable && $request->boolean('compare');
        $scores = [];
        $tookMs = null;
        $fallback = false;
        $columns = [];
        $highlight = preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (mb_strlen($q, 'UTF-8') >= 2) {
            if ($compare) {
                foreach (array_keys($rankers) as $method) {
                    $columns[$method] = $this->column($q, $method, $engine, $currentEdition);
                    $highlight = [...$highlight, ...$columns[$method]['terms']];
                }
                ArticleCounts::attach(collect($columns)->flatMap(fn ($c) => $c['articles']));
            } else {
                $started = microtime(true);
                $result = $ranker === 'like' ? null : $this->rankedArticles($q, $ranker, self::RANKED_POOL, $engine, $currentEdition);
                if ($ranker !== 'like' && $result === null) {
                    $fallback = true;
                    $ranker = 'like';
                }
                if ($result !== null) {
                    $scores = $result['scores'];
                    $highlight = [...$highlight, ...$result['terms']];
                    $combined = $this->topUpWithLike($result['articles'], $q, $currentEdition);
                    $page = LengthAwarePaginator::resolveCurrentPage();
                    $articles = new LengthAwarePaginator(
                        $combined->forPage($page, self::PER_PAGE)->values(),
                        $combined->count(),
                        self::PER_PAGE,
                        $page,
                        ['path' => $request->url(), 'query' => $request->query()],
                    );
                } else {
                    $articles = $this->likeQuery($q, $currentEdition)->paginate(self::PER_PAGE)->withQueryString();
                }
                $tookMs = round((microtime(true) - $started) * 1000, 1);
                ArticleCounts::attach($articles->getCollection());
            }
        }

        /** @var User|null $user */
        $user = Auth::user();

        $bookmarkedIds = $user
            ? $user->bookmarks()->pluck('article_id')->toArray()
            : [];

        $boostedIds = $user
            ? $user->boosts()->pluck('article_id')->toArray()
            : [];

        $rankedAvailable = $engine->enabled();

        return view('search.index', compact(
            'articles', 'q', 'bookmarkedIds', 'boostedIds', 'ranker', 'rankers', 'compare',
            'columns', 'scores', 'tookMs', 'fallback', 'rankedAvailable',
        ) + ['highlight' => array_values(array_unique($highlight))]);
    }

    public function liveSearch(Request $request, SearchEngine $engine, Edition $edition)
    {
        $q = self::text($request, 'q');

        if (mb_strlen($q, 'UTF-8') < 2) {
            return response()->json([]);
        }

        $currentEdition = $edition->current();
        $items = collect();
        $terms = preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        // Live dropdown always uses BM25 (never calls query embeddings on keystrokes), then fills with LIKE.
        if ($engine->enabled() && ! TextNormalizer::hiraganaOnly($q)) {
            $result = $engine->search($q, 'bm25', self::LIVE_LIMIT * 2, $currentEdition);
            if ($result !== null) {
                $items = OrderedArticles::load(array_column($result['results'], 'doc_id'), $currentEdition)->take(self::LIVE_LIMIT);
                $terms = [...$terms, ...$result['terms']];
            }
        }

        if ($items->count() < self::LIVE_LIMIT) {
            $items = $items->concat(Article::with('category')
                ->whereIn('category_id', Category::active()->pluck('id'))
                ->whereIn('source_id', Source::active()->ofEdition($currentEdition)->pluck('id'))
                ->whereNotIn('id', $items->pluck('id')->all())
                ->where('title', 'LIKE', "%{$q}%")
                ->latest('published_at')
                ->take(self::LIVE_LIMIT - $items->count())
                ->get(['id', 'title', 'slug', 'image_url', 'published_at', 'category_id']));
        }

        return response()->json($items->map(fn ($a) => [
            'title' => $a->title,
            'url' => route('articles.show', $a->slug),
            'image' => NewsImage::atLeast($a->image_url, 160),
            'category' => $a->category ? __($a->category->name) : null,
            'date' => $a->published_at?->diffForHumans(),
        ])->values())->header('X-Search-Terms', rawurlencode(json_encode(array_values(array_unique($terms)), JSON_UNESCAPED_UNICODE)));
    }

    /** An address can carry anything: a list (`q[]=`) is read as empty, and a very long text is cut. */
    private static function text(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? mb_substr(trim($value), 0, 200, 'UTF-8') : '';
    }

    private function topUpWithLike(Collection $rankedArticles, string $q, string $edition): Collection
    {
        $minThreshold = (int) config('search.like_topup_min', 10);
        if ($minThreshold <= 0 || $rankedArticles->count() >= $minThreshold) {
            return $rankedArticles;
        }

        $needed = self::RANKED_POOL - $rankedArticles->count();
        if ($needed <= 0) {
            return $rankedArticles;
        }

        $extra = $this->likeQuery($q, $edition)
            ->whereNotIn('id', $rankedArticles->pluck('id')->all())
            ->take($needed)
            ->get();

        return $rankedArticles->concat($extra)->values();
    }

    private function likeQuery(string $q, ?string $edition = null)
    {
        $sourceIds = Source::active()
            ->when($edition !== null && Edition::isValid($edition), fn ($s) => $s->ofEdition($edition))
            ->pluck('id');

        return Article::with(['source', 'category'])
            ->whereIn('category_id', Category::active()->pluck('id'))
            ->whereIn('source_id', $sourceIds)
            ->where(fn ($qb) => $qb
                ->where('title', 'LIKE', "%{$q}%")
                ->orWhere('description', 'LIKE', "%{$q}%")
            )
            ->latest('published_at');
    }

    /**
     * @return array{articles: Collection, scores: array<string, float>, terms: list<string>}|null
     */
    private function rankedArticles(string $q, string $ranker, int $k, SearchEngine $engine, string $edition): ?array
    {
        $response = $engine->search($q, $ranker, $k, $edition);
        if ($response === null) {
            return null;
        }
        $scores = collect($response['results'])->pluck('score', 'doc_id')->all();

        return [
            'articles' => OrderedArticles::load(array_keys($scores), $edition),
            'scores' => $scores,
            'terms' => $response['terms'] ?? [],
        ];
    }

    /** @return array{articles: Collection, scores: array<string, float>, terms: list<string>, took_ms: float, fallback: bool} */
    private function column(string $q, string $method, SearchEngine $engine, string $edition): array
    {
        $started = microtime(true);
        $result = $method === 'like' ? null : $this->rankedArticles($q, $method, self::COMPARE_K * 3, $engine, $edition);
        $articles = $result === null
            ? $this->likeQuery($q, $edition)->take(self::COMPARE_K)->get()
            : $result['articles']->take(self::COMPARE_K)->values();

        return [
            'articles' => $articles,
            'scores' => $result['scores'] ?? [],
            'terms' => $result['terms'] ?? [],
            'took_ms' => round((microtime(true) - $started) * 1000, 1),
            'fallback' => $method !== 'like' && $result === null,
        ];
    }
}
