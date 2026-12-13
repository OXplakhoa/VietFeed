<?php

namespace App\Http\Controllers;

use App\Content\ArticleCounts;
use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Models\User;
use App\Search\OrderedArticles;
use App\Search\RankedSearchClient;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

class SearchController extends Controller
{
    public const RANKERS = ['like' => 'Cũ (LIKE)', 'tfidf' => 'TF-IDF', 'bm25' => 'BM25'];

    private const PER_PAGE = 12;

    /** Ranked results requested from the service; active source/category filters are applied afterwards. */
    private const RANKED_POOL = 100;

    private const COMPARE_K = 10;

    private const LIVE_LIMIT = 6;

    public function index(Request $request, RankedSearchClient $ranked)
    {
        $q = trim($request->get('q', ''));
        $articles = collect();
        // Feature flag off: the page behaves exactly like the old LIKE search.
        // Japanese is indexed as kanji/katakana bigrams; hiragana is not indexed, so a
        // query written only in hiragana (and nothing else) stays on LIKE.
        $rankable = $ranked->enabled() && ! self::hiraganaOnly($q);
        $requested = $rankable ? $request->get('ranker', 'bm25') : 'like';
        $ranker = array_key_exists($requested, self::RANKERS) ? $requested : 'like';
        $compare = $rankable && $request->boolean('compare');
        $scores = [];
        $tookMs = null;
        $fallback = false;
        $columns = [];
        // Words to highlight in results: the query itself, plus what the index matched.
        $highlight = preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if (strlen($q) >= 2) {
            if ($compare) {
                foreach (array_keys(self::RANKERS) as $method) {
                    $columns[$method] = $this->column($q, $method, $ranked);
                    $highlight = [...$highlight, ...$columns[$method]['terms']];
                }
                ArticleCounts::attach(collect($columns)->flatMap(fn ($c) => $c['articles']));
            } else {
                $started = microtime(true);
                $result = $ranker === 'like' ? null : $this->rankedArticles($q, $ranker, self::RANKED_POOL, $ranked);
                if ($ranker !== 'like' && $result === null) {
                    $fallback = true;          // service off/down/slow: keep the page working with LIKE
                    $ranker = 'like';
                }
                if ($result !== null) {
                    $scores = $result['scores'];
                    $highlight = [...$highlight, ...$result['terms']];
                    $page = LengthAwarePaginator::resolveCurrentPage();
                    $articles = new LengthAwarePaginator(
                        $result['articles']->forPage($page, self::PER_PAGE)->values(),
                        $result['articles']->count(), self::PER_PAGE, $page,
                        ['path' => $request->url(), 'query' => $request->query()],
                    );
                } else {
                    $articles = $this->likeQuery($q)->paginate(self::PER_PAGE)->withQueryString();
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

        $rankers = array_map(fn (string $label): string => __($label), self::RANKERS);
        $rankedAvailable = $ranked->enabled();

        return view('search.index', compact(
            'articles', 'q', 'bookmarkedIds', 'boostedIds', 'ranker', 'rankers', 'compare',
            'columns', 'scores', 'tookMs', 'fallback', 'rankedAvailable',
        ) + ['highlight' => array_values(array_unique($highlight))]);
    }

    public function liveSearch(Request $request, RankedSearchClient $ranked)
    {
        $q = trim($request->get('q', ''));

        if (strlen($q) < 2) {
            return response()->json([]);
        }

        // Ranked first (unaccented "gia vang" finds "Giá vàng"), then LIKE on titles fills
        // the rest, which also covers a word that is still being typed.
        $items = collect();
        $terms = preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($ranked->enabled() && ! self::hiraganaOnly($q)) {
            $result = $ranked->search($q, 'bm25', self::LIVE_LIMIT * 2);
            if ($result !== null) {
                $items = OrderedArticles::load(array_column($result['results'], 'doc_id'))->take(self::LIVE_LIMIT);
                $terms = [...$terms, ...$result['terms']];
            }
        }
        if ($items->count() < self::LIVE_LIMIT) {
            $items = $items->concat(Article::with('category')
                ->whereIn('category_id', Category::active()->pluck('id'))
                ->whereIn('source_id', Source::active()->pluck('id'))
                ->whereNotIn('id', $items->pluck('id')->all())
                ->where('title', 'LIKE', "%{$q}%")
                ->latest('published_at')
                ->take(self::LIVE_LIMIT - $items->count())
                ->get(['id', 'title', 'slug', 'image_url', 'published_at', 'category_id']));
        }

        return response()->json($items->map(fn ($a) => [
            'title' => $a->title,
            'url' => route('articles.show', $a->slug),
            'image' => $a->image_url,
            'category' => $a->category ? __($a->category->name) : null,
            'date' => $a->published_at?->diffForHumans(),
        ])->values())->header('X-Search-Terms', rawurlencode(json_encode(array_values(array_unique($terms)), JSON_UNESCAPED_UNICODE)));
    }

    /** Hiragana is not indexed (Japanese is indexed as kanji/katakana bigrams). */
    private static function hiraganaOnly(string $q): bool
    {
        return preg_match('/\p{Hiragana}/u', $q) && ! preg_match('/[^\p{Hiragana}\s\p{P}ー]/u', $q);
    }

    /** The original search: LIKE on title/description, newest first, active sources and categories only. */
    private function likeQuery(string $q)
    {
        return Article::with(['source', 'category'])
            ->whereIn('category_id', Category::active()->pluck('id'))
            ->whereIn('source_id', Source::active()->pluck('id'))
            ->where(fn ($qb) => $qb
                ->where('title', 'LIKE', "%{$q}%")
                ->orWhere('description', 'LIKE', "%{$q}%")
            )
            ->latest('published_at');
    }

    /**
     * Ranked ids from the service, loaded from Mongo in service order, active sources/categories only.
     *
     * @return array{articles: Collection, scores: array<string, float>, terms: list<string>}|null null when the service is unavailable
     */
    private function rankedArticles(string $q, string $ranker, int $k, RankedSearchClient $ranked): ?array
    {
        $response = $ranked->search($q, $ranker, $k);
        if ($response === null) {
            return null;
        }
        $scores = collect($response['results'])->pluck('score', 'doc_id')->all();

        return ['articles' => OrderedArticles::load(array_keys($scores)), 'scores' => $scores, 'terms' => $response['terms'] ?? []];
    }

    /** @return array{articles: Collection, scores: array<string, float>, took_ms: float, fallback: bool} */
    private function column(string $q, string $method, RankedSearchClient $ranked): array
    {
        $started = microtime(true);
        $result = $method === 'like' ? null : $this->rankedArticles($q, $method, self::COMPARE_K * 3, $ranked);
        $articles = $result === null
            ? $this->likeQuery($q)->take(self::COMPARE_K)->get()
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
