<?php

namespace App\Jobs;

use App\Models\Source;
use App\Services\Rss\Exceptions\FeedFetchException;
use App\Services\Rss\FeedIngestionService;
use App\SourceHistory\SourceFetchAttempt;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class FetchSourceFeedJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public SourceFetchAttempt $attempt;

    public function __construct(public string $sourceId)
    {
        $this->attempt = SourceFetchAttempt::begin($sourceId, 'manual_retry', now());
    }

    public function backoff(): array
    {
        return config('source_health.backoff', [5, 30, 120, 600, 1800]);
    }

    public function handle(FeedIngestionService $service): void
    {
        $source = Source::findOrFail($this->sourceId);

        try {
            $service->fetchSource($source, 'manual_retry', $this->attempt, $this->attempts());
        } catch (FeedFetchException $e) {
            if ($e->retryable) {
                if ($e->retryAfterSeconds !== null && $this->attempts() < $this->tries) {
                    $this->release(max(1, min($e->retryAfterSeconds, 3600)));

                    return;
                }
                throw $e;
            }
        }
    }
}
