<?php

namespace App\Search;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * HTTP client for the external vietfeed-search service (Hadoop-built inverted index, TF-IDF/BM25).
 *
 * Every call is best-effort: when the feature flag is off, the service is down, slow (short timeout)
 * or answers with an error, the methods return null and callers fall back to the existing LIKE search
 * and category-based related articles.
 */
class RankedSearchClient
{
    public const RANKERS = ['tfidf', 'bm25'];

    private array $config;

    public function __construct(?array $config = null)
    {
        $this->config = $config ?? (array) config('services.vietfeed_search', []);
    }

    public function enabled(): bool
    {
        return (bool) ($this->config['enabled'] ?? false) && ($this->config['url'] ?? '') !== '';
    }

    /**
     * @return array{results: list<array{doc_id: string, score: float}>, took_ms: float, version: ?string, terms: list<string>}|null
     */
    public function search(string $query, string $ranker, int $k): ?array
    {
        if (! in_array($ranker, self::RANKERS, true)) {
            return null;
        }
        $params = ['q' => $query, 'ranker' => $ranker, 'k' => $k];
        // News search: newer stories get a boost; an old but very relevant story keeps at least half its score.
        $halfLife = (float) ($this->config['fresh_half_life'] ?? 0);
        if ($halfLife > 0) {
            $params['fresh'] = 'true';
            $params['half_life'] = $halfLife;
        }
        $body = $this->get('/search', $params);

        return $body === null ? null : $this->normalize($body);
    }

    /**
     * @return array{results: list<array{doc_id: string, score: float}>, took_ms: float, version: ?string}|null
     */
    public function related(string $articleId, int $k): ?array
    {
        $body = $this->get('/related/'.rawurlencode($articleId), ['k' => $k]);

        return $body === null ? null : $this->normalize($body);
    }

    private function get(string $path, array $query): ?array
    {
        if (! $this->enabled()) {
            return null;
        }
        $timeout = (float) ($this->config['timeout'] ?? 0.8);
        $query['corpus'] = $this->config['corpus'] ?? 'vietfeed';
        try {
            $response = Http::acceptJson()->withoutRedirecting()
                ->connectTimeout(min((float) ($this->config['connect_timeout'] ?? 0.3), $timeout))
                ->timeout($timeout)
                ->get(rtrim($this->config['url'], '/').$path, $query);
        } catch (Throwable $e) {
            Log::warning('vietfeed-search unavailable, falling back', ['path' => $path, 'error' => class_basename($e)]);

            return null;
        }
        if (! $response->successful()) {
            if ($response->status() !== 404) {
                Log::warning('vietfeed-search error, falling back', ['path' => $path, 'status' => $response->status()]);
            }

            return null;
        }
        $body = $response->json();

        return is_array($body) && is_array($body['results'] ?? null) ? $body : null;
    }

    private function normalize(array $body): array
    {
        $results = [];
        foreach ($body['results'] as $row) {
            if (isset($row['doc_id'])) {
                $results[] = ['doc_id' => (string) $row['doc_id'], 'score' => (float) ($row['score'] ?? 0)];
            }
        }

        // Terms the index actually matched, for highlighting: accent-restored variants
        // that carry real weight ("gia vang" -> "giá", "vàng"), pairs as phrases.
        $weights = is_array($body['expanded_terms'] ?? null) ? $body['expanded_terms'] : [];
        $terms = $weights === []
            ? (array) ($body['query_terms'] ?? [])
            : array_keys(array_filter($weights, fn ($w) => is_numeric($w) && $w >= 0.3));
        $terms = array_values(array_unique(array_map(
            fn ($t) => str_replace('_', ' ', (string) $t),
            array_filter($terms, 'is_string'),
        )));

        return ['results' => $results, 'took_ms' => (float) ($body['took_ms'] ?? 0), 'version' => $body['version'] ?? null,
            'terms' => array_slice($terms, 0, 24)];
    }
}
