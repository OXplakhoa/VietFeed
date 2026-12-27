<?php

namespace Tests\Feature;

use App\Content\Edition;
use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Models\StudyClipping;
use App\Models\User;
use App\Support\StudyText;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class NewsstandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        foreach ([Article::class, Source::class, Category::class, StudyClipping::class] as $model) {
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

    private function article(string $source, string $title, string $url): Article
    {
        $category = Category::firstOrCreate(['slug' => 'the-gioi'], ['name' => 'Thế giới']);
        $source = Source::firstOrCreate(['name' => $source], ['url' => 'https://news.example.jp', 'feed_url' => 'https://news.example.jp/'.md5($source), 'category_id' => $category->id, 'is_active' => true, 'prestige' => 3, 'edition' => Edition::NHAT_BAN]);

        return Article::create(['source_id' => (string) $source->id, 'category_id' => $category->id, 'title' => $title, 'slug' => 'bao-'.md5($url), 'description' => 'x', 'original_url' => $url, 'published_at' => now()->subMinute()]);
    }
}
