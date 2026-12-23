<?php

namespace App\DataExport;

use App\Interaction\RedisResult;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use MongoDB\BSON\Document;
use RuntimeException;
use Throwable;
use ZipArchive;

final class ContentBackupService
{
    /**
     * Strictly allowlisted public content collections (NEVER users, payments, or tokens).
     *
     * @var list<string>
     */
    public const COLLECTIONS = ['categories', 'sources', 'articles', 'stories'];

    /**
     * Explicit allowlist projection per backed-up content collection so internal or unexpected fields never leak.
     *
     * @var array<string, list<string>>
     */
    public const COLLECTION_PROJECTIONS = [
        'categories' => [
            '_id',
            'name',
            'slug',
            'is_active',
            'created_at',
            'updated_at',
        ],
        'sources' => [
            '_id',
            'name',
            'url',
            'feed_url',
            'logo_url',
            'category_id',
            'is_active',
            'prestige',
            'edition',
            'consecutive_failures',
            'last_fetched_at',
            'last_fetch_outcome',
            'last_error_type',
            'last_successful_fetch_at',
            'last_failed_fetch_at',
            'last_items_found',
            'last_valid_items',
            'last_duplicate_count',
            'last_duration_ms',
            'created_at',
            'updated_at',
        ],
        'articles' => [
            '_id',
            'title',
            'slug',
            'description',
            'image_url',
            'original_url',
            'source_id',
            'category_id',
            'source_snapshot',
            'category_snapshot',
            'story_id',
            'story_key',
            'published_at',
            'reading_minutes',
            'created_at',
            'updated_at',
        ],
        'stories' => [
            '_id',
            'title',
            'story_key',
            'status',
            'edition',
            'version',
            'article_ids',
            'events',
            'article_count',
            'source_count',
            'processing',
            'brief',
            'created_at',
            'updated_at',
        ],
    ];

    public const LOCK_KEY = 'data:backup:lock:v1';

    public const ID_PATTERN = '/^[0-9]{8}-[0-9]{6}(?:-[0-9a-z]{1,8})?$/D';

    private const RELEASE_LOCK_LUA = <<<'LUA'
if redis.call('GET', KEYS[1]) == ARGV[1] then
    return redis.call('DEL', KEYS[1])
end
return 0
LUA;

    public function __construct(private DataOperationAudit $audit) {}

    public static function isValidId(string $backupId): bool
    {
        return preg_match(self::ID_PATTERN, $backupId) === 1;
    }

    public function disk(): Filesystem
    {
        return Storage::disk((string) config('data_backup.disk', 'backups'));
    }

    public function maxRetained(): int
    {
        return max(1, (int) config('data_backup.max_retained', 10));
    }

    public function isLocked(): bool
    {
        try {
            $this->guardRedis();

            return (int) Redis::connection('nosql')->client()->exists(self::LOCK_KEY) > 0;
        } catch (Throwable $e) {
            Log::warning('Backup lock status check failed', ['exception_type' => $e::class]);

            return false;
        }
    }

    /**
     * Run a read-only MongoDB backup of content collections into the local backup disk.
     * Returns the written manifest array, or null when another backup job already holds the lock.
     *
     * @return array<string, mixed>|null
     */
    public function createBackup(string $actorId): ?array
    {
        $owner = $this->acquireLock();
        if ($owner === null) {
            Log::info('Content backup skipped because another backup is already running.', ['actor_id' => $actorId]);

            return null;
        }

        $backupId = null;
        $disk = null;

        try {
            $disk = $this->disk();
            $backupId = $this->generateBackupId();
            $collectionsMeta = [];
            $totalDocuments = 0;
            $totalSizeBytes = 0;

            foreach (self::COLLECTIONS as $collection) {
                $meta = $this->dumpCollection($disk, $backupId, $collection);
                $collectionsMeta[$collection] = $meta;
                $totalDocuments += $meta['documents'];
                $totalSizeBytes += $meta['size_bytes'];
            }

            $manifest = [
                'backup_id' => $backupId,
                'status' => 'completed',
                'created_at' => now()->utc()->toIso8601String(),
                'actor_id' => $actorId,
                'format' => 'jsonl.gz',
                'total_documents' => $totalDocuments,
                'total_size_bytes' => $totalSizeBytes,
                'collections' => $collectionsMeta,
            ];

            $manifestJson = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            if (! $disk->put($backupId.'/manifest.json', $manifestJson)) {
                throw new RuntimeException('Unable to write backup manifest.');
            }

            $this->prune();

            $this->audit->record($actorId, DataOperationAudit::OP_BACKUP_CREATED, $backupId, [
                'documents' => $totalDocuments,
                'size_bytes' => $totalSizeBytes,
                'collections' => array_map(fn (array $meta): int => $meta['documents'], $collectionsMeta),
            ]);

            return $manifest;
        } catch (Throwable $e) {
            if ($disk !== null && $backupId !== null) {
                try {
                    $disk->deleteDirectory($backupId);
                } catch (Throwable) {
                    // Best-effort cleanup of incomplete backup directory.
                }
            }

            throw $e;
        } finally {
            $this->releaseLock($owner);
        }
    }

