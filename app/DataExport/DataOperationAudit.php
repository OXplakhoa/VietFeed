<?php

namespace App\DataExport;

use App\StoryProcessing\CassandraClient;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Cassandra\Value\Int32;
use Cassandra\Value\Timestamp;
use Cassandra\Value\Uuid;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

final class DataOperationAudit
{
    public const TABLE = 'data_operations_by_day';

    public const RECENT_DAYS = 30;

    public const OP_EXPORT = 'export';

    public const OP_BACKUP_CREATED = 'backup_created';

    public const OP_BACKUP_DOWNLOAD = 'backup_download';

    public const OP_BACKUP_DELETE = 'backup_delete';

    public function __construct(private CassandraClient $client) {}

    public function schema(): void
    {
        $keyspace = $this->client->keyspace();
        $this->client->execute("CREATE KEYSPACE IF NOT EXISTS $keyspace WITH replication = {'class': 'SimpleStrategy', 'replication_factor': 1}");
        $this->client->execute('CREATE TABLE IF NOT EXISTS '.$keyspace.'.'.self::TABLE.' (
            day text,
            occurred_at timestamp,
            event_id uuid,
            actor_id text,
            operation text,
            target text,
            details text,
            PRIMARY KEY ((day), occurred_at, event_id)
        ) WITH CLUSTERING ORDER BY (occurred_at DESC, event_id DESC)');
    }

    /**
     * Append one data operation audit entry directly to Cassandra (never writes to MongoDB).
     *
     * @param  array<string, mixed>  $details
     */
    public function record(string $actorId, string $operation, string $target, array $details = [], ?CarbonInterface $at = null): bool
    {
        $utc = $at ? CarbonImmutable::instance($at)->utc() : CarbonImmutable::now('UTC');
        $eventId = (string) Str::uuid7();
        $encoded = json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

        try {
            $this->insert($utc, $eventId, $actorId, $operation, $target, $encoded);

            return true;
        } catch (Throwable $e) {
            Log::warning('Data operation audit write failed', [
                'operation' => $operation,
                'exception_type' => $e::class,
            ]);

            return false;
        }
    }

    /**
     * Read recent data operation audit entries from the last 30 days.
     * Returns null when Cassandra is unavailable, or [] when no events exist yet.
     *
     * @return list<array<string, mixed>>|null
     */
    public function recent(int $limit = 30): ?array
    {
        $limit = max(1, min(100, $limit));

        try {
            $keyspace = $this->client->keyspace();
            $rows = [];
            $today = CarbonImmutable::now('UTC')->startOfDay();
            for ($offset = 0; $offset < self::RECENT_DAYS && count($rows) < $limit; $offset++) {
                $day = $today->subDays($offset)->format('Y-m-d');
                $remaining = $limit - count($rows);
                $batch = $this->client->rows(
                    'SELECT day, occurred_at, event_id, actor_id, operation, target, details FROM '.$keyspace.'.'.self::TABLE.' WHERE day = ? LIMIT ?',
                    [$day, new Int32($remaining)],
                );
                foreach ($batch as $row) {
                    $row = (array) $row;
                    $row['event_id'] = (string) ($row['event_id'] ?? '');
                    $row['details_decoded'] = json_decode((string) ($row['details'] ?? '{}'), true);
                    if (! is_array($row['details_decoded'])) {
                        $row['details_decoded'] = [];
                    }
                    $rows[] = $row;
                }
            }

            return $rows;
        } catch (Throwable $e) {
            Log::warning('Data operation audit read failed', ['exception_type' => $e::class]);

            return null;
        }
    }

    private function insert(CarbonImmutable $utc, string $eventId, string $actorId, string $operation, string $target, string $details): void
    {
        $keyspace = $this->client->keyspace();
        $this->client->execute(
            'INSERT INTO '.$keyspace.'.'.self::TABLE.' (day, occurred_at, event_id, actor_id, operation, target, details) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [
                $utc->format('Y-m-d'),
                new Timestamp($utc),
                new Uuid($eventId),
                $actorId,
                $operation,
                $target,
                $details,
            ],
        )->asVoidResult();
    }
}
