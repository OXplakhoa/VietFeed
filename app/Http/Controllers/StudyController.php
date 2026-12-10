<?php

namespace App\Http\Controllers;

use App\Jobs\FetchStudyText;
use App\Models\Article;
use App\Models\StudyItem;
use App\Support\StudyText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudyController extends Controller
{
    public function index(Request $request): View
    {
        $items = StudyItem::where('user_id', (string) $request->user()->id)
            ->orderByDesc('updated_at')
            ->orderByDesc('created_at')
            ->paginate(20);

        return view('study.index', compact('items'));
    }

    public function fromArticle(Request $request, Article $article): RedirectResponse
    {
        $user = $request->user();
        $article->loadMissing('source');

        $sourceUrl = StudyText::normalizeUrl($article->original_url);
        $title = StudyText::cleanTitle($article->title, __('Bài học'));
        $edition = $article->source?->edition;

        $existing = $sourceUrl !== null
            ? StudyItem::where('user_id', (string) $user->id)
                ->where('source_url', $sourceUrl)
                ->first()
            : null;

        if (StudyText::allowedFetchHost($sourceUrl) !== null) {
            if (
                $existing !== null
                && $existing->status === StudyItem::STATUS_READY
                && in_array($existing->origin, [StudyItem::ORIGIN_FETCH, StudyItem::ORIGIN_CAPTURE], true)
            ) {
                return redirect()->route('study.show', $existing);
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
                    'user_id' => (string) $user->id,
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

            return redirect()->route('study.show', $item);
        }

        if (
            $existing !== null
            && $existing->status === StudyItem::STATUS_READY
            && $existing->origin === StudyItem::ORIGIN_CAPTURE
        ) {
            return redirect()->route('study.show', $existing);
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
            $item = $existing;
        } else {
            $item = StudyItem::create([
                'user_id' => (string) $user->id,
                'article_id' => (string) $article->id,
                'source_url' => $sourceUrl,
                'title' => $title,
                'lang' => $lang,
                'paragraphs' => $paragraphs,
                'origin' => StudyItem::ORIGIN_PASTE,
                'status' => StudyItem::STATUS_READY,
            ]);
        }

        return redirect()->route('study.show', $item);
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

        return redirect()->route('study.show', $item);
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

        $edition = $item?->article?->source?->edition;
        $lang = StudyText::detectLang(array_merge([$title], $paragraphs), $edition);

        if ($item !== null) {
            $item->update([
                'title' => $title,
                'lang' => $lang,
                'paragraphs' => $paragraphs,
                'origin' => StudyItem::ORIGIN_CAPTURE,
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
                'origin' => StudyItem::ORIGIN_CAPTURE,
                'status' => StudyItem::STATUS_READY,
            ]);
        }

        return response()->json([
            'url' => route('study.show', $item),
        ]);
    }

    public function show(Request $request, StudyItem $item): View|JsonResponse
    {
        abort_unless((string) $item->user_id === (string) $request->user()->id, 404);

        if ($request->expectsJson()) {
            return response()->json([
                'status' => $item->status,
            ]);
        }

        return view('study.show', compact('item'));
    }

    public function destroy(Request $request, StudyItem $item): RedirectResponse
    {
        abort_unless((string) $item->user_id === (string) $request->user()->id, 404);

        $item->delete();

        return redirect()
            ->route('study.index')
            ->with('status', __('Đã xóa bài học.'));
    }
}
