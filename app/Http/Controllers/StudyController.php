<?php

namespace App\Http\Controllers;

use App\Jobs\FetchStudyText;
use App\Models\Article;
use App\Models\ArticleText;
use App\Models\StudyClipping;
use App\Models\StudyItem;
use App\Models\StudyWord;
use App\Study\LookupCapExceededException;
use App\Study\LookupInvalidInputException;
use App\Study\LookupUnavailableException;
use App\Study\Newsstand;
use App\Study\StudyLookup;
use App\Support\StudyText;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use MongoDB\Driver\Exception\BulkWriteException;

class StudyController extends Controller
{
    /** The newsstand is for everyone; what a reader has kept shows below it once they sign in. */
    public function index(Request $request, Newsstand $newsstand): View
    {
        $papers = $newsstand->papers();
        $user = $request->user();
        if ($user === null) {
            return view('study.index', ['papers' => $papers, 'clippings' => null, 'words' => null, 'items' => null]);
        }

        $clippings = $this->pageOrLast(StudyClipping::where('user_id', (string) $user->id)
            ->orderByDesc('_id'), 12, 'mau');

        $items = $this->pageOrLast(StudyItem::with('article')
            ->where('user_id', (string) $user->id)
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at'), 20, 'page');

        $words = $this->pageOrLast(StudyWord::with('article')
            ->where('user_id', (string) $user->id)
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at'), 24, 'tu');

        return view('study.index', compact('papers', 'clippings', 'items', 'words'));
    }

    /** Public reader for a newsstand publisher explicitly enabled in config. */
    public function read(Request $request, Article $article, Newsstand $newsstand): View
    {
        $article->loadMissing(['source', 'category']);
        $paper = $newsstand->readablePaperFor($article->source);
        abort_if($paper === null, 404);

        $text = ArticleText::find((string) $article->id);
        abort_if($text === null || ! $text->isReady(), 404);

        $user = $request->user();
        if ($user === null) {
            redirect()->setIntendedUrl($request->url()); // signing in to keep a word comes back to this story
        }
        $kept = fn (string $model) => $user === null ? collect() : $model::where('user_id', (string) $user->id)
            ->where('article_id', (string) $article->id)->orderByDesc('_id')->limit(50)->get();
        $onStand = collect($newsstand->papers())->firstWhere('key', $paper['key']);

        return view('study.read', [
            'article' => $article,
            'paper' => $paper,
            'lang' => $paper['lang'],
            'text' => $text,
            'more' => array_values(array_filter($onStand['articles'] ?? [], fn (array $other): bool => $other['id'] !== (string) $article->id)),
            'clippings' => $kept(StudyClipping::class),
            'words' => $kept(StudyWord::class),
        ]);
    }

    /** Removing the only thing on the last page shows the page before it, not an empty list. */
    private function pageOrLast(Builder $query, int $perPage, string $name): LengthAwarePaginator
    {
        $page = (clone $query)->paginate($perPage, pageName: $name);

        return $page->isEmpty() && $page->currentPage() > 1
            ? $query->paginate($perPage, pageName: $name, page: $page->lastPage())
            : $page;
    }

    public function fromArticle(Request $request, Article $article): RedirectResponse
    {
        $userId = (string) $request->user()->id;
        $article->loadMissing('source');

        $sourceUrl = StudyText::normalizeUrl($article->original_url);
        $title = StudyText::cleanTitle($article->title, __('Bài học'));
        $edition = $article->source?->edition;
        $articleUrl = route('articles.show', $article->slug).'#hoc';

        $existing = StudyItem::where('user_id', $userId)
            ->where('article_id', (string) $article->id)
            ->first();

        if ($existing === null && $sourceUrl !== null) {
            $existing = StudyItem::where('user_id', $userId)
                ->where('source_url', $sourceUrl)
                ->first();
        }

        $articleText = ArticleText::find((string) $article->id);

        if ($articleText !== null && $articleText->isReady()) {
            if (
                $existing !== null
                && $existing->status === StudyItem::STATUS_READY
                && $existing->origin === StudyItem::ORIGIN_CAPTURE
            ) {
                if ($existing->article_id === null) {
                    $existing->update(['article_id' => (string) $article->id]);
                }

                return redirect()->to($articleUrl);
            }

            $paragraphs = StudyText::clean($articleText->paragraphs);
            if ($paragraphs !== []) {
                $lang = StudyText::detectLang(array_merge([$title], $paragraphs), $edition);

                if ($existing !== null) {
                    $existing->update([
                        'article_id' => (string) $article->id,
                        'title' => $title,
                        'lang' => $lang,
                        'paragraphs' => $paragraphs,
                        'origin' => StudyItem::ORIGIN_FETCH,
                        'status' => StudyItem::STATUS_READY,
                    ]);
                } else {
                    StudyItem::create([
                        'user_id' => $userId,
                        'article_id' => (string) $article->id,
                        'source_url' => $sourceUrl,
                        'title' => $title,
                        'lang' => $lang,
                        'paragraphs' => $paragraphs,
                        'origin' => StudyItem::ORIGIN_FETCH,
                        'status' => StudyItem::STATUS_READY,
                    ]);
                }

                return redirect()->to($articleUrl);
            }
        }

        if (StudyText::allowedFetchHost($sourceUrl) !== null) {
            if (
                $existing !== null
                && $existing->status === StudyItem::STATUS_READY
                && in_array($existing->origin, [StudyItem::ORIGIN_FETCH, StudyItem::ORIGIN_CAPTURE], true)
            ) {
                if ($existing->article_id === null) {
                    $existing->update(['article_id' => (string) $article->id]);
                }

                return redirect()->to($articleUrl);
            }

            $lang = StudyText::detectLang(trim($title.' '.($article->description ?? '')), $edition);

            if ($existing !== null) {
                $existing->update([
                    'article_id' => (string) $article->id,
                    'title' => $title,
                    'lang' => $lang,
                    'origin' => StudyItem::ORIGIN_FETCH,
                    'status' => StudyItem::STATUS_FETCHING,
                ]);
                $item = $existing;
            } else {
                $item = StudyItem::create([
                    'user_id' => $userId,
                    'article_id' => (string) $article->id,
                    'source_url' => $sourceUrl,
                    'title' => $title,
                    'lang' => $lang,
                    'paragraphs' => [],
                    'origin' => StudyItem::ORIGIN_FETCH,
                    'status' => StudyItem::STATUS_FETCHING,
                ]);
            }

            FetchStudyText::dispatch((string) $item->id);

            return redirect()->to($articleUrl);
        }

        if (
            $existing !== null
            && $existing->status === StudyItem::STATUS_READY
            && $existing->origin === StudyItem::ORIGIN_CAPTURE
        ) {
            if ($existing->article_id === null) {
                $existing->update(['article_id' => (string) $article->id]);
            }

            return redirect()->to($articleUrl);
        }

        $paragraphs = StudyText::clean((string) ($article->description ?? ''));
        if ($paragraphs === []) {
            $paragraphs = StudyText::clean($title);
        }

        $lang = StudyText::detectLang(array_merge([$title], $paragraphs), $edition);

        if ($existing !== null) {
            $existing->update([
                'article_id' => (string) $article->id,
                'title' => $title,
                'lang' => $lang,
                'paragraphs' => $paragraphs,
                'origin' => StudyItem::ORIGIN_PASTE,
                'status' => StudyItem::STATUS_READY,
            ]);
        } else {
            StudyItem::create([
                'user_id' => $userId,
                'article_id' => (string) $article->id,
                'source_url' => $sourceUrl,
                'title' => $title,
                'lang' => $lang,
                'paragraphs' => $paragraphs,
                'origin' => StudyItem::ORIGIN_PASTE,
                'status' => StudyItem::STATUS_READY,
            ]);
        }

        return redirect()->to($articleUrl);
    }

    public function paste(Request $request): View
    {
        return view('study.paste', [
            'prefillTitle' => (string) $request->query('title', ''),
            'prefillUrl' => (string) $request->query('url', ''),
        ]);
    }

    public function storePaste(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:500'],
            'source_url' => ['nullable', 'string', 'max:2048'],
            'text' => ['required', 'string', 'max:200000'],
        ]);

        $rawUrl = trim((string) ($validated['source_url'] ?? ''));
        $sourceUrl = $rawUrl === '' ? null : StudyText::normalizeUrl($rawUrl);
        if ($rawUrl !== '' && $sourceUrl === null) {
            return back()
                ->withInput()
                ->withErrors(['source_url' => __('Liên kết gốc phải bắt đầu bằng https://.')]);
        }

        $title = StudyText::cleanTitle($validated['title']);
        if ($title === '') {
            return back()
                ->withInput()
                ->withErrors(['title' => __('Vui lòng dán nội dung văn bản để học.')]);
        }

        $paragraphs = StudyText::clean($validated['text']);
        if ($paragraphs === []) {
            return back()
                ->withInput()
                ->withErrors(['text' => __('Vui lòng dán nội dung văn bản để học.')]);
        }

        $userId = (string) $request->user()->id;
        $lang = StudyText::detectLang(array_merge([$title], $paragraphs));

        $item = $sourceUrl !== null
            ? StudyItem::where('user_id', $userId)->where('source_url', $sourceUrl)->first()
            : null;

        if ($item !== null) {
            $item->update([
                'title' => $title,
                'lang' => $lang,
                'paragraphs' => $paragraphs,
                'origin' => StudyItem::ORIGIN_PASTE,
                'status' => StudyItem::STATUS_READY,
            ]);
        } else {
            $item = StudyItem::create([
                'user_id' => $userId,
                'article_id' => null,
                'source_url' => $sourceUrl,
                'title' => $title,
                'lang' => $lang,
                'paragraphs' => $paragraphs,
                'origin' => StudyItem::ORIGIN_PASTE,
                'status' => StudyItem::STATUS_READY,
            ]);
        }

        return redirect()->to($item->studyUrl());
    }

