<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * DESIGN.md › Copy: reader-facing pages never show demo/test notices or plumbing.
 */
class NoInternalCopyTest extends TestCase
{
    public function test_public_pages_show_no_demo_or_test_notices(): void
    {
        foreach (['/', '/moi-nhat', '/dieu-khoan', '/quyen-rieng-tu', '/login', '/pricing'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            foreach (['4242', 'sandbox', 'Bản demo', 'thử nghiệm', 'nguồn RSS'] as $needle) {
                $this->assertStringNotContainsStringIgnoringCase($needle, $html, "{$url} shows \"{$needle}\"");
            }
        }
    }

    public function test_home_and_latest_omit_reading_time_when_unknown(): void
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
            'title' => 'Bài viết kiểm tra hiển thị',
            'slug' => 'bai-viet-kiem-tra-hien-thi',
            'description' => 'Mô tả ngắn cho bài viết.',
            'image_url' => 'https://vnexpress.net/img.jpg',
            'original_url' => 'https://vnexpress.net/bai-viet',
            'published_at' => now(),
            'reading_minutes' => null,
        ]);
        Cache::forget('home:v2:shared');
        Cache::forget('home:v2:catalog');

        foreach (['/', '/moi-nhat'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringNotContainsStringIgnoringCase('phút đọc', $html, "{$url} shows \"phút đọc\"");
        }
    }

    public function test_pricing_page_has_no_stripe_or_internal_jargon(): void
    {
        $forbidden = ['Stripe', 'STRIPE_PRO_PRICE_ID', '.env', 'quota', 'Reading Pass'];

        config()->set('services.stripe.pro_price_id', 'price_test_pro');
        $guestConfigured = $this->get('/pricing')->assertOk()->getContent();

        config()->set('services.stripe.pro_price_id', null);
        $guestEmpty = $this->get('/pricing')->assertOk()->getContent();

        $user = User::factory()->create();
        config()->set('services.stripe.pro_price_id', 'price_test_pro');
        $verifiedConfigured = $this->actingAs($user)->get('/pricing')->assertOk()->getContent();

        config()->set('services.stripe.pro_price_id', null);
        $verifiedEmpty = $this->actingAs($user)->get('/pricing')->assertOk()->getContent();

        foreach ([
            'guest (configured)' => $guestConfigured,
            'guest (empty)' => $guestEmpty,
            'verified (configured)' => $verifiedConfigured,
            'verified (empty)' => $verifiedEmpty,
        ] as $context => $html) {
            $visibleHtml = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $html) ?? $html;

            foreach ($forbidden as $needle) {
                $this->assertStringNotContainsStringIgnoringCase($needle, $visibleHtml, "/pricing ({$context}) shows \"{$needle}\"");
            }
        }
    }

    public function test_error_pages_carry_theme_script_and_light_tokens(): void
    {
        foreach ([403, 404, 419, 429, 500, 503] as $code) {
            $html = view("errors.{$code}")->render();

            $this->assertStringContainsString("localStorage.getItem('vf-theme')", $html, "errors.{$code} is missing theme script");
            $this->assertStringContainsString('[data-theme="light"]', $html, "errors.{$code} is missing light theme tokens");
        }
    }
}
