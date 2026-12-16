<?php

namespace App\Search;

use App\Content\Edition;
use Normalizer;

/**
 * Vietnamese, English, and Japanese text normalization and RediSearch query builder.
 */
final class TextNormalizer
{
    /** @var array<string, true> */
    private const STOPWORDS = [
        // Vietnamese (accented + ASCII)
        'và' => true, 'va' => true,
        'của' => true, 'cua' => true,
        'là' => true, 'la' => true,
        'cho' => true,
        'với' => true, 'voi' => true,
        'trong' => true,
        'trên' => true, 'tren' => true,
        'từ' => true, 'tu' => true,
        'đến' => true, 'den' => true,
        'về' => true, 've' => true,
        'khi' => true,
        'những' => true, 'nhung' => true,
        'các' => true, 'cac' => true,
        'một' => true, 'mot' => true,
        'đã' => true, 'da' => true,
        'đang' => true, 'dang' => true,
        'sẽ' => true, 'se' => true,
        'được' => true, 'duoc' => true,
        'này' => true, 'nay' => true,
        'đó' => true, 'do' => true,
        'tại' => true, 'tai' => true,
        'theo' => true,
        'vì' => true, 'vi' => true,
        'nhưng' => true,
        'không' => true, 'khong' => true,
        'hay' => true,
        'hoặc' => true, 'hoac' => true,
        'cũng' => true, 'cung' => true,
        'như' => true, 'nhu' => true,
        'bị' => true, 'bi' => true,
        'làm' => true, 'lam' => true,
        'có' => true, 'co' => true,
        'sao' => true,
        'thế' => true,
        'nào' => true, 'nao' => true,
        'gì' => true, 'gi' => true,
        'đâu' => true,
        'để' => true,
        'mà' => true,
        'thì' => true,
        'vậy' => true,
        'nếu' => true,
        'bởi' => true,
        'vào' => true,
        'rồi' => true,
        'nhất' => true,
        // English
        'the' => true, 'a' => true, 'an' => true, 'and' => true, 'or' => true,
        'of' => true, 'to' => true, 'in' => true, 'on' => true, 'at' => true,
        'for' => true, 'with' => true, 'by' => true, 'from' => true, 'is' => true,
        'are' => true, 'was' => true, 'were' => true, 'be' => true, 'as' => true,
        'that' => true, 'this' => true, 'it' => true, 'its' => true,
        'what' => true, 'why' => true, 'how' => true, 'when' => true,
        'where' => true, 'who' => true, 'which' => true,
    ];

    public static function foldAscii(string $text): string
    {
        $text = str_replace(['đ', 'Đ'], ['d', 'd'], $text);
        $text = mb_strtolower($text, 'UTF-8');

        if (class_exists(Normalizer::class)) {
            $normalized = Normalizer::normalize($text, Normalizer::FORM_D);
            if (is_string($normalized)) {
                $text = $normalized;
            }
        }

        return (string) preg_replace('/\p{Mn}+/u', '', $text);
    }

    public static function hasDiacritics(string $text): bool
    {
        $lower = mb_strtolower($text, 'UTF-8');

        return self::foldAscii($lower) !== $lower;
    }

    public static function hiraganaOnly(string $q): bool
    {
        return preg_match('/\p{Hiragana}/u', $q) === 1
            && preg_match('/[^\p{Hiragana}\s\p{P}ー]/u', $q) !== 1;
    }

