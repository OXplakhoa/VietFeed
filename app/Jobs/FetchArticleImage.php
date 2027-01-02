<?php

namespace App\Jobs;

use App\Models\Article;
use Dom\HTMLDocument;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;

class FetchArticleImage implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** A worker that died must not keep the lock for good. */
    public int $uniqueFor = 3600;

    public array $backoff = [60, 300, 900];

    public function __construct(public string $articleId)
    {
        // Own queue: slow publisher pages must never hold up feed fetches on `default`.
        $this->onQueue('images');
    }

    public function uniqueId(): string
    {
        return $this->articleId;
    }

    public function handle(): void
    {
        $article = Article::find($this->articleId);

        if ($article === null || filled($article->image_url)) {
            return;
        }

        $hosts = (array) config('article_images.hosts', []);
        $host = $this->resolveAllowedHost($article->original_url, $hosts);

        if ($host === null) {
            return;
        }

        $requests = max(1, (int) config('article_images.rate_limit.requests', 1));
        $perSeconds = max(1, (int) config('article_images.rate_limit.per_seconds', 2));

        Redis::throttle("article-image:host:{$host}")
            ->allow($requests)
            ->every($perSeconds)
            ->block($perSeconds + 1)
            ->then(
                fn () => $this->fetchAndStore($article, $hosts),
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
        $allowedHosts = array_map(
            static fn (mixed $h): string => strtolower(rtrim((string) $h, '.')),
            $hosts
        );

        if ($host === '' || ! in_array($host, $allowedHosts, true)) {
            return null;
        }

        return $host;
    }

    private function fetchAndStore(Article $article, array $hosts): void
    {
        $maxBytes = max(1, (int) config('article_images.max_body_bytes', 3 * 1024 * 1024));

        try {
            $response = Http::withUserAgent((string) config('article_images.user_agent', 'VietFeedBot/1.0 (+https://vietfeed.app)'))
                ->withHeaders([
                    'Accept-Language' => 'ja,en;q=0.8',
                    'Accept' => 'text/html,application/xhtml+xml',
                ])
                ->timeout(max(1, (int) config('article_images.timeout_seconds', 10)))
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

        $imageUrl = $this->extractImageUrl($doc);
        if ($imageUrl === null) {
            return;
        }

        Article::whereKey($article->getKey())
            ->where(fn ($q) => $q->whereNull('image_url')->orWhere('image_url', ''))
            ->update(['image_url' => $imageUrl]);
    }

    private function extractImageUrl(HTMLDocument $doc): ?string
    {
        foreach (['meta[property="og:image"]', 'meta[name="twitter:image"]'] as $selector) {
            foreach ($doc->querySelectorAll($selector) as $meta) {
                $candidate = $this->validateImageUrl($meta->getAttribute('content'));
                if ($candidate !== null) {
                    return $candidate;
                }
            }
        }

        return null;
    }

    private function validateImageUrl(?string $raw): ?string
    {
        if (! is_string($raw)) {
            return null;
        }

        $url = trim($raw);
        if ($url === '' || strlen($url) > 2048 || preg_match('/\s/', $url) === 1) {
            return null;
        }

        $parts = parse_url($url);
        if (! is_array($parts)) {
            return null;
        }

        if (strtolower($parts['scheme'] ?? '') !== 'https') {
            return null;
        }

        if (($parts['host'] ?? '') === '' || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        return $url;
    }
}
