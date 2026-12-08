<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

// vietfeed-search integration: ranked search (TF-IDF/BM25), 3-column compare, ranked related articles,
// and the fallback to the old LIKE search whenever the service is disabled, down or failing.
class RankedSearchTest extends TestCase
{
    private const URL = 'http://search.test';

    /** @var array<string, Article> */
    private array $a = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.vietfeed_search' => [
            'enabled' => true, 'url' => self::URL, 'corpus' => 'vietfeed', 'timeout' => 0.5, 'connect_timeout' => 0.2,
        ]]);
        $category = Category::create(['name' => 'Kinh doanh', 'slug' => 'kinh-doanh']);
        $hidden = Category::create(['name' => 'Ẩn', 'slug' => 'an', 'is_active' => false]);
        $source = Source::create([
            'name' => 'Nguồn test', 'url' => 'https://example.com', 'feed_url' => 'https://example.com/rss',
            'category_id' => $category->id, 'is_active' => true, 'prestige' => 1,
        ]);
        $rows = [
            'old' => ['Giá vàng tuần trước', 'Bản tin giá vàng cũ', now()->subDays(5), $category],
            'new' => ['Thị trường sáng nay', 'Giá vàng nhích nhẹ, xăng giảm', now(), $category],
            'xang' => ['Giá xăng giảm', 'Xăng dầu điều chỉnh', now()->subDay(), $category],
            'hidden' => ['Giá vàng trong mục ẩn', 'Không được hiện', now(), $hidden],
        ];
        foreach ($rows as $key => [$title, $desc, $at, $cat]) {
            $this->a[$key] = Article::create([
                'source_id' => $source->id, 'category_id' => $cat->id, 'title' => $title, 'slug' => 'bai-'.$key,
                'description' => $desc, 'original_url' => 'https://example.com/'.$key, 'published_at' => $at,
            ]);
        }
    }

    private function fakeService(array $searchIds, array $relatedIds = []): void
    {
        $results = fn (array $ids) => array_map(fn ($id, $i) => ['doc_id' => $id, 'score' => 10 - $i], $ids, array_keys($ids));
        Http::fake([
            self::URL.'/search*' => Http::response(['results' => $results($searchIds), 'took_ms' => 2.5, 'version' => 'v1',
                'expanded_terms' => ['giá' => 0.9, 'già' => 0.01, 'vàng' => 0.8, 'giá_vàng' => 1.0]]),
            self::URL.'/related/*' => Http::response(['results' => $results($relatedIds), 'took_ms' => 1.0, 'version' => 'v1']),
        ]);
    }

    public function test_bm25_is_default_and_keeps_service_order(): void
    {
        // The service ranks the older article first; LIKE would show the newest first.
        $this->fakeService([$this->a['old']->id, $this->a['new']->id]);

        $this->get('/search?q=gia+vang')->assertOk()
            ->assertSee('data-search-highlight=\'["gia","vang","gi\u00e1","v\u00e0ng","gi\u00e1 v\u00e0ng"]\'', false)
            ->assertSeeInOrder(['Giá vàng tuần trước', 'Thị trường sáng nay'])
            ->assertSee('BM25 · điểm 10.000')
            ->assertDontSee('Dịch vụ xếp hạng tạm thời không phản hồi');

        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), self::URL.'/search')
            && $r['q'] === 'gia vang' && $r['ranker'] === 'bm25' && $r['corpus'] === 'vietfeed');
    }

    public function test_tfidf_ranker_is_forwarded(): void
    {
        $this->fakeService([$this->a['new']->id]);
        $this->get('/search?q=giá+vàng&ranker=tfidf')->assertOk()->assertSee('TF-IDF · điểm');
        Http::assertSent(fn (Request $r) => $r['ranker'] === 'tfidf');
    }

    public function test_japanese_kanji_query_is_ranked_but_hiragana_only_uses_like(): void
    {
        $this->fakeService([$this->a['old']->id]);
        $this->get('/search?q='.urlencode('自動運転'))->assertOk()->assertSee('Giá vàng tuần trước');
        Http::assertSent(fn (Request $r) => $r['q'] === '自動運転');

        $this->get('/search?q='.urlencode('ことし'))->assertOk();
        Http::assertSentCount(1);
    }

    public function test_freshness_boost_is_sent_when_configured(): void
    {
        config(['services.vietfeed_search.fresh_half_life' => 3.0]);
        $this->fakeService([$this->a['new']->id]);
        $this->get('/search?q=giá+vàng')->assertOk();
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), self::URL.'/search')
            && $r['fresh'] === 'true' && (float) $r['half_life'] === 3.0);
    }

    public function test_inactive_category_results_from_service_are_dropped(): void
    {
        $this->fakeService([$this->a['hidden']->id, $this->a['old']->id]);
        $this->get('/search?q=giá+vàng')->assertOk()
            ->assertSee('Giá vàng tuần trước')->assertDontSee('Giá vàng trong mục ẩn');
    }

    public function test_like_ranker_does_not_call_the_service(): void
    {
        Http::fake();
        $this->get('/search?q=giá+vàng&ranker=like')->assertOk()
            ->assertSeeInOrder(['Thị trường sáng nay', 'Giá vàng tuần trước']);   // newest first
        Http::assertNothingSent();
    }

    public function test_service_down_falls_back_to_like(): void
    {
        Http::fake(fn () => throw new ConnectionException('Connection refused'));
        $this->get('/search?q=giá+vàng&ranker=bm25')->assertOk()
            ->assertSee('Dịch vụ xếp hạng tạm thời không phản hồi')
            ->assertSeeInOrder(['Thị trường sáng nay', 'Giá vàng tuần trước'])
            ->assertDontSee('Giá vàng trong mục ẩn');
    }

    public function test_service_error_falls_back_to_like(): void
    {
        Http::fake([self::URL.'/*' => Http::response(['detail' => 'boom'], 503)]);
        $this->get('/search?q=giá+vàng')->assertOk()
            ->assertSee('Dịch vụ xếp hạng tạm thời không phản hồi')->assertSee('Giá vàng tuần trước');
    }

    public function test_disabled_flag_behaves_like_the_old_search(): void
    {
        config(['services.vietfeed_search.enabled' => false]);
        Http::fake();
        $this->get('/search?q=giá+vàng&ranker=bm25&compare=1')->assertOk()
            ->assertSeeInOrder(['Thị trường sáng nay', 'Giá vàng tuần trước'])
            ->assertDontSee('So sánh 3 cột')
            ->assertDontSee('Dịch vụ xếp hạng tạm thời không phản hồi');
        Http::assertNothingSent();
    }

    public function test_compare_mode_shows_three_columns(): void
    {
        $this->fakeService([$this->a['old']->id]);
        $this->get('/search?q=giá+vàng&compare=1')->assertOk()
            ->assertSee('So sánh kết quả cho')
            ->assertSee('data-ranker="like"', false)->assertSee('data-ranker="tfidf"', false)->assertSee('data-ranker="bm25"', false)
            ->assertSeeInOrder(['Cũ (LIKE)', 'TF-IDF', 'BM25']);
        Http::assertSentCount(2);
    }

    public function test_live_search_ranks_first_then_fills_with_title_like(): void
    {
        // Ranked hits first, then LIKE title matches the service did not return (newest first).
        $this->fakeService([$this->a['new']->id]);
        $response = $this->getJson('/api/live-search?q='.urlencode('Giá'))->assertOk();
        $this->assertSame(['Thị trường sáng nay', 'Giá xăng giảm', 'Giá vàng tuần trước'], array_column($response->json(), 'title'));
        $this->assertContains('giá', json_decode(rawurldecode($response->headers->get('X-Search-Terms')), true));

        Http::fake([self::URL.'/*' => Http::failedConnection()]);
        $this->assertSame(['Giá xăng giảm', 'Giá vàng tuần trước'], array_column($this->getJson('/api/live-search?q='.urlencode('Giá'))->json(), 'title'));
    }

    public function test_related_articles_use_service_order(): void
    {
        $this->fakeService([], [$this->a['xang']->id, $this->a['old']->id]);
        $this->get(route('articles.show', $this->a['new']->slug))->assertOk()
            ->assertSeeInOrder(['Đọc tiếp', 'Giá xăng giảm', 'Giá vàng tuần trước']);
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), self::URL.'/related/'.$this->a['new']->id));
    }

    public function test_related_falls_back_to_category_when_service_down(): void
    {
        Http::fake(fn () => throw new ConnectionException('Connection refused'));
        $this->get(route('articles.show', $this->a['new']->slug))->assertOk()
            ->assertSeeInOrder(['Đọc tiếp', 'Giá xăng giảm', 'Giá vàng tuần trước']);   // newest first
    }
}
