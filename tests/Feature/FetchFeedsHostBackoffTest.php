<?php

namespace Tests\Feature;

use App\Jobs\FetchArticleImage;
use App\Jobs\FetchSourceFeedJob;
use App\Jobs\MeasureReadingTime;
use App\Models\Category;
use App\Models\Source;
use App\Services\Rss\FeedIngestionService;
use Illuminate\Contracts\Queue\Job as QueueJob;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Mockery;
use Tests\Concerns\SourceHistoryFixtures;
use Tests\TestCase;

class FetchFeedsHostBackoffTest extends TestCase
{
    use SourceHistoryFixtures;

    public function test_feeds_fetch_backs_off_same_host_on_429_and_keeps_fetching_other_hosts(): void
    {
        $this->bootSourceHistory();
        Queue::fake([MeasureReadingTime::class, FetchArticleImage::class]);
        config(['source_health.same_host_delay_ms' => 0]);
        $category = Category::create(['name' => 'Thời sự', 'slug' => 'thoi-su']);

        Source::create([
            'name' => 'VnExpress 1', 'url' => 'https://vnexpress.net',
            'feed_url' => 'https://vnexpress.net/rss/thoi-su.rss', 'category_id' => $category->id, 'is_active' => true,
        ]);
        Source::create([
            'name' => 'VnExpress 2', 'url' => 'https://vnexpress.net',
            'feed_url' => 'https://vnexpress.net/rss/the-gioi.rss', 'category_id' => $category->id, 'is_active' => true,
        ]);
        Source::create([
            'name' => 'Tuổi Trẻ', 'url' => 'https://tuoitre.vn',
            'feed_url' => 'https://tuoitre.vn/rss/thoi-su.rss', 'category_id' => $category->id, 'is_active' => true,
        ]);

        $rss = '<rss version="2.0"><channel><title>TT</title><item><title>Tin mới</title><link>https://tuoitre.vn/a.htm</link><description>Mô tả</description></item></channel></rss>';

        Http::preventStrayRequests();
        Http::fake([
            'https://vnexpress.net/rss/thoi-su.rss' => Http::response('<script>document.cookie="x=1";</script>Too Many Requests', 429, ['Retry-After' => '120']),
            'https://vnexpress.net/rss/the-gioi.rss' => Http::response($rss, 200),
            'https://tuoitre.vn/rss/thoi-su.rss' => Http::response($rss, 200),
        ]);

        $this->artisan('feeds:fetch')
            ->expectsOutputToContain('HTTP 429 (Retry-After: 120s)')
            ->expectsOutputToContain('skipped (host vnexpress.net rate-limited')
            ->expectsOutputToContain('1 failed, 1 skipped')
            ->assertSuccessful();

        Http::assertSentCount(2);
        Http::assertNotSent(fn ($request) => $request->url() === 'https://vnexpress.net/rss/the-gioi.rss');
    }

    public function test_feeds_fetch_backs_off_same_host_after_two_timeouts_and_keeps_fetching_other_hosts(): void
    {
        $this->bootSourceHistory();
        Queue::fake([MeasureReadingTime::class, FetchArticleImage::class]);
        config(['source_health.same_host_delay_ms' => 0]);
        $category = Category::create(['name' => 'Thời sự', 'slug' => 'thoi-su']);

        Source::create([
            'name' => 'VnExpress 1', 'url' => 'https://vnexpress.net',
            'feed_url' => 'https://vnexpress.net/rss/thoi-su.rss', 'category_id' => $category->id, 'is_active' => true,
        ]);
        Source::create([
            'name' => 'VnExpress 2', 'url' => 'https://vnexpress.net',
            'feed_url' => 'https://vnexpress.net/rss/the-gioi.rss', 'category_id' => $category->id, 'is_active' => true,
        ]);
        Source::create([
            'name' => 'VnExpress 3', 'url' => 'https://vnexpress.net',
            'feed_url' => 'https://vnexpress.net/rss/kinh-doanh.rss', 'category_id' => $category->id, 'is_active' => true,
        ]);
        Source::create([
            'name' => 'Tuổi Trẻ', 'url' => 'https://tuoitre.vn',
            'feed_url' => 'https://tuoitre.vn/rss/thoi-su.rss', 'category_id' => $category->id, 'is_active' => true,
        ]);

        $rss = '<rss version="2.0"><channel><title>TT</title><item><title>Tin mới</title><link>https://tuoitre.vn/b.htm</link><description>Mô tả</description></item></channel></rss>';

        Http::preventStrayRequests();
        Http::fake([
            'https://vnexpress.net/rss/thoi-su.rss' => Http::failedConnection('cURL error 28: Operation timed out'),
            'https://vnexpress.net/rss/the-gioi.rss' => Http::failedConnection('cURL error 28: Operation timed out'),
            'https://vnexpress.net/rss/kinh-doanh.rss' => Http::response($rss, 200),
            'https://tuoitre.vn/rss/thoi-su.rss' => Http::response($rss, 200),
        ]);

        $this->artisan('feeds:fetch')
            ->expectsOutputToContain('skipped (host vnexpress.net timed out 2x in this run)')
            ->expectsOutputToContain('2 failed, 1 skipped')
            ->assertSuccessful();

        Http::assertSentCount(3);
        Http::assertNotSent(fn ($request) => $request->url() === 'https://vnexpress.net/rss/kinh-doanh.rss');
    }

    public function test_fetch_source_feed_job_releases_using_retry_after_capped_at_one_hour(): void
    {
        $this->bootSourceHistory();
        $category = Category::create(['name' => 'Thời sự', 'slug' => 'thoi-su']);
        $source = Source::create([
            'name' => 'VnExpress 1', 'url' => 'https://vnexpress.net',
            'feed_url' => 'https://vnexpress.net/rss/thoi-su.rss', 'category_id' => $category->id, 'is_active' => true,
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'https://vnexpress.net/rss/thoi-su.rss' => Http::response('Too Many Requests', 429, ['Retry-After' => '7200']),
        ]);

        $queueJob = Mockery::mock(QueueJob::class);
        $queueJob->shouldReceive('attempts')->andReturn(1);
        $queueJob->shouldReceive('release')->once()->with(3600);

        $job = new FetchSourceFeedJob($source->id);
        $job->setJob($queueJob);
        $job->handle(app(FeedIngestionService::class));

        $this->assertSame('failed', $source->fresh()->last_fetch_outcome);
        $this->assertSame('HTTP 429 (Retry-After: 7200s)', $source->fresh()->last_error_message);
    }
}
