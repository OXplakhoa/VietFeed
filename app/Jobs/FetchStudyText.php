<?php

namespace App\Jobs;

use App\Models\StudyItem;
use App\Support\StudyText;
use Dom\HTMLDocument;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Redis;

class FetchStudyText implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [15, 60, 180];

    public function __construct(public string $studyItemId)
    {
        $this->onQueue((string) config('study.queue', 'images'));
    }

    public function uniqueId(): string
    {
        return $this->studyItemId;
    }

    public function handle(): void
    {
        $item = StudyItem::find($this->studyItemId);

        if ($item === null) {
            return;
        }

        if ($item->status === StudyItem::STATUS_READY && $item->origin === StudyItem::ORIGIN_CAPTURE) {
            return;
        }

        $canonicalHost = StudyText::allowedFetchHost($item->source_url);

        if ($canonicalHost === null) {
            $this->markFailed($item);

            return;
        }

        $requests = max(1, (int) config('study.rate_limit.requests', 1));
        $perSeconds = max(1, (int) config('study.rate_limit.per_seconds', 2));

        Redis::throttle("study:host:{$canonicalHost}")
            ->allow($requests)
            ->every($perSeconds)
            ->block($perSeconds + 1)
            ->then(
                fn () => $this->fetchAndStore($item, $canonicalHost),
                fn () => $this->release($perSeconds),
            );
    }

    public function failed(\Throwable $e): void
    {
        $item = StudyItem::find($this->studyItemId);

        if ($item !== null && $item->status === StudyItem::STATUS_FETCHING) {
            $this->markFailed($item);
        }
    }

    private function fetchAndStore(StudyItem $item, string $initialHost): void
    {
        $hosts = (array) config('study.hosts', []);
        $maxBytes = max(1, (int) config('study.max_body_bytes', 3 * 1024 * 1024));
        $currentUrl = (string) $item->source_url;
        $finalHost = $initialHost;
        $response = null;

        try {
            for ($hop = 0; $hop <= 3; $hop++) {
                $canonicalHost = StudyText::allowedFetchHost($currentUrl);
                if ($canonicalHost === null) {
                    $this->markFailed($item);

                    return;
                }

                $finalHost = $canonicalHost;
                $response = $this->httpGet($currentUrl, $maxBytes);

                if (in_array($response->status(), [301, 302, 303, 307, 308], true)) {
                    $location = $response->header('Location');
                    if (! is_string($location) || $location === '' || $hop === 3) {
                        $this->markFailed($item);

                        return;
                    }

                    $nextUrl = $this->resolveRedirectUrl($currentUrl, $location);
                    if ($nextUrl === null || StudyText::allowedFetchHost($nextUrl) === null) {
                        $this->markFailed($item);

                        return;
                    }

                    $currentUrl = $nextUrl;

                    continue;
                }

                break;
            }
        } catch (\Throwable $e) {
            $previous = $e->getPrevious();
            if (
                $e instanceof \UnexpectedValueException
                || $e instanceof \OverflowException
                || $previous instanceof \UnexpectedValueException
                || $previous instanceof \OverflowException
            ) {
                $this->markFailed($item);

                return;
            }

            if ($this->attempts() >= $this->tries) {
                $this->markFailed($item);
            }

            throw $e;
        }

        if ($response === null) {
            $this->markFailed($item);

            return;
        }

        if ($response->status() === 429 || $response->serverError()) {
            if ($this->attempts() >= $this->tries) {
                $this->markFailed($item);
            }

            $response->throw();
        }

        if (! $response->successful()) {
            $this->markFailed($item);

            return;
        }

        $contentType = (string) $response->header('Content-Type');
        if ($contentType !== '' && stripos($contentType, 'html') === false) {
            $this->markFailed($item);

            return;
        }

        if ((int) $response->header('Content-Length') > $maxBytes) {
            $this->markFailed($item);

            return;
        }

        $html = $response->body();
        if ($html === '' || strlen($html) > $maxBytes) {
            $this->markFailed($item);

            return;
        }

        try {
            $doc = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        } catch (\Throwable) {
            $this->markFailed($item);

            return;
        }

        $hostSelector = (string) ($hosts[$finalHost] ?? '');
        $selectors = array_values(array_unique(array_filter(array_merge(
            [$hostSelector],
            (array) config('study.fallback_selectors', ['main', 'article']),
        ))));

        $minChars = max(1, (int) config('study.min_paragraph_chars', 20));
        $paragraphs = [];

        foreach ($selectors as $selector) {
            $container = $doc->querySelector((string) $selector);
            if ($container === null) {
                continue;
            }

            $rawParagraphs = [];
            foreach ($container->querySelectorAll('p') as $paragraph) {
                if ($paragraph->closest('nav, footer, aside, header, figure, figcaption, ul, ol, script, style, noscript') !== null) {
                    continue;
                }

                $text = trim((string) preg_replace('/[\p{Z}\s]+/u', ' ', (string) $paragraph->textContent));
                if (mb_strlen($text, 'UTF-8') >= $minChars) {
                    $rawParagraphs[] = $text;
                }
            }

            $cleaned = StudyText::clean($rawParagraphs);
            if ($cleaned !== []) {
                $paragraphs = $cleaned;

                break;
            }
        }

        if ($paragraphs === []) {
            $this->markFailed($item);

            return;
        }

        $edition = $item->article?->source?->edition;
        $lang = StudyText::detectLang(array_merge([$item->title], $paragraphs), $edition);

        $item->update([
            'paragraphs' => $paragraphs,
            'lang' => $lang,
            'origin' => StudyItem::ORIGIN_FETCH,
            'status' => StudyItem::STATUS_READY,
        ]);
    }

    private function httpGet(string $url, int $maxBytes): Response
    {
        return Http::withUserAgent((string) config('study.user_agent', 'VietFeedBot/1.0 (+https://vietfeed.app)'))
            ->withHeaders([
                'Accept-Language' => 'en,ja;q=0.8',
                'Accept' => 'text/html,application/xhtml+xml',
            ])
            ->timeout(max(1, (int) config('study.timeout_seconds', 10)))
            ->withOptions([
                'allow_redirects' => false,
                'progress' => function (int|float $downloadTotal, int|float $downloadedBytes) use ($maxBytes): void {
                    if ($downloadTotal > $maxBytes || $downloadedBytes > $maxBytes) {
                        throw new \OverflowException('Response body too large');
                    }
                },
            ])
            ->get($url);
    }

    private function resolveRedirectUrl(string $baseUrl, string $location): ?string
    {
        $location = trim($location);
        if ($location === '') {
            return null;
        }

        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }

        if (str_starts_with($location, '//')) {
            return 'https:'.$location;
        }

        $base = parse_url($baseUrl);
        if (! is_array($base) || ! isset($base['host'])) {
            return null;
        }

        $origin = 'https://'.$base['host'].(isset($base['port']) ? ':'.$base['port'] : '');

        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }

        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $location)) {
            return null;
        }

        $basePath = (string) ($base['path'] ?? '/');
        $dir = preg_replace('#/[^/]*$#', '/', $basePath);

        return $origin.$dir.$location;
    }

    private function markFailed(StudyItem $item): void
    {
        $item->update([
            'status' => StudyItem::STATUS_FAILED,
        ]);
    }
}
