<?php

namespace App\Search;

use App\Models\Article;

final class LegacySearchEngine implements SearchEngine
{
    public function __construct(private RankedSearchClient $client) {}

    public function enabled(): bool
    {
        return $this->client->enabled();
    }

    public function driver(): string
    {
        return 'legacy';
    }

    public function defaultRanker(): string
    {
        return 'bm25';
    }

    public function compareColumns(): array
    {
        return ['like' => 'Cũ (LIKE)', 'tfidf' => 'TF-IDF', 'bm25' => 'BM25'];
    }

    public function supportsHybrid(): bool
    {
        return false;
    }

    public function search(string $query, string $mode, int $k, ?string $edition = null): ?array
    {
        return $this->client->search($query, $mode, $k);
    }

    public function related(Article $article, int $k): ?array
    {
        return $this->client->related((string) $article->getKey(), $k);
    }
}
