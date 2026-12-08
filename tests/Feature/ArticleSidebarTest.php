<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Models\Story;
use Tests\TestCase;

class ArticleSidebarTest extends TestCase
{
    public function test_article_page_shows_story_siblings_and_story_link_when_story_has_at_least_two_other_articles(): void
    {
        $category = Category::create([
            'name' => 'Thời sự',
            'slug' => 'thoi-su',
            'is_active' => true,
        ]);

        $source = Source::create([
            'name' => 'VnExpress – Thời sự',
            'url' => 'https://vnexpress.net',
            'feed_url' => 'https://vnexpress.net/rss',
            'category_id' => $category->id,
            'is_active' => true,
            'prestige' => 5,
        ]);

        $a1 = $this->makeArticle($source, $category, 'Bài viết chính trong câu chuyện', 'bai-viet-chinh', 10);
        $a2 = $this->makeArticle($source, $category, 'Diễn biến tiếp theo của sự kiện', 'dien-bien-tiep-theo', 5);
        $a3 = $this->makeArticle($source, $category, 'Góc nhìn chuyên gia về sự kiện', 'goc-nhin-chuyen-gia', 1);

        $story = Story::forceCreate([
            'title' => 'Toàn cảnh sự kiện thời sự tuần này',
            'status' => 'active',
            'article_ids' => [$a1->id, $a2->id, $a3->id],
            'updated_at' => now(),
        ]);

        $this->get(route('articles.show', $a1->slug))
            ->assertOk()
            ->assertSee('Trong câu chuyện này')
            ->assertSee($a2->title)
            ->assertSee($a3->title)
            ->assertSee('Xem toàn bộ câu chuyện')
            ->assertSee(route('stories.show', $story->id, false));
    }

    public function test_article_page_hides_story_section_without_story_or_with_fewer_than_two_siblings(): void
    {
        $category = Category::create([
            'name' => 'Kinh tế',
            'slug' => 'kinh-te',
            'is_active' => true,
        ]);

        $source = Source::create([
            'name' => 'Tuổi Trẻ – Kinh tế',
            'url' => 'https://tuoitre.vn',
            'feed_url' => 'https://tuoitre.vn/rss',
            'category_id' => $category->id,
            'is_active' => true,
            'prestige' => 5,
        ]);

        $a1 = $this->makeArticle($source, $category, 'Bài viết chưa thuộc câu chuyện', 'bai-chua-co-cau-chuyen', 5);
        $a2 = $this->makeArticle($source, $category, 'Bài viết đồng hành duy nhất', 'bai-dong-hanh-duy-nhat', 1);

        $this->get(route('articles.show', $a1->slug))
            ->assertOk()
            ->assertDontSee('Trong câu chuyện này');

        Story::forceCreate([
            'title' => 'Câu chuyện chỉ có hai bài viết',
            'status' => 'active',
            'article_ids' => [$a1->id, $a2->id],
            'updated_at' => now(),
        ]);

        $this->get(route('articles.show', $a1->slug))
            ->assertOk()
            ->assertDontSee('Trong câu chuyện này');
    }

    private function makeArticle(Source $source, Category $category, string $title, string $slug, int $minutesAgo = 0): Article
    {
        return Article::create([
            'source_id' => $source->id,
            'category_id' => $category->id,
            'title' => $title,
            'slug' => $slug,
            'description' => 'Mô tả ngắn cho bài viết kiểm tra thanh bên.',
            'image_url' => "https://example.com/{$slug}.jpg",
            'original_url' => "https://example.com/{$slug}",
            'published_at' => now()->subMinutes($minutesAgo),
        ]);
    }
}
