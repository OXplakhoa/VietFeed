<?php

namespace App\Search;

/**
 * News freshness decay matching VietFeed's existing search formula:
 * final = score * (0.5 + 0.5 * 0.5^(age_days / half_life))
 */
final class FreshnessDecay
{
    public static function apply(float $score, ?int $publishedAt, float $halfLife, ?int $now = null): float
    {
        if ($halfLife <= 0 || $publishedAt === null) {
            return $score;
        }

        $now ??= time();
        $ageDays = max(0.0, ($now - $publishedAt) / 86400.0);
        $multiplier = 0.5 + 0.5 * (0.5 ** ($ageDays / $halfLife));

        return $score * $multiplier;
    }

    /**
     * @param  list<array{doc_id: string, score: float, published_at: ?int}>  $hits
     * @return list<array{doc_id: string, score: float, published_at: ?int}>
     */
    public static function rerank(array $hits, float $halfLife, ?int $now = null): array
    {
        $now ??= time();
        $indexed = [];
        foreach ($hits as $idx => $hit) {
            $hit['score'] = self::apply($hit['score'], $hit['published_at'] ?? null, $halfLife, $now);
            $indexed[] = ['idx' => $idx, 'hit' => $hit];
        }

        usort($indexed, static function (array $a, array $b): int {
            $cmp = $b['hit']['score'] <=> $a['hit']['score'];

            return $cmp !== 0 ? $cmp : ($a['idx'] <=> $b['idx']);
        });

        return array_map(static fn (array $row): array => $row['hit'], $indexed);
    }
}
