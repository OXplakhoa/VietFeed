<?php

namespace App\Content;

use App\Models\Source;
use App\Models\User;

/**
 * A reader's own publisher choices: "primary" (their main paper), "extra" (also want
 * some of it) and "hidden" (never show). Stored on the user as a small list of
 * {publisher, level}; publishers are matched case-insensitively by name.
 *
 * The home page stays one shared cache per edition; these preferences only re-rank
 * and filter that shared candidate list per request, so big stories from other
 * papers still appear (a boost, not a filter bubble).
 */
final class PublisherPreferences
{
    public const PRIMARY = 'primary';

    public const EXTRA = 'extra';

    public const HIDDEN = 'hidden';

    public const LEVELS = [self::PRIMARY, self::EXTRA, self::HIDDEN];

    /** Score points on top of the shared ranking: prestige is worth 4–20, so a primary paper outranks any other at equal age; one hour of age costs 0.5. */
    private const BOOST = [self::PRIMARY => 20, self::EXTRA => 8];

    private const ORDER = [self::PRIMARY => 0, self::EXTRA => 1];

    /** @param array<string, string> $levels lower-cased publisher => level */
    private function __construct(private array $levels) {}

    public static function for(?User $user): self
    {
        $levels = [];
        foreach ((array) ($user?->publisher_prefs ?? []) as $row) {
            $publisher = is_array($row) ? trim((string) ($row['publisher'] ?? '')) : '';
            $level = is_array($row) ? ($row['level'] ?? null) : null;
            if ($publisher !== '' && in_array($level, self::LEVELS, true)) {
                $levels[mb_strtolower($publisher)] = $level;
            }
        }

        return new self($levels);
    }

    /** @param array<string, string> $choices publisher => level|'' (as submitted by the profile form) */
    public static function normalize(array $choices): array
    {
        $rows = [];
        foreach ($choices as $publisher => $level) {
            if (in_array($level, self::LEVELS, true) && trim((string) $publisher) !== '') {
                $rows[] = ['publisher' => trim((string) $publisher), 'level' => $level];
            }
        }

        return $rows;
    }

    public function isEmpty(): bool
    {
        return $this->levels === [];
    }

    public function hasFavorites(): bool
    {
        return in_array(self::PRIMARY, $this->levels, true) || in_array(self::EXTRA, $this->levels, true);
    }

    public function level(?string $publisher): ?string
    {
        return $publisher === null ? null : ($this->levels[mb_strtolower($publisher)] ?? null);
    }

    /**
     * Source ids (from a catalog's sources map) whose publisher has one of the given levels.
     *
     * @param  array<string, array{name: string}>  $sources
     * @param  list<string>  $levels
     * @return list<string>
     */
    public function sourceIds(array $sources, array $levels): array
    {
        $ids = [];
        foreach ($sources as $id => $meta) {
            if (in_array($this->level(Source::publisherOf((string) ($meta['name'] ?? ''))), $levels, true)) {
                $ids[] = (string) $id;
            }
        }

        return $ids;
    }

    /** Re-rank and filter the shared home candidates for this reader. */
    public function apply(array $shared): array
    {
        if ($this->isEmpty() || ! isset($shared['publishers'])) {
            return $shared;
        }
        $publisherOf = $shared['publishers'];
        $levelOf = fn (string $id) => $this->level($publisherOf[$id] ?? null);
        $keep = fn (string $id) => $levelOf($id) !== self::HIDDEN;
        $rank = fn (string $id) => self::ORDER[$levelOf($id)] ?? 2;

        $rerank = fn (array $rows) => collect($rows)
            ->filter(fn (array $row) => $keep($row['id']))
            ->map(fn (array $row) => ['score' => $row['score'] + (self::BOOST[$levelOf($row['id'])] ?? 0)] + $row)
            ->sortByDesc('score')
            ->values()
            ->all();
        // Keep each list's own order, but bring the reader's papers forward.
        $prefer = function (array $ids) use ($keep, $rank) {
            $ids = array_values(array_filter($ids, $keep));
            usort($ids, fn ($a, $b) => $rank($a) <=> $rank($b));

            return $ids;
        };

        $shared['ranked'] = $rerank($shared['ranked']);
        $shared['byCategory'] = array_map($rerank, $shared['byCategory']);
        $shared['lead'] = $shared['ranked'][0]['id'] ?? ($keep((string) $shared['lead']) ? $shared['lead'] : null);
        $shared['categoryRows'] = array_map($prefer, $shared['categoryRows']);
        $shared['trending'] = array_values(array_filter($shared['trending'], $keep));

        $morning = array_values(array_filter(
            $shared['morning'],
            fn (array $entry) => $this->level($entry['publisher']) !== self::HIDDEN,
        ));
        usort($morning, fn ($a, $b) => (self::ORDER[$this->level($a['publisher'])] ?? 2) <=> (self::ORDER[$this->level($b['publisher'])] ?? 2));
        $shared['morning'] = $morning;

        return $shared;
    }
}
