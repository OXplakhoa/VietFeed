<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Models\Story;
use App\Support\ShareMeta;
use Tests\TestCase;

class SharePreviewTest extends TestCase
{
    private Category $category;

    private Source $source;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://vietfeed.app']);
        $this->category = Category::create(['name' => 'Thời sự', 'slug' => 'thoi-su', 'is_active' => true]);
        $this->source = $this->source(true);
    }

    public function test_article_shares_its_own_title_photo_and_plain_text_excerpt(): void
    {
        $this->article('bai-chia-se', [
            'title' => 'Giá "vàng" <tăng> & giảm',
            'description' => "<p>Giá vàng&nbsp;tăng\n mạnh</p>, lãi suất &lt;5%/năm<script>x</script>",
            'image_url' => 'https://cdn.example.test/anh.jpg?w=1&h=2',
        ]);

        // A visitor may arrive on another host (tunnel, IP): the canonical address must not follow it.
        $html = $this->get('http://evil.example/articles/bai-chia-se?utm_source=zalo')->assertOk()->getContent();

        $this->assertSame('Giá "vàng" <tăng> & giảm', $this->meta($html, 'og:title'));
        $this->assertStringStartsWith('Giá vàng tăng mạnh, lãi suất <5%/năm', $this->meta($html, 'og:description'));
        $this->assertSame('https://cdn.example.test/anh.jpg?w=1&h=2', $this->meta($html, 'og:image'));
        $this->assertSame('https://vietfeed.app/articles/bai-chia-se', $this->meta($html, 'og:url'));
        $this->assertStringContainsString('<link rel="canonical" href="https://vietfeed.app/articles/bai-chia-se">', $html);
        $this->assertStringNotContainsString('content="noindex"', $html);
        // The share panel hands out the same address, not the one in the address bar.
        $this->assertStringContainsString('data-url="https://vietfeed.app/articles/bai-chia-se"', $html);
        $this->assertStringContainsString('sharer.php?u=https%3A%2F%2Fvietfeed.app%2Farticles%2Fbai-chia-se"', $html);
    }

    public function test_article_without_photo_or_excerpt_falls_back_to_the_vietfeed_card(): void
    {
        $this->article('bai-khong-anh', ['description' => null, 'image_url' => 'javascript:alert(1)']);

        $html = $this->get('/articles/bai-khong-anh')->assertOk()->getContent();

        $this->assertSame('https://vietfeed.app'.ShareMeta::DEFAULT_IMAGE, $this->meta($html, 'og:image'));
        $this->assertSame('Đọc bài từ VnExpress trên VietFeed.', $this->meta($html, 'og:description'));
        $this->assertSame([1200, 630], array_slice(getimagesize(public_path(ShareMeta::DEFAULT_IMAGE)), 0, 2));
    }

    public function test_public_pages_have_a_preview_and_other_pages_stay_out_of_search_results(): void
    {
        $this->article('bai-mot', []);

        foreach (['/', '/moi-nhat', '/articles', '/categories/thoi-su', '/pricing', '/dieu-khoan', '/quyen-rieng-tu'] as $path) {
            $html = $this->get($path)->assertOk()->getContent();
            $this->assertSame('https://vietfeed.app'.$path, $this->meta($html, 'og:url'), $path);
            $this->assertNotSame('', $this->meta($html, 'og:description'), $path);
        }

        $this->get('/search?q=bai')->assertOk()->assertSee('<meta name="robots" content="noindex">', false)
            ->assertDontSee('og:title', false);
    }

    public function test_story_uses_the_newest_photo_of_its_articles(): void
    {
        $old = $this->article('bai-cu', ['image_url' => 'https://cdn.example.test/cu.jpg', 'published_at' => now()->subHours(5)]);
        $new = $this->article('bai-moi', ['image_url' => 'https://cdn.example.test/moi.jpg', 'published_at' => now()->subHour()]);
        $story = $this->story('active', [$old->id, $new->id]);

        $html = $this->get('/stories/'.$story->id)->assertOk()->getContent();

        $this->assertSame('https://cdn.example.test/moi.jpg', $this->meta($html, 'og:image'));
        $this->assertSame('https://vietfeed.app/stories/'.$story->id, $this->meta($html, 'og:url'));
    }

    public function test_sitemap_lists_only_pages_a_visitor_can_open_and_sets_no_cookie(): void
    {
        $visible = $this->article('bai-hien', []);
        $this->article('bai-nguon-tat', ['source_id' => $this->source(false)->id]);
        $active = $this->story('active', [$visible->id]);
        $hidden = $this->story('archived', [$visible->id]);

        $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $this->assertSame([], $response->headers->getCookies());
        $urls = array_map('strval', simplexml_load_string($response->getContent())->xpath('//*[local-name()="loc"]'));

        $this->assertContains('https://vietfeed.app/', $urls);
        $this->assertContains('https://vietfeed.app/categories/thoi-su', $urls);
        $this->assertContains('https://vietfeed.app/articles/bai-hien', $urls);
        $this->assertContains('https://vietfeed.app/stories/'.$active->id, $urls);
        $this->assertNotContains('https://vietfeed.app/articles/bai-nguon-tat', $urls);
        $this->assertNotContains('https://vietfeed.app/stories/'.$hidden->id, $urls);

        $this->get('/robots.txt')->assertOk()->assertSee('Disallow: /admin')
            ->assertSee('Sitemap: https://vietfeed.app/sitemap.xml');
    }

    private function meta(string $html, string $property): string
    {
        $this->assertSame(1, preg_match('/<meta property="'.preg_quote($property, '/').'" content="([^"]*)">/', $html, $match), $property);

        return html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5);
    }

    private function source(bool $active): Source
    {
        return Source::create([
            'name' => 'VnExpress – Thời sự', 'url' => 'https://vnexpress.net',
            'feed_url' => 'https://vnexpress.net/rss/'.($active ? 'a' : 'b'),
            'category_id' => $this->category->id, 'is_active' => $active, 'prestige' => 5,
        ]);
    }

    private function article(string $slug, array $extra): Article
    {
        return Article::create($extra + [
            'source_id' => $this->source->id, 'category_id' => $this->category->id, 'title' => 'Tin '.$slug,
            'slug' => $slug, 'description' => 'Mô tả ngắn', 'original_url' => 'https://vnexpress.net/'.$slug,
            'published_at' => now()->subHours(2),
        ]);
    }

    private function story(string $status, array $articleIds): Story
    {
        return Story::forceCreate(['title' => 'Toàn cảnh sự kiện', 'status' => $status, 'article_ids' => $articleIds, 'updated_at' => now()]);
    }
}