    /**
     * List backups on the local backup disk, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function listBackups(): array
    {
        $disk = $this->disk();
        $directories = array_values(array_filter(
            $disk->directories(''),
            static fn (string $dir): bool => self::isValidId($dir),
        ));
        rsort($directories, SORT_STRING);

        $items = [];
        foreach ($directories as $backupId) {
            $items[] = $this->inspectBackup($disk, $backupId);
        }

        return $items;
    }

    /**
     * Build a temporary ZIP archive of one completed backup for gated download.
     */
    public function buildDownloadZip(string $backupId): string
    {
        if (! self::isValidId($backupId)) {
            throw new RuntimeException('Invalid backup identifier.');
        }

        $disk = $this->disk();
        $info = $this->inspectBackup($disk, $backupId);
        if (! $info['downloadable']) {
            throw new RuntimeException('Backup is missing or incomplete.');
        }

        $zipPath = tempnam(sys_get_temp_dir(), 'vf-backup-zip-');
        if ($zipPath === false) {
            throw new RuntimeException('Unable to create temporary archive file.');
        }

        $zip = new ZipArchive;
        if ($zip->open($zipPath, ZipArchive::OVERWRITE) !== true) {
            @unlink($zipPath);
            throw new RuntimeException('Unable to open ZIP archive for writing.');
        }

        $tempFiles = [];
        try {
            $files = ['manifest.json'];
            foreach (self::COLLECTIONS as $collection) {
                $files[] = $collection.'.jsonl.gz';
            }

            foreach ($files as $file) {
                $relative = $backupId.'/'.$file;
                $localPath = $this->resolveReadablePath($disk, $relative, $tempFiles);
                $entryName = $backupId.'/'.$file;
                if (! $zip->addFile($localPath, $entryName)) {
                    throw new RuntimeException("Unable to add {$file} to backup archive.");
                }
                if (str_ends_with($file, '.gz')) {
                    $zip->setCompressionName($entryName, ZipArchive::CM_STORE);
                }
            }

            if (! $zip->close()) {
                throw new RuntimeException('Unable to finalize ZIP archive.');
            }
        } catch (Throwable $e) {
            @$zip->close();
            @unlink($zipPath);
            throw $e;
        } finally {
            foreach ($tempFiles as $tempFile) {
                @unlink($tempFile);
            }
        }

        return $zipPath;
    }

    public function deleteBackup(string $backupId): bool
    {
        if (! self::isValidId($backupId)) {
            return false;
        }

        $disk = $this->disk();
        if (! in_array($backupId, $disk->directories(''), true)) {
            return false;
        }

        return $disk->deleteDirectory($backupId);
    }

