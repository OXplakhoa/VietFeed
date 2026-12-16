<?php

namespace App\DataExport;

use App\Content\Edition;
use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Models\Story;
use Carbon\CarbonImmutable;
use Generator;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ContentExporter
{
    public const DATASETS = ['articles', 'sources', 'categories', 'stories'];

    public const FORMATS = ['csv', 'jsonl'];

    public const UTF8_BOM = "\xEF\xBB\xBF";

    /**
     * Public-only column allowlist per dataset.
     *
     * @var array<string, list<string>>
     */
    public const COLUMNS = [
        'articles' => [
            'id',
            'title',
            'source',
            'category',
            'published_at',
            'original_url',
            'reading_time',
        ],
        'sources' => [
            'id',
            'name',
            'edition',
            'category',
            'url',
            'feed_url',
            'is_active',
            'prestige',
            'health_status',
            'last_fetched_at',
            'last_successful_fetch_at',
            'last_failed_fetch_at',
            'last_fetch_outcome',
            'consecutive_failures',
            'last_items_found',
            'last_valid_items',
            'last_duplicate_count',
            'last_duration_ms',
            'last_error_type',
        ],
        'categories' => [
            'id',
            'name',
            'slug',
            'is_active',
            'created_at',
            'updated_at',
        ],
        'stories' => [
            'id',
            'title',
            'status',
            'article_count',
        ],
    ];

    public function download(
        string $dataset,
        string $format,
        ?CarbonImmutable $dateFrom = null,
        ?CarbonImmutable $dateTo = null,
    ): StreamedResponse {
        if (! in_array($dataset, self::DATASETS, true)) {
            throw new InvalidArgumentException("Unsupported export dataset: {$dataset}");
        }

        if (! in_array($format, self::FORMATS, true)) {
            throw new InvalidArgumentException("Unsupported export format: {$format}");
        }

        $columns = self::COLUMNS[$dataset];
        $filename = sprintf('vietfeed-%s-%s.%s', $dataset, now()->utc()->format('Ymd-His'), $format);
        $contentType = $format === 'csv'
            ? 'text/csv; charset=UTF-8'
            : 'application/x-ndjson; charset=UTF-8';

        return response()->streamDownload(function () use ($dataset, $format, $columns, $dateFrom, $dateTo): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }

            try {
                if ($format === 'csv') {
                    fwrite($out, self::UTF8_BOM);
                    fputcsv($out, $columns, ',', '"', '');
                }

                foreach ($this->rows($dataset, $dateFrom, $dateTo) as $row) {
                    if ($format === 'csv') {
                        $line = [];
                        foreach ($columns as $column) {
                            $line[] = $this->csvCell($row[$column] ?? null);
                        }
                        fputcsv($out, $line, ',', '"', '');
                    } else {
                        fwrite($out, json_encode($row, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");
                    }
                }
            } finally {
                fclose($out);
            }
        }, $filename, [
            'Content-Type' => $contentType,
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Stream allowlisted public rows via MongoDB cursor without loading collections into RAM.
     *
     * @return Generator<int, array<string, mixed>>
     */
    private function rows(string $dataset, ?CarbonImmutable $dateFrom, ?CarbonImmutable $dateTo): Generator
    {
        return match ($dataset) {
            'articles' => $this->articleRows($dateFrom, $dateTo),
            'sources' => $this->sourceRows(),
            'categories' => $this->categoryRows(),
            'stories' => $this->storyRows(),
        };
    }

    /**
     * @return Generator<int, array<string, mixed>>
     */
    private function articleRows(?CarbonImmutable $dateFrom, ?CarbonImmutable $dateTo): Generator
    {
        $sourceNames = $this->lookupMap(Source::query()->select(['_id', 'name'])->cursor(), 'name');
        $categoryNames = $this->lookupMap(Category::query()->select(['_id', 'name'])->cursor(), 'name');

        $query = Article::query()
            ->select([
                '_id',
                'title',
                'source_id',
                'category_id',
                'source_snapshot',
                'category_snapshot',
                'published_at',
                'original_url',
                'reading_minutes',
            ]);

        if ($dateFrom !== null) {
            $query->where('published_at', '>=', $dateFrom->startOfDay());
        }

        if ($dateTo !== null) {
            $query->where('published_at', '<=', $dateTo->endOfDay());
        }

        foreach ($query->latest('published_at')->orderBy('_id')->cursor() as $article) {
            $sourceId = (string) ($article->source_id ?? '');
            $categoryId = (string) ($article->category_id ?? '');

            yield [
                'id' => (string) $article->getKey(),
                'title' => (string) ($article->title ?? ''),
                'source' => $sourceNames[$sourceId] ?? (string) ($article->source_snapshot['name'] ?? ''),
                'category' => $categoryNames[$categoryId] ?? (string) ($article->category_snapshot['name'] ?? ''),
                'published_at' => $article->published_at?->utc()->toIso8601String(),
                'original_url' => (string) ($article->original_url ?? ''),
                'reading_time' => $article->reading_time,
            ];
        }
    }

    /**
     * @return Generator<int, array<string, mixed>>
     */
    private function sourceRows(): Generator
    {
        $categoryNames = $this->lookupMap(Category::query()->select(['_id', 'name'])->cursor(), 'name');

        $query = Source::query()
            ->select([
                '_id',
                'name',
                'edition',
                'category_id',
                'url',
                'feed_url',
                'is_active',
                'prestige',
                'last_fetched_at',
                'last_successful_fetch_at',
                'last_failed_fetch_at',
                'last_fetch_outcome',
                'consecutive_failures',
                'last_items_found',
                'last_valid_items',
                'last_duplicate_count',
                'last_duration_ms',
                'last_error_type',
            ])
            ->orderBy('name');

        foreach ($query->cursor() as $source) {
            $categoryId = (string) ($source->category_id ?? '');

            yield [
                'id' => (string) $source->getKey(),
                'name' => (string) ($source->name ?? ''),
                'edition' => (string) ($source->edition ?? Edition::VIET_NAM),
                'category' => $categoryNames[$categoryId] ?? '',
                'url' => (string) ($source->url ?? ''),
                'feed_url' => (string) ($source->feed_url ?? ''),
                'is_active' => (bool) $source->is_active,
                'prestige' => $source->prestige !== null ? (int) $source->prestige : null,
                'health_status' => $source->health_status,
                'last_fetched_at' => $source->last_fetched_at?->utc()->toIso8601String(),
                'last_successful_fetch_at' => $source->last_successful_fetch_at?->utc()->toIso8601String(),
                'last_failed_fetch_at' => $source->last_failed_fetch_at?->utc()->toIso8601String(),
                'last_fetch_outcome' => $source->last_fetch_outcome,
                'consecutive_failures' => (int) ($source->consecutive_failures ?? 0),
                'last_items_found' => $source->last_items_found !== null ? (int) $source->last_items_found : null,
                'last_valid_items' => $source->last_valid_items !== null ? (int) $source->last_valid_items : null,
                'last_duplicate_count' => $source->last_duplicate_count !== null ? (int) $source->last_duplicate_count : null,
                'last_duration_ms' => $source->last_duration_ms !== null ? (int) $source->last_duration_ms : null,
                'last_error_type' => $source->last_error_type,
            ];
        }
    }

    /**
     * @return Generator<int, array<string, mixed>>
     */
    private function categoryRows(): Generator
    {
        $query = Category::query()
            ->select(['_id', 'name', 'slug', 'is_active', 'created_at', 'updated_at'])
            ->orderBy('name');

        foreach ($query->cursor() as $category) {
            yield [
                'id' => (string) $category->getKey(),
                'name' => (string) ($category->name ?? ''),
                'slug' => (string) ($category->slug ?? ''),
                'is_active' => (bool) $category->is_active,
                'created_at' => $category->created_at?->utc()->toIso8601String(),
                'updated_at' => $category->updated_at?->utc()->toIso8601String(),
            ];
        }
    }

    /**
     * @return Generator<int, array<string, mixed>>
     */
    private function storyRows(): Generator
    {
        $query = Story::query()
            ->select(['_id', 'title', 'status', 'article_count', 'article_ids'])
            ->orderByDesc('_id');

        foreach ($query->cursor() as $story) {
            $articleIds = $story->article_ids;
            $articleCount = $story->article_count !== null
                ? (int) $story->article_count
                : (is_array($articleIds) ? count($articleIds) : 0);

            yield [
                'id' => (string) $story->getKey(),
                'title' => (string) ($story->title ?? ''),
                'status' => (string) ($story->status ?? ''),
                'article_count' => $articleCount,
            ];
        }
    }

    /**
     * @param  iterable<object>  $cursor
     * @return array<string, string>
     */
    private function lookupMap(iterable $cursor, string $attribute): array
    {
        $map = [];
        foreach ($cursor as $model) {
            $map[(string) $model->getKey()] = (string) ($model->{$attribute} ?? '');
        }

        return $map;
    }

    private function csvCell(mixed $value): string
    {
        $text = match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'true' : 'false',
            default => (string) $value,
        };

        // Neutralize spreadsheet formula injection (CSV/DDE injection) on cells starting with =, +, -, @, tab or CR.
        if ($text !== '' && preg_match('/^(?:[\t\r]|[ \t\r\n]*[=+\-@])/', $text) === 1) {
            return "'".$text;
        }

        return $text;
    }
}
