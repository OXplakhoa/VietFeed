<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Models\User;
use Tests\TestCase;

// Article page depth: other papers' coverage and the "about this source" box.
class ArticleDepthTest extends TestCase
{
    public function test_article_shows_other_papers_and_lets_a_reader_favour_this_one_without_losing_other_choices(): void
    {
        $category = Category::create(['name' => 'Thời sự', 'slug' => 'thoi-su']);
        $articles = [];
        foreach (['Báo A', 'Báo A', 'Báo B', 'Báo C'] as $i => $paper) {
            $source = Source::firstOrCreate(['name' => "{$paper} – Thời sự"], [
                'url' => 'https://'.$i.'.test', 'feed_url' => 'https://'.$i.'.test/rss', 'category_id' => $category->id, 'is_active' => true,
            ]);
            $articles[] = Article::create([
                'source_id' => $source->id, 'category_id' => $category->id, 'title' => "Bài {$i} của {$paper}", 'slug' => "bai-{$i}",
                'description' => 'Tóm tắt', 'original_url' => "https://{$i}.test/1", 'published_at' => now()->subMinutes($i),
            ]);
        }
        $reader = User::factory()->create(['publisher_prefs' => [['publisher' => 'Báo C', 'level' => 'hidden']]]);

        $page = $this->actingAs($reader)->get('/articles/bai-0')->assertOk()
            ->assertSee('Các báo khác đưa tin')->assertSee('Về nguồn này')
            ->assertSee('Bài 2 của Báo B')->assertDontSee('Bài 3 của Báo C');
        $this->assertNotContains('Báo A', $page->viewData('coverage')->map(fn ($a) => $a->source->publisher)->all());

        $this->from('/articles/bai-0')->put('/profile/publishers', ['merge' => 1, 'publishers' => ['Báo A' => 'primary']])
            ->assertRedirect('/articles/bai-0');
        $this->assertEqualsCanonicalizing(
            [['publisher' => 'Báo C', 'level' => 'hidden'], ['publisher' => 'Báo A', 'level' => 'primary']],
            $reader->fresh()->publisher_prefs,
        );
        $this->get('/articles/bai-0')->assertSee('aria-pressed="true"', false);
    }
}
