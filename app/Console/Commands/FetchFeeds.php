<?php

namespace App\Console\Commands;

use App\Models\Source;
use App\Services\Rss\Exceptions\FeedFetchException;
use App\Services\Rss\FeedIngestionService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

#[Signature('feeds:fetch {--source= : Fetch a single source by ID}')]
#[Description('Fetch RSS feeds from active sources and store new articles')]
class FetchFeeds extends Command
{
    public function __construct(private readonly FeedIngestionService $service)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $sources = Source::query()
            ->where('is_active', true)
            ->when($this->option('source'), fn ($query, $sourceId) => $query->whereKey($sourceId))
            ->with('category')
            ->get();

        if ($sources->isEmpty()) {
            $this->warn('No matching active sources found.');

            return self::SUCCESS;
        }

        $this->info("Fetching {$sources->count()} source(s)...");
        $totalNew = 0;
        $totalUpdated = 0;
        $totalFailed = 0;
        $totalSkipped = 0;
        $backoffHosts = [];
        $hostTimeouts = [];
        $seenHosts = [];
        $sameHostDelayMs = max(0, (int) config('source_health.same_host_delay_ms', 300));

        foreach ($sources as $source) {
            $host = strtolower(rtrim((string) parse_url((string) $source->feed_url, PHP_URL_HOST), '.'));

            if ($host !== '' && isset($backoffHosts[$host])) {
                $totalSkipped++;
                $reason = $backoffHosts[$host];
                $this->line("  <fg=yellow>↷</> {$source->name}: skipped ({$reason})");
                Log::warning("feeds:fetch skipped source [{$source->id}] {$source->name} due to host backoff", [
                    'host' => $host,
                    'reason' => $reason,
                    'feed_url' => $source->feed_url,
                ]);

                continue;
            }

            if ($host !== '' && isset($seenHosts[$host]) && $sameHostDelayMs > 0) {
                usleep($sameHostDelayMs * 1000);
            }
            if ($host !== '') {
                $seenHosts[$host] = true;
            }

            try {
                $result = $this->service->fetchSource($source, 'scheduled_fetch');
                $totalNew += $result->itemsCreated;
                $totalUpdated += $result->itemsUpdated;
                unset($hostTimeouts[$host]);

                $color = $result->status === 'warning' ? 'yellow' : 'green';
                $this->line("  <fg={$color}>✓</> {$source->name}: {$result->itemsCreated} new, {$result->itemsUpdated} updated ({$result->status})");
            } catch (FeedFetchException $e) {
                $totalFailed++;
                $this->recordHostBackoff($host, $e, $backoffHosts, $hostTimeouts);
                $this->line("  <fg=red>✗</> {$source->name}: {$e->getMessage()}");
                Log::error("feeds:fetch failed for source [{$source->id}] {$source->name}", [
                    'error' => $e->getMessage(),
                    'feed_url' => $source->feed_url,
                ]);
            } catch (\Throwable $e) {
                $totalFailed++;
                $this->line("  <fg=red>✗</> {$source->name}: {$e->getMessage()}");
                Log::error("feeds:fetch failed for source [{$source->id}] {$source->name}", [
                    'error' => $e->getMessage(),
                    'feed_url' => $source->feed_url,
                ]);
            }
        }

        $this->newLine();
        $this->info("Done. Total: {$totalNew} new, {$totalUpdated} updated, {$totalFailed} failed, {$totalSkipped} skipped.");

        return self::SUCCESS;
    }

    private function recordHostBackoff(string $host, FeedFetchException $e, array &$backoffHosts, array &$hostTimeouts): void
    {
        if ($host === '') {
            return;
        }

        if ($e->httpStatus === 429) {
            $wait = $e->retryAfterSeconds ? "HTTP 429, Retry-After {$e->retryAfterSeconds}s" : 'HTTP 429';
            $backoffHosts[$host] = "host {$host} rate-limited ({$wait})";

            return;
        }

        if ($e->errorType === 'connection_error' || $e->httpStatus === 504) {
            $hostTimeouts[$host] = ($hostTimeouts[$host] ?? 0) + 1;
            if ($hostTimeouts[$host] >= 2) {
                $backoffHosts[$host] = "host {$host} timed out {$hostTimeouts[$host]}x in this run";
            }
        }
    }
}