    public function capture(): View
    {
        return view('study.capture');
    }

    public function storeCapture(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:500'],
            'url' => ['nullable', 'string', 'max:2048'],
            'paragraphs' => ['required', 'array', 'min:1', 'max:500'],
            'paragraphs.*' => ['string', 'max:20000'],
        ]);

        // A non-https page still yields text worth studying; it just is not linked back.
        $sourceUrl = StudyText::normalizeUrl($validated['url'] ?? null);

        $title = StudyText::cleanTitle($validated['title'], __('Bài học'));
        $paragraphs = StudyText::clean($validated['paragraphs']);

        if ($paragraphs === []) {
            return response()->json([
                'message' => __('Không tìm thấy nội dung văn bản hợp lệ.'),
            ], 422);
        }

        $userId = (string) $request->user()->id;

        $item = $sourceUrl !== null
            ? StudyItem::where('user_id', $userId)->where('source_url', $sourceUrl)->first()
            : null;

        $article = $item?->article;
        if ($article === null && $sourceUrl !== null) {
            $article = Article::with('source')
                ->where('original_url', $sourceUrl)
                ->first();
        }
        $article?->loadMissing('source');

        $edition = $article?->source?->edition;
        $lang = StudyText::detectLang(array_merge([$title], $paragraphs), $edition);

        if ($item !== null) {
            $attributes = [
                'title' => $title,
                'lang' => $lang,
                'paragraphs' => $paragraphs,
                'origin' => StudyItem::ORIGIN_CAPTURE,
                'status' => StudyItem::STATUS_READY,
            ];
            if ($item->article_id === null && $article !== null) {
                $attributes['article_id'] = (string) $article->id;
            }
            $item->update($attributes);
        } else {
            $item = StudyItem::create([
                'user_id' => $userId,
                'article_id' => $article !== null ? (string) $article->id : null,
                'source_url' => $sourceUrl,
                'title' => $title,
                'lang' => $lang,
                'paragraphs' => $paragraphs,
                'origin' => StudyItem::ORIGIN_CAPTURE,
                'status' => StudyItem::STATUS_READY,
            ]);
        }

        return response()->json([
            'url' => $item->studyUrl($article),
        ]);
    }

    public function show(Request $request, StudyItem $item): View|JsonResponse|RedirectResponse
    {
        abort_unless((string) $item->user_id === (string) $request->user()->id, 404);

        if ($request->expectsJson()) {
            return response()->json([
                'status' => $item->status,
            ]);
        }

        if ($item->article_id !== null) {
            $article = $item->article;
            if ($article !== null && filled($article->slug)) {
                return redirect()->to(route('articles.show', $article->slug).'#hoc');
            }
        }

        $studyWords = StudyWord::where('user_id', (string) $request->user()->id)
            ->where('item_id', (string) $item->id)
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        return view('study.show', compact('item', 'studyWords'));
    }

    public function lookup(Request $request, StudyItem $item, StudyLookup $lookup): JsonResponse
    {
        abort_unless((string) $item->user_id === (string) $request->user()->id, 404);

        if ($item->status !== StudyItem::STATUS_READY || empty($item->paragraphs)) {
            return response()->json([
                'message' => __('Bài học chưa sẵn sàng để tra nghĩa.'),
            ], 422);
        }

        $maxChars = max(1, (int) config('study.lookup.max_sentence_chars', 400));
        $validated = $request->validate([
            'text' => ['required', 'string', 'max:'.$maxChars],
            'context' => ['nullable', 'string', 'max:600'],
        ]);

        try {
            $result = $lookup->lookup(
                $request->user(),
                $item,
                $validated['text'],
                (string) ($validated['context'] ?? ''),
            );
        } catch (LookupInvalidInputException) {
            return response()->json([
                'message' => __('Hãy chọn một từ hoặc đoạn ngắn hơn để tra.'),
            ], 422);
        } catch (LookupCapExceededException) {
            return response()->json([
                'message' => __('Hôm nay bạn đã tra khá nhiều, mai tra tiếp nhé.'),
            ], 429);
        } catch (LookupUnavailableException $e) {
            if ($e->getMessage() === 'same_language') {
                return response()->json([
                    'message' => __('Tra từ hiện chỉ có cho bài tiếng Anh và tiếng Nhật.'),
                ], 422);
            }

            return response()->json([
                'message' => __('Chưa tra được lúc này, thử lại sau ít phút.'),
            ], 503);
        }

        return response()->json($result);
    }

    public function saveWord(Request $request, StudyItem $item): JsonResponse
    {
        abort_unless((string) $item->user_id === (string) $request->user()->id, 404);

        $validated = $request->validate([
            'headword' => ['required', 'string', 'max:40'],
            'reading' => ['nullable', 'string', 'max:60'],
            'meaning' => ['nullable', 'string', 'max:200'],
            'sentence' => ['nullable', 'string', 'max:300'],
        ]);

        $headword = StudyLookup::normalizeText($validated['headword']);
        if ($headword === '') {
            return response()->json([
                'message' => __('Không tìm thấy từ hợp lệ để lưu.'),
            ], 422);
        }

        $reading = isset($validated['reading']) ? StudyLookup::normalizeText($validated['reading']) : '';
        $meaning = isset($validated['meaning']) ? StudyLookup::normalizeText($validated['meaning']) : '';
        $sentence = isset($validated['sentence']) ? StudyLookup::normalizeText($validated['sentence']) : '';

        $userId = (string) $request->user()->id;
        $lang = (string) ($item->lang ?: 'en');
        $attributes = [
            'item_id' => (string) $item->id,
            'article_id' => $item->article_id !== null ? (string) $item->article_id : null,
            'reading' => $reading !== '' ? $reading : null,
            'meaning' => $meaning !== '' ? $meaning : null,
            'sentence' => $sentence !== '' ? $sentence : null,
        ];

        $word = $this->upsertWord($userId, $lang, $headword, $attributes);

        return response()->json([
            'word' => [
                'id' => (string) $word->id,
                'headword' => $word->headword,
                'reading' => $word->reading,
                'meaning' => $word->meaning,
                'sentence' => $word->sentence,
                'lang' => $word->lang,
            ],
        ], 201);
    }

    public function destroy(Request $request, StudyItem $item): RedirectResponse
    {
        abort_unless((string) $item->user_id === (string) $request->user()->id, 404);

        $article = $item->article_id !== null ? $item->article : null;
        $item->delete();

        if ($article !== null && filled($article->slug)) {
            return redirect()
                ->route('articles.show', $article->slug)
                ->with('success', __('Đã xóa bài học.'));
        }

        return redirect()
            ->route('study.index')
            ->with('status', __('Đã xóa bài học.'));
    }

    /**
     * @param  array<string, ?string>  $attributes
     */
    private function upsertWord(string $userId, string $lang, string $headword, array $attributes): StudyWord
    {
        $word = StudyWord::where('user_id', $userId)
            ->where('lang', $lang)
            ->where('headword', $headword)
            ->first();

        if ($word !== null) {
            $word->update($attributes);

            return $word;
        }

        try {
            return StudyWord::create(array_merge([
                'user_id' => $userId,
                'lang' => $lang,
                'headword' => $headword,
            ], $attributes));
        } catch (BulkWriteException $e) {
            if ($e->getCode() !== 11000) {
                throw $e;
            }

            return $this->upsertWord($userId, $lang, $headword, $attributes);
        }
    }
}
