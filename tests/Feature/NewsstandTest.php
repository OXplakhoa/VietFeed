<?php

namespace Tests\Feature;

use App\Content\Edition;
use App\Models\Article;
use App\Models\ArticleText;
use App\Models\Category;
use App\Models\Source;
use App\Models\StudyClipping;
use App\Models\User;
use App\Study\Newsstand;
use App\Support\StudyText;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class NewsstandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        foreach ([Article::class, ArticleText::class, Source::class, Category::class, StudyClipping::class] as $model) {
            $model::query()->delete();
        }
    }

    public function test_a_guest_sees_the_papers_with_readable_articles_only(): void
    {
        $this->article('NHK – Chính', '桜が開花した', 'https://news.example.jp/a/1');
        $this->article('NHK – Chính', '【動画】桜の様子', 'https://news.example.jp/a/2');
        $this->article('NHK – Chính', '中継', 'https://news.example.jp/live/3');

        $this->get(route('study.index'))->assertOk()
            ->assertSee('data-paper="nhk"', false)
            ->assertSee('https://news.example.jp/a/1')
            ->assertDontSee('桜の様子')
            ->assertDontSee('news.example.jp/live/3');
    }

    public function test_a_clipping_keeps_its_way_back_and_its_marks(): void
    {
        $article = $this->article('Asahi – Chính', '桜が開花した', 'https://news.example.jp/a/1');
        $cut = ['article_id' => (string) $article->id, 'lang' => 'ja', 'text' => ' 桜が😀開花した。 '];
        $this->postJson(route('study.clippings.store'), $cut)->assertUnauthorized();

        $this->actingAs(User::factory()->create(['email_verified_at' => now()]));
        $id = $this->postJson(route('study.clippings.store'), $cut)->assertCreated()->json('id');
        $this->postJson(route('study.clippings.store'), ['text' => str_repeat('あ', 301)] + $cut)->assertUnprocessable();

        // The emoji is two units long in the browser, so the sentence ends at 9.
        $this->patchJson(route('study.clippings.update', $id), ['marks' => [[0, 9, 'mark']]])->assertNoContent();
        $this->patchJson(route('study.clippings.update', $id), ['marks' => [[0, 10, 'mark']]])->assertUnprocessable();
        $this->patchJson(route('study.clippings.update', $id), ['marks' => [[0, 2, 'script']]])->assertUnprocessable();

        $this->assertSame([[0, 9, 'mark']], StudyClipping::findOrFail($id)->marks);
        $this->get(route('study.index'))->assertSee('桜が😀開花した。')->assertSee('朝日新聞')->assertSee('https://news.example.jp/a/1');
    }

    public function test_a_clipping_belongs_to_one_reader(): void
    {
        $owner = User::factory()->create(['email_verified_at' => now()]);
        $clipping = StudyClipping::create(['user_id' => (string) $owner->id, 'lang' => 'en', 'text' => 'A private sentence.']);

        $this->actingAs(User::factory()->create(['email_verified_at' => now()]));
        $this->get(route('study.index'))->assertDontSee('A private sentence.');
        $this->patchJson(route('study.clippings.update', $clipping), ['marks' => []])->assertNotFound();
        $this->deleteJson(route('study.clippings.destroy', $clipping))->assertNotFound();

        $this->actingAs($owner)->deleteJson(route('study.clippings.destroy', $clipping))->assertNoContent();
        $this->assertSame(0, StudyClipping::count());
    }

    public function test_an_emptied_last_page_shows_the_clippings_before_it(): void
    {
        $reader = User::factory()->create(['email_verified_at' => now()]);
        foreach (range(1, 12) as $n) {
            StudyClipping::create(['user_id' => (string) $reader->id, 'lang' => 'en', 'text' => "Sentence $n."]);
        }

        $this->actingAs($reader)->get(route('study.index', ['mau' => 2]))->assertOk()->assertSee('Sentence 12.');
    }

    public function test_furigana_is_not_mixed_into_the_sentence(): void
    {
        $this->assertSame(['米の値段が上がった。'], StudyText::clean('<p><ruby>米<rp>(</rp><rt>こめ</rt><rp>)</rp></ruby>の<ruby>値段<rt>ねだん</ruby>が上がった。</p>'));
    }

    public function test_a_guest_can_read_a_ready_guardian_article(): void
    {
        $article = $this->article('The Guardian – World', 'Global talks resume', 'https://www.theguardian.com/world/1', Edition::QUOC_TE);
        $this->readyText($article, ['First paragraph of the report.', 'Second paragraph of the report.']);

        $this->get(route('study.read', $article->id))
            ->assertOk()
            ->assertViewIs('study.read')
            ->assertViewHas('lang', 'en')
            ->assertViewHas('paper', ['key' => 'the-guardian', 'name' => 'The Guardian', 'lang' => 'en'])
            ->assertSee('First paragraph of the report.')
            ->assertSee('Second paragraph of the report.');
    }

    public function test_the_reader_names_who_wrote_the_text_and_shows_what_was_kept_from_it(): void
    {
        $article = $this->article('Global Voices – Tiếng Nhật', '新しい記事', 'https://jp.globalvoices.org/1/');
        $this->readyText($article, ['最初の段落です。', '<script>alert(1)</script>'])->update([
            'author' => 'Kevin Rennie', 'translator' => 'Moegi Tanaka', 'original_url' => 'https://globalvoices.org/1/',
            'license' => 'CC BY 3.0', 'license_url' => 'https://creativecommons.org/licenses/by/3.0/', 'changed' => true,
        ]);

        foreach ([route('study.read', $article->id), route('articles.show', $article->slug)] as $page) {
            $this->get($page)->assertOk()->assertSee('Kevin Rennie')->assertSee('Moegi Tanaka')
                ->assertSee('href="https://globalvoices.org/1/"', false)->assertSee('href="https://jp.globalvoices.org/1/"', false)
                ->assertSee('href="https://creativecommons.org/licenses/by/3.0/"', false)->assertSee(', đã lược ảnh và định dạng')
                ->assertDontSee('<script>alert(1)</script>', false);
        }

        $this->actingAs(User::factory()->create(['email_verified_at' => now()]));
        $this->postJson(route('study.clippings.store'), ['article_id' => (string) $article->id, 'lang' => 'ja', 'text' => '最初の段落です。'])->assertCreated();
        $this->postJson(route('lookup.words.store'), ['article_id' => (string) $article->id, 'lang' => 'ja', 'headword' => '段落', 'reading' => 'だんらく', 'meaning' => 'đoạn văn'])->assertCreated();
        $kept = fn (): array => [$this->get(route('study.read', $article->id))->viewData('clippings')->count(), $this->get(route('study.read', $article->id))->viewData('words')->count()];
        $this->assertSame([1, 1], $kept());

        $this->actingAs(User::factory()->create(['email_verified_at' => now()]));
        $this->assertSame([0, 0], $kept());
    }

    public function test_a_vietnamese_article_with_ready_text_is_not_readable_publicly(): void
    {
        $article = $this->article('VnExpress – Thời sự', 'Tin trong nước', 'https://vnexpress.net/tin-1', Edition::VIET_NAM);
        $this->readyText($article, ['Nội dung bài viết tiếng Việt.']);

        $this->get(route('study.read', $article->id))->assertNotFound();
    }

    public function test_a_publisher_switched_off_in_config_gives_404_and_is_not_offered(): void
    {
        $article = $this->article('The Guardian – World', 'Ready story', 'https://www.theguardian.com/world/2', Edition::QUOC_TE);
        $this->readyText($article, ['Body text.']);

        $before = collect(app(Newsstand::class)->papers())->firstWhere('key', 'the-guardian');
        $this->assertTrue($before['readable']);
        $this->assertSame(route('study.read', $article->id), $before['articles'][0]['read']);

        config()->set('study.reader_publishers', ['BBC', 'Jiji', 'Global Voices']);

        $this->get(route('study.read', $article->id))->assertNotFound();

        $after = collect(app(Newsstand::class)->papers())->firstWhere('key', 'the-guardian');
        $this->assertFalse($after['readable']);
        $this->assertNull($after['articles'][0]['read']);
    }

    public function test_a_readable_paper_lists_only_ready_articles(): void
    {
        $ready = $this->article('The Guardian – World', 'Ready report', 'https://www.theguardian.com/world/1', Edition::QUOC_TE, now()->subDays(10));
        $this->readyText($ready, ['Full text here.']);

        $failed = $this->article('The Guardian – World', 'Failed report', 'https://www.theguardian.com/world/2', Edition::QUOC_TE);
        ArticleText::create(['_id' => (string) $failed->id, 'status' => ArticleText::STATUS_FAILED, 'paragraphs' => []]);

        $empty = $this->article('The Guardian – World', 'Empty report', 'https://www.theguardian.com/world/3', Edition::QUOC_TE);
        ArticleText::create(['_id' => (string) $empty->id, 'status' => ArticleText::STATUS_READY, 'paragraphs' => []]);

        $this->article('The Guardian – World', 'Unfetched report', 'https://www.theguardian.com/world/4', Edition::QUOC_TE);

        $paper = collect(app(Newsstand::class)->papers())->firstWhere('key', 'the-guardian');

        $this->assertNotNull($paper);
        $this->assertTrue($paper['readable']);
        $this->assertSame([(string) $ready->id], array_column($paper['articles'], 'id'));
        $this->assertSame(route('study.read', $ready->id), $paper['articles'][0]['read']);
    }

    public function test_a_link_out_paper_drops_articles_older_than_five_days(): void
    {
        $fresh = $this->article('NHK – Chính', '新しいニュース', 'https://news.example.jp/a/fresh', Edition::NHAT_BAN, now()->subDay());
        $this->article('NHK – Chính', '古いニュース', 'https://news.example.jp/a/old', Edition::NHAT_BAN, now()->subDays(6));

        $paper = collect(app(Newsstand::class)->papers())->firstWhere('key', 'nhk');

        $this->assertNotNull($paper);
        $this->assertFalse($paper['readable']);
        $this->assertSame([(string) $fresh->id], array_column($paper['articles'], 'id'));
        $this->assertNull($paper['articles'][0]['read']);
    }

    public function test_global_voices_has_one_paper_per_language_and_links_out_when_switched_off(): void
    {
        $english = $this->article('Global Voices – Thế giới', 'Old story', 'https://globalvoices.org/1/', Edition::QUOC_TE, now()->subDays(6));
        $japanese = $this->article('Global Voices – Tiếng Nhật', '新しい記事', 'https://jp.globalvoices.org/1/');
        $this->readyText($english, ['Body text.']);
        $this->readyText($japanese, ['本文です。']);

        $newsstand = app(Newsstand::class);
        $papers = collect($newsstand->papers());
        $this->assertSame(['global-voices-ja' => 'ja', 'global-voices' => 'en'], $papers->pluck('lang', 'key')->all());
        $this->assertSame([true, true], $papers->pluck('readable')->all());
        $this->assertSame('global-voices-ja', $newsstand->readablePaperFor($japanese->source)['key']);
        $this->assertSame('Global Voices', $newsstand->nameOf('Global Voices'));

        config()->set('study.reader_publishers', ['BBC']);

        $this->get(route('study.read', $japanese->id))->assertNotFound();
        $papers = collect($newsstand->papers());
        $this->assertSame(['global-voices-ja'], $papers->pluck('key')->all()); // the English story is past five days
        $this->assertSame([false, null], [$papers[0]['readable'], $papers[0]['articles'][0]['read']]);
    }

    private function article(string $source, string $title, string $url, string $edition = Edition::NHAT_BAN, ?Carbon $publishedAt = null): Article
    {
        $category = Category::firstOrCreate(['slug' => 'the-gioi'], ['name' => 'Thế giới']);
        $source = Source::firstOrCreate(['name' => $source], ['url' => 'https://news.example.jp', 'feed_url' => 'https://news.example.jp/'.md5($source), 'category_id' => $category->id, 'is_active' => true, 'prestige' => 3, 'edition' => $edition]);

        return Article::create(['source_id' => (string) $source->id, 'category_id' => $category->id, 'title' => $title, 'slug' => 'bao-'.md5($url), 'description' => 'x', 'original_url' => $url, 'published_at' => $publishedAt ?? now()->subMinute()]);
    }

    /** @param list<string> $paragraphs */
    private function readyText(Article $article, array $paragraphs): ArticleText
    {
        return ArticleText::create(['_id' => (string) $article->id, 'status' => ArticleText::STATUS_READY, 'paragraphs' => $paragraphs, 'chars' => mb_strlen(implode("\n", $paragraphs), 'UTF-8'), 'fetched_at' => now()]);
    }
}
