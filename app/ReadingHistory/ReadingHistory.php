<?php

namespace App\ReadingHistory;

use App\Interaction\RedisResult;
use App\StoryProcessing\CassandraClient;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Cassandra\Value\Int32;
use Cassandra\Value\Timestamp;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Throwable;

final class ReadingHistory
{
    public const TABLE = 'reads_by_user_month';

    public const TIMEZONE = 'Asia/Ho_Chi_Minh';

    public const DEDUP_TTL = 1800;

    public const SIGNAL_CACHE_TTL = 600;

    public const MAX_ERASE_MONTHS = 60;

    public const MAX_RECENT_MONTHS = 3;

    public function __construct(private CassandraClient $client) {}

    public function bootstrap(): void
    {
        $keyspace = $this->client->keyspace();
        $this->client->execute("CREATE KEYSPACE IF NOT EXISTS $keyspace WITH replication = {'class': 'SimpleStrategy', 'replication_factor': 1}");
        $this->client->execute("CREATE TABLE IF NOT EXISTS $keyspace.".self::TABLE.' (
            user_id text,
            year_month text,
            read_at timestamp,
            article_id text,
            PRIMARY KEY ((user_id, year_month), read_at, article_id)
        ) WITH CLUSTERING ORDER BY (read_at DESC, article_id ASC)');
    }

    public function record(string $userId, string $articleId, CarbonInterface $at): void
    {
        if ($userId === '' || $articleId === '') {
            return;
        }

        try {
            $utc = CarbonImmutable::instance($at)->utc();
            $keyspace = $this->client->keyspace();
            $this->client->execute(
                "INSERT INTO $keyspace.".self::TABLE.' (user_id, year_month, read_at, article_id) VALUES (?, ?, ?, ?)',
                [$userId, $utc->format('Y-m'), new Timestamp($utc), $articleId],
            )->asVoidResult();
            self::forgetSignalCache($userId);
        } catch (Throwable $e) {
            Log::warning('Reading history record failed', ['exception_type' => $e::class]);
        }
    }

    public function recordOnce(string $userId, string $articleId, CarbonInterface $at): bool
    {
        if ($userId === '' || $articleId === '') {
            return false;
        }

        try {
            $this->guardRedis();
            $acquired = RedisResult::run(
                'reading history dedup',
                fn () => Redis::connection('nosql')->client()->set(
                    "history:seen:{$userId}:{$articleId}",
                    '1',
                    ['NX', 'EX' => self::DEDUP_TTL],
                ),
                is_bool(...),
            );
            if (! $acquired) {
                return false;
            }

            $this->record($userId, $articleId, $at);

            return true;
        } catch (Throwable $e) {
            Log::warning('Reading history dedup failed', ['exception_type' => $e::class]);

            return false;
        }
    }

    /**
     * @return Collection<int, array{article_id: string, read_at: CarbonImmutable}>
     */
    public function recentReads(string $userId, int $limit = 8): Collection
    {
        if ($userId === '' || $limit <= 0) {
            return collect();
        }

        try {
            $keyspace = $this->client->keyspace();
            $fetchLimit = min(200, max($limit * 3, 24));
            $month = CarbonImmutable::now('UTC')->startOfMonth();
            $seen = [];
            $items = [];

            for ($i = 0; $i < self::MAX_RECENT_MONTHS; $i++, $month = $month->subMonth()) {
                $rows = $this->client->rows(
                    "SELECT article_id, read_at FROM $keyspace.".self::TABLE.' WHERE user_id = ? AND year_month = ? LIMIT ?',
                    [$userId, $month->format('Y-m'), new Int32($fetchLimit)],
                );
                foreach ($rows as $row) {
                    $articleId = (string) ($row['article_id'] ?? '');
                    if ($articleId === '' || isset($seen[$articleId]) || ! isset($row['read_at'])) {
                        continue;
                    }
                    $seen[$articleId] = true;
                    $items[] = [
                        'article_id' => $articleId,
                        'read_at' => self::toUtcCarbon($row['read_at']),
                    ];
                    if (count($items) >= $limit) {
                        return collect($items);
                    }
                }
            }

            return collect($items);
        } catch (Throwable $e) {
            Log::warning('Reading history recentReads failed', ['exception_type' => $e::class]);

            return collect();
        }
    }

    /**
     * @return Collection<int, string>
     */
    public function recent(string $userId, int $limit = 8): Collection
    {
        return $this->recentReads($userId, $limit)->pluck('article_id')->values();
    }

