<?php

namespace Tests\Feature;

use App\Models\Story;
use App\StoryProcessing\Neo4jClient;
use App\StoryProcessing\RelatedStories;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laudis\Neo4j\Types\CypherList;
use Laudis\Neo4j\Types\CypherMap;
use Mockery\MockInterface;
use Tests\TestCase;

class RelatedStoriesTest extends TestCase
{
    public function test_related_endpoint_returns_expected_shape_and_filters_non_public_stories(): void
    {
        $current = Story::create(['title' => 'Câu chuyện hiện tại', 'status' => 'active']);
        $publicStrong = Story::create(['title' => 'Câu chuyện công khai nổi bật', 'status' => 'active']);
        $publicLegacy = Story::create(['title' => 'Câu chuyện công khai kiểu cũ']);
        $hidden = Story::create(['title' => 'Câu chuyện đã ẩn', 'status' => 'hidden']);
        $draft = Story::create(['title' => 'Câu chuyện nháp', 'status' => 'draft']);
        $orphanId = (string) Str::uuid7();

        $publicStrong->forceFill(['updated_at' => now()->subHours(2)])->save();
        $publicLegacy->forceFill(['updated_at' => now()->subHours(1)])->save();

        $this->mock(Neo4jClient::class, function (MockInterface $mock) use ($current, $publicStrong, $publicLegacy, $hidden, $draft, $orphanId): void {
            $mock->shouldReceive('runRead')
                ->once()
                ->andReturnUsing(function (string $query, array $params) use ($current, $publicStrong, $publicLegacy, $hidden, $draft, $orphanId): CypherList {
                    $this->assertSame($current->id, $params['id']);
                    $this->assertSame(RelatedStories::CANDIDATE_LIMIT, $params['candidate_limit']);
                    $this->assertDoesNotMatchRegularExpression('/\b(MERGE|CREATE|SET|DELETE|REMOVE|DETACH)\b/i', $query);

                    return new CypherList([
                        new CypherMap([
                            'uuid' => $hidden->id,
                            'title' => $hidden->title,
                            'shared_articles' => 2,
                            'shared_sources' => 4,
                            'shared_categories' => 1,
                            'shared_source_names' => new CypherList(['VnExpress', 'Tuổi Trẻ']),
                            'shared_category_names' => new CypherList(['Thế giới']),
                            'graph_score' => 24,
                        ]),
                        new CypherMap([
                            'uuid' => $draft->id,
                            'title' => $draft->title,
                            'shared_articles' => 0,
                            'shared_sources' => 3,
                            'shared_categories' => 1,
                            'shared_source_names' => new CypherList(['VnExpress']),
                            'shared_category_names' => new CypherList(['Thế giới']),
                            'graph_score' => 11,
                        ]),
                        new CypherMap([
                            'uuid' => $orphanId,
                            'title' => 'Đã xóa khỏi MongoDB',
                            'shared_articles' => 0,
                            'shared_sources' => 5,
                            'shared_categories' => 1,
                            'shared_source_names' => new CypherList(['VnExpress']),
                            'shared_category_names' => new CypherList(['Thế giới']),
                            'graph_score' => 17,
                        ]),
                        new CypherMap([
                            'uuid' => $publicStrong->id,
                            'title' => 'Tiêu đề cũ trong đồ thị',
                            'shared_articles' => 0,
                            'shared_sources' => 3,
                            'shared_categories' => 1,
                            'shared_source_names' => new CypherList(['VnExpress', 'Tuổi Trẻ', 'Thanh Niên']),
                            'shared_category_names' => new CypherList(['Thế giới']),
                            'graph_score' => 11,
                        ]),
                        new CypherMap([
                            'uuid' => $publicLegacy->id,
                            'title' => $publicLegacy->title,
                            'shared_articles' => 0,
                            'shared_sources' => 0,
                            'shared_categories' => 1,
                            'shared_source_names' => new CypherList([]),
                            'shared_category_names' => new CypherList(['Kinh doanh']),
                            'graph_score' => 2,
                        ]),
                    ]);
                });
        });

        $response = $this->getJson('/stories/'.$current->id.'/related')
            ->assertOk()
            ->assertJsonStructure([
                'items' => [['id', 'title', 'url', 'reason', 'score']],
                'graph' => [
                    'nodes' => [['id', 'title', 'url', 'current']],
                    'edges' => [['source', 'target', 'weight', 'score', 'label']],
                ],
            ])
            ->assertJsonCount(2, 'items')
            ->assertJsonCount(3, 'graph.nodes')
            ->assertJsonCount(2, 'graph.edges')
            ->assertJsonPath('items.0.id', $publicStrong->id)
            ->assertJsonPath('items.0.title', 'Câu chuyện công khai nổi bật')
            ->assertJsonPath('items.0.url', '/stories/'.$publicStrong->id)
            ->assertJsonPath('items.0.reason', 'Cùng 3 nguồn tin · Cùng chuyên mục Thế giới')
            ->assertJsonPath('items.0.score', 13)
            ->assertJsonPath('items.1.id', $publicLegacy->id)
            ->assertJsonPath('items.1.reason', 'Cùng chuyên mục Kinh doanh')
            ->assertJsonPath('graph.nodes.0.id', $current->id)
            ->assertJsonPath('graph.nodes.0.current', true)
            ->assertJsonPath('graph.edges.0.source', $current->id)
            ->assertJsonPath('graph.edges.0.target', $publicStrong->id)
            ->assertJsonPath('graph.edges.0.weight', 4)
            ->assertJsonPath('graph.edges.0.label', '4 điểm chung');

        $ids = array_column($response->json('items'), 'id');
        $this->assertNotContains($hidden->id, $ids);
        $this->assertNotContains($draft->id, $ids);
        $this->assertNotContains($orphanId, $ids);

        // Story page renders the hidden lazy-load shell without internal/dev jargon.
        $this->get('/stories/'.$current->id)
            ->assertOk()
            ->assertSee('id="story-related"', false)
            ->assertSee('data-related-url="'.route('stories.related', $current->id).'"', false)
            ->assertSee('Câu chuyện liên quan')
            ->assertDontSee('Neo4j')
            ->assertDontSee('graph projection');
    }

