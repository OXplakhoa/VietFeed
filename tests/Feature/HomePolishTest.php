<?php

namespace Tests\Feature;

use App\Content\Edition;
use App\Content\LeadCompanions;
use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Models\Story;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class HomePolishTest extends TestCase
{
    public function test_lead_companions_returns_story_siblings_newest_first_and_excludes_lead_and_excluded_ids(): void
    {
        $category = Category::create(['name' => 'Thời sự', 'slug' => 'thoi-su']);
        $source = Source::create([
            'name' => 'VnExpress – Thời sự',
            'url' => 'https://vnexpress.net',
            'feed_url' => 'https://vnexpress.net/rss',
            'category_id' => $category->id,
            'is_active' => true,
            'prestige' => 5,
        ]);

        $lead = Article::create([
            'source_id' => $source->id,
            'category_id' => $category->id,
            'title' => 'Bài đinh về sự kiện lớn',
            'slug' => 'bai-dinh-su-kien-lon',
            'description' => 'Diễn biến chính.',
            'image_url' => 'https://vnexpress.net/lead.jpg',
            'original_url' => 'https://vnexpress.net/lead',
            'published_at' => now(),
        ]);
        $older = Article::create([
            'source_id' => $source->id,
            'category_id' => $category->id,
            'title' => 'Tin liên quan cũ hơn',
            'slug' => 'tin-lien-quan-cu-hon',
            'description' => 'Bản tin trước đó.',
            'original_url' => 'https://vnexpress.net/older',
            'published_at' => now()->subHours(3),
        ]);
        $newer = Article::create([
            'source_id' => $source->id,
            'category_id' => $category->id,
            'title' => 'Tin liên quan mới hơn',
            'slug' => 'tin-lien-quan-moi-hon',
            'description' => 'Cập nhật mới.',
            'original_url' => 'https://vnexpress.net/newer',
            'published_at' => now()->subMinutes(20),
        ]);
        $excluded = Article::create([
            'source_id' => $source->id,
            'category_id' => $category->id,
            'title' => 'Tin liên quan bị loại trừ',
            'slug' => 'tin-lien-quan-bi-loai-tru',
            'description' => 'Không hiển thị.',
            'original_url' => 'https://vnexpress.net/excluded',
            'published_at' => now()->subMinutes(10),
        ]);

        Story::forceCreate([
            'title' => 'Sự kiện lớn trong ngày',
            'status' => 'active',
            'article_ids' => [$lead->id, $older->id, $newer->id, $excluded->id],
            'updated_at' => now(),
        ]);

        Cache::forget('home:v2:catalog');

        $companions = app(LeadCompanions::class);
        $items = $companions->for($lead, [$excluded->id]);

        $this->assertSame([$newer->id, $older->id], $items->pluck('id')->all());
        $this->assertSame(LeadCompanions::LABEL_STORY, $companions->lastLabel());
        $items->each(fn (Article $item) => $this->assertTrue($item->relationLoaded('source')));
    }

    public function test_lead_companions_falls_back_to_same_category_within_48h_in_current_edition(): void
    {
        $cat1 = Category::create(['name' => 'Kinh tế', 'slug' => 'kinh-te']);
        $cat2 = Category::create(['name' => 'Công nghệ', 'slug' => 'cong-nghe']);

        $vnSource = Source::create([
            'name' => 'Tuổi Trẻ – Kinh tế',
            'url' => 'https://tuoitre.vn',
            'feed_url' => 'https://tuoitre.vn/rss',
            'category_id' => $cat1->id,
            'is_active' => true,
            'prestige' => 5,
        ]);
        $intlSource = Source::create([
            'name' => 'Reuters – Business',
            'url' => 'https://reuters.com',
            'feed_url' => 'https://reuters.com/rss',
            'category_id' => $cat1->id,
            'edition' => Edition::QUOC_TE,
            'is_active' => true,
            'prestige' => 5,
        ]);

        $lead = Article::create([
            'source_id' => $vnSource->id,
            'category_id' => $cat1->id,
            'title' => 'Bài đinh kinh tế',
            'slug' => 'bai-dinh-kinh-te',
            'description' => 'Tin chủ chốt.',
            'image_url' => 'https://tuoitre.vn/lead.jpg',
            'original_url' => 'https://tuoitre.vn/lead',
            'published_at' => now(),
        ]);
        $recentSameCat = Article::create([
            'source_id' => $vnSource->id,
            'category_id' => $cat1->id,
            'title' => 'Tin cùng chuyên mục gần đây',
            'slug' => 'tin-cung-chuyen-muc-gan-day',
            'description' => 'Trong 48 giờ.',
            'original_url' => 'https://tuoitre.vn/recent',
            'published_at' => now()->subHours(2),
        ]);
        Article::create([
            'source_id' => $vnSource->id,
            'category_id' => $cat1->id,
            'title' => 'Tin cùng chuyên mục quá cũ',
            'slug' => 'tin-cung-chuyen-muc-qua-cu',
            'description' => 'Quá 48 giờ.',
            'original_url' => 'https://tuoitre.vn/stale',
            'published_at' => now()->subHours(72),
        ]);
        Article::create([
            'source_id' => $vnSource->id,
            'category_id' => $cat2->id,
            'title' => 'Tin chuyên mục khác',
            'slug' => 'tin-chuyen-muc-khac',
            'description' => 'Khác chuyên mục.',
            'original_url' => 'https://tuoitre.vn/other-cat',
            'published_at' => now()->subHour(),
        ]);
        Article::create([
            'source_id' => $intlSource->id,
            'category_id' => $cat1->id,
            'title' => 'International same-category story',
            'slug' => 'international-same-category-story',
            'description' => 'Different edition.',
            'original_url' => 'https://reuters.com/intl',
            'published_at' => now()->subHour(),
        ]);
        $excluded = Article::create([
            'source_id' => $vnSource->id,
            'category_id' => $cat1->id,
            'title' => 'Tin cùng chuyên mục bị loại',
            'slug' => 'tin-cung-chuyen-muc-bi-loai',
            'description' => 'Bị loại trừ.',
            'original_url' => 'https://tuoitre.vn/excluded',
            'published_at' => now()->subMinutes(30),
        ]);

        Cache::forget('home:v2:catalog');

        $companions = app(LeadCompanions::class);
        $items = $companions->for($lead, [$excluded->id]);

        $this->assertSame([$recentSameCat->id], $items->pluck('id')->all());
        $this->assertSame(LeadCompanions::LABEL_CATEGORY, $companions->lastLabel());
    }

    public function test_home_renders_compact_bar_theme_toggle_pro_pill_and_ctrl_k_hint(): void
    {
        $category = Category::create(['name' => 'Thế giới', 'slug' => 'the-gioi']);
        $source = Source::create([
            'name' => 'Thanh Niên – Thế giới',
            'url' => 'https://thanhnien.vn',
            'feed_url' => 'https://thanhnien.vn/rss',
            'category_id' => $category->id,
            'is_active' => true,
            'prestige' => 5,
        ]);
        Article::create([
            'source_id' => $source->id,
            'category_id' => $category->id,
            'title' => 'Bản tin trang chủ',
            'slug' => 'ban-tin-trang-chu',
            'description' => 'Mô tả ngắn.',
            'image_url' => 'https://thanhnien.vn/home.jpg',
            'original_url' => 'https://thanhnien.vn/home',
            'published_at' => now(),
        ]);

        Cache::forget('home:v2:shared');
        Cache::forget('home:v3:storylens');
        Cache::forget('home:v2:catalog');

        $response = $this->get('/');
        $response->assertOk()
            ->assertSee('data-theme-toggle', false)
            ->assertSee('aria-keyshortcuts="Control+K Meta+K /"', false)
            ->assertSee('data-search-kbd', false)
            ->assertSee('Ctrl K', false)
            ->assertSee('vf-bar__pro', false);

        $html = $response->getContent();
        $barStart = strpos($html, 'id="vf-bar"');
        $this->assertNotFalse($barStart);
        $barEnd = strpos($html, 'id="vf-search"', $barStart);
        $this->assertNotFalse($barEnd);
        $barHtml = substr($html, $barStart, $barEnd - $barStart);
        $this->assertStringContainsString('data-theme-toggle', $barHtml);
        $this->assertStringContainsString('vf-bar__pro', $barHtml);
    }
}
