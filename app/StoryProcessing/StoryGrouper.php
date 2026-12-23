<?php

namespace App\StoryProcessing;

use App\Search\TextNormalizer;

/**
 * Finds articles from different newspapers that report the same event.
 *
 * Pure text comparison (TF-IDF cosine), no AI: words that are rare in the current news count most, so two
 * articles match when they share names, places and numbers rather than everyday words.
 */
final class StoryGrouper
{
    private const TITLE_WEIGHT = 2;

    /** A word found in more than this share of articles says nothing about one event. */
    private const COMMON_SHARE = 0.1;

    /**
     * @param  list<array{id: string, title: string, description: ?string, publisher: string, at: int}>  $articles
     * @param  float  $threshold  average similarity (0..1) every article must have with its group
     * @return list<array{lead: string, ids: list<string>}> groups with two or more publishers; lead is the most typical article
     */
    public static function group(array $articles, float $threshold, int $maxGapHours, int $maxSize): array
    {
        $similar = self::similarPairs(self::vectors($articles), $threshold / 2);
        $clusters = $clusterOf = [];
        foreach (array_keys($articles) as $i) {
            $clusters[$i] = [$i];
            $clusterOf[$i] = $i;
        }

        arsort($similar);
        foreach ($similar as $pair => $score) {
            if ($score < $threshold) {
                break;
            }
            [$a, $b] = array_map(intval(...), explode(':', $pair));
            [$left, $right] = [$clusterOf[$a], $clusterOf[$b]];
            if ($left === $right || count($clusters[$left]) + count($clusters[$right]) > $maxSize) {
                continue;
            }
            $merged = [...$clusters[$left], ...$clusters[$right]];
            $times = array_map(fn (int $i): int => $articles[$i]['at'], $merged);
            if (max($times) - min($times) > $maxGapHours * 3600
                || self::averageBetween($clusters[$left], $clusters[$right], $similar) < $threshold) {
                continue;
            }
            $clusters[$left] = $merged;
            foreach ($clusters[$right] as $i) {
                $clusterOf[$i] = $left;
            }
            unset($clusters[$right]);
        }

        $groups = [];
        foreach ($clusters as $members) {
            if (count(array_unique(array_map(fn (int $i): string => $articles[$i]['publisher'], $members))) >= 2) {
                usort($members, fn (int $a, int $b): int => $articles[$a]['at'] <=> $articles[$b]['at']);
                $typical = fn (int $i): float => self::averageBetween([$i], array_values(array_diff($members, [$i])), $similar);
                $scores = array_map($typical, array_combine($members, $members));
                $groups[] = [
                    'lead' => $articles[array_search(max($scores), $scores, true)]['id'],
                    'ids' => array_map(fn (int $i): string => $articles[$i]['id'], $members),
                ];
            }
        }

        return $groups;
    }

    /** @return list<array<string, float>> unit-length word vectors, in article order */
    private static function vectors(array $articles): array
    {
        $counts = $documents = [];
        foreach ($articles as $i => $article) {
            $title = TextNormalizer::tokenize($article['title']);
            $counts[$i] = array_count_values(TextNormalizer::tokenize((string) $article['description']));
            foreach ($title as $token) {
                $counts[$i][$token] = ($counts[$i][$token] ?? 0) + self::TITLE_WEIGHT;
            }
            foreach ($counts[$i] as $token => $count) {
                $documents[$token] = ($documents[$token] ?? 0) + 1;
            }
        }

        $total = count($articles);
        $commonFrom = max(10, $total * self::COMMON_SHARE);

        return array_map(function (array $tokens) use ($documents, $total, $commonFrom): array {
            $vector = [];
            foreach ($tokens as $token => $count) {
                if ($documents[$token] < $commonFrom) {
                    $vector[$token] = (1 + log($count)) * log(1 + $total / $documents[$token]);
                }
            }
            $length = sqrt(array_sum(array_map(fn (float $w): float => $w * $w, $vector)));

            return $length > 0 ? array_map(fn (float $w): float => $w / $length, $vector) : [];
        }, $counts);
    }

    /** @return array<string, float> "i:j" (i < j) => cosine, only pairs at or above $minimum */
    private static function similarPairs(array $vectors, float $minimum): array
    {
        $index = $pairs = [];
        foreach ($vectors as $i => $vector) {
            $scores = [];
            foreach ($vector as $token => $weight) {
                foreach ($index[$token] ?? [] as $j => $other) {
                    $scores[$j] = ($scores[$j] ?? 0.0) + $weight * $other;
                }
                $index[$token][$i] = $weight;
            }
            foreach ($scores as $j => $score) {
                if ($score >= $minimum) {
                    $pairs[$j.':'.$i] = $score;
                }
            }
        }

        return $pairs;
    }

    private static function averageBetween(array $left, array $right, array $similar): float
    {
        $sum = 0.0;
        foreach ($left as $a) {
            foreach ($right as $b) {
                $sum += $similar[min($a, $b).':'.max($a, $b)] ?? 0.0;
            }
        }

        return $sum / (count($left) * count($right));
    }
}