    public function test_neo4j_failure_returns_empty_items_with_200_and_logs_warning(): void
    {
        $story = Story::create(['title' => 'Câu chuyện đang xem', 'status' => 'active']);

        Log::spy();

        $this->mock(Neo4jClient::class, function (MockInterface $mock): void {
            $mock->shouldReceive('runRead')
                ->once()
                ->andThrow(new \RuntimeException('Neo4j request failed (SocketException)'));
        });

        $this->getJson('/stories/'.$story->id.'/related')
            ->assertOk()
            ->assertExactJson([
                'items' => [],
                'graph' => [
                    'nodes' => [],
                    'edges' => [],
                ],
            ])
            ->assertDontSee('Neo4j')
            ->assertDontSee('SocketException');

        Log::shouldHaveReceived('warning')
            ->with('Related stories query unavailable.', [
                'story_id' => $story->id,
                'exception' => \RuntimeException::class,
            ])
            ->once();
    }

    public function test_related_endpoint_caches_results_for_subsequent_requests(): void
    {
        $current = Story::create(['title' => 'Câu chuyện gốc', 'status' => 'active']);
        $neighbor = Story::create(['title' => 'Câu chuyện liên quan', 'status' => 'active']);

        $this->mock(Neo4jClient::class, function (MockInterface $mock) use ($neighbor): void {
            $mock->shouldReceive('runRead')
                ->once()
                ->andReturn(new CypherList([
                    new CypherMap([
                        'uuid' => $neighbor->id,
                        'title' => $neighbor->title,
                        'shared_articles' => 0,
                        'shared_sources' => 2,
                        'shared_categories' => 0,
                        'shared_source_names' => new CypherList(['VnExpress', 'Tuổi Trẻ']),
                        'shared_category_names' => new CypherList([]),
                        'graph_score' => 6,
                    ]),
                ]));
        });

        $first = $this->getJson('/stories/'.$current->id.'/related')->assertOk()->json();
        $second = $this->getJson('/stories/'.$current->id.'/related')->assertOk()->json();

        $this->assertSame($first, $second);
        $this->assertCount(1, $second['items']);
        $this->assertSame('Cùng 2 nguồn tin', $second['items'][0]['reason']);
    }

    public function test_malformed_and_unknown_story_ids_return_404(): void
    {
        foreach (['not-a-uuid', (string) Str::uuid7()] as $id) {
            $this->getJson('/stories/'.$id.'/related')->assertNotFound();
        }
    }
}
