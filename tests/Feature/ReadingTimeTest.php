<?php

namespace Tests\Feature;

use App\Jobs\MeasureReadingTime;
use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Services\Rss\FeedIngestionService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class ReadingTimeTest extends TestCase
{
    public function test_job_stores_reading_minutes_for_vnexpress_page(): void
    {
        $category = Category::create(['name' => 'Thời sự', 'slug' => 'thoi-su']);
        $source = Source::create([
            'name' => 'VnExpress – Thời sự',
            'url' => 'https://vnexpress.net',
            'feed_url' => 'https://vnexpress.net/rss/thoi-su.rss',
            'category_id' => $category->id,
            'is_active' => true,
            'prestige' => 5,
        ]);
        $article = Article::create([
            'source_id' => $source->id,
            'category_id' => $category->id,
            'title' => 'Bài viết mẫu từ VnExpress',
            'slug' => 'bai-viet-mau-123',
            'description' => 'Mô tả ngắn ban đầu.',
            'image_url' => 'https://vnexpress.net/img.jpg',
            'original_url' => 'https://vnexpress.net/bai-viet-mau-123.html',
            'published_at' => now(),
            'reading_minutes' => null,
        ]);

        $body = implode(' ', array_fill(0, 440, 'chính'));
        $html = '<html><body><article class="fck_detail"><p>'.$body.'</p></article></body></html>';

        Http::fake([
            'https://vnexpress.net/bai-viet-mau-123.html' => Http::response($html, 200),
        ]);

        (new MeasureReadingTime((string) $article->getKey()))->handle();

        $fresh = $article->fresh();
        $this->assertSame(2, $fresh->reading_minutes);
        $this->assertSame(2, $fresh->reading_time);
        $this->assertSame('Bài viết mẫu từ VnExpress', $fresh->title);
        $this->assertSame('Mô tả ngắn ban đầu.', $fresh->description);

        Http::assertSent(function (Request $request): bool {
            return $request->url() === 'https://vnexpress.net/bai-viet-mau-123.html'
                && $request->hasHeader('User-Agent', 'VietFeedBot/1.0 (+https://vietfeed.app)')
                && $request->hasHeader('Accept-Language', 'vi');
        });
    }

    public function test_job_stores_nothing_for_missing_body_or_too_short_page(): void
    {
        $category = Category::create(['name' => 'Kinh tế', 'slug' => 'kinh-te']);
        $vnExpress = Source::create([
            'name' => 'VnExpress – Kinh tế',
            'url' => 'https://vnexpress.net',
            'feed_url' => 'https://vnexpress.net/rss/kinh-doanh.rss',
            'category_id' => $category->id,
            'is_active' => true,
            'prestige' => 5,
        ]);
        $tuoiTre = Source::create([
            'name' => 'Tuổi Trẻ – Kinh tế',
            'url' => 'https://tuoitre.vn',
            'feed_url' => 'https://tuoitre.vn/rss/kinh-doanh.rss',
            'category_id' => $category->id,
            'is_active' => true,
            'prestige' => 5,
        ]);

        $missingBodyArticle = Article::create([
            'source_id' => $vnExpress->id,
            'category_id' => $category->id,
            'title' => 'Bài viết thiếu nội dung chính',
            'slug' => 'bai-viet-thieu-noi-dung',
            'original_url' => 'https://vnexpress.net/thieu-noi-dung.html',
            'published_at' => now(),
            'reading_minutes' => null,
        ]);
        $tooShortArticle = Article::create([
            'source_id' => $tuoiTre->id,
            'category_id' => $category->id,
            'title' => 'Bài viết quá ngắn',
            'slug' => 'bai-viet-qua-ngan',
            'original_url' => 'https://tuoitre.vn/bai-qua-ngan.html',
            'published_at' => now(),
            'reading_minutes' => null,
        ]);

        Http::fake([
            'https://vnexpress.net/thieu-noi-dung.html' => Http::response(
                '<html><body><div class="sidebar"><p>quảng cáo</p></div></body></html>',
                200
            ),
            'https://tuoitre.vn/bai-qua-ngan.html' => Http::response(
                '<html><body><div class="detail-content"><p>một đoạn ngắn hai mươi chữ ở đây thôi</p></div></body></html>',
                200
            ),
        ]);

        (new MeasureReadingTime((string) $missingBodyArticle->getKey()))->handle();
        (new MeasureReadingTime((string) $tooShortArticle->getKey()))->handle();

        $this->assertNull($missingBodyArticle->fresh()->reading_minutes);
        $this->assertNull($missingBodyArticle->fresh()->reading_time);
        $this->assertNull($tooShortArticle->fresh()->reading_minutes);
        $this->assertNull($tooShortArticle->fresh()->reading_time);
    }

    public function test_job_never_fetches_non_allowlisted_host_or_non_https_url(): void
    {
        $category = Category::create(['name' => 'Công nghệ', 'slug' => 'cong-nghe']);
        $source = Source::create([
            'name' => 'VnExpress – Số hóa',
            'url' => 'https://vnexpress.net',
            'feed_url' => 'https://vnexpress.net/rss/so-hoa.rss',
            'category_id' => $category->id,
            'is_active' => true,
            'prestige' => 5,
        ]);

        $nonAllowlisted = Article::create([
            'source_id' => $source->id,
            'category_id' => $category->id,
            'title' => 'Bài viết ngoài danh sách cho phép',
            'slug' => 'bai-ngoai-danh-sach',
            'original_url' => 'https://example.com/article',
            'published_at' => now(),
            'reading_minutes' => null,
        ]);
        $nonHttps = Article::create([
            'source_id' => $source->id,
            'category_id' => $category->id,
            'title' => 'Bài viết không dùng HTTPS',
            'slug' => 'bai-khong-https',
            'original_url' => 'http://vnexpress.net/article',
            'published_at' => now(),
            'reading_minutes' => null,
        ]);

        Http::fake();

        (new MeasureReadingTime((string) $nonAllowlisted->getKey()))->handle();
        (new MeasureReadingTime((string) $nonHttps->getKey()))->handle();

        Http::assertNothingSent();
        $this->assertNull($nonAllowlisted->fresh()->reading_minutes);
        $this->assertNull($nonHttps->fresh()->reading_minutes);
    }

    public function test_feed_ingestion_dispatches_reading_time_only_for_new_articles(): void
    {
        Queue::fake();

        $category = Category::create(['name' => 'Thời sự', 'slug' => 'thoi-su']);
        $source = Source::create([
            'name' => 'VnExpress – Thời sự',
            'url' => 'https://vnexpress.net',
            'feed_url' => 'https://vnexpress.net/rss/thoi-su.rss',
            'category_id' => $category->id,
            'is_active' => true,
            'prestige' => 5,
        ]);

        $rss = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0">
    <channel>
        <title>VnExpress Thời sự</title>
        <link>https://vnexpress.net</link>
        <description>Tin thời sự</description>
        <item>
            <title>Tin mới nhất trong ngày</title>
            <link>https://vnexpress.net/tin-moi-1.html</link>
            <description>Tóm tắt tin mới nhất trong ngày.</description>
            <pubDate>{$this->rssPubDate()}</pubDate>
        </item>
    </channel>
</rss>
XML;

        Http::fake([
            'https://vnexpress.net/rss/thoi-su.rss' => Http::response($rss, 200),
        ]);

        $service = app(FeedIngestionService::class);
        $firstRun = $service->fetchSource($source);

        $article = Article::first();
        $this->assertNotNull($article);
        $this->assertSame(1, $firstRun->itemsCreated);

        Queue::assertPushed(MeasureReadingTime::class, 1);
        Queue::assertPushed(
            MeasureReadingTime::class,
            fn (MeasureReadingTime $job): bool => $job->articleId === (string) $article->getKey()
        );

        $secondRun = $service->fetchSource($source);

        $this->assertSame(0, $secondRun->itemsCreated);
        Queue::assertPushed(MeasureReadingTime::class, 1);
    }

    public function test_article_card_shows_reading_time_only_when_known(): void
    {
        $category = Category::create(['name' => 'Đời sống', 'slug' => 'doi-song']);
        $source = Source::create([
            'name' => 'VnExpress – Đời sống',
            'url' => 'https://vnexpress.net',
            'feed_url' => 'https://vnexpress.net/rss/doi-song.rss',
            'category_id' => $category->id,
            'is_active' => true,
            'prestige' => 5,
        ]);

        $unknownArticle = Article::create([
            'source_id' => $source->id,
            'category_id' => $category->id,
            'title' => 'Bài viết chưa đo thời lượng đọc',
            'slug' => 'bai-chua-do-thoi-luong',
            'image_url' => 'https://vnexpress.net/unknown.jpg',
            'original_url' => 'https://vnexpress.net/unknown.html',
            'published_at' => now(),
            'reading_minutes' => null,
        ]);
        $knownArticle = Article::create([
            'source_id' => $source->id,
            'category_id' => $category->id,
            'title' => 'Bài viết đã có thời lượng đọc',
            'slug' => 'bai-da-co-thoi-luong',
            'image_url' => 'https://vnexpress.net/known.jpg',
            'original_url' => 'https://vnexpress.net/known.html',
            'published_at' => now(),
            'reading_minutes' => 4,
        ]);

        $unknownHtml = Blade::render('<x-article-card :article="$article" />', ['article' => $unknownArticle]);
        $knownHtml = Blade::render('<x-article-card :article="$article" />', ['article' => $knownArticle]);

        $this->assertStringNotContainsString('phút đọc', $unknownHtml);
        $this->assertStringContainsString("4\u{00A0}phút đọc", $knownHtml);
    }

    private function rssPubDate(): string
    {
        return now()->toRssString();
    }
}
