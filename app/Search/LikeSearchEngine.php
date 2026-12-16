<?php

namespace App\Search;

use App\Models\Article;

final class LikeSearchEngine implements SearchEngine
{
    public function enabled(): bool
    {
        return false;
    }

    public function driver(): string
    {
        return 'like';
    }

    public function defaultRanker(): string
    {
        return 'like';
    }

    public function compareColumns(): array
    {
        return ['like' => 'Cũ (LIKE)'];
    }

    public function supportsHybrid(): bool
    {
        return false;
    }

    public function search(string $query, string $mode, int $k, ?string $edition = null): ?array
    {
        return null;
    }

    public function related(Article $article, int $k): ?array
    {
        return null;
    }
}
