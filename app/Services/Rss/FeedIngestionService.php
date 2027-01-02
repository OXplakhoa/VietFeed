<?php

namespace App\Services\Rss;

use App\Jobs\FetchArticleImage;
use App\Jobs\MeasureReadingTime;
use App\Models\Article;
use App\Models\ArticleText;
use App\Models\Source;
use App\Services\Rss\Exceptions\FeedFetchException;
use App\SourceHistory\SourceFetchAttempt;
use App\SourceHistory\SourceFetchHistory;
use App\Support\ArticleExtractor;
use App\Support\ArticleSlug;
use App\Support\StudyText;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class FeedIngestionService
{
    private const RSS_1_NS = 'http://purl.org/rss/1.0/';

    private const DC_NS = 'http://purl.org/dc/elements/1.1/';

    private const CONTENT_NS = 'http://purl.org/rss/1.0/modules/content/';

    /** Global Voices' shared account for writers without one of their own. */
    private const UNNAMED_WRITER = 'Guest Contributor';

    private const MAX_CREDITED_PEOPLE = 20;

    public function __construct(private SourceFetchHistory $history) {}

    public function fetchSource(Source $source, string $runType = 'scheduled_fetch', ?SourceFetchAttempt $attempt = null, int $execution = 1): FeedRunResult
    {
        $startedAt = now();
        $attempt ??= SourceFetchAttempt::begin($source->id, $runType, $startedAt);
        $revision = 2 * $execution;
        $this->history->publish($attempt, $revision - 1, [
            'status' => 'running',
            'fetch_started_at' => $execution === 1 ? $startedAt : null,
        ]);

        try {
            [$response, $items, $isRdf] = $this->requestFeedItems($source);
            $metrics = $this->buildMetrics($items, $source, false, $isRdf);
            $durationMs = $this->durationMs($startedAt);

            if ($metrics['valid_items'] === 0) {
                throw new FeedFetchException('Feed has no valid items to import.', 'no_valid_items');
            }

            $status = $this->determineOutcomeStatus($metrics, $durationMs);

            $result = new FeedRunResult(
                status: $status,
                httpStatus: $response->status(),
                itemsFound: $metrics['items_found'],
                itemsCreated: $metrics['items_created'],
                itemsUpdated: $metrics['items_updated'],
                validItems: $metrics['valid_items'],
                invalidItems: $metrics['invalid_items'],
                missingImageCount: $metrics['missing_image_count'],
                dateParseErrorCount: $metrics['date_parse_error_count'],
                duplicateCount: $metrics['duplicate_count'],
                durationMs: $durationMs,
                sampleItems: $metrics['sample_items'],
            );

            $this->syncSuccessfulRun($source, $attempt, $startedAt, $result, $revision);

            return $result;
        } catch (FeedFetchException $e) {
            $this->syncFailedRun($source, $attempt, $startedAt, $e, $revision);
            throw $e;
        } catch (\Throwable $e) {
            $wrapped = new FeedFetchException($e->getMessage(), 'unexpected_error');
            $this->syncFailedRun($source, $attempt, $startedAt, $wrapped, $revision);
            throw $wrapped;
        }
    }

    public function testSource(Source $source): FeedTestResult
    {
        $startedAt = now();
        $attempt = SourceFetchAttempt::begin($source->id, 'rss_test', $startedAt);
        $this->history->publish($attempt, 1, ['status' => 'running', 'fetch_started_at' => $startedAt]);

        try {
            [$response, $items, $isRdf] = $this->requestFeedItems($source);
            $metrics = $this->buildMetrics($items, $source, true, $isRdf);
            $durationMs = $this->durationMs($startedAt);
            $status = $metrics['valid_items'] > 0 ? $this->determineOutcomeStatus($metrics, $durationMs) : 'failed';

            $result = new FeedTestResult(
                status: $status,
                httpStatus: $response->status(),
                itemsFound: $metrics['items_found'],
                validItems: $metrics['valid_items'],
                invalidItems: $metrics['invalid_items'],
                missingImageCount: $metrics['missing_image_count'],
                dateParseErrorCount: $metrics['date_parse_error_count'],
                durationMs: $durationMs,
                sampleItems: $metrics['sample_items'],
            );

            $this->history->publish($attempt, 2, [
                'status' => $result->status,
                'http_status' => $result->httpStatus,
                'items_found' => $result->itemsFound,
                'valid_items' => $result->validItems,
                'invalid_items' => $result->invalidItems,
                'missing_image_count' => $result->missingImageCount,
                'date_parse_error_count' => $result->dateParseErrorCount,
                'duration_ms' => $result->durationMs,
                'fetch_started_at' => $startedAt,
                'finished_at' => now(),
            ]);

            return $result;
        } catch (\Throwable $e) {
            if (! $e instanceof FeedFetchException) {
                report($e);
                $e = new FeedFetchException($e->getMessage(), 'unexpected_error');
            }
            $durationMs = $this->durationMs($startedAt);
            $this->history->publish($attempt, 2, [
                'status' => 'failed',
                'error_type' => $e->errorType,
                'error_message' => Str::limit($e->getMessage(), 1000),
                'http_status' => $e->httpStatus,
                'duration_ms' => $durationMs,
                'fetch_started_at' => $startedAt,
                'finished_at' => now(),
            ]);

            return new FeedTestResult(
                status: 'failed',
                httpStatus: $e->httpStatus,
                itemsFound: 0,
                validItems: 0,
                invalidItems: 0,
                missingImageCount: 0,
                dateParseErrorCount: 0,
                durationMs: $durationMs,
                errorType: $e->errorType,
                errorMessage: $e->getMessage(),
            );
        }
    }

    private function requestFeedItems(Source $source): array
    {
        if (blank($source->feed_url)) {
            throw new FeedFetchException('Source has no feed URL configured.', 'missing_feed_url');
        }

        $request = Http::accept('application/rss+xml, application/xml, text/xml')
            ->withUserAgent('Mozilla/5.0 (compatible; VietFeedBot/1.0; +https://vietfeed.test)')
            ->connectTimeout(5)
            ->timeout(15);

        try {
            $response = $request->get($source->feed_url);

            // Some Vietnamese news sites, e.g. Lao Động, return a small HTML page that sets
            // a Cloudrity cookie on the first request, then serves the XML feed on reload.
            // Never retry immediately on 429 or 5xx responses.
            if ($response->status() !== 429 && ! $response->serverError()
                && ($cookie = $this->extractJavascriptCookie($response->body()))) {
                $response = $request->withHeader('Cookie', $cookie)->get($source->feed_url);
            }
        } catch (ConnectionException $e) {
            throw new FeedFetchException('Connection to feed failed or timed out.', 'connection_error', true);
        }

        if (! $response->successful()) {
            $status = $response->status();
            $retryable = in_array($status, [429, 500, 502, 503, 504], true);
            $retryAfter = in_array($status, [429, 503], true)
                ? $this->parseRetryAfterSeconds($response->header('Retry-After'))
                : null;
            $message = $retryAfter !== null ? "HTTP {$status} (Retry-After: {$retryAfter}s)" : "HTTP {$status}";

            throw new FeedFetchException($message, 'http_error', $retryable, $status, $retryAfter);
        }

        $xml = @simplexml_load_string($response->body(), 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NOERROR | LIBXML_NOWARNING);

        if ($xml === false) {
            throw new FeedFetchException('HTTP 200 but XML could not be parsed.', 'invalid_xml', false, $response->status());
        }

        $items = $xml->channel->item ?? null;
        $itemsArray = is_iterable($items) ? iterator_to_array($items, false) : [];
        $isRdf = false;

        if ($itemsArray === []) {
            $rdfItems = $xml->children(self::RSS_1_NS)->item ?? null;
            $itemsArray = is_iterable($rdfItems) ? iterator_to_array($rdfItems, false) : [];
            $isRdf = $itemsArray !== [];
        }

        if (count($itemsArray) === 0) {
            throw new FeedFetchException('Feed returned zero items.', 'empty_feed', false, $response->status());
        }

        return [$response, $itemsArray, $isRdf];
    }

    private function parseRetryAfterSeconds(?string $header): ?int
    {
        $value = trim((string) $header);
        if ($value === '') {
            return null;
        }

        if (ctype_digit($value)) {
            return max(1, (int) $value);
        }

        if (is_numeric($value)) {
            return null;
        }

        try {
            $until = Carbon::parse($value, 'UTC');

            return max(1, (int) ceil(now()->diffInSeconds($until, false)));
        } catch (\Throwable) {
            return null;
        }
    }

    private function extractJavascriptCookie(string $body): ?string
    {
        if (! str_contains($body, 'document.cookie')) {
            return null;
        }

        if (preg_match('/document\.cookie\s*=\s*"([^"\r\n]+)"/', $body, $matches)) {
            return explode(';', $matches[1], 2)[0];
        }

        return null;
    }

    private function buildMetrics(array $items, Source $source, bool $dryRun, bool $isRdf = false): array
    {
        $metrics = [
            'items_found' => count($items),
            'items_created' => 0,
            'items_updated' => 0,
            'valid_items' => 0,
            'invalid_items' => 0,
            'missing_image_count' => 0,
            'date_parse_error_count' => 0,
            'duplicate_count' => 0,
            'sample_items' => [],
        ];

        $feedTextHosts = (array) config('reading_time.feed_text', []);
        $sourceFeedHost = MeasureReadingTime::feedTextHost($source->feed_url);

        foreach ($items as $item) {
            $rss = $isRdf ? $item->children(self::RSS_1_NS) : $item;
            $url = trim((string) $rss->link);
            $title = $this->decode((string) $rss->title);

            // The address becomes a link on the page, so only a web address is taken.
            if (blank($title) || ! $this->isWebUrl($url)) {
                $metrics['invalid_items']++;

                continue;
            }

            $url = $this->normalizeArticleUrl($url);
            $feedTextHost = MeasureReadingTime::feedTextHost($url);
            $feedTextConfig = ($feedTextHost !== null && is_array($feedTextHosts[$feedTextHost] ?? null))
                ? $feedTextHosts[$feedTextHost]
                : null;
            $stripImages = $feedTextConfig !== null && (bool) ($feedTextConfig['strip_images'] ?? true);

            $description = $this->extractDescription($rss);
            $imageUrl = $stripImages ? null : $this->extractImage($item, $rss);
            $rawDate = (string) $rss->pubDate;
            if (blank($rawDate)) {
                $rawDate = (string) $item->children(self::DC_NS)->date;
            }
            $publishedAt = $this->parseDate($rawDate);

            if ($imageUrl === null) {
                $metrics['missing_image_count']++;
            }

            if (filled($rawDate) && $publishedAt === null) {
                $metrics['date_parse_error_count']++;
            }

            $metrics['valid_items']++;

            if (count($metrics['sample_items']) < 3) {
                $metrics['sample_items'][] = [
                    'title' => $title,
                    'link' => $url,
                ];
            }

            if ($dryRun) {
                continue;
            }

            // Only the site's own feed may supply its licensed text, not another feed that links to it.
            $feedTextPayload = ($feedTextConfig !== null && $feedTextHost === $sourceFeedHost)
                ? $this->extractFeedText($item, $feedTextHost, $feedTextConfig)
                : null;

            $existing = Article::where('original_url', $url)->first();
            $articleData = [
                'source_id' => $source->id,
                'category_id' => $source->category_id,
                'title' => $title,
                'slug' => $this->uniqueSlug($title, $url),
                'description' => $description,
                'image_url' => $stripImages ? null : ($imageUrl ?? $existing?->image_url),
                'published_at' => $publishedAt ?? $existing?->published_at,
            ];
            if ($feedTextPayload !== null && $feedTextPayload['reading_minutes'] !== null) {
                $articleData['reading_minutes'] = $feedTextPayload['reading_minutes'];
            }

            $article = Article::updateOrCreate(
                ['original_url' => $url],
                $articleData,
            );

            if ($feedTextPayload !== null) {
                ArticleText::updateOrCreate(
                    ['_id' => (string) $article->getKey()],
                    $feedTextPayload['article_text'],
                );
            }

            if ($existing || ! $article->wasRecentlyCreated) {
                $metrics['items_updated']++;
                $metrics['duplicate_count']++;
            } else {
                $metrics['items_created']++;
                if ($feedTextHost === null) {
                    MeasureReadingTime::dispatch((string) $article->getKey());
                }
                if (! $stripImages && blank($imageUrl) && $this->isImageFetchAllowlisted($url)) {
                    FetchArticleImage::dispatch((string) $article->getKey());
                }
            }
        }

        return $metrics;
    }

    private function isWebUrl(string $url): bool
    {
        return preg_match('#^https?://[^/\s]#i', $url) === 1;
    }

    private function normalizeArticleUrl(string $url): string
    {
        $parts = parse_url($url);
        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'http') {
            return $url;
        }

        $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));
        $allowedHosts = array_map(
            static fn (mixed $h): string => strtolower(rtrim((string) $h, '.')),
            (array) config('article_images.hosts', [])
        );

        if ($host === '' || ! in_array($host, $allowedHosts, true)) {
            return $url;
        }

        return (string) preg_replace('/^http:\/\//i', 'https://', $url, 1);
    }

    private function isImageFetchAllowlisted(string $url): bool
    {
        $parts = parse_url($url);
        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https') {
            return false;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        if (isset($parts['port']) && (int) $parts['port'] !== 443) {
            return false;
        }

        $host = strtolower(rtrim((string) ($parts['host'] ?? ''), '.'));
        $allowedHosts = array_map(
            static fn (mixed $h): string => strtolower(rtrim((string) $h, '.')),
            (array) config('article_images.hosts', [])
        );

        return $host !== '' && in_array($host, $allowedHosts, true);
    }

    private function syncSuccessfulRun(Source $source, SourceFetchAttempt $attempt, Carbon $startedAt, FeedRunResult $result, int $revision): void
    {
        $now = now();

        $source->forceFill([
            'last_fetched_at' => $now,
            'last_fetch_outcome' => $result->status,
            'last_error_type' => null,
            'last_error_message' => null,
            'last_successful_fetch_at' => $now,
            'consecutive_failures' => 0,
            'last_items_found' => $result->itemsFound,
            'last_valid_items' => $result->validItems,
            'last_duplicate_count' => $result->duplicateCount,
            'last_duration_ms' => $result->durationMs,
        ])->save();

        $this->history->publish($attempt, $revision, [
            'status' => $result->status,
            'http_status' => $result->httpStatus,
            'items_found' => $result->itemsFound,
            'items_created' => $result->itemsCreated,
            'items_updated' => $result->itemsUpdated,
            'valid_items' => $result->validItems,
            'invalid_items' => $result->invalidItems,
            'missing_image_count' => $result->missingImageCount,
            'date_parse_error_count' => $result->dateParseErrorCount,
            'duplicate_count' => $result->duplicateCount,
            'duration_ms' => $result->durationMs,
            'error_type' => null,
            'error_message' => null,
            'fetch_started_at' => $revision === 2 ? $startedAt : null,
            'finished_at' => $now,
        ]);
    }

    private function syncFailedRun(Source $source, SourceFetchAttempt $attempt, Carbon $startedAt, FeedFetchException $e, int $revision): void
    {
        $now = now();
        $durationMs = $this->durationMs($startedAt);

        $source->forceFill([
            'last_fetch_outcome' => 'failed',
            'last_error_type' => $e->errorType,
            'last_error_message' => Str::limit($e->getMessage(), 1000),
            'last_failed_fetch_at' => $now,
            'consecutive_failures' => $source->consecutive_failures + 1,
            'last_duration_ms' => $durationMs,
        ])->save();

        $this->history->publish($attempt, $revision, [
            'status' => 'failed',
            'error_type' => $e->errorType,
            'error_message' => Str::limit($e->getMessage(), 1000),
            'http_status' => $e->httpStatus,
            'duration_ms' => $durationMs,
            'fetch_started_at' => $revision === 2 ? $startedAt : null,
            'finished_at' => $now,
        ]);
    }

    private function determineOutcomeStatus(array $metrics, int $durationMs): string
    {
        $warningConfig = config('source_health.warning');

        if ($metrics['items_found'] === 0) {
            return 'failed';
        }

        $validRate = $metrics['items_found'] > 0 ? $metrics['valid_items'] / $metrics['items_found'] : 0;
        $duplicateRate = $metrics['valid_items'] > 0 ? $metrics['duplicate_count'] / $metrics['valid_items'] : 0;

        if (
            $validRate < ($warningConfig['valid_item_rate_below'] ?? 0.8)
            || $duplicateRate > ($warningConfig['duplicate_rate_above'] ?? 0.9)
            || $durationMs > ($warningConfig['slow_duration_ms_above'] ?? 10000)
        ) {
            return 'warning';
        }

        return 'success';
    }

    private function durationMs(Carbon $startedAt): int
    {
        return max(1, (int) $startedAt->diffInMilliseconds(now()));
    }

    private function uniqueSlug(string $title, string $url): string
    {
        return ArticleSlug::base($title).'-'.substr(md5($url), 0, 8);
    }

    private function extractDescription(\SimpleXMLElement $rss): string
    {
        $html = (string) $rss->description;

        // The Guardian sends several paragraphs plus a "Continue reading..." link: the first paragraph is the standfirst.
        $html = (string) preg_replace('#<a\b[^>]*>\s*Continue reading\W*</a>#iu', '', $html);
        if (preg_match_all('#<p\b[^>]*>(.*?)</p>#isu', $html, $paragraphs) >= 2) {
            foreach ($paragraphs[1] as $paragraph) {
                if (trim(strip_tags($paragraph)) !== '') {
                    $html = $paragraph;
                    break;
                }
            }
        }

        // Keep words from neighbouring blocks apart once the tags are gone.
        $text = strip_tags((string) preg_replace('#<(?:br\s*/?|/p|/li|/div|/h\d)>#i', ' ', $html));

        return (string) preg_replace('/\s+/u', ' ', $this->decode($text));
    }

    private function decode(string $raw): string
    {
        return trim(html_entity_decode($raw, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private function extractImage(\SimpleXMLElement $item, \SimpleXMLElement $rss): ?string
    {
        if (! empty($rss->enclosure['url']) && str_contains((string) $rss->enclosure['type'], 'image')) {
            return (string) $rss->enclosure['url'];
        }

        $namespaces = $item->getNamespaces(true);
        if (isset($namespaces['media'])) {
            $media = $item->children($namespaces['media']);
            // The Guardian lists several sizes and the first is a tiny thumbnail: take the widest.
            $best = null;
            $bestWidth = -1;
            // Plain attributes on a namespaced element must be read through attributes(): $node['url'] looks in the media namespace.
            foreach ($media->content as $content) {
                $attrs = $content->attributes();
                $url = (string) ($attrs['url'] ?? '');
                $kind = strtolower((string) ($attrs['medium'] ?? '') ?: (string) ($attrs['type'] ?? ''));
                if ($kind !== '' && ! str_starts_with($kind, 'image')) {
                    continue; // a video or a sound
                }
                $width = (int) ($attrs['width'] ?? 0);
                if ($url !== '' && $width > $bestWidth) {
                    $best = $url;
                    $bestWidth = $width;
                }
            }
            if ($best !== null) {
                return $best;
            }
            // BBC uses media:thumbnail.
            $thumbnail = isset($media->thumbnail) ? (string) ($media->thumbnail->attributes()['url'] ?? '') : '';
            if ($thumbnail !== '') {
                // BBC thumbnails are 240px; its image service serves the same picture at 976px.
                return (string) preg_replace('#^(https://ichef\.bbci\.co\.uk/(?:ace|news)/standard/)\d+/#', '${1}976/', $thumbnail);
            }
        }

        $desc = (string) $rss->description;
        if (preg_match('/<img\b[^>]*\ssrc=["\']([^"\']+)["\']/i', $desc, $matches)) {
            return html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return null;
    }

    private function parseDate(string $raw): ?Carbon
    {
        if (blank($raw)) {
            return null;
        }

        try {
            return Carbon::parse($raw);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array{article_text: array<string, mixed>, reading_minutes: ?int}|null
     */
    private function extractFeedText(\SimpleXMLElement $item, string $host, array $config): ?array
    {
        $html = (string) $item->children(self::CONTENT_NS)->encoded;
        if ($html === '') {
            return null;
        }

        $extracted = ArticleExtractor::fromFeedHtml($html);
        $paragraphs = $extracted['paragraphs'];
        // A partner's article is not the feed's own to license, so its text is left to the partner.
        if ($paragraphs === [] || $extracted['republished']) {
            return null;
        }

        $creator = $this->cleanPersonName((string) $item->children(self::DC_NS)->creator);
        $byline = $this->cleanPersonName($extracted['byline']);
        $writers = $this->joinPersonNames($extracted['authors']);
        $translator = $this->joinPersonNames($extracted['translators'])
            ?? (($config['creator_role'] ?? 'author') === 'translator' ? $creator : null);

        // The feed's creator of a translation is its translator, never the writer.
        $author = ($byline !== self::UNNAMED_WRITER ? $byline : null)
            ?? $writers
            ?? ($translator === null ? $creator : null);

        $license = is_string($config['license'] ?? null) && trim($config['license']) !== ''
            ? trim($config['license'])
            : null;
        $licenseUrl = StudyText::normalizeUrl(is_string($config['license_url'] ?? null) ? $config['license_url'] : null);

        return [
            'reading_minutes' => MeasureReadingTime::estimateReadingMinutes($paragraphs),
            'article_text' => [
                'paragraphs' => $paragraphs,
                'status' => ArticleText::STATUS_READY,
                'host' => $host,
                'chars' => mb_strlen(implode('', $paragraphs), 'UTF-8'),
                'fetched_at' => now(),
                'attempts' => 0,
                'author' => $author,
                'translator' => $translator,
                'original_url' => $this->originalPostUrl($extracted['original_url'], $config['original_site'] ?? null),
                'license' => $license,
                'license_url' => $licenseUrl,
                'changed' => true,
            ],
        ];
    }

    /** @param list<string> $names */
    private function joinPersonNames(array $names): ?string
    {
        $clean = array_filter(
            array_map($this->cleanPersonName(...), array_slice($names, 0, self::MAX_CREDITED_PEOPLE)),
            fn (?string $name): bool => $name !== null && $name !== self::UNNAMED_WRITER,
        );

        return $clean !== [] ? implode(', ', array_unique($clean)) : null;
    }

    private function originalPostUrl(?string $url, mixed $site): ?string
    {
        $url = StudyText::normalizeUrl($url);
        $host = StudyText::hostOf($url);

        return is_string($site) && $host !== null && ($host === $site || str_ends_with($host, '.'.$site)) ? $url : null;
    }

    private function cleanPersonName(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $clean = trim(mb_substr(StudyText::cleanTitle($raw), 0, 120, 'UTF-8'));

        return $clean !== '' ? $clean : null;
    }
}
