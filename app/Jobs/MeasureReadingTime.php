<?php

namespace App\Jobs;

use App\Models\Article;
use App\Models\ArticleText;
use App\Support\ArticleExtractor;
use Dom\HTMLDocument;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;

class MeasureReadingTime implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    private const MIN_TEXT_PARAGRAPHS = 2;

    private const MIN_TEXT_CHARS = 200;

    private const MIN_JAPANESE_TEXT_CHARS = 120;

    private const JAPANESE_CHARS_PER_MINUTE = 500;

    private const MIN_JAPANESE_CHARS = 200;

    public int $tries = 3;

    public array $backoff = [60, 300, 900];

    /** Longer than all tries together. Without an end, a worker that died would keep the article locked for good. */
    public int $uniqueFor = 3600;

    public function __construct(public string $articleId) {}

    public function uniqueId(): string
    {
        return $this->articleId;
    }

    public function handle(): void
    {
        $article = Article::find($this->articleId);

        if ($article === null || self::feedTextHost($article->original_url) !== null) {
            return;
        }

        $existingText = ArticleText::find($this->articleId);

        if ($existingText !== null && $existingText->status === ArticleText::STATUS_UNSUPPORTED) {
            return;
        }

        $canonicalHost = self::fetchableHost($article->original_url);

        if ($canonicalHost === null) {
            $this->storeArticleText(
                status: ArticleText::STATUS_UNSUPPORTED,
                host: $this->extractHost($article->original_url),
                paragraphs: [],
                chars: 0,
                attempts: 0,
            );

            return;
        }

        if ($existingText !== null && $existingText->status === ArticleText::STATUS_READY) {
            return;
        }

        $hosts = (array) config('reading_time.hosts', []);
        $requests = max(1, (int) config('reading_time.rate_limit.requests', 1));
        $perSeconds = max(1, (int) config('reading_time.rate_limit.per_seconds', 2));

        Redis::throttle("reading-time:host:{$canonicalHost}")
            ->allow($requests)
            ->every($perSeconds)
            ->block($perSeconds + 1)
            ->then(
                fn () => $this->fetchAndStore($article, $canonicalHost, $hosts, $existingText),
                fn () => $this->release($perSeconds),
            );
    }

    public function failed(\Throwable $e): void
    {
        $article = Article::find($this->articleId);
        if ($article === null || self::feedTextHost($article->original_url) !== null) {
            return;
        }

        $existingText = ArticleText::find($this->articleId);
        if ($existingText !== null && $existingText->status === ArticleText::STATUS_READY) {
            return;
        }

        $this->storeFailed($this->extractHost($article->original_url), max($this->attempts(), $this->tries));
    }

    public static function fetchableHost(mixed $url): ?string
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

        $host = strtolower(rtrim($parts['host'], '.'));
        $canonicalHost = (string) preg_replace('/^(?:www|m)\./', '', $host);
        $hosts = (array) config('reading_time.hosts', []);

        if ($canonicalHost === '' || ! array_key_exists($canonicalHost, $hosts)) {
            return null;
        }

        $excludedPaths = (array) config('reading_time.excluded_paths', []);
        $path = strtolower((string) ($parts['path'] ?? '/'));
        foreach ((array) ($excludedPaths[$canonicalHost] ?? []) as $segment) {
            if (is_string($segment) && $segment !== '' && str_contains($path.'/', strtolower($segment))) {
                return null;
            }
        }

        return $canonicalHost;
    }

    public static function feedTextHost(mixed $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }

        $parts = parse_url($url);
        if (! is_array($parts)) {
            return null;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));
        $canonicalHost = (string) preg_replace('/^(?:www|m)\./', '', $host);
        $feedTextHosts = (array) config('reading_time.feed_text', []);

        if ($canonicalHost === '' || ! array_key_exists($canonicalHost, $feedTextHosts)) {
            return null;
        }

        return $canonicalHost;
    }

    private function extractHost(mixed $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }

        $host = parse_url($url, PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return null;
        }

        $canonicalHost = (string) preg_replace('/^(?:www|m)\./', '', strtolower(rtrim($host, '.')));

        return $canonicalHost !== '' ? $canonicalHost : null;
    }

    private function fetchAndStore(Article $article, string $canonicalHost, array $hosts, ?ArticleText $existingText): void
    {
        $maxBytes = max(1, (int) config('reading_time.max_body_bytes', 3 * 1024 * 1024));
        $attempts = max(1, $this->attempts(), ($existingText?->attempts ?? 0) + 1);
        $finalHost = $canonicalHost;

        try {
            $response = Http::withUserAgent((string) config('reading_time.user_agent', 'VietFeedBot/1.0 (+https://vietfeed.app)'))
                ->withHeaders([
                    'Accept-Language' => 'vi',
                    'Accept' => 'text/html,application/xhtml+xml',
                ])
                ->timeout(max(1, (int) config('reading_time.timeout_seconds', 10)))
                ->withOptions([
                    'allow_redirects' => [
                        'max' => 3,
                        'protocols' => ['https'],
                        'on_redirect' => function ($request, $response, $uri) use (&$finalHost): void {
                            $redirectHost = self::fetchableHost((string) $uri);
                            if ($redirectHost === null) {
                                throw new \UnexpectedValueException('Disallowed redirect host');
                            }

                            $finalHost = $redirectHost;
                        },
                    ],
                    'progress' => function (int|float $downloadTotal, int|float $downloadedBytes) use ($maxBytes): void {
                        if ($downloadTotal > $maxBytes || $downloadedBytes > $maxBytes) {
                            throw new \OverflowException('Response body too large');
                        }
                    },
                ])
                ->get((string) $article->original_url);
        } catch (\Throwable $e) {
            $previous = $e->getPrevious();
            if (
                $e instanceof \UnexpectedValueException
                || $e instanceof \OverflowException
                || $previous instanceof \UnexpectedValueException
                || $previous instanceof \OverflowException
            ) {
                $this->storeFailed($finalHost, $attempts);

                return;
            }

            if ($this->attempts() >= $this->tries) {
                $this->storeFailed($finalHost, $attempts);
            }

            throw $e;
        }

        if ($response->status() === 429 || $response->serverError()) {
            if ($this->attempts() >= $this->tries) {
                $this->storeFailed($finalHost, $attempts);
            }

            $response->throw();
        }

        if (! $response->successful()) {
            $this->storeFailed($finalHost, $attempts);

            return;
        }

        $contentType = (string) $response->header('Content-Type');
        if ($contentType !== '' && stripos($contentType, 'html') === false) {
            $this->storeFailed($finalHost, $attempts);

            return;
        }

        if ((int) $response->header('Content-Length') > $maxBytes) {
            $this->storeFailed($finalHost, $attempts);

            return;
        }

        $html = $response->body();
        if ($html === '' || strlen($html) > $maxBytes) {
            $this->storeFailed($finalHost, $attempts);

            return;
        }

        try {
            $doc = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        } catch (\Throwable) {
            $this->storeFailed($finalHost, $attempts);

            return;
        }

        $hostSelector = (string) ($hosts[$finalHost] ?? '');
        $selectors = array_values(array_unique(array_filter(array_merge(
            [$hostSelector],
            (array) config('reading_time.fallback_selectors', ['[itemprop="articleBody"]', 'article']),
        ))));

        $paragraphs = ArticleExtractor::paragraphs($doc, $selectors);

        $minutes = self::estimateReadingMinutes($paragraphs);
        if ($minutes !== null && $article->reading_minutes === null) {
            Article::whereKey($article->getKey())->update(['reading_minutes' => $minutes]);
        }

        $joined = implode('', $paragraphs);
        $chars = mb_strlen($joined, 'UTF-8');
        $minChars = self::isJapaneseText($joined) ? self::MIN_JAPANESE_TEXT_CHARS : self::MIN_TEXT_CHARS;
        if (count($paragraphs) >= self::MIN_TEXT_PARAGRAPHS && $chars >= $minChars) {
            $this->storeArticleText(ArticleText::STATUS_READY, $finalHost, $paragraphs, $chars, $attempts);

            return;
        }

        $this->storeFailed($finalHost, $attempts);
    }

    /**
     * @param  array<int, string>  $paragraphs
     */
    public static function estimateReadingMinutes(array $paragraphs): ?int
    {
        $text = implode("\n", $paragraphs);
        if ($text === '') {
            return null;
        }

        // Japanese has no word spaces: when more than half of letters are kana/kanji,
        // estimate reading time by non-whitespace characters at 500 chars per minute.
        if (self::isJapaneseText($text)) {
            $chars = mb_strlen((string) preg_replace('/\s+/u', '', $text), 'UTF-8');
            if ($chars < self::MIN_JAPANESE_CHARS) {
                return null;
            }

            return max(1, (int) round($chars / self::JAPANESE_CHARS_PER_MINUTE));
        }

        $words = (int) preg_match_all('/[\p{L}\p{N}]+/u', $text);
        if ($words < (int) config('reading_time.min_words', 80)) {
            return null;
        }

        $wpm = max(1, (int) config('reading_time.words_per_minute', 220));

        return max(1, (int) round($words / $wpm));
    }

    public static function isJapaneseText(string $text): bool
    {
        $jpCount = (int) preg_match_all('/[\x{3040}-\x{309F}\x{30A0}-\x{30FF}\x{3400}-\x{4DBF}\x{4E00}-\x{9FFF}]/u', $text);
        $letterCount = (int) preg_match_all('/\p{L}/u', $text);

        return $letterCount > 0 && ($jpCount / $letterCount) > 0.5;
    }

    private function storeFailed(?string $host, int $attempts): void
    {
        $this->storeArticleText(ArticleText::STATUS_FAILED, $host, [], 0, $attempts);
    }

    /**
     * @param  array<int, string>  $paragraphs
     */
    private function storeArticleText(string $status, ?string $host, array $paragraphs, int $chars, int $attempts): void
    {
        ArticleText::updateOrCreate(
            ['_id' => $this->articleId],
            [
                'paragraphs' => $paragraphs,
                'status' => $status,
                'host' => $host,
                'chars' => $chars,
                'fetched_at' => now(),
                'attempts' => $attempts,
            ],
        );
    }
}
