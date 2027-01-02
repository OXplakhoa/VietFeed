<?php

namespace App\Http\Controllers;

use App\Content\ArticleCounts;
use App\Content\Edition;
use App\Content\PublisherPreferences;
use App\Jobs\MeasureReadingTime;
use App\Models\Article;
use App\Models\ArticleText;
use App\Models\Category;
use App\Models\Source;
use App\Models\Story;
use App\Models\StudyItem;
use App\Models\StudyWord;
use App\Models\User;
use App\ReadingHistory\ReadingHistory;
use App\Search\OrderedArticles;
use App\Search\SearchEngine;
use App\Services\ReadingPassService;
use App\StoryLens\Brief\BriefEvidence;
use App\StoryLens\Brief\Briefs;
use App\Support\StudyText;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Throwable;

class ArticleController extends Controller
{
    public function index(Request $request)
    {
        $query = Article::with(['source', 'category'])
            ->whereIn('category_id', Category::active()->pluck('id'))
            ->whereIn('source_id', Source::active()->pluck('id'));

        // Only plain text filters: a list in the address would reach MongoDB as an operator.
        $filter = fn (string $key): ?string => is_string($value = $request->query($key)) && $value !== '' ? $value : null;

        if (($q = $filter('q')) !== null) {
            $query->where(function ($qb) use ($q) {
                $qb->where('title', 'LIKE', "%{$q}%")
                    ->orWhere('description', 'LIKE', "%{$q}%");
            });
        }

        if (($slug = $filter('category')) !== null) {
            $query->whereIn('category_id', Category::active()->where('slug', $slug)->pluck('id'));
        }

        if (($sourceId = $filter('source')) !== null) {
            $query->where('source_id', $sourceId);
        }

        $articles = $query->latest('published_at')->paginate(12)->withQueryString();
        ArticleCounts::attach($articles->getCollection());

        /** @var User|null $user */
        $user = Auth::user();

        $bookmarkedIds = $user
            ? $user->bookmarks()->pluck('article_id')->toArray()
            : [];

        $boostedIds = $user
            ? $user->boosts()->pluck('article_id')->toArray()
            : [];

        $categories = Category::active()->get();
        $sources = Source::active()->orderBy('name')->get();

        return view('articles.index', compact('articles', 'bookmarkedIds', 'boostedIds', 'categories', 'sources'));
    }

