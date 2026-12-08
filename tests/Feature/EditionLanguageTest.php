<?php

namespace Tests\Feature;

use App\Content\Edition;
use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class EditionLanguageTest extends TestCase
{
    private Article $vnArticle;

    private Article $worldArticle;

    private function seedEditions(): void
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

        $bbc = Source::create([
            'name' => 'BBC – Thế giới',
            'url' => 'https://www.bbc.com',
            'feed_url' => 'https://feeds.bbci.co.uk/news/world/rss.xml',
            'category_id' => $world->id,
            'prestige' => 5,
            'edition' => Edition::QUOC_TE,
        ]);

        $this->vnArticle = Article::create([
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

        $this->worldArticle = Article::create([
            'source_id' => $bbc->id,
            'category_id' => $world->id,
            'title' => 'Leaders meet in Geneva',
            'slug' => 'leaders-meet-in-geneva',
            'description' => 'Talks continue.',
            'image_url' => 'https://ichef.bbci.co.uk/c.jpg',
            'original_url' => 'https://www.bbc.com/news/c',
            'published_at' => now()->subMinute(),
            'reading_minutes' => 4,
        ]);

        Cache::flush();
    }

    public function test_default_viet_nam_edition_renders_vietnamese_interface(): void
    {
        $this->seedEditions();

        $this->get('/')->assertOk()
            ->assertSee('<html lang="vi">', false)
            ->assertSee('Thời sự')
            ->assertSee('Tin mới nhất')
            ->assertSee('Xem tất cả tin mới nhất')
            ->assertDontSee('View all latest stories');

        $this->get('/categories/thoi-su')->assertOk()
            ->assertSee('1 bài viết')
            ->assertDontSee('1 article');
    }

    public function test_quoc_te_cookie_renders_english_interface(): void
    {
        $this->seedEditions();

        $world = $this->withCookie(Edition::COOKIE, Edition::QUOC_TE);

        $world->get('/')->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSee('World')
            ->assertSee('Latest')
            ->assertSee('View all latest stories')
            ->assertDontSee('Xem tất cả tin mới nhất')
            ->assertDontSee('Thời sự');

        $html = $world->withCredentials()->getJson('/api/articles?page=1')->assertOk()->json('html');
        $this->assertStringContainsString('World', $html);
        $this->assertStringContainsString("4\u{00A0}min read", $html);
        $this->assertStringNotContainsString('Thế giới', $html);
    }

    public function test_signed_in_user_with_quoc_te_edition_gets_english_on_article_page(): void
    {
        $this->seedEditions();

        $user = User::factory()->create(['edition' => Edition::QUOC_TE]);

        $this->actingAs($user)
            ->get(route('articles.show', $this->worldArticle->slug))
            ->assertOk()
            ->assertSee('<html lang="en">', false)
            ->assertSee('Read the full story')
            ->assertSee("4\u{00A0}min read")
            ->assertSee('World')
            ->assertDontSee('Đọc bài đầy đủ');
    }

    public function test_english_translation_file_is_valid_json_with_no_empty_values(): void
    {
        $path = base_path('lang/en.json');
        $this->assertFileExists($path);

        $raw = file_get_contents($path);
        $this->assertIsString($raw);

        $translations = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($translations);
        $this->assertNotEmpty($translations);

        foreach ($translations as $key => $value) {
            $this->assertIsString($key);
            $this->assertNotSame('', trim($key), 'Translation file contains an empty key.');
            $this->assertIsString($value);
            $this->assertNotSame('', trim($value), "Empty English translation for key: {$key}");
        }
    }
}
