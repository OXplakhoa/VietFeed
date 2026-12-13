<?php

namespace Tests\Unit;

use App\StoryProcessing\RelatedStories;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class RelatedStoriesTest extends TestCase
{
    public function test_cypher_query_is_read_only_parameterized_and_limited(): void
    {
        $cypher = RelatedStories::cypherQuery();

        $this->assertStringContainsString('MATCH (s:Story {uuid: $id})', $cypher);
        $this->assertStringContainsString('RETURN', $cypher);
        $this->assertStringContainsString('LIMIT $candidate_limit', $cypher);
        $this->assertDoesNotMatchRegularExpression('/\b(MERGE|CREATE|SET|DELETE|REMOVE|DETACH)\b/i', $cypher);

        $params = RelatedStories::cypherParameters('019c0000-0000-7000-8000-000000000001', 15);
        $this->assertSame([
            'id' => '019c0000-0000-7000-8000-000000000001',
            'article_weight' => RelatedStories::WEIGHT_ARTICLE,
            'source_weight' => RelatedStories::WEIGHT_SOURCE,
            'category_weight' => RelatedStories::WEIGHT_CATEGORY,
            'candidate_limit' => 15,
        ], $params);
    }

    public function test_ranking_weights_signals_prioritizes_newer_stories_and_caps_at_five(): void
    {
        $now = CarbonImmutable::parse('2026-12-13T12:00:00Z');

        $candidates = [
            // Same graph score (5 = 1 source + 1 category), but older -> should lose to newer one
            [
                'id' => 'story-old-same',
                'shared_articles' => 0,
                'shared_sources' => 1,
                'shared_categories' => 1,
                'shared_category_names' => ['Thế giới'],
            ],
            // Same graph score (5), recent (2 hours ago) -> +2 recency bonus = 7
            [
                'id' => 'story-new-same',
                'shared_articles' => 0,
                'shared_sources' => 1,
                'shared_categories' => 1,
                'shared_category_names' => ['Thế giới'],
            ],
            // Strongest relation: 1 article (5) + 2 sources (6) = 11 (older -> 11)
            [
                'id' => 'story-strongest',
                'shared_articles' => 1,
                'shared_sources' => 2,
                'shared_categories' => 0,
                'shared_category_names' => [],
            ],
            // Extra stories to verify limit of 5
            ['id' => 'story-4', 'shared_articles' => 0, 'shared_sources' => 1, 'shared_categories' => 0],
            ['id' => 'story-5', 'shared_articles' => 0, 'shared_sources' => 0, 'shared_categories' => 1, 'shared_category_names' => ['Công nghệ']],
            ['id' => 'story-6', 'shared_articles' => 0, 'shared_sources' => 0, 'shared_categories' => 1, 'shared_category_names' => ['Thể thao']],
            // Non-public candidate (not in $publicStories) -> must be excluded
            ['id' => 'story-hidden', 'shared_articles' => 3, 'shared_sources' => 3, 'shared_categories' => 2],
        ];

        $publicStories = [
            'story-old-same' => ['id' => 'story-old-same', 'title' => 'Cũ hơn', 'updated_at' => $now->subDays(10)],
            'story-new-same' => ['id' => 'story-new-same', 'title' => 'Mới hơn', 'updated_at' => $now->subHours(2)],
            'story-strongest' => ['id' => 'story-strongest', 'title' => 'Liên kết mạnh nhất', 'updated_at' => $now->subDays(12)],
            'story-4' => ['id' => 'story-4', 'title' => 'Story 4', 'updated_at' => $now->subDays(3)],
            'story-5' => ['id' => 'story-5', 'title' => 'Story 5', 'updated_at' => $now->subHours(5)],
            'story-6' => ['id' => 'story-6', 'title' => 'Story 6', 'updated_at' => $now->subDays(20)],
        ];

        $ranked = RelatedStories::rankCandidates($candidates, $publicStories, $now);

        $this->assertCount(5, $ranked);
        $this->assertSame('story-strongest', $ranked[0]['id']);
        $this->assertSame(11, $ranked[0]['score']);
        $this->assertSame('Cùng 1 bài viết · Cùng 2 nguồn tin', $ranked[0]['reason']);

        $this->assertSame('story-new-same', $ranked[1]['id']);
        $this->assertSame(7, $ranked[1]['score']);

        $this->assertSame('story-old-same', $ranked[2]['id']);
        $this->assertSame(5, $ranked[2]['score']);

        $this->assertNotContains('story-hidden', array_column($ranked, 'id'));
        $this->assertNotContains('story-6', array_column($ranked, 'id'));
    }

    public function test_reason_formatting_and_graph_payload_shape(): void
    {
        $this->assertSame('Cùng 3 nguồn tin', RelatedStories::formatReason(0, 3, 0));
        $this->assertSame('Cùng chuyên mục Thế giới', RelatedStories::formatReason(0, 0, 1, ['Thế giới']));
        $this->assertSame('Cùng 2 chuyên mục', RelatedStories::formatReason(0, 0, 2, ['Thế giới', 'Kinh doanh']));
        $this->assertSame('Cùng 2 nguồn tin · Cùng chuyên mục Kinh doanh', RelatedStories::formatReason(0, 2, 1, ['Kinh doanh']));

        $payload = RelatedStories::buildPayload('story-current', 'Chuyện hiện tại', [[
            'id' => 'story-b',
            'title' => 'Chuyện B',
            'url' => '/stories/story-b',
            'reason' => 'Cùng 3 nguồn tin',
            'score' => 11,
            'shared_count' => 3,
        ]]);

        $this->assertCount(1, $payload['items']);
        $this->assertCount(2, $payload['graph']['nodes']);
        $this->assertTrue($payload['graph']['nodes'][0]['current']);
        $this->assertFalse($payload['graph']['nodes'][1]['current']);
        $this->assertSame([
            'source' => 'story-current',
            'target' => 'story-b',
            'weight' => 3,
            'score' => 11,
            'label' => '3 điểm chung',
        ], $payload['graph']['edges'][0]);

        $this->assertSame('stories:related:v1:story-current', RelatedStories::cacheKey('story-current'));
        $this->assertSame('stories:related:v1:story-current:3', RelatedStories::cacheKey('story-current', 3));
    }
}
