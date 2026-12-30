<?php

namespace App\Support;

use App\Content\Edition;

class StudyText
{
    /**
     * Clean raw text or paragraph arrays into capped plain-text paragraphs.
     *
     * @param  string|array<int, mixed>  $input
     * @return array<int, string>
     */
    public static function clean(string|array $input, ?int $maxParagraphs = null, ?int $maxChars = null): array
    {
        $maxParagraphs ??= max(1, (int) config('study.max_paragraphs', 200));
        $maxChars ??= max(1, (int) config('study.max_total_chars', 40000));

        $rawItems = is_array($input) ? $input : [$input];
        $paragraphs = [];
        $totalChars = 0;

        foreach ($rawItems as $raw) {
            if (! is_string($raw) || $raw === '') {
                continue;
            }

            $normalized = self::withoutFurigana(str_replace(["\r\n", "\r"], "\n", $raw));
            $normalized = (string) preg_replace('#<(script|style|noscript)\b[^>]*>.*?</\1>#is', "\n", $normalized);
            $normalized = (string) preg_replace('#<(?:br\s*/?|/(?:p|div|li|h[1-6]|blockquote|section|article))>#i', "\n", $normalized);

            $lines = preg_split('/\n+/', $normalized) ?: [];

            foreach ($lines as $line) {
                $clean = self::cleanLine($line);

                if ($clean === '' || self::isBoilerplate($clean)) {
                    continue;
                }

                if (count($paragraphs) >= $maxParagraphs) {
                    return $paragraphs;
                }

                $length = mb_strlen($clean, 'UTF-8');

                if ($totalChars + $length > $maxChars) {
                    $remaining = $maxChars - $totalChars;
                    if ($remaining > 0) {
                        $truncated = trim(mb_substr($clean, 0, $remaining, 'UTF-8'));
                        if ($truncated !== '') {
                            $paragraphs[] = $truncated;
                        }
                    }

                    return $paragraphs;
                }

                $paragraphs[] = $clean;
                $totalChars += $length;
            }
        }

        return $paragraphs;
    }

    public static function cleanTitle(?string $title, string $fallback = ''): string
    {
        $maxChars = max(1, (int) config('study.max_title_chars', 300));
        $clean = self::cleanLine((string) $title);

        if ($clean === '') {
            $clean = self::cleanLine($fallback);
        }

        return trim(mb_substr($clean, 0, $maxChars, 'UTF-8'));
    }

    /**
     * Determine study language: article edition if known, else kana/kanji share > 20% -> ja, else en.
     *
     * @param  string|array<int, string>  $text
     */
    public static function detectLang(string|array $text, ?string $edition = null): string
    {
        if (is_string($edition) && $edition !== '') {
            $fromEdition = Edition::localeFor($edition);
            if (in_array($fromEdition, ['ja', 'en', 'vi'], true)) {
                return $fromEdition;
            }
        }

        $sample = is_array($text) ? implode("\n", $text) : $text;

        $jpCount = preg_match_all('/[\x{3040}-\x{309F}\x{30A0}-\x{30FF}\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}]/u', $sample);
        $letterCount = preg_match_all('/\p{L}/u', $sample);

        if ($jpCount !== false && $letterCount !== false && $letterCount > 0 && ($jpCount / $letterCount) > 0.20) {
            return 'ja';
        }

        return 'en';
    }

    public static function normalizeUrl(?string $url): ?string
    {
        if (! is_string($url)) {
            return null;
        }

        $trimmed = trim($url);
        if ($trimmed === '' || strlen($trimmed) > 2048) {
            return null;
        }

        $parts = parse_url($trimmed);
        if (! is_array($parts)) {
            return null;
        }

        if (! isset($parts['scheme']) || strtolower($parts['scheme']) !== 'https') {
            return null;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        if (! isset($parts['host']) || $parts['host'] === '') {
            return null;
        }

        return $trimmed;
    }

    public static function hostOf(?string $url): ?string
    {
        $normalized = self::normalizeUrl($url);
        if ($normalized === null) {
            return null;
        }

        $host = parse_url($normalized, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return null;
        }

        return (string) preg_replace('/^www\./', '', strtolower(rtrim($host, '.')));
    }

    public static function allowedFetchHost(mixed $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }

        $parts = parse_url($url);
        if (! is_array($parts)) {
            return null;
        }

        if (! isset($parts['scheme']) || strtolower($parts['scheme']) !== 'https') {
            return null;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        if (isset($parts['port']) && (int) $parts['port'] !== 443) {
            return null;
        }

        if (! isset($parts['host']) || $parts['host'] === '') {
            return null;
        }

        $hosts = (array) config('study.hosts', []);
        $host = strtolower(rtrim($parts['host'], '.'));
        $canonicalHost = (string) preg_replace('/^(?:www|m)\./', '', $host);

        if ($canonicalHost === '' || ! array_key_exists($canonicalHost, $hosts)) {
            return null;
        }

        return $canonicalHost;
    }

    /** The small reading above a kanji word is not part of the sentence: 米<rt>べい</rt> is 米. A closing </rt> is optional in HTML. */
    private static function withoutFurigana(string $html): string
    {
        return (string) preg_replace('#<(rt|rp)\b[^>]*>.*?(?=<(?:rt|rp|rb|rtc)\b|</(?:rt|rp|rtc|ruby)>|$)#is', '', $html);
    }

    private static function cleanLine(string $line): string
    {
        $stripped = strip_tags(self::withoutFurigana($line));
        $decoded = html_entity_decode($stripped, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $decoded = strip_tags(self::withoutFurigana($decoded));
        $decoded = (string) preg_replace('/[\x{200B}-\x{200D}\x{FEFF}\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $decoded);
        $decoded = (string) preg_replace('/[\p{Z}\s]+/u', ' ', $decoded);

        return trim($decoded);
    }

    private static function isBoilerplate(string $line): bool
    {
        if (mb_strlen($line, 'UTF-8') > 140) {
            return false;
        }

        return (bool) preg_match(
            '/^(?:(?:©|\(c\)|copyright\b).*|all rights reserved\.?|advertisement|sponsored(?:\s+content)?|image source,\s*.+|image caption,\s*.+|share this (?:article|story)|copy link|(?:go to|follow us on|listen to|watch|sign up|download the)\b.*\bexternal\b.*|.*,\s*external(?:\s+.*)?|related topics|more on this story|more from bbc|sign up for (?:our )?newsletters?|this video can not be played|to play this video you need to enable javascript.*|nhk\s+all\s+rights\s+reserved\.?|無断転載を禁じます。?|シェア|印刷|関連ニュース|あわせて読みたい)$/iu',
            $line,
        );
    }
}
