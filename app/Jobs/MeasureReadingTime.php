<?php

namespace App\Jobs;

use App\Models\Article;
use Dom\HTMLDocument;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;

class MeasureReadingTime implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300, 900];

    public function __construct(public string $articleId) {}

    public function uniqueId(): string
    {
        return $this->articleId;
    }

    public function handle(): void
    {
        $article = Article::find($this->articleId);

        if ($article === null || $article->reading_minutes !== null) {
            return;
        }

        $hosts = (array) config('reading_time.hosts', []);
        $canonicalHost = $this->resolveAllowedHost($article->original_url, $hosts);

        if ($canonicalHost === null) {
            return;
        }

        $requests = max(1, (int) config('reading_time.rate_limit.requests', 1));
        $perSeconds = max(1, (int) config('reading_time.rate_limit.per_seconds', 2));

        Redis::throttle("reading-time:host:{$canonicalHost}")
            ->allow($requests)
            ->every($perSeconds)
            ->block($perSeconds + 1)
            ->then(
                fn () => $this->measureAndStore($article, (string) $hosts[$canonicalHost]),
                fn () => $this->release($perSeconds),
            );
    }

    private function resolveAllowedHost(mixed $url, array $hosts): ?string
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

        if ($canonicalHost === '' || ! array_key_exists($canonicalHost, $hosts)) {
            return null;
        }

        return $canonicalHost;
    }

    private function measureAndStore(Article $article, string $hostSelector): void
    {
        $hosts = (array) config('reading_time.hosts', []);
        $maxBytes = max(1, (int) config('reading_time.max_body_bytes', 3 * 1024 * 1024));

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
                        'on_redirect' => function ($request, $response, $uri) use ($hosts): void {
                            if ($this->resolveAllowedHost((string) $uri, $hosts) === null) {
                                throw new \UnexpectedValueException('Disallowed redirect host');
                            }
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
                return;
            }

            throw $e;
        }

        if ($response->status() === 429 || $response->serverError()) {
            $response->throw();
        }

        if (! $response->successful()) {
            return;
        }

        $contentType = (string) $response->header('Content-Type');
        if ($contentType !== '' && stripos($contentType, 'html') === false) {
            return;
        }

        if ((int) $response->header('Content-Length') > $maxBytes) {
            return;
        }

        $html = $response->body();
        if ($html === '' || strlen($html) > $maxBytes) {
            return;
        }

        try {
            $doc = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        } catch (\Throwable) {
            return;
        }

        $selectors = array_values(array_unique(array_filter(array_merge(
            [$hostSelector],
            (array) config('reading_time.fallback_selectors', ['[itemprop="articleBody"]', 'article']),
        ))));

        $body = null;
        foreach ($selectors as $selector) {
            $candidate = $doc->querySelector((string) $selector);
            if ($candidate !== null) {
                $body = $candidate;

                break;
            }
        }

        if ($body === null) {
            return;
        }

        $words = 0;
        foreach ($body->querySelectorAll('p') as $paragraph) {
            $count = preg_match_all('/[\p{L}\p{N}]+/u', $paragraph->textContent);
            if ($count !== false) {
                $words += $count;
            }
        }

        if ($words < (int) config('reading_time.min_words', 80)) {
            return;
        }

        $wpm = max(1, (int) config('reading_time.words_per_minute', 220));
        $minutes = max(1, (int) round($words / $wpm));

        Article::whereKey($article->getKey())->update(['reading_minutes' => $minutes]);
    }
}
