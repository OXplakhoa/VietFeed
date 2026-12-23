<?php

namespace App\Console\Commands;

use App\Content\ContentCatalog;
use App\Content\Edition;
use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Models\Story;
use App\StoryProcessing\StoryGrouper;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

final class StoriesGroup extends Command
{
    protected $signature = 'stories:group {--dry-run : Print the groups without saving anything}';

    /** Daily round-ups ("Đọc nhanh 18-12: …") cover many unrelated events. */
    private const ROUND_UP = '/^(đọc nhanh|điểm tin|tin tức)\b[^:]*\d{1,2}[-\/]\d{1,2}/iu';

    protected $description = 'Group recent articles about the same event into StoryLens Stories';

    public function handle(ContentCatalog $catalog): int
    {
        $created = $added = 0;
        foreach (array_keys(Edition::LABELS) as $edition) {
            $articles = $this->recentArticles($edition);
            $groups = StoryGrouper::group(
                $articles->map(fn (Article $article): array => [
                    'id' => $article->id, 'title' => (string) $article->title, 'description' => $article->description,
                    'publisher' => $article->publisher_name, 'at' => $article->published_at->getTimestamp(),
                ])->values()->all(),
                (float) config('storylens.threshold'),
                (int) config('storylens.window_hours'),
                (int) config('storylens.max_articles'),
            );

            foreach ($groups as $group) {
                $members = $articles->only($group['ids'])->sortBy('published_at');
                $new = $members->whereNull('story_id');
                $story = $this->existingStory($members->pluck('story_id')->filter()->countBy()->sortDesc()->keys()->all());
                $room = (int) config('storylens.max_articles') - count($story->article_ids ?? []);
                // Hand-made Stories stay as they are; a new one needs enough ungrouped articles from two newspapers.
                if ($new->isEmpty() || $room <= 0 || ($story === null && (
                    $new->count() < (int) config('storylens.min_articles') || $new->unique('publisher_name')->count() < 2
                ))) {
                    continue;
                }
                $new = $new->take($room);
                $title = (string) ($new->get($group['lead']) ?? $new->first())->title;

                if ($this->option('dry-run')) {
                    $this->line($story ? '+ '.$story->title : '* '.$title);
                    $new->each(fn (Article $article) => $this->line("    [{$article->publisher_name}] {$article->title}"));
                } else {
                    $catalog->groupExisting($story, $new, $title, $edition);
                }
                $created += $story === null ? 1 : 0;
                $added += $new->count();
            }
        }
        $this->info(($this->option('dry-run') ? 'Would create ' : 'Created ')."{$created} Stories, {$added} articles added");

        return self::SUCCESS;
    }

    private function recentArticles(string $edition): Collection
    {
        return Article::with(['source', 'category'])
            ->whereIn('source_id', Source::active()->ofEdition($edition)->pluck('id'))
            ->whereIn('category_id', Category::active()->pluck('id'))
            ->where('published_at', '>=', now()->subHours((int) config('storylens.window_hours')))
            ->where('published_at', '<=', now())
            ->get()
            ->reject(fn (Article $article): bool => preg_match(self::ROUND_UP, (string) $article->title) === 1)
            ->keyBy('id');
    }

    /** @param  list<string>  $ids  most frequent first */
    private function existingStory(array $ids): ?Story
    {
        foreach ($ids as $id) {
            $story = Story::find($id);
            if ($story !== null && str_starts_with((string) $story->story_key, 'auto:')) {
                return $story;
            }
        }

        return null;
    }
}
