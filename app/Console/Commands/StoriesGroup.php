<?php

namespace App\Console\Commands;

use App\Content\ContentCatalog;
use App\Content\Edition;
use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Models\Story;
use App\StoryProcessing\StoryGrouper;
use App\StoryProcessing\StoryPipeline;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Throwable;

final class StoriesGroup extends Command
{
    protected $signature = 'stories:group {--dry-run : Print the groups without saving anything}';

    /** Daily round-ups ("Đọc nhanh 18-12: …") cover many unrelated events. */
    private const ROUND_UP = '/^(đọc nhanh|điểm tin|tin tức)\b[^:]*\d{1,2}[-\/]\d{1,2}/iu';

    protected $description = 'Group recent articles about the same event into StoryLens Stories';

    public function handle(ContentCatalog $catalog, StoryPipeline $pipeline): int
    {
        $created = $added = $failed = 0;
        if (! $this->option('dry-run')) {
            $failed += $this->republishPending($pipeline);
        }
        foreach (array_keys(Edition::LABELS) as $edition) {
            $articles = $this->releaseOrphans($this->recentArticles($edition));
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
                    try {
                        $catalog->groupExisting($story, $new, $title, $edition);
                    } catch (Throwable $e) {
                        // The next run picks up what is left of this group; the other groups go on.
                        report($e);
                        $failed++;

                        continue;
                    }
                }
                $created += $story === null ? 1 : 0;
                $added += $new->count();
            }
        }
        $this->info(($this->option('dry-run') ? 'Would create ' : 'Created ')."{$created} Stories, {$added} articles added");
        if ($failed > 0) {
            $this->error("{$failed} Stories failed; the next run retries them");
        }

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** An event can be saved in MongoDB but never reach Redis. Consumers skip versions they already have, so sending it again is safe. */
    private function republishPending(StoryPipeline $pipeline): int
    {
        $failed = 0;
        $pending = Story::where('story_key', 'like', 'auto:%')
            ->where(fn ($query) => $query->where('processing.timeline.state', 'pending')->orWhere('processing.graph.state', 'pending'))
            ->get();
        foreach ($pending as $story) {
            try {
                $pipeline->publish(collect($story->events)->last());
            } catch (Throwable $e) {
                report($e);
                $failed++;
            }
        }

        return $failed;
    }

    /** A run that stopped halfway can leave an article pointing to a Story that was never saved. */
    private function releaseOrphans(Collection $articles): Collection
    {
        $ids = $articles->pluck('story_id')->filter()->unique();
        $missing = $ids->diff(Story::whereIn('_id', $ids->values()->all())->pluck('id'));
        // Recent writes may belong to an ingest that is still running.
        $orphans = $articles->whereIn('story_id', $missing)->where('updated_at', '<', now()->subMinutes(5));
        foreach ($orphans as $article) {
            $article->forceFill(['story_id' => null, 'story_key' => null]);
            if (! $this->option('dry-run')) {
                $article->save();
            }
        }

        return $articles;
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
