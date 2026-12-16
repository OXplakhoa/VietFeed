<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\ArticleController as AdminArticleController;
use App\Jobs\SyncArticleSearch;
use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SearchSyncTest extends TestCase
{
    public function test_article_lifecycle_and_bulk_destroy_dispatch_sync_jobs_when_redis_driver_active(): void
    {
        config(['search.driver' => 'redis']);
        Queue::fake();
        Http::fake();

        $cat = Category::create(['name' => 'Thời sự', 'slug' => 'thoi-su']);
        $source = Source::create([
            'name' => 'Nguồn sync', 'url' => 'https://sync.example.com', 'feed_url' => 'https://sync.example.com/rss',
            'category_id' => $cat->id, 'is_active' => true, 'prestige' => 3,
        ]);

        $article = Article::create([
            'source_id' => $source->id, 'category_id' => $cat->id, 'title' => 'Tin mới',
            'slug' => 'tin-moi', 'description' => 'Mô tả', 'original_url' => 'https://sync.example.com/1',
            'published_at' => now(),
        ]);

        Queue::assertPushedOn('search', SyncArticleSearch::class, fn (SyncArticleSearch $job) => $job->articleId === $article->id && $job->action === SyncArticleSearch::ACTION_UPSERT);

        $article->update(['title' => 'Tin đã cập nhật']);
        Queue::assertPushed(SyncArticleSearch::class, 2);

        $second = Article::create([
            'source_id' => $source->id, 'category_id' => $cat->id, 'title' => 'Tin thứ hai',
            'slug' => 'tin-thu-hai', 'description' => 'Mô tả', 'original_url' => 'https://sync.example.com/2',
            'published_at' => now(),
        ]);

        $article->delete();
        Queue::assertPushed(SyncArticleSearch::class, fn (SyncArticleSearch $job) => $job->articleId === $article->id && $job->action === SyncArticleSearch::ACTION_DELETE);

        $admin = User::factory()->create(['role' => 'super_admin']);
        $this->actingAs($admin)->post(route('admin.articles.bulk-destroy'), ['ids' => [$second->id]])->assertRedirect();
        Queue::assertPushed(SyncArticleSearch::class, fn (SyncArticleSearch $job) => $job->articleId === $second->id && $job->action === SyncArticleSearch::ACTION_DELETE);

        Http::assertNothingSent();
    }

    public function test_observer_does_not_dispatch_jobs_when_driver_is_like(): void
    {
        config(['search.driver' => 'like']);
        Queue::fake();

        $cat = Category::create(['name' => 'Kinh tế', 'slug' => 'kinh-te']);
        $source = Source::create([
            'name' => 'Nguồn like', 'url' => 'https://like.example.com', 'feed_url' => 'https://like.example.com/rss',
            'category_id' => $cat->id, 'is_active' => true, 'prestige' => 3,
        ]);

        Article::create([
            'source_id' => $source->id, 'category_id' => $cat->id, 'title' => 'Tin like',
            'slug' => 'tin-like', 'description' => 'Mô tả', 'original_url' => 'https://like.example.com/1',
            'published_at' => now(),
        ]);

        Queue::assertNothingPushed();
        $this->assertTrue(method_exists(AdminArticleController::class, 'bulkDestroy'));
    }
}
