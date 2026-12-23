<?php

namespace App\Study;

use App\Models\StudyItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Driver\Exception\BulkWriteException;
use Normalizer;

final class StudyLookup
{
    /** Bump when the prompt or schema changes, so answers from the old prompt are not reused. */
    private const PROMPT_VERSION = 2;

    private const JA_WORD_MAX_CHARS = 12;

    private const PHRASE_MAX_WORDS = 4;

    private const JA_LEVELS = ['N5', 'N4', 'N3', 'N2', 'N1'];

    private const EN_LEVELS = ['A1', 'A2', 'B1', 'B2', 'C1', 'C2'];

    public function __construct(
        private GeminiLookupClient $client,
        private OfflineDictionary $dictionary,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function lookup(User $user, StudyItem $item, string $text, string $context = ''): array
    {
        $normalizedText = self::normalizeText($text);
        $maxSentenceChars = max(1, (int) config('study.lookup.max_sentence_chars', 400));

        if ($normalizedText === '' || mb_strlen($normalizedText, 'UTF-8') > $maxSentenceChars) {
            throw new LookupInvalidInputException('invalid_text');
        }

        $normalizedContext = mb_substr(self::normalizeText($context), 0, 600, 'UTF-8');
        $itemLang = in_array($item->lang, ['ja', 'en', 'vi'], true) ? $item->lang : 'en';
        $targetLang = self::resolveTargetLang($itemLang);
        $mode = $this->detectMode($normalizedText, $itemLang);

        // Short selections may be fixed phrases ("power of attorney"), so the dictionary sees those too.
        if ($mode === 'word' || ($itemLang === 'en' && count(explode(' ', $normalizedText)) <= self::PHRASE_MAX_WORDS)) {
            $entry = $this->dictionary->find($normalizedText, $itemLang, $targetLang);
            if ($entry !== null) {
                return $entry;
            }
        }
        if (! config('study.lookup.ai')) {
            if ($itemLang === $targetLang) {
                throw new LookupUnavailableException('same_language');
            }

            // The reader's browser translates it on their own device.
            return ['mode' => 'translate', 'source' => $itemLang, 'target' => $targetLang];
        }

        $cacheKey = hash('sha256', 'v'.self::PROMPT_VERSION."|{$mode}|{$itemLang}|{$targetLang}|{$normalizedText}");

        $cached = $this->findCached($cacheKey, $mode, $itemLang);
        if ($cached !== null) {
            return $cached;
        }

        $this->consumeDailyCap($user);

        $raw = $this->client->request(
            $mode,
            $itemLang,
            $targetLang,
            $normalizedText,
            $mode === 'word' ? $normalizedContext : '',
        );

        $result = $mode === 'word'
            ? $this->validateWordResult($raw, $itemLang)
            : $this->validateSentenceResult($raw);

        $this->storeCache($cacheKey, $result);

        return $result;
    }

    public static function normalizeText(string $value): string
    {
        $cleaned = (string) preg_replace('/[\x{200B}-\x{200D}\x{FEFF}\x00-\x{08}\x{0B}\x{0C}\x{0E}-\x{1F}\x{7F}]/u', '', $value);
        $cleaned = (string) preg_replace('/[\p{Z}\s]+/u', ' ', $cleaned);
        $cleaned = trim($cleaned);

        if ($cleaned !== '' && class_exists(Normalizer::class)) {
            $nfc = Normalizer::normalize($cleaned, Normalizer::FORM_C);
            if (is_string($nfc)) {
                $cleaned = $nfc;
            }
        }

        return $cleaned;
    }

    private function detectMode(string $text, string $itemLang): string
    {
        if (preg_match('/\s/u', $text) === 1) {
            return 'sentence';
        }

        $length = mb_strlen($text, 'UTF-8');

        if ($itemLang === 'ja') {
            $jaMax = min(self::JA_WORD_MAX_CHARS, max(1, (int) config('study.lookup.max_word_chars', 30)));

            return $length <= $jaMax && preg_match('/[。、！？]/u', $text) !== 1
                ? 'word'
                : 'sentence';
        }

        $enMax = max(1, (int) config('study.lookup.max_word_chars', 30));

        return $length <= $enMax ? 'word' : 'sentence';
    }

    public static function resolveTargetLang(string $itemLang): string
    {
        $locale = strtolower(trim((string) app()->getLocale()));
        $base = explode('-', str_replace('_', '-', $locale))[0];

        if ($base === 'ja' || $base === $itemLang || ! in_array($base, ['vi', 'en'], true)) {
            return 'vi';
        }

        return $base;
    }

    private function consumeDailyCap(User $user): void
    {
        $cap = (int) config('study.lookup.daily_cap', 200);
        $key = 'study-lookup:'.(string) $user->id;

        if ($cap <= 0 || RateLimiter::tooManyAttempts($key, $cap)) {
            throw new LookupCapExceededException('daily_cap');
        }

        $nowUtc = now('UTC');
        $decaySeconds = max(1, $nowUtc->copy()->endOfDay()->getTimestamp() - $nowUtc->getTimestamp() + 1);

        RateLimiter::hit($key, $decaySeconds);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findCached(string $cacheKey, string $mode, string $itemLang): ?array
    {
        $doc = DB::connection('mongodb')
            ->getCollection('study_lookups')
            ->findOne(
                ['key' => $cacheKey],
                ['typeMap' => ['root' => 'array', 'document' => 'array', 'array' => 'array']],
            );

        if (! is_array($doc) || ! is_array($doc['result'] ?? null)) {
            return null;
        }

        try {
            return $mode === 'word'
                ? $this->validateWordResult($doc['result'], $itemLang)
                : $this->validateSentenceResult($doc['result']);
        } catch (LookupUnavailableException) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function storeCache(string $cacheKey, array $result): void
    {
        try {
            DB::connection('mongodb')
                ->getCollection('study_lookups')
                ->updateOne(
                    ['key' => $cacheKey],
                    [
                        '$setOnInsert' => [
                            'key' => $cacheKey,
                            'result' => $result,
                            'created_at' => new UTCDateTime((int) round(microtime(true) * 1000)),
                        ],
                    ],
                    ['upsert' => true],
                );
        } catch (BulkWriteException $e) {
            if ($e->getCode() !== 11000) {
                throw $e;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{mode: string, headword: string, reading: ?string, part_of_speech: ?string, meanings: array<int, string>, level: ?string}
     */
    private function validateWordResult(array $raw, string $itemLang): array
    {
        if (! is_string($raw['headword'] ?? null)) {
            throw new LookupUnavailableException('invalid_headword');
        }
        $headword = self::normalizeText($raw['headword']);
        if ($headword === '' || mb_strlen($headword, 'UTF-8') > 40) {
            throw new LookupUnavailableException('invalid_headword');
        }

        $reading = $this->validateNullableString($raw['reading'] ?? null, 60);
        $partOfSpeech = $this->validateNullableString($raw['part_of_speech'] ?? null, 60);

        $rawMeanings = $raw['meanings'] ?? null;
        if (! is_array($rawMeanings) || ! array_is_list($rawMeanings) || count($rawMeanings) < 1 || count($rawMeanings) > 3) {
            throw new LookupUnavailableException('invalid_meanings');
        }

        $meanings = [];
        foreach ($rawMeanings as $entry) {
            if (! is_string($entry)) {
                throw new LookupUnavailableException('invalid_meanings');
            }
            $clean = self::normalizeText($entry);
            if ($clean === '' || mb_strlen($clean, 'UTF-8') > 120) {
                throw new LookupUnavailableException('invalid_meanings');
            }
            $meanings[] = $clean;
        }

        $rawLevel = $raw['level'] ?? null;
        $level = null;
        if ($rawLevel !== null) {
            if (! is_string($rawLevel)) {
                throw new LookupUnavailableException('invalid_level');
            }
            $cleanLevel = strtoupper(trim($rawLevel));
            if ($cleanLevel !== '') {
                $allowed = $itemLang === 'ja' ? self::JA_LEVELS : self::EN_LEVELS;
                if (! in_array($cleanLevel, $allowed, true)) {
                    throw new LookupUnavailableException('invalid_level');
                }
                $level = $cleanLevel;
            }
        }

        return [
            'mode' => 'word',
            'headword' => $headword,
            'reading' => $reading,
            'part_of_speech' => $partOfSpeech,
            'meanings' => $meanings,
            'level' => $level,
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{mode: string, translation: string, grammar: array<int, array{pattern: string, explanation: string}>}
     */
    private function validateSentenceResult(array $raw): array
    {
        if (! is_string($raw['translation'] ?? null)) {
            throw new LookupUnavailableException('invalid_translation');
        }
        $translation = self::normalizeText($raw['translation']);
        if ($translation === '' || mb_strlen($translation, 'UTF-8') > 1000) {
            throw new LookupUnavailableException('invalid_translation');
        }

        $rawGrammar = $raw['grammar'] ?? null;
        if (! is_array($rawGrammar) || ! array_is_list($rawGrammar) || count($rawGrammar) > 3) {
            throw new LookupUnavailableException('invalid_grammar');
        }

        $grammar = [];
        foreach ($rawGrammar as $note) {
            if (! is_array($note) || ! is_string($note['pattern'] ?? null) || ! is_string($note['explanation'] ?? null)) {
                throw new LookupUnavailableException('invalid_grammar');
            }
            $pattern = self::normalizeText($note['pattern']);
            $explanation = self::normalizeText($note['explanation']);
            if ($pattern === '' || $explanation === '' || mb_strlen($pattern, 'UTF-8') > 200 || mb_strlen($explanation, 'UTF-8') > 200) {
                throw new LookupUnavailableException('invalid_grammar');
            }
            $grammar[] = [
                'pattern' => $pattern,
                'explanation' => $explanation,
            ];
        }

        return [
            'mode' => 'sentence',
            'translation' => $translation,
            'grammar' => $grammar,
        ];
    }

    private function validateNullableString(mixed $value, int $maxChars): ?string
    {
        if ($value === null) {
            return null;
        }
        if (! is_string($value)) {
            throw new LookupUnavailableException('invalid_field');
        }
        $clean = self::normalizeText($value);
        if ($clean === '') {
            return null;
        }
        if (mb_strlen($clean, 'UTF-8') > $maxChars) {
            throw new LookupUnavailableException('invalid_field');
        }

        return $clean;
    }
}
