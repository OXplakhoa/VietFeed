<?php

namespace App\Console\Commands;

use App\DataExport\DataOperationAudit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

final class DataAudit extends Command
{
    protected $signature = 'data:audit {action=show : show or schema}';

    protected $description = 'Inspect data export/backup audit history or provision its Cassandra table';

    public function handle(DataOperationAudit $audit): int
    {
        try {
            return match ($this->argument('action')) {
                'show' => $this->show($audit),
                'schema' => $this->schema($audit),
                default => self::INVALID,
            };
        } catch (Throwable $e) {
            Log::warning('Data audit command failed', ['exception_type' => $e::class]);
            $this->error('Data operation audit unavailable.');

            return self::FAILURE;
        }
    }

    private function show(DataOperationAudit $audit): int
    {
        $events = $audit->recent(50);
        if ($events === null) {
            $this->error('Data operation audit unavailable.');

            return self::FAILURE;
        }

        $this->table(['At (UTC)', 'Event', 'Actor', 'Operation', 'Target', 'Details'], array_map(fn (array $event) => [
            (string) ($event['occurred_at'] ?? ''),
            (string) ($event['event_id'] ?? ''),
            (string) ($event['actor_id'] ?? ''),
            (string) ($event['operation'] ?? ''),
            (string) ($event['target'] ?? ''),
            (string) ($event['details'] ?? ''),
        ], $events));

        return self::SUCCESS;
    }

    private function schema(DataOperationAudit $audit): int
    {
        $audit->schema();
        $this->info('Data operation audit table ready.');

        return self::SUCCESS;
    }
}
