<?php

namespace App\Http\Controllers;

use App\Models\Story;
use App\StoryLens\StoryLens;
use App\StoryProcessing\RelatedStories;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class StoryController extends Controller
{
    public function show(string $story, StoryLens $lens): View
    {
        return view('stories.show', ['lens' => $this->localizeLens($lens->readForPage($story))]);
    }

    public function sections(string $story, StoryLens $lens): JsonResponse
    {
        return response()->json($this->localizeLens($lens->readForPage($story)))->header('Cache-Control', 'no-store');
    }

    public function related(string $story, RelatedStories $related): JsonResponse
    {
        $current = Story::findOrFail($story, ['_id', 'title', 'status']);

        return response()->json($related->forStory($current));
    }

    private function localizeLens(array $lens): array
    {
        if (isset($lens['brief']['label']) && is_string($lens['brief']['label'])) {
            $lens['brief']['label'] = __($lens['brief']['label']);
        }

        if (app()->getLocale() === 'en' && isset($lens['evidence']) && is_array($lens['evidence'])) {
            foreach ($lens['evidence'] as &$article) {
                if (isset($article['published_at']) && is_string($article['published_at']) && $article['published_at'] !== '') {
                    $article['published_at_display'] = CarbonImmutable::parse($article['published_at'])
                        ->timezone('Asia/Ho_Chi_Minh')
                        ->format('M j, Y, H:i');
                }
            }
            unset($article);
        }

        if (isset($lens['sections']['timeline']['data']) && is_array($lens['sections']['timeline']['data'])) {
            foreach ($lens['sections']['timeline']['data'] as &$row) {
                if (($row['article_title'] ?? null) === 'Bài viết chưa có trong danh sách nguồn') {
                    $row['article_title'] = __('Bài viết chưa có trong danh sách nguồn');
                }
                if (app()->getLocale() === 'en' && isset($row['occurred_at']) && is_string($row['occurred_at']) && $row['occurred_at'] !== '') {
                    $row['occurred_at_display'] = CarbonImmutable::parse($row['occurred_at'])
                        ->timezone('Asia/Ho_Chi_Minh')
                        ->format('M j, Y, H:i');
                }
            }
            unset($row);
        }

        return $lens;
    }
}
