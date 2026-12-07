<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

// PR 1 (speed): the shared home page parts are cached for a minute, and public reads are rate limited.
class HomeSpeedTest extends TestCase
{
    public function test_home_renders_and_second_hit_uses_the_cache(): void
    {
        $category = Category::create(['name' => 'Kinh doanh', 'slug' => 'kinh-doanh']);
        $source = Source::create([
            'name' => 'Nguồn test', 'url' => 'https://example.com', 'feed_url' => 'https://example.com/rss',
            'category_id' => $category->id, 'is_active' => true, 'prestige' => 1,
        ]);
        Article::create([
            'source_id' => $source->id, 'category_id' => $category->id, 'title' => 'Tin nổi bật hôm nay', 'slug' => 'tin-noi-bat',
            'description' => 'Mô tả', 'image_url' => 'https://example.com/a.jpg',
            'original_url' => 'https://example.com/a', 'published_at' => now(),
        ]);
        Cache::forget('home:v1:shared');
        Cache::forget('home:v1:catalog');

        $log = DB::connection('mongodb');
        $log->enableQueryLog();
        $this->get('/')->assertOk()->assertSee('Tin nổi bật hôm nay');
        $cold = count($log->getQueryLog());
        $this->assertTrue(Cache::has('home:v1:shared'));

        $log->flushQueryLog();
        $this->get('/')->assertOk()->assertSee('Tin nổi bật hôm nay');
        $this->assertLessThan($cold, count($log->getQueryLog()));
    }

    public function test_a_quiet_favourite_category_still_fills_the_hero_cards(): void
    {
        $busy = Category::create(['name' => 'Thời sự', 'slug' => 'thoi-su']);
        $quiet = Category::create(['name' => 'Giáo dục', 'slug' => 'giao-duc']);
        $strong = Source::create(['name' => 'Báo A', 'url' => 'https://a.test', 'feed_url' => 'https://a.test/rss', 'category_id' => $busy->id, 'is_active' => true, 'prestige' => 5]);
        $weak = Source::create(['name' => 'Báo B', 'url' => 'https://b.test', 'feed_url' => 'https://b.test/rss', 'category_id' => $quiet->id, 'is_active' => true, 'prestige' => 1]);
        for ($i = 0; $i < 152; $i++) {
            Article::create(['source_id' => $strong->id, 'category_id' => $busy->id, 'title' => "Tin {$i}", 'slug' => "tin-{$i}",
                'description' => 'x', 'image_url' => 'https://a.test/i.jpg', 'original_url' => "https://a.test/{$i}", 'published_at' => now()]);
        }
        $quietArticle = Article::create(['source_id' => $weak->id, 'category_id' => $quiet->id, 'title' => 'Tin giáo dục', 'slug' => 'tin-giao-duc',
            'description' => 'x', 'image_url' => 'https://b.test/i.jpg', 'original_url' => 'https://b.test/1', 'published_at' => now()->subDays(3)]);
        Cache::forget('home:v1:shared');
        Cache::forget('home:v1:catalog');

        $user = User::factory()->create(['favorite_category_ids' => [$quiet->id]]);

        $this->actingAs($user)->get('/')->assertOk()
            ->assertViewHas('heroArticles', fn ($hero) => $hero->contains(fn ($a) => $a->getKey() === $quietArticle->getKey()));
    }

    public function test_live_search_answers_429_json_after_the_limit(): void
    {
        for ($i = 0; $i < 60; $i++) {
            $this->getJson('/api/live-search?q=a')->assertOk();
        }

        $this->getJson('/api/live-search?q=a')
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonPath('message', 'Bạn thao tác hơi nhanh, thử lại sau ít giây nhé.');
    }
}