    /**
     * @return Collection<int, string>
     */
    public function daysRead(string $userId, int $months = 3): Collection
    {
        if ($userId === '') {
            return collect();
        }

        $months = max(1, min(24, $months));

        try {
            $keyspace = $this->client->keyspace();
            $month = CarbonImmutable::now('UTC')->startOfMonth();
            $days = [];

            for ($i = 0; $i < $months; $i++, $month = $month->subMonth()) {
                $rows = $this->client->rows(
                    "SELECT read_at FROM $keyspace.".self::TABLE.' WHERE user_id = ? AND year_month = ?',
                    [$userId, $month->format('Y-m')],
                );
                foreach ($rows as $row) {
                    if (! isset($row['read_at'])) {
                        continue;
                    }
                    $day = self::toUtcCarbon($row['read_at'])->setTimezone(self::TIMEZONE)->format('Y-m-d');
                    $days[$day] = true;
                }
            }

            $result = array_keys($days);
            rsort($result, SORT_STRING);

            return collect($result);
        } catch (Throwable $e) {
            Log::warning('Reading history daysRead failed', ['exception_type' => $e::class]);

            return collect();
        }
    }

    public static function streakFromDays(Collection $days, ?CarbonInterface $now = null): int
    {
        $daySet = [];
        foreach ($days as $day) {
            if (is_string($day) && $day !== '') {
                $daySet[$day] = true;
            }
        }

        if ($daySet === []) {
            return 0;
        }

        $today = ($now ? CarbonImmutable::instance($now) : CarbonImmutable::now(self::TIMEZONE))
            ->setTimezone(self::TIMEZONE)
            ->startOfDay();
        $yesterday = $today->subDay();

        if (isset($daySet[$today->format('Y-m-d')])) {
            $cursor = $today;
        } elseif (isset($daySet[$yesterday->format('Y-m-d')])) {
            $cursor = $yesterday;
        } else {
            return 0;
        }

        $streak = 0;
        while (isset($daySet[$cursor->format('Y-m-d')])) {
            $streak++;
            $cursor = $cursor->subDay();
        }

        return $streak;
    }

    /**
     * @return Collection<int, array{article_id: string, read_at: CarbonImmutable}>
     */
    public function year(string $userId, int $year): Collection
    {
        if ($userId === '' || $year < 1970 || $year > 9999) {
            return collect();
        }

        try {
            $keyspace = $this->client->keyspace();
            $items = [];

            for ($m = 1; $m <= 12; $m++) {
                $yearMonth = sprintf('%04d-%02d', $year, $m);
                $rows = $this->client->rows(
                    "SELECT article_id, read_at FROM $keyspace.".self::TABLE.' WHERE user_id = ? AND year_month = ?',
                    [$userId, $yearMonth],
                );
                foreach ($rows as $row) {
                    $articleId = (string) ($row['article_id'] ?? '');
                    if ($articleId === '' || ! isset($row['read_at'])) {
                        continue;
                    }
                    $items[] = [
                        'article_id' => $articleId,
                        'read_at' => self::toUtcCarbon($row['read_at']),
                    ];
                }
            }

            return collect($items);
        } catch (Throwable $e) {
            Log::warning('Reading history year failed', ['exception_type' => $e::class]);

            return collect();
        }
    }

    public function erase(string $userId, CarbonInterface $since): void
    {
        if ($userId === '') {
            return;
        }

        try {
            $keyspace = $this->client->keyspace();
            $current = CarbonImmutable::now('UTC')->startOfMonth();
            $floor = CarbonImmutable::instance($since)->utc()->startOfMonth();
            if ($floor->gt($current)) {
                $floor = $current;
            }

            for ($i = 0; $i < self::MAX_ERASE_MONTHS && $current >= $floor; $i++, $current = $current->subMonth()) {
                $this->client->execute(
                    "DELETE FROM $keyspace.".self::TABLE.' WHERE user_id = ? AND year_month = ?',
                    [$userId, $current->format('Y-m')],
                )->asVoidResult();
            }

            self::forgetSignalCache($userId);
        } catch (Throwable $e) {
            Log::warning('Reading history erase failed', ['exception_type' => $e::class]);
        }
    }

    public static function signalCacheKey(string $userId): string
    {
        return "reading-history:v1:signal:{$userId}";
    }

    public static function forgetSignalCache(string $userId): void
    {
        if ($userId === '') {
            return;
        }

        try {
            Cache::forget(self::signalCacheKey($userId));
        } catch (Throwable) {
            // A cache outage must not turn a reading history operation into an error.
        }
    }

    private function guardRedis(): void
    {
        if (app()->runningUnitTests() && Redis::connection('nosql')->client()->getDbNum() !== 15) {
            throw new \RuntimeException('Refusing reading history test outside Redis DB15');
        }
    }

    private static function toUtcCarbon(mixed $value): CarbonImmutable
    {
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value)->utc();
        }

        if (is_int($value)) {
            return CarbonImmutable::createFromTimestampMsUTC($value);
        }

        return CarbonImmutable::parse((string) $value, 'UTC')->utc();
    }
}