    /**
     * Keep at most $maxRetained newest backup directories and remove older ones.
     */
    public function prune(?int $maxRetained = null): int
    {
        $limit = max(1, $maxRetained ?? $this->maxRetained());
        $disk = $this->disk();
        $directories = array_values(array_filter(
            $disk->directories(''),
            static fn (string $dir): bool => self::isValidId($dir),
        ));
        rsort($directories, SORT_STRING);

        $deleted = 0;
        foreach (array_slice($directories, $limit) as $oldBackup) {
            if ($disk->deleteDirectory($oldBackup)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * Stream one MongoDB collection (read-only) into a gzipped JSON Lines file on the backup disk.
     *
     * @return array{file: string, documents: int, size_bytes: int, sha256: string}
     */
    private function dumpCollection(Filesystem $disk, string $backupId, string $collection): array
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'vf-dump-');
        if ($tmpPath === false) {
            throw new RuntimeException('Unable to create temporary backup file.');
        }

        try {
            $gz = gzopen($tmpPath, 'wb');
            if ($gz === false) {
                throw new RuntimeException("Unable to open gzip stream for {$collection}.");
            }

            $documents = 0;
            try {
                $projection = array_fill_keys(self::COLLECTION_PROJECTIONS[$collection], 1);
                $cursor = DB::connection('mongodb')
                    ->getMongoDB()
                    ->selectCollection($collection)
                    ->find([], ['projection' => $projection]);

                foreach ($cursor as $document) {
                    $json = Document::fromPHP($document)->toRelaxedExtendedJSON();
                    if (gzwrite($gz, $json."\n") === false) {
                        throw new RuntimeException("Unable to write gzipped document for {$collection}.");
                    }
                    $documents++;
                }
            } finally {
                gzclose($gz);
            }

            $sha256 = hash_file('sha256', $tmpPath);
            $sizeBytes = filesize($tmpPath);
            if ($sha256 === false || $sizeBytes === false) {
                throw new RuntimeException("Unable to hash or size backup file for {$collection}.");
            }

            $filename = $collection.'.jsonl.gz';
            $readHandle = fopen($tmpPath, 'rb');
            if ($readHandle === false) {
                throw new RuntimeException("Unable to read temporary backup file for {$collection}.");
            }

            try {
                if (! $disk->writeStream($backupId.'/'.$filename, $readHandle)) {
                    throw new RuntimeException("Unable to persist {$filename} to backup disk.");
                }
            } finally {
                fclose($readHandle);
            }

            return [
                'file' => $filename,
                'documents' => $documents,
                'size_bytes' => (int) $sizeBytes,
                'sha256' => $sha256,
            ];
        } finally {
            @unlink($tmpPath);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function inspectBackup(Filesystem $disk, string $backupId): array
    {
        $manifestPath = $backupId.'/manifest.json';
        $manifest = null;

        if ($disk->exists($manifestPath)) {
            $raw = $disk->get($manifestPath);
            $decoded = is_string($raw) ? json_decode($raw, true) : null;
            if (is_array($decoded)) {
                $manifest = $decoded;
            }
        }

        $filesPresent = $manifest !== null && ($manifest['status'] ?? null) === 'completed';
        if ($filesPresent) {
            foreach (self::COLLECTIONS as $collection) {
                if (! $disk->exists($backupId.'/'.$collection.'.jsonl.gz')) {
                    $filesPresent = false;
                    break;
                }
            }
        }

        $totalSize = 0;
        if (is_array($manifest) && isset($manifest['total_size_bytes'])) {
            $totalSize = (int) $manifest['total_size_bytes'];
        } else {
            foreach ($disk->files($backupId) as $file) {
                $totalSize += (int) $disk->size($file);
            }
        }

        return [
            'id' => $backupId,
            'created_at' => is_string($manifest['created_at'] ?? null) ? $manifest['created_at'] : null,
            'total_documents' => isset($manifest['total_documents']) ? (int) $manifest['total_documents'] : null,
            'total_size_bytes' => $totalSize,
            'collections' => is_array($manifest['collections'] ?? null) ? $manifest['collections'] : [],
            'status' => $filesPresent ? 'completed' : 'incomplete',
            'downloadable' => $filesPresent,
        ];
    }

    private function generateBackupId(): string
    {
        $disk = $this->disk();
        $base = now()->utc()->format('Ymd-His');
        if (! in_array($base, $disk->directories(''), true)) {
            return $base;
        }

        return $base.'-'.strtolower(substr((string) Str::uuid7(), -4));
    }

    /**
     * @param  list<string>  $tempFiles
     */
    private function resolveReadablePath(Filesystem $disk, string $relative, array &$tempFiles): string
    {
        if (method_exists($disk, 'path')) {
            $candidate = $disk->path($relative);
            if (is_string($candidate) && is_file($candidate) && is_readable($candidate)) {
                return $candidate;
            }
        }

        $stream = $disk->readStream($relative);
        if (! is_resource($stream)) {
            throw new RuntimeException("Unable to read {$relative} from backup disk.");
        }

        $tmp = tempnam(sys_get_temp_dir(), 'vf-zip-src-');
        if ($tmp === false) {
            fclose($stream);
            throw new RuntimeException('Unable to create temporary file for ZIP packaging.');
        }
        $tempFiles[] = $tmp;

        $out = fopen($tmp, 'wb');
        if ($out === false) {
            fclose($stream);
            throw new RuntimeException('Unable to write temporary file for ZIP packaging.');
        }

        try {
            stream_copy_to_stream($stream, $out);
        } finally {
            fclose($stream);
            fclose($out);
        }

        return $tmp;
    }

    private function acquireLock(): ?string
    {
        $this->guardRedis();
        $owner = (string) Str::uuid7();
        $ttl = max(30, (int) config('data_backup.lock_ttl_seconds', 600));

        $acquired = RedisResult::run(
            'Content backup lock',
            fn () => Redis::connection('nosql')->client()->set(self::LOCK_KEY, $owner, ['NX', 'EX' => $ttl]),
            is_bool(...),
        );

        return $acquired ? $owner : null;
    }

    private function releaseLock(string $owner): void
    {
        try {
            $this->guardRedis();
            RedisResult::run(
                'Content backup unlock',
                fn () => Redis::connection('nosql')->client()->eval(self::RELEASE_LOCK_LUA, [self::LOCK_KEY, $owner], 1),
                fn ($result) => $result === 0 || $result === 1,
            );
        } catch (Throwable $e) {
            Log::warning('Content backup unlock failed', ['exception_type' => $e::class]);
        }
    }

    private function guardRedis(): void
    {
        if (app()->runningUnitTests() && Redis::connection('nosql')->client()->getDbNum() !== 15) {
            throw new RuntimeException('Refusing backup lock operation outside Redis DB15 during tests.');
        }
    }
}
