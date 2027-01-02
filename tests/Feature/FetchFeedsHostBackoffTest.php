<?php

namespace Tests\Feature;

use App\Jobs\FetchArticleImage;
use App\Jobs\FetchSourceFeedJob;
use App\Jobs\MeasureReadingTime;
use App\Models\Article;
use App\Models\Category;
use App\Models\Source;
use App\Services\Rss\Exceptions\FeedFetchException;
use App\Services\Rss\FeedIngestionService;
use Illuminate\Console\Scheduling\Schedule;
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
        $history = $this->bootSourceHistory();
        Queue::fake([MeasureReadingTime::class, FetchArticleImage::class]);
        config(['source_health.same_host_delay_ms' => 0]);
        $category = Category::create(['name' => 'Thời sự', 'slug' => 'thoi-su']);

        $first = Source::create([
            'name' => 'VnExpress 1', 'url' => 'https://vnexpress.net',
            'feed_url' => 'https://vnexpress.net/rss/thoi-su.rss', 'category_id' => $category->id, 'is_active' => true,
        ]);
        $skipped = Source::create([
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

        // Failed source updates health; skipped source keeps prior health & emits no history.
        $this->assertSame('failed', $first->fresh()->last_fetch_outcome);
        $this->assertSame(1, $first->fresh()->consecutive_failures);
        $skippedFresh = $skipped->fresh();
        $this->assertNull($skippedFresh->last_fetch_outcome);
        $this->assertNull($skippedFresh->last_fetched_at);
        $this->assertNull($skippedFresh->last_failed_fetch_at);
        $this->assertSame(0, $skippedFresh->consecutive_failures);

        $history->consume('test', 20);
        $this->assertCount(1, $history->forSource($first->id, 5));
        $this->assertCount(0, $history->forSource($skipped->id, 5));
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

    public function test_feeds_fetch_backs_off_same_host_after_two_http_504_and_never_retries_cookie_on_5xx(): void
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

        Http::preventStrayRequests();
        Http::fake([
            'https://vnexpress.net/rss/thoi-su.rss' => Http::response('<script>document.cookie="x=1";</script>Gateway Timeout', 504),
            'https://vnexpress.net/rss/the-gioi.rss' => Http::response('Gateway Timeout', 504),
            'https://vnexpress.net/rss/kinh-doanh.rss' => Http::response('OK', 200),
        ]);

        $this->artisan('feeds:fetch')
            ->expectsOutputToContain('skipped (host vnexpress.net timed out 2x in this run)')
            ->expectsOutputToContain('2 failed, 1 skipped')
            ->assertSuccessful();

        Http::assertSentCount(2);
        Http::assertNotSent(fn ($request) => $request->url() === 'https://vnexpress.net/rss/kinh-doanh.rss');
    }

    public function test_fetch_source_feed_job_parses_http_date_retry_after_and_clamps_past_date(): void
    {
        $this->bootSourceHistory();
        $this->travelTo(now()->utc()->startOfSecond());
        $category = Category::create(['name' => 'Thời sự', 'slug' => 'thoi-su']);
        $source = Source::create([
            'name' => 'VnExpress 1', 'url' => 'https://vnexpress.net',
            'feed_url' => 'https://vnexpress.net/rss/thoi-su.rss', 'category_id' => $category->id, 'is_active' => true,
        ]);

        $futureDate = now()->addSeconds(90)->toRfc7231String();
        $pastDate = now()->subMinutes(5)->toRfc7231String();

        Http::preventStrayRequests();
        Http::fake([
            'https://vnexpress.net/rss/thoi-su.rss' => Http::sequence()
                ->push('Too Many Requests', 429, ['Retry-After' => $futureDate])
                ->push('Too Many Requests', 429, ['Retry-After' => $pastDate]),
        ]);

        $queueJob1 = Mockery::mock(QueueJob::class);
        $queueJob1->shouldReceive('attempts')->andReturn(1);
        $queueJob1->shouldReceive('release')->once()->with(90);

        $job1 = new FetchSourceFeedJob($source->id);
        $job1->setJob($queueJob1);
        $job1->handle(app(FeedIngestionService::class));
        $this->assertSame('HTTP 429 (Retry-After: 90s)', $source->fresh()->last_error_message);

        $queueJob2 = Mockery::mock(QueueJob::class);
        $queueJob2->shouldReceive('attempts')->andReturn(2);
        $queueJob2->shouldReceive('release')->once()->with(1);

        $job2 = new FetchSourceFeedJob($source->id);
        $job2->setJob($queueJob2);
        $job2->handle(app(FeedIngestionService::class));
        $this->assertSame('HTTP 429 (Retry-After: 1s)', $source->fresh()->last_error_message);
    }

    public function test_fetch_source_feed_job_ignores_negative_retry_after_and_stops_releasing_at_max_tries(): void
    {
        $this->bootSourceHistory();
        $category = Category::create(['name' => 'Thời sự', 'slug' => 'thoi-su']);
        $source = Source::create([
            'name' => 'VnExpress 1', 'url' => 'https://vnexpress.net',
            'feed_url' => 'https://vnexpress.net/rss/thoi-su.rss', 'category_id' => $category->id, 'is_active' => true,
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'https://vnexpress.net/rss/thoi-su.rss' => Http::sequence()
                ->push('Too Many Requests', 429, ['Retry-After' => '-10'])
                ->push('Too Many Requests', 429, ['Retry-After' => '120']),
        ]);

        // Negative Retry-After must be ignored (null) so the exception propagates to Laravel's backoff().
        $queueJob1 = Mockery::mock(QueueJob::class);
        $queueJob1->shouldReceive('attempts')->andReturn(1);
        $queueJob1->shouldNotReceive('release');

        $job1 = new FetchSourceFeedJob($source->id);
        $job1->setJob($queueJob1);
        try {
            $job1->handle(app(FeedIngestionService::class));
            $this->fail('Expected FeedFetchException when Retry-After is negative/invalid.');
        } catch (FeedFetchException $e) {
            $this->assertNull($e->retryAfterSeconds);
            $this->assertSame('HTTP 429', $e->getMessage());
        }

        // Final attempt (attempts === tries) must throw instead of releasing infinitely.
        $queueJobFinal = Mockery::mock(QueueJob::class);
        $queueJobFinal->shouldReceive('attempts')->andReturn(5);
        $queueJobFinal->shouldNotReceive('release');

        $jobFinal = new FetchSourceFeedJob($source->id);
        $jobFinal->setJob($queueJobFinal);
        try {
            $jobFinal->handle(app(FeedIngestionService::class));
            $this->fail('Expected FeedFetchException on final attempt.');
        } catch (FeedFetchException $e) {
            $this->assertSame(120, $e->retryAfterSeconds);
        }
    }

    public function test_feeds_fetch_schedule_prevents_overlapping_and_runs_in_background(): void
    {
        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'feeds:fetch'));

        $this->assertNotNull($event);
        $this->assertTrue($event->withoutOverlapping);
        $this->assertSame(25, $event->expiresAt);
        $this->assertTrue($event->runInBackground);
    }

    public function test_a_feed_cannot_store_a_script_address_a_video_as_photo_or_take_a_date_away(): void
    {
        $this->bootSourceHistory();
        Queue::fake([MeasureReadingTime::class, FetchArticleImage::class]);
        $category = Category::create(['name' => 'Thời sự', 'slug' => 'thoi-su']);
        $source = Source::create([
            'name' => 'Báo', 'url' => 'https://bao.example.com', 'feed_url' => 'https://bao.example.com/rss', 'category_id' => $category->id, 'is_active' => true,
        ]);
        $feed = fn (string $date): string => '<rss version="2.0" xmlns:media="http://search.yahoo.com/mrss/"><channel>'
            .'<item><title>Xấu</title><link>javascript:alert(1)</link></item>'
            .'<item><title>Phim</title><link>https://bao.example.com/phim</link>'.$date
            .'<media:content url="https://bao.example.com/clip.mp4" type="video/mp4" width="1920"/><media:content url="https://bao.example.com/anh.jpg" medium="image" width="600"/></item>'
            .'<item><title>Ảnh</title><link>https://bao.example.com/anh</link><description><![CDATA[<img data-src="https://bao.example.com/cho.gif" src="https://bao.example.com/a.jpg?w=8&amp;q=9">]]></description></item>'
            .'</channel></rss>';
        Http::preventStrayRequests();
        Http::fake(['https://bao.example.com/rss' => Http::sequence()
            ->push($feed('<pubDate>Fri, 01 Jan 2027 08:00:00 +0700</pubDate>'))->push($feed(''))]);

        $service = app(FeedIngestionService::class);
        $this->assertSame(1, $service->fetchSource($source)->invalidItems);
        $service->fetchSource($source);

        $film = Article::where('original_url', 'https://bao.example.com/phim')->sole();
        $this->assertSame('https://bao.example.com/anh.jpg', $film->image_url);
        $this->assertSame('2027-01-01 01:00', $film->published_at->utc()->format('Y-m-d H:i'));
        $this->assertSame('https://bao.example.com/a.jpg?w=8&q=9', Article::where('original_url', 'https://bao.example.com/anh')->sole()->image_url);
        $this->assertSame(2, Article::count());
    }
}
