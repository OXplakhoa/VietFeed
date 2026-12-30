<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\StudyClipping;
use App\Study\Newsstand;
use App\Study\StudyLookup;
use App\Support\StudyText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Sổ cắt báo: sentences a reader keeps from the papers on /hoc. */
class StudyClippingController extends Controller
{
    public function store(Request $request, Newsstand $newsstand): JsonResponse
    {
        $input = $request->validate([
            'article_id' => ['nullable', 'string', 'max:64'],
            'lang' => ['required', Rule::in(['en', 'ja'])],
            'text' => ['required', 'string', 'max:300'],
        ]);
        $text = StudyLookup::normalizeText($input['text']);
        abort_if($text === '', 422);
        $article = isset($input['article_id']) ? Article::with('source')->findOrFail($input['article_id']) : null;

        $clipping = StudyClipping::create([
            'user_id' => (string) $request->user()->id,
            'article_id' => $article !== null ? (string) $article->id : null,
            'lang' => $input['lang'],
            'text' => $text,
            'source_name' => $article !== null ? $newsstand->nameOf((string) $article->publisher_name) : null,
            'source_url' => StudyText::normalizeUrl($article?->original_url),
        ]);

        return response()->json(['id' => (string) $clipping->id, 'text' => $clipping->text, 'marks' => []], 201);
    }

    public function update(Request $request, StudyClipping $clipping): Response
    {
        // Offsets are counted the way the browser counts them, in UTF-16 units.
        $length = intdiv(strlen(mb_convert_encoding($clipping->text, 'UTF-16LE', 'UTF-8')), 2);
        $input = $request->validate([
            'marks' => ['present', 'array', 'max:100'],
            'marks.*' => ['array:0,1,2', 'size:3'],
            'marks.*.0' => ['required', 'integer', 'min:0'],
            'marks.*.1' => ['required', 'integer', 'gt:marks.*.0', 'max:'.$length],
            'marks.*.2' => ['required', Rule::in([StudyClipping::HIGHLIGHT, StudyClipping::UNDERLINE])],
        ]);
        $clipping->update(['marks' => array_map(fn (array $mark): array => [(int) $mark[0], (int) $mark[1], $mark[2]], array_values($input['marks']))]);

        return response()->noContent();
    }

    public function destroy(StudyClipping $clipping): Response
    {
        $clipping->delete();

        return response()->noContent();
    }
}
