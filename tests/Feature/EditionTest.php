<?php

namespace Tests\Feature;

use App\Content\Edition;
use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Models\User;
use App\Services\Rss\FeedIngestionService;
use Database\Seeders\CategorySeeder;
use Database\Seeders\SourceSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class EditionTest extends TestCase
{
    private Article $vn;

    private Article $world;

    private function editions(): void
    {
        $news = Category::create(['name' => 'Thời sự', 'slug' => 'thoi-su']);
        $world = Category::create(['name' => 'Thế giới', 'slug' => 'the-gioi']);

        $vnNews = Source::create(['name' => 'VnExpress – Thời sự', 'url' => 'https://vnexpress.net', 'feed_url' => 'https://vnexpress.net/rss/thoi-su.rss', 'category_id' => $news->id, 'prestige' => 5]);
        $vnWorld = Source::create(['name' => 'VnExpress – Thế giới', 'url' => 'https://vnexpress.net', 'feed_url' => 'https://vnexpress.net/rss/the-gioi.rss', 'category_id' => $world->id, 'prestige' => 5]);
        $bbc = Source::create(['name' => 'BBC – Thế giới', 'url' => 'https://www.bbc.com', 'feed_url' => 'https://feeds.bbci.co.uk/news/world/rss.xml', 'category_id' => $world->id, 'prestige' => 5, 'edition' => Edition::QUOC_TE]);

        Article::create(['source_id' => $vnNews->id, 'category_id' => $news->id, 'title' => 'Tin thời sự trong nước', 'slug' => 'tin-thoi-su', 'image_url' => 'https://vnexpress.net/a.jpg', 'original_url' => 'https://vnexpress.net/a', 'published_at' => now()->subMinutes(5)]);
        $this->vn = Article::create(['source_id' => $vnWorld->id, 'category_id' => $world->id, 'title' => 'Thế giới nhìn từ Hà Nội', 'slug' => 'the-gioi-ha-noi', 'image_url' => 'https://vnexpress.net/b.jpg', 'original_url' => 'https://vnexpress.net/b', 'published_at' => now()->subMinutes(2)]);
        $this->world = Article::create(['source_id' => $bbc->id, 'category_id' => $world->id, 'title' => 'Leaders meet in Geneva', 'slug' => 'leaders-meet-in-geneva', 'description' => 'Talks continue.', 'image_url' => 'https://ichef.bbci.co.uk/c.jpg', 'original_url' => 'https://www.bbc.com/news/c', 'published_at' => now()->subMinute()]);

        Cache::flush();
    }

    public function test_edition_comes_from_the_account_then_the_cookie_then_defaults_to_viet_nam(): void
    {
        $this->editions();

        $this->get('/moi-nhat')->assertOk()
            ->assertSee('aria-pressed="true">Việt Nam</button>', false)
            ->assertSee($this->vn->title)->assertDontSee($this->world->title);

        $this->withCookie(Edition::COOKIE, Edition::QUOC_TE)->get('/moi-nhat')->assertOk()
            ->assertSee($this->world->title)->assertDontSee($this->vn->title);

        // The account's choice wins over a stale cookie from another visit.
        $user = User::factory()->create(['edition' => Edition::VIET_NAM]);
        $this->actingAs($user)->withCookie(Edition::COOKIE, Edition::QUOC_TE)->get('/moi-nhat')->assertOk()
            ->assertSee($this->vn->title)->assertDontSee($this->world->title);
    }

    public function test_switch_saves_cookie_and_account_and_only_redirects_on_site(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('edition.switch'), ['edition' => Edition::QUOC_TE, 'back' => '/moi-nhat?page=3'])
            ->assertRedirect(url('/moi-nhat'))
            ->assertCookie(Edition::COOKIE, Edition::QUOC_TE);
        $this->assertSame(Edition::QUOC_TE, $user->fresh()->edition);

        foreach (['//evil.test/x', 'https://evil.test/', '/\\evil.test'] as $back) {
            $this->post(route('edition.switch'), ['edition' => Edition::VIET_NAM, 'back' => $back])
                ->assertRedirect(route('home'));
        }

        $this->post(route('edition.switch'), ['edition' => 'mars'])->assertSessionHasErrors('edition');
    }

    public function test_pages_show_only_the_current_editions_papers_and_nav_hides_uncovered_sections(): void
    {
        $this->editions();

        $this->get('/')->assertOk()->assertSee($this->vn->title)->assertDontSee($this->world->title)
            ->assertSee(route('categories.show', 'thoi-su'), false);
        $this->get('/categories/the-gioi')->assertOk()->assertSee($this->vn->title)->assertDontSee($this->world->title);

        $world = $this->withCookie(Edition::COOKIE, Edition::QUOC_TE);
        $world->get('/')->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSee('<span class="vf-t">'.$this->world->title.'</span>', false)
            ->assertDontSee($this->vn->title)
            ->assertDontSee(route('categories.show', 'thoi-su'), false);
        $world->get('/categories/the-gioi')->assertOk()->assertSee($this->world->title)->assertDontSee($this->vn->title);
        $world->withCredentials()->getJson('/api/articles?page=1')->assertOk()
            ->assertSee($this->world->title)->assertDontSee($this->vn->title);
    }

    public function test_feed_items_use_large_pictures_and_the_standfirst_as_summary(): void
    {
        Queue::fake();
        $category = Category::create(['name' => 'Thế giới', 'slug' => 'the-gioi']);
        $source = Source::create(['name' => 'The Guardian – Thế giới', 'url' => 'https://www.theguardian.com', 'feed_url' => 'https://www.theguardian.com/world/rss', 'category_id' => $category->id, 'edition' => Edition::QUOC_TE]);
        $date = now()->toRfc2822String();

        Http::fake(['https://www.theguardian.com/world/rss' => Http::response(<<<XML
<?xml version="1.0" encoding="UTF-8"?>
<rss version="2.0" xmlns:media="http://search.yahoo.com/mrss/">
  <channel><title>World</title>
    <item><title>Guardian story</title><link>https://www.theguardian.com/world/1</link><pubDate>{$date}</pubDate>
      <description><![CDATA[<p>Ministers meet in Geneva.</p><p>Talks went late.</p> <a href="https://www.theguardian.com/world/1">Continue reading...</a>]]></description>
      <media:content width="140" url="https://i.guim.co.uk/small.jpg"/>
      <media:content width="460" url="https://i.guim.co.uk/large.jpg"/>
    </item>
    <item><title>BBC style story</title><link>https://www.theguardian.com/world/2</link><pubDate>{$date}</pubDate>
      <media:thumbnail width="240" height="135" url="https://ichef.bbci.co.uk/ace/standard/240/cpsprodpb/x/live/a.jpg"/>
    </item>
  </channel>
</rss>
XML)]);

        app(FeedIngestionService::class)->fetchSource($source);

        $this->assertSame('Ministers meet in Geneva.', Article::where('original_url', 'https://www.theguardian.com/world/1')->value('description'));
        $this->assertSame('https://i.guim.co.uk/large.jpg', Article::where('original_url', 'https://www.theguardian.com/world/1')->value('image_url'));
        $this->assertSame('https://ichef.bbci.co.uk/ace/standard/976/cpsprodpb/x/live/a.jpg', Article::where('original_url', 'https://www.theguardian.com/world/2')->value('image_url'));
    }

    public function test_seeder_adds_the_international_papers_once(): void
    {
        $this->seed([CategorySeeder::class, SourceSeeder::class]);
        $this->seed([SourceSeeder::class]);

        $this->assertSame(14, Source::ofEdition(Edition::QUOC_TE)->count());
        $this->assertSame(26, Source::ofEdition(Edition::VIET_NAM)->count());
    }
}
