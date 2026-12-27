<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\StudyWord;
use App\Study\OfflineDictionary;
use App\Study\StudyLookup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use MongoDB\Driver\Exception\BulkWriteException;

/** Highlight-to-look-up on article pages: open to every reader; keeping a word needs an account. */
class WordLookupController extends Controller
{
    /** A longer selection is still translated by the browser; only its first part is split into words. */
    private const MAX_SPLIT_CHARS = 200;

    public function show(Request $request, OfflineDictionary $dictionary): JsonResponse
    {
        $input = $request->validate([
            'lang' => ['required', Rule::in(['en', 'ja'])],
            'text' => ['required', 'string', 'max:400'],
            'before' => ['nullable', 'string', 'max:12'],
            'after' => ['nullable', 'string', 'max:12'],
        ]);
        $lang = $input['lang'];
        $text = $input['text'];
        $grown = ['before' => 0, 'after' => 0];
        // One tapped piece of a Japanese word grows to the whole word or name.
        if ($lang === 'ja' && (isset($input['before']) || isset($input['after']))) {
            $grown = $dictionary->around($input['before'] ?? '', $text, $input['after'] ?? '');
            $text = $grown['text'];
        }

        $target = StudyLookup::resolveTargetLang($lang);
        $words = $dictionary->words(mb_substr($text, 0, self::MAX_SPLIT_CHARS), $lang, $target);
        $user = $request->user();
        $saved = $words !== [] && $user !== null
            ? StudyWord::where('user_id', (string) $user->id)->where('lang', $lang)->whereIn('headword', array_column($words, 'headword'))->pluck('headword')->all()
            : [];

        return response()->json([
            'text' => $text,
            'before' => $grown['before'],
            'after' => $grown['after'],
            'target' => $target,
            'words' => array_map(fn (array $word): array => $word + ['saved' => in_array($word['headword'], $saved, true)], $words),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $input = $request->validate([
            'article_id' => ['nullable', 'string', 'max:64'], // none when a word is typed into the lens
            'lang' => ['required', Rule::in(['en', 'ja'])],
            'headword' => ['required', 'string', 'max:60'],
            'reading' => ['nullable', 'string', 'max:60'],
            'meaning' => ['nullable', 'string', 'max:200'],
            'sentence' => ['nullable', 'string', 'max:300'],
        ]);
        $clean = fn (string $field): ?string => StudyLookup::normalizeText($input[$field] ?? '') ?: null;
        abort_if($clean('headword') === null, 422);

        $key = ['user_id' => (string) $request->user()->id, 'lang' => $input['lang'], 'headword' => $clean('headword')];
        $articleId = isset($input['article_id']) ? (string) Article::findOrFail($input['article_id'])->id : null;
        $word = StudyWord::firstOrNew($key)->fill(['reading' => $clean('reading'), 'meaning' => $clean('meaning')]);
        // A sentence and its article belong together; a word looked up on its own keeps the ones it has.
        if ($clean('sentence') !== null || ! $word->sentence) {
            $word->fill(['sentence' => $clean('sentence'), 'article_id' => $articleId]);
        }
        try {
            $word->save();
        } catch (BulkWriteException $e) {
            if ($e->getCode() !== 11000) { // two taps at once: the word is there already
                throw $e;
            }
        }

        return response()->json(['saved' => true], 201);
    }

    public function destroy(Request $request): Response|RedirectResponse
    {
        $input = $request->validate(['lang' => ['required', Rule::in(['en', 'ja'])], 'headword' => ['required', 'string', 'max:60']]);
        StudyWord::where('user_id', (string) $request->user()->id)
            ->where('lang', $input['lang'])
            ->where('headword', StudyLookup::normalizeText($input['headword']))
            ->delete();

        return $request->expectsJson() ? response()->noContent() : redirect()->route('study.index')->with('status', __('Đã bỏ lưu từ.'));
    }
}
