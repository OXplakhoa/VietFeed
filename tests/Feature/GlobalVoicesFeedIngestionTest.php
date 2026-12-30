<?php

namespace Tests\Feature;

use App\Content\Edition;
use App\Jobs\FetchArticleImage;
use App\Jobs\MeasureReadingTime;
use App\Models\Article;
use App\Models\ArticleText;
use App\Models\Category;
use App\Models\Source;
use App\Services\Rss\FeedIngestionService;
use App\Support\ArticleExtractor;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\SourceHistoryFixtures;
use Tests\TestCase;

class GlobalVoicesFeedIngestionTest extends TestCase
{
    use SourceHistoryFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->bootSourceHistory();
        ArticleText::query()->delete();
    }

    public function test_english_feed_item_stores_clean_plain_text_with_byline_author_license_and_no_image(): void
    {
        Queue::fake([MeasureReadingTime::class, FetchArticleImage::class]);
        Http::preventStrayRequests();

        $category = Category::create(['name' => 'Thế giới', 'slug' => 'the-gioi']);
        $source = Source::create([
            'name' => 'Global Voices – Thế giới',
            'url' => 'https://globalvoices.org',
            'feed_url' => 'https://globalvoices.org/feed/',
            'category_id' => $category->id,
            'is_active' => true,
            'prestige' => 4,
            'edition' => Edition::QUOC_TE,
        ]);

        $filler = implode(' ', array_fill(0, 85, 'reporting'));
        $bodyHtml = <<<HTML
<p><strong>By Abhishek Kumar Dash</strong></p>
<script>alert('xss')</script>
<style>.secret { display: none; }</style>
<div class="wp-caption alignnone">
    <img src="https://globalvoices.org/wp-content/uploads/2026/12/photo.jpg" alt="Photo" />
    <p class="wp-caption-text">Photo by Jane Photographer, CC BY-NC.</p>
</div>
<figure>
    <img src="https://globalvoices.org/wp-content/uploads/2026/12/figure.jpg" />
    <figcaption>Figure caption must be dropped.</figcaption>
</figure>
<iframe src="https://www.youtube.com/embed/abc">Iframe fallback text</iframe>
<div class="wp-block-embed"><p>Embedded social post must be dropped.</p></div>
<p>First body paragraph with <a href="https://example.com">a link</a> and <script>evil()</script>verified {$filler}.</p>
<h3>Background</h3>
<blockquote><p>Quoted text inside a blockquote appears once.</p></blockquote>
<ul>
    <li>First list item</li>
    <li><p>Second list item</p></li>
</ul>
<p class='originally-published'>This article was originally published on Global Voices.</p>
HTML;

        $rss = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0"
     xmlns:content="http://purl.org/rss/1.0/modules/content/"
     xmlns:dc="http://purl.org/dc/elements/1.1/"
     xmlns:media="http://search.yahoo.com/mrss/">
  <channel>
    <title>Global Voices</title>
    <item>
      <title>Community radio connects rural villages</title>
      <link>https://globalvoices.org/2026/12/28/community-radio/</link>
      <dc:creator><![CDATA[Guest Contributor]]></dc:creator>
      <pubDate>Mon, 28 Dec 2026 08:00:00 +0000</pubDate>
      <enclosure url="https://globalvoices.org/enclosure.jpg" type="image/jpeg" />
      <media:content url="https://globalvoices.org/media.jpg" width="800" />
      <description><![CDATA[<img src="https://globalvoices.org/desc.jpg" />Short RSS standfirst.]]></description>
      <content:encoded><![CDATA[{$bodyHtml}]]></content:encoded>
    </item>
  </channel>
</rss>
XML;

        Http::fake([
            'https://globalvoices.org/feed/' => Http::response($rss, 200),
        ]);

        app(FeedIngestionService::class)->fetchSource($source);

        $article = Article::where('original_url', 'https://globalvoices.org/2026/12/28/community-radio/')->firstOrFail();
        $this->assertSame('Global Voices', $source->publisher);
        $this->assertNull($article->image_url);
        $this->assertSame(1, $article->reading_minutes);

        Queue::assertNotPushed(MeasureReadingTime::class);
        Queue::assertNotPushed(FetchArticleImage::class);

        $expectedParagraphs = [
            "First body paragraph with a link and verified {$filler}.",
            'Background',
            'Quoted text inside a blockquote appears once.',
            'First list item',
            'Second list item',
        ];

        $text = ArticleText::find((string) $article->getKey());
        $this->assertNotNull($text);
        $this->assertSame(ArticleText::STATUS_READY, $text->status);
        $this->assertSame('globalvoices.org', $text->host);
        $this->assertSame('Abhishek Kumar Dash', $text->author);
        $this->assertNull($text->translator);
        $this->assertSame('CC BY 3.0', $text->license);
        $this->assertSame('https://creativecommons.org/licenses/by/3.0/', $text->license_url);
        $this->assertTrue($text->changed);
        $this->assertSame($expectedParagraphs, $text->paragraphs);
        $this->assertSame(mb_strlen(implode('', $expectedParagraphs), 'UTF-8'), $text->chars);
    }

    public function test_japanese_feed_item_stores_translator_and_clean_text(): void
    {
        Queue::fake([MeasureReadingTime::class, FetchArticleImage::class]);
        Http::preventStrayRequests();

        $category = Category::create(['name' => 'Thế giới', 'slug' => 'the-gioi']);
        $source = Source::create([
            'name' => 'Global Voices – Tiếng Nhật',
            'url' => 'https://jp.globalvoices.org',
            'feed_url' => 'https://jp.globalvoices.org/feed/',
            'category_id' => $category->id,
            'is_active' => true,
            'prestige' => 4,
            'edition' => Edition::NHAT_BAN,
        ]);

        $jpParagraph = str_repeat('地域の市民メディアが日常の出来事を丁寧に伝え続けている。', 8);
        $bodyHtml = <<<HTML
<div class="wp-caption"><img src="https://jp.globalvoices.org/photo.jpg" /><p class="wp-caption-text">写真のキャプション</p></div>
<p>{$jpParagraph}</p>
<blockquote><p>Local voices matter across borders.</p><p>国境を越えて地域の声が届くことが大切だ。</p></blockquote>
<p class="originally-published">この記事はグローバル・ボイスに掲載されました。</p>
<div class='gv-rss-footer'><strong><div class='text-credits-container'><div class='text-credits-section'><span class='credit-label'>記者 (English)</span> <a href='https://globalvoices.org/author/oiwan/' class='user-link'>Oiwan Lam</a>, <a href='https://globalvoices.org/author/kevin-rennie/' class='user-link'>Kevin Rennie</a></div><div class='text-credits-section'><span class='credit-label'>翻訳 (日本語)</span> <a href='https://jp.globalvoices.org/author/yamada/' class='user-link'>山田花子</a></div></div><span class='source-link'><a href='https://globalvoices.org/2026/12/01/local-media/'>原文を見る (English)</a></span></strong></div>
HTML;

        $rss = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0"
     xmlns:content="http://purl.org/rss/1.0/modules/content/"
     xmlns:dc="http://purl.org/dc/elements/1.1/">
  <channel>
    <title>Global Voices in Japanese</title>
    <item>
      <title>地域の市民メディアの取り組み</title>
      <link>https://jp.globalvoices.org/2026/12/28/local-media/</link>
      <dc:creator><![CDATA[山田花子]]></dc:creator>
      <pubDate>Mon, 28 Dec 2026 09:00:00 +0000</pubDate>
      <description><![CDATA[要約]]></description>
      <content:encoded><![CDATA[{$bodyHtml}]]></content:encoded>
    </item>
  </channel>
</rss>
XML;

        Http::fake([
            'https://jp.globalvoices.org/feed/' => Http::response($rss, 200),
        ]);

        app(FeedIngestionService::class)->fetchSource($source);

        $article = Article::where('original_url', 'https://jp.globalvoices.org/2026/12/28/local-media/')->firstOrFail();
        $this->assertSame('Global Voices', $source->publisher);
        $this->assertNull($article->image_url);
        $this->assertSame(1, $article->reading_minutes);
        Queue::assertNotPushed(MeasureReadingTime::class);

        $text = ArticleText::find((string) $article->getKey());
        $this->assertNotNull($text);
        $this->assertSame(ArticleText::STATUS_READY, $text->status);
        $this->assertSame('jp.globalvoices.org', $text->host);
        $this->assertSame('Oiwan Lam, Kevin Rennie', $text->author);
        $this->assertSame('山田花子', $text->translator);
        $this->assertSame('https://globalvoices.org/2026/12/01/local-media/', $text->original_url);
        $this->assertSame('CC BY 3.0', $text->license);
        $this->assertSame('https://creativecommons.org/licenses/by/3.0/', $text->license_url);
        $this->assertTrue($text->changed);
        $this->assertSame([
            $jpParagraph,
            'Local voices matter across borders.',
            '国境を越えて地域の声が届くことが大切だ。',
        ], $text->paragraphs);
    }

    public function test_updated_feed_item_refreshes_stored_article_text(): void
    {
        Queue::fake([MeasureReadingTime::class, FetchArticleImage::class]);
        Http::preventStrayRequests();

        $category = Category::create(['name' => 'Thế giới', 'slug' => 'the-gioi']);
        $source = Source::create([
            'name' => 'Global Voices – Thế giới',
            'url' => 'https://globalvoices.org',
            'feed_url' => 'https://globalvoices.org/feed/',
            'category_id' => $category->id,
            'is_active' => true,
            'edition' => Edition::QUOC_TE,
        ]);

        $feedFor = static fn (string $creator, string $body): string => <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0"
     xmlns:content="http://purl.org/rss/1.0/modules/content/"
     xmlns:dc="http://purl.org/dc/elements/1.1/">
  <channel>
    <title>Global Voices</title>
    <item>
      <title>Developing story</title>
      <link>https://globalvoices.org/2026/12/28/developing-story/</link>
      <dc:creator><![CDATA[{$creator}]]></dc:creator>
      <description><![CDATA[Summary]]></description>
      <content:encoded><![CDATA[{$body}]]></content:encoded>
    </item>
  </channel>
</rss>
XML;

        Http::fake([
            'https://globalvoices.org/feed/' => Http::sequence()
                ->push($feedFor('Filip Stojanovski', '<p>Initial version of the story.</p>'), 200)
                ->push($feedFor('Filip Stojanovski', '<p>Revised version with correction.</p><p>Second paragraph added later.</p>'), 200),
        ]);

        $service = app(FeedIngestionService::class);
        $service->fetchSource($source);
        $service->fetchSource($source);

        $article = Article::where('original_url', 'https://globalvoices.org/2026/12/28/developing-story/')->firstOrFail();
        $text = ArticleText::find((string) $article->getKey());

        $this->assertNotNull($text);
        $this->assertSame(ArticleText::STATUS_READY, $text->status);
        $this->assertSame('Filip Stojanovski', $text->author);
        $this->assertSame([
            'Revised version with correction.',
            'Second paragraph added later.',
        ], $text->paragraphs);
        Queue::assertNotPushed(MeasureReadingTime::class);
    }

    public function test_the_opening_names_the_writer_and_a_partners_article(): void
    {
        $own = ArticleExtractor::fromFeedHtml('<p>Standfirst.</p><p>This post by Olivia Solis is part of a series.</p><p>Body.</p><p>Written by Guest Contributor</p>');
        $this->assertSame(['Olivia Solis', false], [$own['byline'], $own['republished']]);
        $this->assertNotContains('Written by Guest Contributor', $own['paragraphs']);

        $partner = ArticleExtractor::fromFeedHtml('<p>Standfirst.</p><p>This article, written by Ana Magalhães, was originally published on Agência Pública’s website.</p><p>Body.</p>');
        $this->assertSame(['Ana Magalhães', true], [$partner['byline'], $partner['republished']]);

        $this->assertTrue(ArticleExtractor::fromFeedHtml('<p>要約</p><p>元の記事はネパール・タイムズにて公開された。同記事をコンテンツ共有契約に基づき転載する。</p>')['republished']);
        $this->assertFalse(ArticleExtractor::fromFeedHtml('<p>要約</p><p>地域住民などの話を共有しようというものだ。</p>')['republished']);
    }

    public function test_a_translator_is_never_credited_as_the_writer(): void
    {
        $text = $this->ingestOne('https://globalvoices.org/feed/', <<<'HTML'
<p>Body of a translated post.</p>
<div class="gv-rss-footer"><div class="text-credits-section"><span class="credit-label">Written (Português) by</span> <a class="user-link">Guest Contributor</a></div><div class="text-credits-section"><span class="credit-label">Translated (English) by</span> <a class="user-link">Liam Anderson</a></div><span class="source-link"><a href="https://globalvoices.org.evil.example/post/">View original post</a></span></div>
HTML);

        $this->assertNotNull($text);
        $this->assertSame([null, 'Liam Anderson', null], [$text->author, $text->translator, $text->original_url]);
    }

    public function test_another_feed_cannot_supply_the_licensed_text(): void
    {
        $this->assertNull($this->ingestOne('https://aggregator.example/feed/', '<p>Text the site never published.</p>'));
    }

    public function test_the_text_commands_skip_feed_text_without_spending_their_limit(): void
    {
        Queue::fake();
        $category = Category::create(['name' => 'Thế giới', 'slug' => 'the-gioi']);
        foreach (['https://globalvoices.org/2026/12/28/newest/' => 1, 'https://tuoitre.vn/older.htm' => 2] as $url => $hours) {
            $articles[] = Article::create(['category_id' => $category->id, 'title' => $url, 'slug' => md5($url), 'description' => 'x', 'original_url' => $url, 'published_at' => now()->subHours($hours)]);
        }

        foreach (['articles:fetch-text', 'articles:reading-time'] as $command) {
            Queue::fake();
            $this->artisan($command, ['--limit' => 1])->assertSuccessful();
            Queue::assertPushed(MeasureReadingTime::class, 1);
            Queue::assertPushed(MeasureReadingTime::class, fn (MeasureReadingTime $job): bool => $job->articleId === (string) $articles[1]->getKey());
        }
    }

    private function ingestOne(string $feedUrl, string $body): ?ArticleText
    {
        Queue::fake([MeasureReadingTime::class, FetchArticleImage::class]);
        Http::preventStrayRequests();
        Http::fake([$feedUrl => Http::response('<rss version="2.0" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:dc="http://purl.org/dc/elements/1.1/"><channel><item><title>A post</title><link>https://globalvoices.org/2026/12/28/a-post/</link><dc:creator>Liam Anderson</dc:creator><description>Summary</description><content:encoded><![CDATA['.$body.']]></content:encoded></item></channel></rss>')]);

        $category = Category::create(['name' => 'Thế giới', 'slug' => 'the-gioi']);
        app(FeedIngestionService::class)->fetchSource(Source::create(['name' => 'Feed – Thế giới', 'url' => $feedUrl, 'feed_url' => $feedUrl, 'category_id' => $category->id, 'is_active' => true, 'edition' => Edition::QUOC_TE]));

        return ArticleText::find((string) Article::where('original_url', 'https://globalvoices.org/2026/12/28/a-post/')->firstOrFail()->getKey());
    }

    public function test_measure_reading_time_leaves_feed_text_alone(): void
    {
        Http::preventStrayRequests();
        Http::fake();

        $category = Category::create(['name' => 'Thế giới', 'slug' => 'the-gioi']);
        $source = Source::create([
            'name' => 'Global Voices – Thế giới',
            'url' => 'https://globalvoices.org',
            'feed_url' => 'https://globalvoices.org/feed/',
            'category_id' => $category->id,
            'is_active' => true,
            'edition' => Edition::QUOC_TE,
        ]);
        $article = Article::create([
            'source_id' => $source->id,
            'category_id' => $category->id,
            'title' => 'Preserved Global Voices post',
            'slug' => 'preserved-global-voices-post',
            'description' => 'Summary',
            'original_url' => 'https://globalvoices.org/2026/12/28/preserved-post/',
            'published_at' => now(),
            'reading_minutes' => 2,
        ]);

        $paragraphs = ['First preserved paragraph.', 'Second preserved paragraph.'];
        ArticleText::create([
            '_id' => (string) $article->getKey(),
            'paragraphs' => $paragraphs,
            'status' => ArticleText::STATUS_READY,
            'host' => 'globalvoices.org',
            'chars' => mb_strlen(implode('', $paragraphs), 'UTF-8'),
            'fetched_at' => now(),
            'attempts' => 0,
            'author' => 'Abhishek Kumar Dash',
            'license' => 'CC BY 3.0',
            'license_url' => 'https://creativecommons.org/licenses/by/3.0/',
            'changed' => true,
        ]);

        $job = new MeasureReadingTime((string) $article->getKey());
        $job->handle();
        $job->failed(new \RuntimeException('simulated queue failure'));

        Http::assertNothingSent();

        $fresh = ArticleText::find((string) $article->getKey());
        $this->assertNotNull($fresh);
        $this->assertSame(ArticleText::STATUS_READY, $fresh->status);
        $this->assertSame($paragraphs, $fresh->paragraphs);
        $this->assertSame('Abhishek Kumar Dash', $fresh->author);
        $this->assertSame('CC BY 3.0', $fresh->license);
        $this->assertSame('https://creativecommons.org/licenses/by/3.0/', $fresh->license_url);
        $this->assertTrue($fresh->changed);
    }
}