    /**
     * Tokenize text into unigrams + underscore-joined Latin bigrams + CJK/Katakana bigrams.
     *
     * @return list<string>
     */
    public static function tokenize(string $text, bool $foldAscii = false): array
    {
        $prepared = $foldAscii ? self::foldAscii($text) : mb_strtolower($text, 'UTF-8');
        $segments = preg_split('/[^\p{Latin}\p{N}\p{Han}\p{Katakana}\x{30FC}\s]+/u', $prepared, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $tokens = [];
        foreach ($segments as $segment) {
            if (! preg_match_all('/[\p{Latin}\p{N}]+|[\p{Han}\p{Katakana}\x{30FC}]+/u', $segment, $matches)) {
                continue;
            }

            $latinRun = [];
            foreach ($matches[0] as $run) {
                if (preg_match('/^[\p{Latin}\p{N}]+$/u', $run) === 1) {
                    $latinRun[] = $run;
                    $tokens[] = $run;

                    continue;
                }

                if ($latinRun !== []) {
                    self::appendBigrams($tokens, $latinRun);
                    $latinRun = [];
                }

                self::appendCjkBigrams($tokens, $run);
            }

            if ($latinRun !== []) {
                self::appendBigrams($tokens, $latinRun);
            }
        }

        return $tokens;
    }

    public static function prepareDocumentText(string $text, bool $foldAscii = false, int $maxTokens = 500): string
    {
        $tokens = array_slice(self::tokenize($text, $foldAscii), 0, max(1, $maxTokens));

        return implode(' ', $tokens);
    }

    /**
     * Strip curated stopwords only when at least one non-stopword token remains.
     *
     * @param  list<string>  $tokens
     * @return list<string>
     */
    public static function stripStopwords(array $tokens): array
    {
        $filtered = array_values(array_filter(
            $tokens,
            static fn (string $token): bool => ! isset(self::STOPWORDS[$token]),
        ));

        return $filtered !== [] ? $filtered : array_values($tokens);
    }

    public static function normalizeForCache(string $query): string
    {
        $collapsed = preg_replace('/\s+/u', ' ', trim($query)) ?? trim($query);

        return mb_strtolower($collapsed, 'UTF-8');
    }

    /**
     * Build a RediSearch query string and highlight terms for a user search query.
     *
     * @return array{query: string, terms: list<string>}|null
     */
    public static function buildQuery(string $rawQuery, ?string $edition = null): ?array
    {
        $rawQuery = trim($rawQuery);
        if ($rawQuery === '') {
            return null;
        }

        [$accentedTerms, $accentedBigrams, $asciiTerms, $asciiBigrams, $hasCjk] = self::queryTokenSets($rawQuery);
        if ($accentedTerms === [] && $asciiTerms === []) {
            return null;
        }

        $hasDiacritics = self::hasDiacritics($rawQuery);
        $clauses = [];

        if ($hasDiacritics || $hasCjk) {
            if ($accentedTerms !== []) {
                $clauses[] = '@title|summary:('.self::formatFieldTerms($accentedTerms, $accentedBigrams).')';
            }
            if ($asciiTerms !== []) {
                $clauses[] = '@title_ascii|summary_ascii:('.self::formatFieldTerms($asciiTerms, $asciiBigrams).')';
            }
        } else {
            $clauses[] = '@title_ascii|summary_ascii:('.self::formatFieldTerms($asciiTerms, $asciiBigrams).')';
        }

        $lexical = implode(' | ', $clauses);
        $query = ($edition !== null && Edition::isValid($edition))
            ? "@edition:{{$edition}} ({$lexical})"
            : "({$lexical})";

        $highlight = [];
        foreach (array_merge($accentedTerms, $accentedBigrams, $asciiTerms, $asciiBigrams) as $token) {
            $highlight[] = str_replace('_', ' ', $token);
        }

        return [
            'query' => $query,
            'terms' => array_slice(array_values(array_unique($highlight)), 0, 24),
        ];
    }

    /**
     * Extract up to $maxTerms distinctive terms/bigrams for BM25-based related fallback.
     *
     * @return list<string>
     */
    public static function extractDistinctiveTerms(string $title, ?string $description = null, int $maxTerms = 8): array
    {
        $titleTokens = self::extractOrderedDistinctive($title);
        $descTokens = $description !== null && $description !== '' ? self::extractOrderedDistinctive($description) : [];

        return array_slice(array_values(array_unique(array_merge($titleTokens, $descTokens))), 0, max(1, $maxTerms));
    }

    /**
     * @param  list<string>  $terms
     * @param  list<string>  $optional
     */
    private static function formatFieldTerms(array $terms, array $optional): string
    {
        $orClause = implode(' | ', $terms);
        if ($optional === []) {
            return $orClause;
        }

        $parts = [count($terms) > 1 ? "({$orClause})" : $orClause];
        foreach ($optional as $term) {
            $parts[] = '~'.$term;
        }

        return implode(' ', $parts);
    }

    /** @return array{0: list<string>, 1: list<string>, 2: list<string>, 3: list<string>, 4: bool} */
    private static function queryTokenSets(string $rawQuery): array
    {
        $lower = mb_strtolower($rawQuery, 'UTF-8');
        $segments = preg_split('/[^\p{Latin}\p{N}\p{Han}\p{Katakana}\x{30FC}\s]+/u', $lower, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $latin = [];
        $cjk = [];
        foreach ($segments as $segment) {
            if (! preg_match_all('/[\p{Latin}\p{N}]+|[\p{Han}\p{Katakana}\x{30FC}]+/u', $segment, $matches)) {
                continue;
            }
            foreach ($matches[0] as $run) {
                if (preg_match('/^[\p{Latin}\p{N}]+$/u', $run) === 1) {
                    $latin[] = $run;
                } else {
                    self::appendCjkBigrams($cjk, $run);
                }
            }
        }

        $latinFiltered = $latin !== [] ? self::stripStopwords($latin) : [];
        $accentedTerms = array_values(array_unique(array_merge($latinFiltered, $cjk)));
        $accentedBigrams = [];
        self::appendBigrams($accentedBigrams, $latinFiltered);
        $accentedBigrams = array_values(array_unique($accentedBigrams));

        $asciiLatin = array_values(array_filter(
            array_map(static fn (string $t): string => self::foldAscii($t), $latinFiltered),
            static fn (string $t): bool => $t !== '',
        ));
        $asciiTerms = array_values(array_unique(array_merge($asciiLatin, $cjk)));
        $asciiBigrams = [];
        self::appendBigrams($asciiBigrams, $asciiLatin);
        $asciiBigrams = array_values(array_unique($asciiBigrams));

        return [$accentedTerms, $accentedBigrams, $asciiTerms, $asciiBigrams, $cjk !== []];
    }

    /** @return list<string> */
    private static function extractOrderedDistinctive(string $text): array
    {
        $lower = mb_strtolower($text, 'UTF-8');
        $segments = preg_split('/[^\p{Latin}\p{N}\p{Han}\p{Katakana}\x{30FC}\s]+/u', $lower, -1, PREG_SPLIT_NO_EMPTY) ?: [];

        $unigrams = [];
        $bigrams = [];
        $cjk = [];

        foreach ($segments as $segment) {
            if (! preg_match_all('/[\p{Latin}\p{N}]+|[\p{Han}\p{Katakana}\x{30FC}]+/u', $segment, $matches)) {
                continue;
            }

            $latinRun = [];
            foreach ($matches[0] as $run) {
                if (preg_match('/^[\p{Latin}\p{N}]+$/u', $run) === 1) {
                    if (! isset(self::STOPWORDS[$run]) && mb_strlen($run, 'UTF-8') >= 2) {
                        $latinRun[] = $run;
                        $unigrams[] = $run;
                    } elseif ($latinRun !== []) {
                        self::appendBigrams($bigrams, $latinRun);
                        $latinRun = [];
                    }

                    continue;
                }

                if ($latinRun !== []) {
                    self::appendBigrams($bigrams, $latinRun);
                    $latinRun = [];
                }
                self::appendCjkBigrams($cjk, $run);
            }

            if ($latinRun !== []) {
                self::appendBigrams($bigrams, $latinRun);
            }
        }

        // Prefer multi-word phrases and CJK bigrams first, then single words.
        return array_values(array_unique(array_merge($bigrams, $cjk, $unigrams)));
    }

    /**
     * @param  list<string>  $out
     * @param  list<string>  $run
     */
    private static function appendBigrams(array &$out, array $run): void
    {
        $count = count($run);
        for ($i = 0; $i + 1 < $count; $i++) {
            $out[] = $run[$i].'_'.$run[$i + 1];
        }
    }

    /** @param list<string> $out */
    private static function appendCjkBigrams(array &$out, string $run): void
    {
        $chars = preg_split('//u', $run, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $count = count($chars);
        if ($count === 1) {
            $out[] = $chars[0];

            return;
        }
        for ($i = 0; $i + 1 < $count; $i++) {
            $out[] = $chars[$i].$chars[$i + 1];
        }
    }
}
