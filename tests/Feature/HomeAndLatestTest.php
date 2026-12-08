<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Models\Story;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HomeAndLatestTest extends TestCase
{
    public function test_home_has_no_infinite_scroll_links_to_latest_and_omits_reading_time(): void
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
        Article::create([
            'source_id' => $source->id,
            'category_id' => $category->id,
            'title' => 'Bản tin buổi sáng',
            'slug' => 'ban-tin-buoi-sang',
            'description' => 'Tóm tắt tin buổi sáng.',
            'image_url' => 'https://vnexpress.net/morning.jpg',
            'original_url' => 'https://vnexpress.net/morning',
            'published_at' => now(),
        ]);
        Cache::forget('home:v2:shared');
        Cache::forget('home:v3:storylens');
        Cache::forget('home:v2:catalog');

        $this->get('/')
            ->assertOk()
            ->assertDontSee('infinite-scroll-anchor')
            ->assertSee(route('latest', absolute: false))
            ->assertDontSee('phút đọc');
    }

    public function test_storylens_band_hides_for_single_publisher_or_error_and_renders_for_multiple_publishers(): void
    {
        $category = Category::create(['name' => 'Kinh tế', 'slug' => 'kinh-te']);
        $vnExpress = Source::create([
            'name' => 'VnExpress – Kinh tế',
            'url' => 'https://vnexpress.net',
            'feed_url' => 'https://vnexpress.net/rss',
            'category_id' => $category->id,
            'is_active' => true,
            'prestige' => 5,
        ]);
        $tuoiTre = Source::create([
            'name' => 'Tuổi Trẻ – Kinh tế',
            'url' => 'https://tuoitre.vn',
            'feed_url' => 'https://tuoitre.vn/rss',
            'category_id' => $category->id,
            'is_active' => true,
            'prestige' => 5,
        ]);

        $first = Article::forceCreate([
            'source_id' => $vnExpress->id,
            'category_id' => $category->id,
            'title' => 'Chính sách thuế mới từ đầu tháng',
            'slug' => 'chinh-sach-thue-moi',
            'description' => 'Diễn biến đầu tiên.',
            'image_url' => 'https://vnexpress.net/tax.jpg',
            'original_url' => 'https://vnexpress.net/tax',
            'published_at' => now()->subMinutes(20),
            'source_snapshot' => ['uuid' => $vnExpress->id, 'name' => $vnExpress->name],
        ]);
        $second = Article::forceCreate([
            'source_id' => $tuoiTre->id,
            'category_id' => $category->id,
            'title' => 'Doanh nghiệp đón nhận quy định thuế',
            'slug' => 'doanh-nghiep-quy-dinh-thue',
            'description' => 'Phản hồi từ thị trường.',
            'image_url' => 'https://tuoitre.vn/tax.jpg',
            'original_url' => 'https://tuoitre.vn/tax',
            'published_at' => now()->subMinutes(5),
            'source_snapshot' => ['uuid' => $tuoiTre->id, 'name' => $tuoiTre->name],
        ]);

        // 1. Single-publisher story is skipped.
        $singleStory = Story::forceCreate([
            'title' => 'Câu chuyện một tờ báo',
            'status' => 'active',
            'article_ids' => [$first->id],
            'source_count' => 1,
            'updated_at' => now()->subMinutes(5),
        ]);
        Cache::forget('home:v2:shared');
        Cache::forget('home:v3:storylens');
        Cache::forget('home:v2:catalog');

        $this->get('/')
            ->assertOk()
            ->assertViewHas('storyLens', null)
            ->assertDontSee('Câu chuyện một tờ báo');

        // 2. A StoryLens read failure never breaks /.
        $brokenArticle = Article::forceCreate([
            'source_id' => 'inactive-source',
            'category_id' => $category->id,
            'title' => 'Bài lỗi thời gian',
            'slug' => 'bai-loi-thoi-gian',
            'original_url' => 'https://example.test/broken',
            'published_at' => null,
        ]);
        Story::forceCreate([
            'title' => 'Câu chuyện bị lỗi đọc',
            'status' => 'active',
            'article_ids' => [$brokenArticle->id],
            'source_count' => 2,
            'updated_at' => now()->addMinute(),
        ]);
        Cache::forget('home:v2:shared');
        Cache::forget('home:v3:storylens');

        $this->get('/')
            ->assertOk()
            ->assertViewHas('storyLens', null)
            ->assertDontSee('Câu chuyện bị lỗi đọc');

        // 3. Multi-publisher story renders and links to real article pages.
        $singleStory->delete();
        $multiStory = Story::forceCreate([
            'title' => 'Chính sách thuế nhìn từ nhiều tờ báo',
            'status' => 'active',
            'article_ids' => [$first->id, $second->id],
            'source_count' => 2,
            'updated_at' => now()->addMinutes(2),
        ]);
        Cache::forget('home:v2:shared');
        Cache::forget('home:v3:storylens');

        $this->get('/')
            ->assertOk()
            ->assertViewHas('storyLens', fn ($sl) => is_array($sl)
                && $sl['id'] === $multiStory->id
                && count($sl['publishers']) === 2
                && count($sl['items']) === 2)
            ->assertSee('Chính sách thuế nhìn từ nhiều tờ báo')
            ->assertSee(route('articles.show', $first->slug, false))
            ->assertSee(route('articles.show', $second->slug, false));
    }

    public function test_pro_cta_shows_for_guests_and_is_hidden_for_pro_users(): void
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
            'title' => 'Tin quốc tế sáng nay',
            'slug' => 'tin-quoc-te-sang-nay',
            'description' => 'Mô tả ngắn.',
            'image_url' => 'https://thanhnien.vn/world.jpg',
            'original_url' => 'https://thanhnien.vn/world',
            'published_at' => now(),
        ]);
        Cache::forget('home:v2:shared');
        Cache::forget('home:v3:storylens');
        Cache::forget('home:v2:catalog');

        $this->get('/')
            ->assertOk()
            ->assertViewHas('isPro', false)
            ->assertSee('Nâng cấp lên Pro');

        $proUser = User::factory()->create();
        DB::connection('mongodb')->getCollection('subscriptions')->insertOne([
            '_id' => 'sub_test_pro_home',
            'user_id' => (string) $proUser->id,
            'type' => 'pro',
            'status' => 'active',
            'price_id' => config('services.stripe.pro_price_id') ?: 'price_pro',
        ]);

        $this->actingAs($proUser)
            ->get('/')
            ->assertOk()
            ->assertViewHas('isPro', true)
            ->assertDontSee('Nâng cấp lên Pro');
    }

    public function test_latest_renders_infinite_scroll_and_respects_favorite_category_ids(): void
    {
        $tech = Category::create(['name' => 'Công nghệ', 'slug' => 'cong-nghe']);
        $sport = Category::create(['name' => 'Thể thao', 'slug' => 'the-thao']);
        $source = Source::create([
            'name' => 'Dân Trí – Tổng hợp',
            'url' => 'https://dantri.com.vn',
            'feed_url' => 'https://dantri.com.vn/rss',
            'category_id' => $tech->id,
            'is_active' => true,
            'prestige' => 4,
        ]);
        $techArticle = Article::create([
            'source_id' => $source->id,
            'category_id' => $tech->id,
            'title' => 'Tin công nghệ mới',
            'slug' => 'tin-cong-nghe-moi',
            'description' => 'Chi tiết công nghệ.',
            'image_url' => 'https://dantri.com.vn/tech.jpg',
            'original_url' => 'https://dantri.com.vn/tech',
            'published_at' => now(),
        ]);
        $sportArticle = Article::create([
            'source_id' => $source->id,
            'category_id' => $sport->id,
            'title' => 'Tin thể thao cuối tuần',
            'slug' => 'tin-the-thao-cuoi-tuan',
            'description' => 'Chi tiết thể thao.',
            'image_url' => 'https://dantri.com.vn/sport.jpg',
            'original_url' => 'https://dantri.com.vn/sport',
            'published_at' => now()->subMinute(),
        ]);
        Cache::forget('home:v2:shared');
        Cache::forget('home:v3:storylens');
        Cache::forget('home:v2:catalog');

        $this->get('/moi-nhat')
            ->assertOk()
            ->assertSee('id="infinite-scroll-anchor"', false)
            ->assertSee('Tin mới nhất')
            ->assertSee($techArticle->title)
            ->assertSee($sportArticle->title);

        $user = User::factory()->create(['favorite_category_ids' => [$tech->id]]);

        $this->actingAs($user)
            ->get('/moi-nhat')
            ->assertOk()
            ->assertSee('id="infinite-scroll-anchor"', false)
            ->assertSee('Dành cho bạn')
            ->assertSee($techArticle->title)
            ->assertDontSee($sportArticle->title);
    }

    public function test_legal_pages_return_ok_with_expected_copy(): void
    {
        $this->get('/dieu-khoan')
            ->assertOk()
            ->assertSee('Điều khoản sử dụng')
            ->assertSee('Stripe')
            ->assertSee('xóa tài khoản');

        $this->get('/quyen-rieng-tu')
            ->assertOk()
            ->assertSee('Quyền riêng tư')
            ->assertSee('Brevo')
            ->assertSee('Stripe')
            ->assertSee('xóa tài khoản');
    }
}
