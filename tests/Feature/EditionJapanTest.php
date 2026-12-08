<?php

namespace Tests\Feature;

use App\Content\Edition;
use App\Jobs\FetchArticleImage;
use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Services\Rss\FeedIngestionService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class EditionJapanTest extends TestCase
{
    public function test_nhat_ban_cookie_renders_japanese_interface_and_filters_home_articles(): void
    {
        $news = Category::create(['name' => 'Thời sự', 'slug' => 'thoi-su']);
        $world = Category::create(['name' => 'Thế giới', 'slug' => 'the-gioi']);

        $vnSource = Source::create([
            'name' => 'VnExpress – Thời sự',
            'url' => 'https://vnexpress.net',
            'feed_url' => 'https://vnexpress.net/rss/thoi-su.rss',
            'category_id' => $news->id,
            'prestige' => 5,
        ]);

        $jpSource = Source::create([
            'name' => 'NHK – Thế giới',
            'url' => 'https://news.web.nhk',
            'feed_url' => 'https://news.web.nhk/n-data/conf/na/rss/cat6.xml',
            'category_id' => $world->id,
            'prestige' => 5,
            'edition' => Edition::NHAT_BAN,
        ]);

        $vnArticle = Article::create([
            'source_id' => $vnSource->id,
            'category_id' => $news->id,
            'title' => 'Tin thời sự buổi sáng',
            'slug' => 'tin-thoi-su-buoi-sang',
            'description' => 'Bản tin sáng trong nước.',
            'image_url' => 'https://vnexpress.net/a.jpg',
            'original_url' => 'https://vnexpress.net/a',
            'published_at' => now()->subMinutes(5),
            'reading_minutes' => 3,
        ]);

        $jpArticle = Article::create([
            'source_id' => $jpSource->id,
            'category_id' => $world->id,
            'title' => '世界各国の首脳が会談',
            'slug' => 'bai-viet-jp-1',
            'description' => '国際会議が開かれました。',
            'image_url' => 'https://news.web.nhk/img/world.jpg',
            'original_url' => 'https://news.web.nhk/news/world-1',
            'published_at' => now()->subMinute(),
            'reading_minutes' => 2,
        ]);

        Cache::flush();

        $this->withCookie(Edition::COOKIE, Edition::NHAT_BAN)
            ->get('/')
            ->assertOk()
            ->assertSee('<html lang="ja"', false)
            ->assertSee('国際')
            ->assertSee('最新ニュース')
            ->assertDontSee('Xem tất cả tin mới nhất')
            ->assertDontSee($vnArticle->title)
            ->assertSee($jpArticle->title);
    }

    public function test_source_of_edition_excludes_quoc_te_and_nhat_ban_from_viet_nam_and_keeps_missing_edition(): void
    {
        $news = Category::create(['name' => 'Thời sự', 'slug' => 'thoi-su']);

        $legacyVn = Source::create([
            'name' => 'VnExpress – Thời sự',
            'url' => 'https://vnexpress.net',
            'feed_url' => 'https://vnexpress.net/rss/thoi-su.rss',
            'category_id' => $news->id,
            'prestige' => 5,
        ]);
        $explicitVn = Source::create([
            'name' => 'Tuổi Trẻ – Thời sự',
            'url' => 'https://tuoitre.vn',
            'feed_url' => 'https://tuoitre.vn/rss/thoi-su.rss',
            'category_id' => $news->id,
            'prestige' => 5,
            'edition' => Edition::VIET_NAM,
        ]);
        $world = Source::create([
            'name' => 'BBC – Thế giới',
            'url' => 'https://www.bbc.com',
            'feed_url' => 'https://feeds.bbci.co.uk/news/world/rss.xml',
            'category_id' => $news->id,
            'prestige' => 5,
            'edition' => Edition::QUOC_TE,
        ]);
        $japan = Source::create([
            'name' => 'NHK – Thời sự',
            'url' => 'https://news.web.nhk',
            'feed_url' => 'https://news.web.nhk/n-data/conf/na/rss/cat1.xml',
            'category_id' => $news->id,
            'prestige' => 5,
            'edition' => Edition::NHAT_BAN,
        ]);

        $vnIds = Source::ofEdition(Edition::VIET_NAM)->pluck('id')->all();
        $this->assertCount(2, $vnIds);
        $this->assertContains($legacyVn->id, $vnIds);
        $this->assertContains($explicitVn->id, $vnIds);
        $this->assertNotContains($world->id, $vnIds);
        $this->assertNotContains($japan->id, $vnIds);

        $this->assertSame([$japan->id], Source::ofEdition(Edition::NHAT_BAN)->pluck('id')->all());
    }

    public function test_rdf_ingestion_parses_dc_date_upgrades_http_links_uses_bai_viet_slug_and_dispatches_image_job(): void
    {
        Queue::fake();

        $category = Category::create(['name' => 'Thời sự', 'slug' => 'thoi-su']);
        $source = Source::create([
            'name' => 'Asahi – Tin chính',
            'url' => 'https://www.asahi.com',
            'feed_url' => 'https://www.asahi.com/rss/asahi/newsheadlines.rdf',
            'category_id' => $category->id,
            'edition' => Edition::NHAT_BAN,
            'prestige' => 5,
        ]);

        $rdf = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<rdf:RDF
  xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#"
  xmlns="http://purl.org/rss/1.0/"
  xmlns:dc="http://purl.org/dc/elements/1.1/">
  <channel rdf:about="https://www.asahi.com/">
    <title>朝日新聞デジタル</title>
    <link>https://www.asahi.com/</link>
  </channel>
  <item rdf:about="http://www.asahi.com/articles/AST001.html?ref=rss">
    <title>東京で新しい経済対策を発表</title>
    <link>http://www.asahi.com/articles/AST001.html?ref=rss</link>
    <description>政府は新たな経済対策をまとめました。</description>
    <dc:date>2026-12-08T09:30:00+09:00</dc:date>
  </item>
  <item rdf:about="http://www.asahi.com/articles/AST002.html?ref=rss">
    <title>新幹線がダイヤ通りに運行再開</title>
    <link>http://www.asahi.com/articles/AST002.html?ref=rss</link>
    <description>点検を終えて運転を再開しました。</description>
    <dc:date>2026-12-08T10:15:00+09:00</dc:date>
  </item>
</rdf:RDF>
XML;

        Http::fake([
            'https://www.asahi.com/rss/asahi/newsheadlines.rdf' => Http::response($rdf, 200),
        ]);

        $result = app(FeedIngestionService::class)->fetchSource($source);

        $this->assertSame(2, $result->itemsCreated);
        $this->assertSame(2, Article::count());

        $first = Article::where('original_url', 'https://www.asahi.com/articles/AST001.html?ref=rss')->first();
        $second = Article::where('original_url', 'https://www.asahi.com/articles/AST002.html?ref=rss')->first();

        $this->assertNotNull($first);
        $this->assertNotNull($second);
        $this->assertNull(Article::where('original_url', 'http://www.asahi.com/articles/AST001.html?ref=rss')->first());

        $this->assertTrue($first->published_at->equalTo(Carbon::parse('2026-12-08T09:30:00+09:00')));
        $this->assertTrue($second->published_at->equalTo(Carbon::parse('2026-12-08T10:15:00+09:00')));

        $this->assertStringStartsWith('bai-viet-', $first->slug);
        $this->assertStringStartsWith('bai-viet-', $second->slug);

        Queue::assertPushed(FetchArticleImage::class, 2);
        Queue::assertPushed(FetchArticleImage::class, fn (FetchArticleImage $job): bool => $job->articleId === (string) $first->getKey() && $job->queue === 'images');
        Queue::assertPushed(FetchArticleImage::class, fn (FetchArticleImage $job): bool => $job->articleId === (string) $second->getKey());
    }

    public function test_fetch_article_image_sets_og_image_and_ignores_non_allowlisted_host(): void
    {
        $category = Category::create(['name' => 'Thời sự', 'slug' => 'thoi-su']);
        $source = Source::create([
            'name' => 'Asahi – Tin chính',
            'url' => 'https://www.asahi.com',
            'feed_url' => 'https://www.asahi.com/rss/asahi/newsheadlines.rdf',
            'category_id' => $category->id,
            'edition' => Edition::NHAT_BAN,
        ]);

        $allowlisted = Article::create([
            'source_id' => $source->id,
            'category_id' => $category->id,
            'title' => '朝日新聞の記事',
            'slug' => 'bai-viet-asahi-1',
            'original_url' => 'https://www.asahi.com/articles/AST001.html?ref=rss',
            'image_url' => null,
            'published_at' => now(),
        ]);

        $nonAllowlisted = Article::create([
            'source_id' => $source->id,
            'category_id' => $category->id,
            'title' => 'External article',
            'slug' => 'external-article',
            'original_url' => 'https://example.com/news/1',
            'image_url' => null,
            'published_at' => now(),
        ]);

        Http::fake([
            'https://www.asahi.com/articles/AST001.html?ref=rss' => Http::response(
                '<!DOCTYPE html><html><head><meta property="og:image" content="https://www.asahi.com/images/lead.jpg"></head><body></body></html>',
                200
            ),
        ]);

        (new FetchArticleImage((string) $nonAllowlisted->getKey()))->handle();
        Http::assertNothingSent();
        $this->assertNull($nonAllowlisted->fresh()->image_url);

        (new FetchArticleImage((string) $allowlisted->getKey()))->handle();
        $this->assertSame('https://www.asahi.com/images/lead.jpg', $allowlisted->fresh()->image_url);
    }

    public function test_japanese_translation_file_is_valid_json_with_no_empty_values_and_all_english_keys(): void
    {
        $enPath = base_path('lang/en.json');
        $jaPath = base_path('lang/ja.json');

        $this->assertFileExists($enPath);
        $this->assertFileExists($jaPath);

        $en = json_decode((string) file_get_contents($enPath), true, 512, JSON_THROW_ON_ERROR);
        $ja = json_decode((string) file_get_contents($jaPath), true, 512, JSON_THROW_ON_ERROR);

        $this->assertIsArray($en);
        $this->assertIsArray($ja);
        $this->assertNotEmpty($ja);

        foreach ($ja as $key => $value) {
            $this->assertIsString($key);
            $this->assertNotSame('', trim($key), 'Japanese translation file contains an empty key.');
            $this->assertIsString($value);
            $this->assertNotSame('', trim($value), "Empty Japanese translation for key: {$key}");
        }

        $missingKeys = array_diff(array_keys($en), array_keys($ja));
        $this->assertSame([], array_values($missingKeys), 'lang/ja.json is missing keys from lang/en.json: '.implode(', ', $missingKeys));
    }
}
