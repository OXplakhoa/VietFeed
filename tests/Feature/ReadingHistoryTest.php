<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Bookmark;
use App\Models\Boost;
use App\Models\Category;
use App\Models\Source;
use App\Models\User;
use App\ReadingHistory\ReadingHistory;
use App\StoryProcessing\CassandraClient;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReadingHistoryTest extends TestCase
{
    /** @var list<string> */
    private array $userIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['nosql.cassandra.keyspace' => 'vietfeed_test']);
        app(ReadingHistory::class)->bootstrap();
    }

    protected function tearDown(): void
    {
        try {
            $history = app(ReadingHistory::class);
            $since = now()->subMonths(12);
            foreach ($this->userIds as $userId) {
                $history->erase($userId, $since);
            }
        } finally {
            try {
                $this->travelBack();
            } finally {
                parent::tearDown();
            }
        }
    }

    private function createUser(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $this->userIds[] = (string) $user->id;

        return $user;
    }

    /**
     * @return array{category: Category, source: Source}
     */
    private function createChannel(string $catName = 'Thời sự', int $prestige = 3): array
    {
        $slug = Str::slug($catName).'-'.Str::lower(Str::random(6));
        $category = Category::create([
            'name' => $catName,
            'slug' => $slug,
            'is_active' => true,
        ]);
        $source = Source::create([
            'name' => 'VnExpress – '.$catName,
            'url' => 'https://example.test/'.$slug,
            'feed_url' => 'https://example.test/'.$slug.'/rss',
            'category_id' => $category->id,
            'is_active' => true,
            'prestige' => $prestige,
        ]);

        return ['category' => $category, 'source' => $source];
    }

    private function createArticle(Category $category, Source $source, array $overrides = []): Article
    {
        $suffix = Str::lower(Str::random(8));

        return Article::create(array_merge([
            'source_id' => $source->id,
            'category_id' => $category->id,
            'title' => 'Bài viết '.$suffix,
            'slug' => 'bai-viet-'.$suffix,
            'description' => 'Tóm tắt '.$suffix,
            'original_url' => 'https://example.test/articles/'.$suffix,
            'published_at' => now(),
        ], $overrides));
    }

    public function test_signed_in_open_records_once_and_deduplicates_within_thirty_minutes(): void
    {
        ['category' => $category, 'source' => $source] = $this->createChannel();
        $article = $this->createArticle($category, $source);
        $user = $this->createUser();

        $this->actingAs($user)
            ->get(route('articles.show', $article->slug))
            ->assertOk();

        $client = app(CassandraClient::class);
        $yearMonth = now()->utc()->format('Y-m');
        $rows = $client->rows(
            'SELECT article_id, read_at FROM vietfeed_test.'.ReadingHistory::TABLE.' WHERE user_id = ? AND year_month = ?',
            [(string) $user->id, $yearMonth],
        );
        $this->assertCount(1, $rows);
        $this->assertSame((string) $article->id, $rows[0]['article_id']);

        $this->travel(10)->minutes();

        $this->actingAs($user)
            ->get(route('articles.show', $article->slug))
            ->assertOk();

        $rowsAfter = $client->rows(
            'SELECT article_id, read_at FROM vietfeed_test.'.ReadingHistory::TABLE.' WHERE user_id = ? AND year_month = ?',
            [(string) $user->id, $yearMonth],
        );
        $this->assertCount(1, $rowsAfter);
    }

    public function test_guest_and_history_disabled_user_record_nothing(): void
    {
        ['category' => $category, 'source' => $source] = $this->createChannel();
        $article = $this->createArticle($category, $source);

        $this->get(route('articles.show', $article->slug))->assertOk();

        $user = $this->createUser(['reading_history_enabled' => false]);
        $this->actingAs($user)
            ->get(route('articles.show', $article->slug))
            ->assertOk();

        $this->assertTrue(app(ReadingHistory::class)->recentReads((string) $user->id)->isEmpty());
        $rows = app(CassandraClient::class)->rows(
            'SELECT article_id FROM vietfeed_test.'.ReadingHistory::TABLE.' WHERE user_id = ? AND year_month = ?',
            [(string) $user->id, now()->utc()->format('Y-m')],
        );
        $this->assertCount(0, $rows);
    }

    public function test_toggle_preserves_rows_and_erase_deletes_history_and_redirects(): void
    {
        ['category' => $category, 'source' => $source] = $this->createChannel();
        $article = $this->createArticle($category, $source);
        $user = $this->createUser();
        $history = app(ReadingHistory::class);
        $history->record((string) $user->id, (string) $article->id, now());

        $this->assertCount(1, $history->recentReads((string) $user->id));

        $this->actingAs($user)
            ->patch('/ho-so/lich-su-doc', ['enabled' => '0'])
            ->assertRedirect(route('profile.edit', ['tab' => 'so-thich']))
            ->assertSessionHas('status', 'reading-history-disabled');

        $this->assertFalse($user->fresh()->readingHistoryEnabled());
        $this->assertCount(1, $history->recentReads((string) $user->id));

        $this->actingAs($user)
            ->patch('/ho-so/lich-su-doc', ['enabled' => '1'])
            ->assertRedirect(route('profile.edit', ['tab' => 'so-thich']))
            ->assertSessionHas('status', 'reading-history-enabled');

        $this->assertTrue($user->fresh()->readingHistoryEnabled());

        $this->actingAs($user)
            ->delete('/ho-so/lich-su-doc')
            ->assertRedirect(route('profile.edit', ['tab' => 'so-thich']))
            ->assertSessionHas('status', 'reading-history-erased');

        $this->assertTrue($history->recentReads((string) $user->id)->isEmpty());
        $rows = app(CassandraClient::class)->rows(
            'SELECT article_id FROM vietfeed_test.'.ReadingHistory::TABLE.' WHERE user_id = ? AND year_month = ?',
            [(string) $user->id, now()->utc()->format('Y-m')],
        );
        $this->assertCount(0, $rows);
    }

    public function test_overview_tab_displays_recent_reads_and_streak_threshold(): void
    {
        ['category' => $category, 'source' => $source] = $this->createChannel();
        $todayArticle = $this->createArticle($category, $source, ['title' => 'Tin đọc hôm nay']);
        $yesterdayArticle = $this->createArticle($category, $source, ['title' => 'Tin đọc hôm qua']);
        $user = $this->createUser();

        $history = app(ReadingHistory::class);
        $vnNow = CarbonImmutable::now(ReadingHistory::TIMEZONE);
        $history->record((string) $user->id, (string) $todayArticle->id, $vnNow);

        $this->actingAs($user)
            ->get(route('profile.edit', ['tab' => 'tong-quan']))
            ->assertOk()
            ->assertSee('Đọc gần đây')
            ->assertSee('Tin đọc hôm nay')
            ->assertDontSee('Chuỗi đọc:')
            ->assertViewHas('readingStreak', 1);

        $history->record((string) $user->id, (string) $yesterdayArticle->id, $vnNow->subDay());

        $this->actingAs($user)
            ->get(route('profile.edit', ['tab' => 'tong-quan']))
            ->assertOk()
            ->assertSee('Đọc gần đây')
            ->assertSee('Tin đọc hôm nay')
            ->assertSee('Tin đọc hôm qua')
            ->assertSee('Chuỗi đọc: 2 ngày liên tiếp')
            ->assertViewHas('readingStreak', 2);
    }

    public function test_for_you_column_excludes_already_read_articles(): void
    {
        ['category' => $catA, 'source' => $sourceA] = $this->createChannel('Công nghệ', 1);
        ['category' => $catB, 'source' => $sourceB] = $this->createChannel('Kinh doanh', 5);

        $booster = $this->createUser();
        for ($i = 1; $i <= 5; $i++) {
            $trendingArticle = $this->createArticle($catB, $sourceB, [
                'title' => 'Trending '.$i,
                'image_url' => 'https://example.test/img/t'.$i.'.jpg',
                'published_at' => now()->subMinutes($i),
            ]);
            Boost::create([
                'user_id' => $booster->id,
                'article_id' => $trendingArticle->id,
            ]);
        }

        $leadArticle = $this->createArticle($catB, $sourceB, [
            'title' => 'Lead Story',
            'image_url' => 'https://example.test/img/lead.jpg',
            'published_at' => now(),
        ]);
        Bookmark::create([
            'user_id' => $booster->id,
            'article_id' => $leadArticle->id,
        ]);

        $readArticle = $this->createArticle($catA, $sourceA, [
            'title' => 'Đã đọc gần đây',
            'image_url' => 'https://example.test/img/a1.jpg',
            'published_at' => now()->subMinutes(5),
        ]);
        $unreadArticle = $this->createArticle($catA, $sourceA, [
            'title' => 'Chưa đọc cùng chuyên mục',
            'image_url' => 'https://example.test/img/a2.jpg',
            'published_at' => now()->subMinutes(10),
        ]);

        $user = $this->createUser(['favorite_category_ids' => [(string) $catA->id]]);
        app(ReadingHistory::class)->record((string) $user->id, (string) $readArticle->id, now());
        Cache::forget('home:v2:shared');

        $response = $this->actingAs($user)
            ->get(route('home'))
            ->assertOk();

        $this->assertSame('Dành cho bạn', $response->viewData('sideHeading'));
        $sideIds = $response->viewData('sideArticles')
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();

        $this->assertNotContains((string) $readArticle->id, $sideIds);
        $this->assertContains((string) $unreadArticle->id, $sideIds);
    }

    public function test_activity_tab_hides_year_in_review_under_ten_reads_and_shows_at_ten(): void
    {
        $year = (int) now(ReadingHistory::TIMEZONE)->format('Y');
        $this->travelTo(CarbonImmutable::create($year, 6, 15, 12, 0, 0, 'UTC'));

        ['category' => $category, 'source' => $source] = $this->createChannel('Khoa học');
        $user = $this->createUser();
        $history = app(ReadingHistory::class);

        $base = CarbonImmutable::create($year, 1, 1, 12, 0, 0, 'UTC');

        for ($i = 0; $i < 9; $i++) {
            $article = $this->createArticle($category, $source);
            $history->record((string) $user->id, (string) $article->id, $base->addDays($i));
        }

        $this->actingAs($user)
            ->get(route('profile.edit', ['tab' => 'hoat-dong']))
            ->assertOk()
            ->assertViewHas('yearInReview', null)
            ->assertDontSee("Năm {$year} của bạn");

        $tenthArticle = $this->createArticle($category, $source);
        $history->record((string) $user->id, (string) $tenthArticle->id, $base->addDays(9));

        $response = $this->actingAs($user)
            ->get(route('profile.edit', ['tab' => 'hoat-dong']))
            ->assertOk()
            ->assertSee("Năm {$year} của bạn");

        $review = $response->viewData('yearInReview');
        $this->assertIsArray($review);
        $this->assertSame($year, $review['year']);
        $this->assertSame(10, $review['total_reads']);
        $this->assertSame(10, $review['distinct_days']);
        $this->assertSame(1, $review['busiest_month']);
        $this->assertSame('VnExpress', $review['top_publishers'][0]['name']);
        $this->assertSame(10, $review['top_publishers'][0]['count']);
        $this->assertSame($category->name, $review['top_categories'][0]['name']);
        $this->assertSame(10, $review['top_categories'][0]['count']);
    }

    public function test_privacy_page_mentions_reading_history(): void
    {
        $this->get(route('privacy'))
            ->assertOk()
            ->assertSee('Lịch sử đọc');
    }
}