    public function show(string $slug, ReadingPassService $readingPass, SearchEngine $search, ReadingHistory $readingHistory)
    {
        // Gate 3: articles live on Mongo — withCount SQL subqueries can't join;
        // attach the same counts with native per-store queries.
        $article = Article::where('slug', $slug)
            ->with(['source', 'category'])
            ->whereIn('category_id', Category::active()->pluck('id'))
            ->whereIn('source_id', Source::active()->pluck('id'))
            ->firstOrFail();

        /** @var User|null $user */
        $user = Auth::user();

        $readingPassState = $readingPass->accessOrLock($article, $user);
        $canAccessArticle = $readingPassState['canAccess'];
        $readingPassAllowance = $readingPassState['allowance'];

        if ($user !== null && $user->reading_history_enabled !== false && $canAccessArticle) {
            $userId = (string) $user->id;
            $articleId = (string) $article->id;
            $readAt = now();
            app()->terminating(static function () use ($readingHistory, $userId, $articleId, $readAt): void {
                $readingHistory->recordOnce($userId, $articleId, $readAt);
            });
        }

        if ($canAccessArticle) {
            $article->load([
                'comments' => fn ($q) => $q->whereNull('parent_id')
                    ->visibleTo($user)
                    ->with(['user', 'replies' => fn ($r) => $r->visibleTo($user)->with('user')])
                    ->latest(),
            ]);
        } else {
            $article->setRelation('comments', collect());
        }

        $isBookmarked = $user
            ? $user->bookmarks()->where('article_id', $article->id)->exists()
            : false;

        $isBoosted = $user
            ? $user->boosts()->where('article_id', $article->id)->exists()
            : false;

        // Ranked related articles from the active search engine; falls back to the newest articles
        // of the same category when the engine is disabled, down, or returns nothing.
        $related = $this->rankedRelated($article, $search) ?? $this->categoryRelated($article);
        $publisherPrefs = PublisherPreferences::for($user);
        $related = $related->reject(fn (Article $r) => $publisherPrefs->level($r->source?->publisher) === PublisherPreferences::HIDDEN)->values();

        $story = null;
        $storySiblings = collect();
        try {
            $foundStory = Story::where('article_ids', (string) $article->id)
                ->orderByDesc('updated_at')
                ->first(['_id', 'title', 'article_ids', 'updated_at']);
            if ($foundStory !== null) {
                $siblingIds = collect((array) ($foundStory->article_ids ?? []))
                    ->map(fn ($id) => (string) $id)
                    ->reject(fn ($id) => $id === (string) $article->id)
                    ->unique()
                    ->values()
                    ->all();
                if (count($siblingIds) >= 2) {
                    $siblings = Article::with('source')
                        ->whereIn('_id', $siblingIds)
                        ->whereIn('category_id', Category::active()->pluck('id'))
                        ->whereIn('source_id', Source::active()->pluck('id'))
                        ->orderByDesc('published_at')
                        ->take(5)
                        ->get(['_id', 'title', 'slug', 'source_id', 'published_at'])
                        ->sortBy(fn (Article $a) => $a->published_at?->getTimestamp() ?? 0)
                        ->values();
                    if ($siblings->count() >= 2) {
                        $story = $foundStory;
                        $storySiblings = $siblings;
                    }
                }
            }
        } catch (Throwable) {
            $story = null;
            $storySiblings = collect();
        }

        ArticleCounts::attach(collect([$article])->concat($related));

        // Depth without copying the publisher's text: what other papers wrote, the cited
        // key points of the story, and who this paper is.
        $ownPublisher = $article->source?->publisher;
        $coverage = $canAccessArticle ? $this->coverage($ownPublisher, $storySiblings->concat($related), $publisherPrefs) : collect();
        $storyPoints = $canAccessArticle && $story !== null ? $this->storyPoints((string) $story->id) : [];
        $sourceBox = $canAccessArticle && $ownPublisher ? $this->sourceBox($ownPublisher, $user) : null;

        // Per-viewer sanction checks run once per request, never per rendered comment.
        $blockingSanction = $user?->blockingCommentSanction();
        $viewerCanComment = $user !== null && $blockingSanction === null;
        $viewerCanReport = $user?->canReport() ?? false;

        $articleText = null;
        if ($canAccessArticle) {
            $articleText = ArticleText::find((string) $article->id);

            if ($articleText === null) {
                try {
                    MeasureReadingTime::dispatch((string) $article->id);
                } catch (Throwable) {
                    // Best-effort lazy fill: never fail page rendering if the queue is unavailable.
                }
            }
        }

        $articleLang = match ($article->source?->edition) {
            Edition::NHAT_BAN => 'ja',
            Edition::QUOC_TE => 'en',
            default => 'vi',
        };

        $studyItem = null;
        $studyWords = collect();
        if ($user !== null && $canAccessArticle) {
            $userId = (string) $user->id;
            $studyItem = StudyItem::where('user_id', $userId)
                ->where('article_id', (string) $article->id)
                ->first();

            if ($studyItem === null) {
                $normalizedUrl = StudyText::normalizeUrl($article->original_url);
                if ($normalizedUrl !== null) {
                    $studyItem = StudyItem::where('user_id', $userId)
                        ->where('source_url', $normalizedUrl)
                        ->first();
                }
            }

            if ($studyItem !== null) {
                $studyWords = StudyWord::where('user_id', $userId)
                    ->where('item_id', (string) $studyItem->id)
                    ->orderByDesc('updated_at')
                    ->orderByDesc('created_at')
                    ->limit(50)
                    ->get();
            }
        }

        View::share('needsJaFonts', $studyItem?->lang === 'ja' || $articleLang === 'ja');

        return view('articles.show', compact('article', 'articleText', 'articleLang', 'isBookmarked', 'isBoosted', 'related', 'canAccessArticle', 'readingPassAllowance', 'viewerCanComment', 'viewerCanReport', 'studyItem', 'studyWords', 'blockingSanction', 'story', 'storySiblings', 'coverage', 'storyPoints', 'sourceBox'));
    }

