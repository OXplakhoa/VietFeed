<?php

namespace Tests\Feature;

use App\Content\Edition;
use App\Content\HomeEdition;
use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Models\Story;
use App\StoryProcessing\StoryPipeline;
use App\StoryProcessing\StoryTimeline;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Tests\TestCase;

class StoriesGroupTest extends TestCase
{
    private Category $category;

    /** @var array<string, Source> */
    private array $sources = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-19 12:00:00');
        $this->category = Category::create(['name' => 'Thời sự', 'slug' => 'thoi-su']);
        foreach (['VnExpress', 'Tuổi Trẻ', 'Dân Trí'] as $name) {
            $slug = Str::slug($name);
            $this->sources[$name] = Source::create([
                'name' => $name.' – Thời sự', 'url' => "https://{$slug}.example.com", 'feed_url' => "https://{$slug}.example.com/rss",
                'category_id' => $this->category->id, 'is_active' => true, 'prestige' => 3, 'edition' => Edition::VIET_NAM,
            ]);
        }

        // Everyday news on other subjects, so the words of one event stand out.
        foreach (['Giá vàng miếng tăng mạnh phiên sáng', 'Đội tuyển futsal thắng trận mở màn', 'Hà Nội mở thêm tuyến buýt điện',
            'Thí sinh ôn thi đánh giá năng lực', 'Bão mới hình thành ngoài khơi Philippines', 'Ngân hàng hạ lãi suất cho vay mua nhà',
            'Triển lãm tranh lụa khai mạc', 'Nông dân được mùa cà phê', 'Phim tết công bố dàn diễn viên', 'Bệnh viện ghép thận thành công'] as $i => $title) {
            $this->article('Dân Trí', $title, 'Tin riêng số '.$i, 20 + $i);
        }
    }

    private function article(string $source, string $title, string $description, int $hoursAgo): Article
    {
        return Article::create([
            'source_id' => $this->sources[$source]->id, 'category_id' => $this->category->id,
            'title' => $title, 'slug' => Str::slug($title).'-'.$hoursAgo, 'description' => $description,
            'original_url' => 'https://example.com/'.Str::uuid7(), 'published_at' => now()->subHours($hoursAgo),
        ]);
    }

    /** @return list<Article> */
    private function fire(): array
    {
        return [
            $this->article('VnExpress', 'Cháy dãy nhà trong chợ ở Cần Thơ, tìm kiếm 5 người', 'Đám cháy bùng lên trong chợ ở Cần Thơ, 5 người mắc kẹt', 6),
            $this->article('Tuổi Trẻ', 'Cháy nhà trong chợ ở Cần Thơ, 5 người mắc kẹt', 'Đám cháy dãy nhà trong chợ Cần Thơ khiến 5 người mắc kẹt', 5),
            $this->article('Dân Trí', 'Vụ cháy dãy nhà ở chợ Cần Thơ: tìm kiếm 5 người mắc kẹt', 'Cảnh sát tìm kiếm 5 người mắc kẹt trong đám cháy ở chợ Cần Thơ', 4),
        ];
    }

    public function test_it_groups_one_event_from_several_newspapers_and_later_adds_new_articles(): void
    {
        $fire = $this->fire();
        $slug = $fire[0]->slug;

        $this->artisan('stories:group', ['--dry-run' => true])->expectsOutputToContain('Would create 1 Stories, 3 articles added')->assertSuccessful();
        $this->assertSame(0, Story::count());

        $this->artisan('stories:group')->expectsOutputToContain('Created 1 Stories, 3 articles added')->assertSuccessful();
        $story = Story::sole();
        $this->assertEqualsCanonicalizing(array_column($fire, 'id'), $story->article_ids);
        $this->assertSame([3, 3, Edition::VIET_NAM], [$story->version, $story->source_count, $story->edition]);
        $this->assertNull($story->brief, 'grouping never asks for an AI brief');
        $this->assertSame([$slug, 'Đám cháy bùng lên trong chợ ở Cần Thơ, 5 người mắc kẹt'], [$fire[0]->fresh()->slug, $fire[0]->fresh()->description]);

        $this->artisan('stories:group')->expectsOutputToContain('Created 0 Stories, 0 articles added')->assertSuccessful();

        $late = $this->article('Tuổi Trẻ', 'Cháy dãy nhà ở chợ Cần Thơ: đã tìm thấy 5 người mắc kẹt', 'Tìm thấy 5 người mắc kẹt trong đám cháy chợ Cần Thơ', 1);
        $this->artisan('stories:group')->expectsOutputToContain('Created 0 Stories, 1 articles added')->assertSuccessful();
        $this->assertContains($late->id, Story::sole()->article_ids);
    }

    public function test_it_skips_round_ups_single_newspapers_and_hand_made_stories(): void
    {
        foreach (['mở cửa', 'đón khách', 'thu hút khách'] as $i => $end) {
            $this->article('VnExpress', 'Bảo tàng gốm Bát Tràng '.$end, 'Bảo tàng gốm Bát Tràng', $i + 1);
        }
        $this->artisan('stories:group')->expectsOutputToContain('Created 0 Stories')->assertSuccessful();

        [$first, $second, $third] = $this->fire();
        $third->update(['title' => 'Đọc nhanh 19-12: '.$third->title]);
        $this->artisan('stories:group')->expectsOutputToContain('Created 0 Stories')->assertSuccessful();

        $handMade = Story::create(['title' => 'Cháy chợ Cần Thơ']);
        $handMade->forceFill(['story_key' => 'can-tho-fire', 'version' => 2, 'article_ids' => [$first->id, $second->id]])->save();
        Article::whereIn('_id', [$first->id, $second->id])->update(['story_id' => $handMade->id]);
        $third->update(['title' => Str::after($third->title, ': ')]);
        $this->artisan('stories:group')->expectsOutputToContain('Created 0 Stories')->assertSuccessful();
        $this->assertSame(2, Story::sole()->version);
    }

    public function test_it_frees_articles_left_pointing_to_a_story_that_was_never_saved(): void
    {
        $fire = $this->fire();
        $fire[0]->forceFill(['story_id' => (string) Str::uuid7(), 'story_key' => 'auto:'.$fire[0]->id])->save();

        $this->artisan('stories:group')->expectsOutputToContain('Created 0 Stories')->assertSuccessful();
        $this->travel(10)->minutes();
        $this->artisan('stories:group')->expectsOutputToContain('Created 1 Stories, 3 articles added')->assertSuccessful();
        $this->assertSame(Story::sole()->id, $fire[0]->fresh()->story_id);
    }

    public function test_an_event_lost_by_redis_is_sent_again_on_the_next_run(): void
    {
        $this->fire();
        $redis = Redis::connection('nosql');
        $sent = fn (): array => array_map(
            fn (array $fields): int => json_decode($fields['event'], true)['aggregate_version'],
            array_values($redis->xrange(StoryPipeline::STREAM, '-', '+')),
        );

        // A key of the wrong type makes Redis refuse the event.
        $redis->del(StoryPipeline::STREAM);
        $redis->set(StoryPipeline::STREAM, 'broken');
        $this->artisan('stories:group')->expectsOutputToContain('1 Stories failed')->assertFailed();
        $this->assertSame(1, Story::sole()->version);

        $redis->del(StoryPipeline::STREAM);
        $this->artisan('stories:group')->expectsOutputToContain('2 articles added')->assertSuccessful();
        $this->assertSame([1, 2, 3], $sent());
        $this->assertSame(3, Story::sole()->version);

        // Nothing new to group, but the Story is still pending: its latest event goes out again.
        $this->artisan('stories:group')->assertSuccessful();
        $this->assertSame([1, 2, 3, 3], $sent());
        $redis->del(StoryPipeline::STREAM);
    }

    public function test_home_shows_when_each_newspaper_published(): void
    {
        $this->fire();
        $this->artisan('stories:group')->assertSuccessful();
        $story = Story::sole();
        $story->forceFill(['processing' => ['timeline' => ['state' => 'ready', 'projected_version' => $story->version]]])->save();
        $this->mock(StoryTimeline::class)->shouldReceive('events')->andReturn(array_map(fn (string $id): array => [
            'story_id' => $story->id, 'event_id' => (string) Str::uuid7(), 'aggregate_version' => 1,
            'type' => 'story.article_added.v1', 'occurred_at' => now()->toIso8601String(), 'article_id' => $id,
        ], $story->article_ids));
        Cache::flush();

        // It is 12:00; the articles are 6, 5 and 4 hours old.
        $this->assertSame(['06:00', '07:00', '08:00'], array_column(app(HomeEdition::class)->storyLens()['items'], 'time'));
    }
}
