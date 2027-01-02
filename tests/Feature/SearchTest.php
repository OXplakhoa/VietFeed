<?php

namespace Tests\Feature;

use App\Content\Edition;
use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Search\EmbeddingService;
use App\Search\SearchEngine;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SearchTest extends TestCase
{
    /** @var array<string, Article> */
    private array $a = [];

    protected function setUp(): void
    {
        parent::setUp();

        $cat = Category::create(['name' => 'Kinh doanh', 'slug' => 'kinh-doanh']);
        $hidden = Category::create(['name' => 'Ẩn', 'slug' => 'an', 'is_active' => false]);
        $vnSource = Source::create([
            'name' => 'Nguồn VN', 'url' => 'https://vn.example.com', 'feed_url' => 'https://vn.example.com/rss',
            'category_id' => $cat->id, 'is_active' => true, 'prestige' => 3, 'edition' => Edition::VIET_NAM,
        ]);
        $enSource = Source::create([
            'name' => 'Global Desk', 'url' => 'https://en.example.com', 'feed_url' => 'https://en.example.com/rss',
            'category_id' => $cat->id, 'is_active' => true, 'prestige' => 3, 'edition' => Edition::QUOC_TE,
        ]);

        $rows = [
            'old' => ['Giá vàng tuần trước', 'Bản tin giá vàng cũ', now()->subDays(5), $cat, $vnSource],
            'new' => ['Thị trường sáng nay', 'Giá vàng nhích nhẹ', now(), $cat, $vnSource],
            'topup' => ['Giá vàng tăng mạnh cuối ngày', 'Cập nhật thị trường vàng', now()->subDays(40), $cat, $vnSource],
            'other_edition' => ['Giá vàng quốc tế', 'International gold price', now(), $cat, $enSource],
            'hidden' => ['Giá vàng mục ẩn', 'Không được hiện', now(), $hidden, $vnSource],
        ];

        foreach ($rows as $key => [$title, $desc, $at, $c, $s]) {
            $this->a[$key] = Article::create([
                'source_id' => $s->id, 'category_id' => $c->id, 'title' => $title, 'slug' => 'search-'.$key,
                'description' => $desc, 'original_url' => 'https://example.com/search/'.$key, 'published_at' => $at,
            ]);
        }
    }

    private function bindFakeEngine(array $searchIds, array $relatedIds = [], bool $hybrid = true, ?string $failMode = null): void
    {
        $engine = new class($searchIds, $relatedIds, $hybrid, $failMode) implements SearchEngine
        {
            public array $calls = [];

            public function __construct(
                private array $searchIds,
                private array $relatedIds,
                private bool $hybrid,
                private ?string $failMode,
            ) {}

            public function enabled(): bool
            {
                return true;
            }

            public function driver(): string
            {
                return 'redis';
            }

            public function defaultRanker(): string
            {
                return $this->hybrid ? 'hybrid' : 'bm25';
            }

            public function compareColumns(): array
            {
                return $this->hybrid
                    ? ['like' => 'Cũ (LIKE)', 'bm25' => 'BM25', 'hybrid' => 'Hybrid']
                    : ['like' => 'Cũ (LIKE)', 'bm25' => 'BM25'];
            }

            public function supportsHybrid(): bool
            {
                return $this->hybrid;
            }

            public function search(string $query, string $mode, int $k, ?string $edition = null): ?array
            {
                $this->calls[] = compact('query', 'mode', 'k', 'edition');
                if ($this->failMode === 'down') {
                    return null;
                }

                $results = [];
                foreach ($this->searchIds as $i => $id) {
                    $results[] = ['doc_id' => $id, 'score' => 10.0 - $i];
                }

                return ['results' => $results, 'took_ms' => 1.2, 'version' => null, 'terms' => ['giá', 'vàng']];
            }

            public function related(Article $article, int $k): ?array
            {
                if ($this->failMode === 'down' || $this->relatedIds === []) {
                    return null;
                }

                $results = [];
                foreach ($this->relatedIds as $i => $id) {
                    $results[] = ['doc_id' => $id, 'score' => 1.0 - ($i * 0.1)];
                }

                return ['results' => $results, 'took_ms' => 1.0, 'version' => null];
            }
        };

        $this->app->instance(SearchEngine::class, $engine);
    }

    public function test_search_preserves_ranked_order_filters_edition_and_tops_up_with_like(): void
    {
        // Ranked returns old, hidden (dropped), other_edition (dropped); topup (40d old) is appended via LIKE without duplication.
        $this->bindFakeEngine([$this->a['old']->id, $this->a['hidden']->id, $this->a['other_edition']->id]);

        $html = $this->get('/search?q='.urlencode('Giá vàng'))->assertOk()
            ->assertSeeInOrder(['Giá vàng tuần trước', 'Thị trường sáng nay', 'Giá vàng tăng mạnh cuối ngày'])
            ->assertDontSee('Giá vàng mục ẩn')
            ->assertDontSee('Giá vàng quốc tế')
            ->getContent();

        $visible = preg_replace('/<(script|style)\b[^>]*>.*?<\/\1>/is', '', $html) ?? $html;
        $text = strip_tags($visible);
        foreach (['/\b(Redis|BM25|Hybrid|Gemini|vector|LIKE)\b/i', '/gemini-embedding/i', '/điểm/iu', '/\d+\s+bài viết/iu'] as $pattern) {
            $this->assertDoesNotMatchRegularExpression($pattern, $text, "Normal /search UI leaked pattern {$pattern}");
        }
    }

    public function test_search_falls_back_to_like_silently_when_engine_returns_null(): void
    {
        $this->bindFakeEngine([], [], true, 'down');

        $this->get('/search?q='.urlencode('Giá vàng'))->assertOk()
            ->assertSeeInOrder(['Thị trường sáng nay', 'Giá vàng tuần trước', 'Giá vàng tăng mạnh cuối ngày'])
            ->assertDontSee('Dịch vụ xếp hạng')
            ->assertDontSee('Giá vàng quốc tế');
    }

    public function test_hiragana_only_query_skips_the_ranked_engine(): void
    {
        $this->bindFakeEngine([$this->a['old']->id]);

        $this->get('/search?q='.urlencode('ことし'))->assertOk();
        $this->assertSame([], app(SearchEngine::class)->calls);

        $this->get('/search?q='.urlencode('自動運転'))->assertOk()->assertSee('Giá vàng tuần trước');
        $this->assertSame('自動運転', app(SearchEngine::class)->calls[0]['query']);
    }

    public function test_compare_view_hides_hybrid_when_ai_off_and_shows_three_columns_when_on(): void
    {
        $this->bindFakeEngine([$this->a['old']->id], hybrid: false);
        $this->get('/search?q='.urlencode('Giá vàng').'&compare=1')->assertOk()
            ->assertSee('data-ranker="like"', false)
            ->assertSee('data-ranker="bm25"', false)
            ->assertDontSee('data-ranker="hybrid"', false)
            ->assertSeeInOrder(['Cũ (LIKE)', 'BM25']);

        $this->bindFakeEngine([$this->a['old']->id], hybrid: true);
        $this->get('/search?q='.urlencode('Giá vàng').'&compare=1')->assertOk()
            ->assertSee('data-ranker="like"', false)
            ->assertSee('data-ranker="bm25"', false)
            ->assertSee('data-ranker="hybrid"', false)
            ->assertSeeInOrder(['Cũ (LIKE)', 'BM25', 'Hybrid']);
    }

    public function test_live_search_and_related_articles_respect_edition_and_fallback(): void
    {
        $this->bindFakeEngine([$this->a['new']->id], [$this->a['topup']->id, $this->a['old']->id]);

        $response = $this->getJson('/api/live-search?q='.urlencode('Giá vàng'))->assertOk();
        $titles = array_column($response->json(), 'title');
        $this->assertSame('Thị trường sáng nay', $titles[0]);
        $this->assertContains('Giá vàng tuần trước', $titles);
        $this->assertNotContains('Giá vàng quốc tế', $titles);

        $this->get(route('articles.show', $this->a['new']->slug))->assertOk()
            ->assertSeeInOrder(['Đọc tiếp', 'Giá vàng tăng mạnh cuối ngày', 'Giá vàng tuần trước']);

        // When engine fails, related falls back to categoryRelated (newest first).
        $this->bindFakeEngine([], [], true, 'down');
        $this->get(route('articles.show', $this->a['new']->slug))->assertOk()
            ->assertSeeInOrder(['Đọc tiếp', 'Giá vàng tuần trước', 'Giá vàng tăng mạnh cuối ngày']);
    }

    public function test_embedding_service_respects_no_task_type_caching_and_daily_cap(): void
    {
        $unitVec = array_fill(0, 768, 1.0 / sqrt(768));
        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/gemini-embedding-2:embedContent' => Http::response([
                'embedding' => ['values' => $unitVec],
            ]),
        ]);

        config(['ai.provider' => 'none', 'ai.gemini.key' => '']);
        $service = app(EmbeddingService::class);
        $this->assertFalse($service->enabled());
        $this->assertNull($service->embedQuery('giá vàng'));
        Http::assertNothingSent();

        config([
            'ai.provider' => 'gemini',
            'ai.gemini.key' => 'test-key-never-logged',
            'ai.gemini.embedding_model' => 'gemini-embedding-2',
            'ai.gemini.embedding_dim' => 768,
            'ai.embedding.daily_cap' => 1,
            'ai.embedding.query_cache_ttl_seconds' => 600,
        ]);

        $first = $service->embedQuery('  Giá   Vàng ');
        $this->assertNotNull($first);
        $this->assertSame(1536, strlen($first));

        // Normalized query hits cache without a second HTTP call or quota debit.
        $second = $service->embedQuery('giá vàng');
        $this->assertSame($first, $second);
        Http::assertSentCount(1);

        Http::assertSent(function (Request $r): bool {
            $body = $r->data();

            return ! array_key_exists('task_type', $body)
                && ! array_key_exists('taskType', $body)
                && ($body['outputDimensionality'] ?? null) === 768;
        });

        // Distinct query exceeds daily_cap=1 and falls back to null (BM25).
        $this->assertNull($service->embedQuery('xăng dầu'));
        Http::assertSentCount(1);
    }

    public function test_a_list_in_the_address_is_ignored_instead_of_failing(): void
    {
        foreach (['/search?q[]=a', '/search?q=vang&ranker[]=bm25', '/api/live-search?q[]=ab', '/articles?q[]=a&category[]=b&source[$ne]=x'] as $address) {
            $this->get($address)->assertOk();
        }
    }

    public function test_search_route_is_rate_limited_per_ip(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->get('/search')->assertOk();
        }

        $this->get('/search')->assertStatus(429);
    }

    public function test_search_ensure_skips_when_not_redis_and_is_scheduled_only_for_redis(): void
    {
        config(['search.driver' => 'like']);
        $this->artisan('search:ensure')->assertSuccessful();

        $event = collect(app(Schedule::class)->events())
            ->sole(fn ($event) => str_ends_with($event->command, ' search:ensure'));

        $this->assertSame('*/5 * * * *', $event->expression);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertTrue($event->runInBackground);
        $this->assertFalse($event->filtersPass($this->app));

        config(['search.driver' => 'redis']);
        $this->assertTrue($event->filtersPass($this->app));
    }
}