    /** One recent article per other publisher (story siblings first, then BM25-related), at most 4. */
    private function coverage(?string $ownPublisher, Collection $candidates, PublisherPreferences $prefs): Collection
    {
        return $candidates
            ->filter(fn (Article $a) => ($a->source?->publisher ?? '') !== '' && $a->source->publisher !== $ownPublisher
                && $prefs->level($a->source->publisher) !== PublisherPreferences::HIDDEN)
            ->unique(fn (Article $a) => mb_strtolower($a->source->publisher))
            ->take(4)
            ->values();
    }

    /** Cited key points of the story (accepted brief or extractive), [] when unavailable. */
    private function storyPoints(string $storyId): array
    {
        try {
            $story = Story::find($storyId);
            if ($story === null) {
                return [];
            }
            $brief = app(Briefs::class)->present($story, BriefEvidence::read($story));

            return array_slice(array_values(array_filter(
                (array) ($brief['points'] ?? []),
                fn ($point) => is_array($point) && filled($point['text'] ?? null),
            )), 0, 4);
        } catch (Throwable) {
            return [];
        }
    }

    /** @return array{publisher: string, week_count: int, level: ?string} */
    private function sourceBox(string $publisher, ?User $user): array
    {
        $sourceIds = Source::active()->get(['_id', 'name'])
            ->filter(fn (Source $s) => $s->publisher === $publisher)
            ->map(fn (Source $s) => (string) $s->getKey())->values()->all();
        $weekCount = $sourceIds === [] ? 0 : Article::whereIn('source_id', $sourceIds)
            ->where('published_at', '>=', now()->subDays(7))->count();

        return ['publisher' => $publisher, 'week_count' => $weekCount, 'level' => PublisherPreferences::for($user)->level($publisher)];
    }

    private function rankedRelated(Article $article, SearchEngine $search): ?Collection
    {
        if (! $search->enabled()) {
            return null;
        }
        $response = $search->related($article, 15);
        if ($response === null) {
            return null;
        }
        $edition = $article->source?->edition;
        $editionTag = Edition::isValid($edition) ? $edition : Edition::VIET_NAM;
        $related = OrderedArticles::load(array_column($response['results'], 'doc_id'), $editionTag)
            ->reject(fn ($r) => $r->id === $article->id)
            ->take(10)
            ->values();

        return $related->isEmpty() ? null : $related;
    }

    /** The newest articles of the same edition, so a Japanese article never suggests Vietnamese or English papers. */
    private function categoryRelated(Article $article): Collection
    {
        $edition = $article->source?->edition;
        $sourceIds = Source::active()->ofEdition(Edition::isValid($edition) ? $edition : Edition::VIET_NAM)->pluck('id');

        $related = Article::with(['source', 'category'])
            ->whereIn('category_id', Category::active()->pluck('id'))
            ->whereIn('source_id', $sourceIds)
            ->where('category_id', $article->category_id)
            ->where('id', '!=', $article->id)
            ->latest('published_at')
            ->take(10)
            ->get();

        if ($related->count() < 10) {
            $related = $related->concat(
                Article::with(['source', 'category'])
                    ->whereIn('category_id', Category::active()->pluck('id'))
                    ->whereIn('source_id', $sourceIds)
                    ->where('id', '!=', $article->id)
                    ->whereNotIn('id', $related->pluck('id'))
                    ->latest('published_at')
                    ->take(10 - $related->count())
                    ->get()
            );
        }

        return $related;
    }
}
