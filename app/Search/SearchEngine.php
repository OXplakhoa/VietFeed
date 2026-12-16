<?php

namespace App\Search;

use App\Models\Article;

interface SearchEngine
{
    public function enabled(): bool;

    public function driver(): string;

    public function defaultRanker(): string;

    /** @return array<string, string> ranker key => display label */
    public function compareColumns(): array;

    public function supportsHybrid(): bool;

    /**
     * @return array{results: list<array{doc_id: string, score: float}>, took_ms: float, version: ?string, terms: list<string>}|null
     */
    public function search(string $query, string $mode, int $k, ?string $edition = null): ?array;

    /**
     * @return array{results: list<array{doc_id: string, score: float}>, took_ms: float, version: ?string}|null
     */
    public function related(Article $article, int $k): ?array;
}
