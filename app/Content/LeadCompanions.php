<?php

namespace App\Content;

use App\Models\Article;
use App\Models\Story;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

class LeadCompanions
{
    public const LABEL_STORY = 'Cùng sự kiện';

    public const LABEL_CATEGORY = 'Cùng chuyên mục';

    public const TTL = 600;

    private string $lastLabel = self::LABEL_STORY;

    public function lastLabel(): string
    {
        return $this->lastLabel;
    }

    /**
     * @param  array<int, mixed>  $excludeIds
     * @return Collection<int, Article>
     */
    public function for(Article $lead, array $excludeIds = [], int $limit = 3): Collection
    {
        $result = $this->forWithLabel($lead, $excludeIds, $limit);
        $this->lastLabel = $result['label'];

        return $result['items'];
    }

    /**
     * @param  array<int, mixed>  $excludeIds
     * @return array{items: Collection<int, Article>, label: string}
     */
    public function forWithLabel(Article $lead, array $excludeIds = [], int $limit = 3): array
    {
        try {
            if ($limit <= 0) {
                $this->lastLabel = self::LABEL_STORY;

                return ['items' => collect(), 'label' => self::LABEL_STORY];
            }

            $edition = app(Edition::class)->current();
            $leadId = (string) $lead->getKey();

            if ($leadId === '') {
                $this->lastLabel = self::LABEL_STORY;

                return ['items' => collect(), 'label' => self::LABEL_STORY];
            }

            $cached = Cache::remember(
                'home:lead-companions:'.$edition.':'.$leadId,
                self::TTL,
                function () use ($edition, $lead, $leadId): array {
                    $storyIds = [];
                    $story = Story::where('article_ids', $leadId)
                        ->orderByDesc('updated_at')
                        ->first(['_id', 'article_ids']);

                    if ($story !== null && is_array($story->article_ids)) {
                        $rawSiblingIds = array_values(array_unique(array_filter(
                            array_map(fn ($id) => (string) $id, $story->article_ids),
                            fn (string $id) => $id !== '' && $id !== $leadId,
                        )));

                        if ($rawSiblingIds !== []) {
                            $storyIds = Article::whereIn('_id', $rawSiblingIds)
                                ->orderByDesc('published_at')
                                ->get(['_id'])
                                ->map(fn (Article $a) => (string) $a->getKey())
                                ->all();
                        }
                    }

                    $categoryIds = [];
                    $categoryId = (string) ($lead->category_id ?? '');
                    $sourceIds = array_map('strval', array_keys(app(HomeEdition::class)->catalog($edition)['sources'] ?? []));

                    if ($categoryId !== '' && $sourceIds !== []) {
                        $categoryIds = Article::where('category_id', $categoryId)
                            ->whereIn('source_id', $sourceIds)
                            ->where('_id', '!=', $leadId)
                            ->where('published_at', '>=', now()->subHours(48))
                            ->orderByDesc('published_at')
                            ->take(15)
                            ->get(['_id'])
                            ->map(fn (Article $a) => (string) $a->getKey())
                            ->all();
                    }

                    return [
                        'story_ids' => $storyIds,
                        'category_ids' => $categoryIds,
                    ];
                },
            );

            if (! is_array($cached)) {
                $this->lastLabel = self::LABEL_STORY;

                return ['items' => collect(), 'label' => self::LABEL_STORY];
            }

            $excluded = [$leadId => true];
            foreach ($excludeIds as $id) {
                $sid = (string) $id;
                if ($sid !== '') {
                    $excluded[$sid] = true;
                }
            }

            $storyIds = array_slice(array_values(array_filter(
                $cached['story_ids'] ?? [],
                fn ($id) => ! isset($excluded[(string) $id]),
            )), 0, $limit);

            if ($storyIds !== []) {
                $ids = array_map('strval', $storyIds);
                $label = self::LABEL_STORY;
            } else {
                $ids = array_map('strval', array_slice(array_values(array_filter(
                    $cached['category_ids'] ?? [],
                    fn ($id) => ! isset($excluded[(string) $id]),
                )), 0, $limit));
                $label = self::LABEL_CATEGORY;
            }

            if ($ids === []) {
                $this->lastLabel = self::LABEL_STORY;

                return ['items' => collect(), 'label' => self::LABEL_STORY];
            }

            $byId = Article::with('source')
                ->whereIn('_id', $ids)
                ->get(['_id', 'title', 'slug', 'source_id', 'source_snapshot', 'published_at'])
                ->keyBy(fn (Article $a) => (string) $a->getKey());

            $items = collect($ids)
                ->map(fn (string $id) => $byId->get($id))
                ->filter()
                ->values();

            if ($items->isEmpty()) {
                $this->lastLabel = self::LABEL_STORY;

                return ['items' => collect(), 'label' => self::LABEL_STORY];
            }

            $this->lastLabel = $label;

            return ['items' => $items, 'label' => $label];
        } catch (Throwable) {
            $this->lastLabel = self::LABEL_STORY;

            return ['items' => collect(), 'label' => self::LABEL_STORY];
        }
    }
}
