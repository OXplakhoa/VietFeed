<?php

namespace App\Search;

use App\Content\Edition;
use App\Models\Article;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Redis;
use Redis as PhpRedis;
use RuntimeException;

/**
 * Manages the Redis 8 Query Engine index schema, alias swaps, and article hash documents on DB 0.
 */
class RedisSearchIndex
{
    public function connectionName(): string
    {
        return (string) config('search.redis.connection', 'search');
    }

    public function envNamespace(): string
    {
        $ns = trim((string) config('search.redis.env_namespace', 'dev'));

        return $ns !== '' ? $ns : 'dev';
    }

    public function alias(): string
    {
        $configured = config('search.redis.index_alias');

        return is_string($configured) && $configured !== ''
            ? $configured
            : 'vf_articles_'.$this->envNamespace();
    }

    public function keyPrefix(): string
    {
        $configured = config('search.redis.key_prefix');

        return is_string($configured) && $configured !== ''
            ? $configured
            : 'vf:s:'.$this->envNamespace().':doc:';
    }

    public function retentionDays(): int
    {
        return max(1, (int) config('search.redis.retention_days', 30));
    }

    public function docKey(string $articleId): string
    {
        return $this->keyPrefix().$articleId;
    }

    public function articleIdFromKey(string $key): string
    {
        $prefix = $this->keyPrefix();

        return str_starts_with($key, $prefix) ? substr($key, strlen($prefix)) : $key;
    }

    public function client(): PhpRedis
    {
        return Redis::connection($this->connectionName())->client();
    }

    public function raw(string $command, mixed ...$args): mixed
    {
        $client = $this->client();
        if (method_exists($client, 'clearLastError')) {
            $client->clearLastError();
        }

        $restoreLiteral = false;
        $previousLiteral = null;
        if (defined(PhpRedis::class.'::OPT_REPLY_LITERAL') && method_exists($client, 'getOption') && method_exists($client, 'setOption')) {
            $previousLiteral = $client->getOption(PhpRedis::OPT_REPLY_LITERAL);
            if (! $previousLiteral) {
                $client->setOption(PhpRedis::OPT_REPLY_LITERAL, true);
                $restoreLiteral = true;
            }
        }

        try {
            $reply = $client->rawCommand($command, ...$args);
        } finally {
            if ($restoreLiteral) {
                $client->setOption(PhpRedis::OPT_REPLY_LITERAL, $previousLiteral);
            }
        }

        if ($reply === false) {
            $err = method_exists($client, 'getLastError') ? ($client->getLastError() ?: 'unknown error') : 'command returned false';
            throw new RuntimeException("{$command} failed: {$err}");
        }

        return $reply;
    }

    public static function isMissingIndexError(\Throwable $e): bool
    {
        $message = $e->getMessage();

        return stripos($message, 'no such index') !== false
            || stripos($message, 'unknown index name') !== false;
    }

    public function createIndex(string $indexName): void
    {
        $dim = max(64, (int) config('ai.gemini.embedding_dim', 768));
        $m = max(4, (int) config('search.redis.hnsw_m', 16));
        $ef = max(32, (int) config('search.redis.hnsw_ef_construction', 200));

        $this->raw(
            'FT.CREATE',
            $indexName,
            'ON',
            'HASH',
            'PREFIX',
            '1',
            $this->keyPrefix(),
            'STOPWORDS',
            '0',
            'SCHEMA',
            'title',
            'TEXT',
            'WEIGHT',
            '3.0',
            'NOSTEM',
            'title_ascii',
            'TEXT',
            'WEIGHT',
            '2.0',
            'NOSTEM',
            'summary',
            'TEXT',
            'WEIGHT',
            '1.0',
            'NOSTEM',
            'summary_ascii',
            'TEXT',
            'WEIGHT',
            '0.7',
            'NOSTEM',
            'category_id',
            'TAG',
            'source_id',
            'TAG',
            'edition',
            'TAG',
            'has_vec',
            'TAG',
            'published_at',
            'NUMERIC',
            'SORTABLE',
            'embedding',
            'VECTOR',
            'HNSW',
            '10',
            'TYPE',
            'FLOAT16',
            'DIM',
            (string) $dim,
            'DISTANCE_METRIC',
            'COSINE',
            'M',
            (string) $m,
            'EF_CONSTRUCTION',
            (string) $ef,
        );
    }

    public function ensureLockKey(): string
    {
        return 'vf:s:lock:ensure:'.$this->alias();
    }

    public function ensureIndex(): string
    {
        $result = $this->ensureIndexIfMissing();
        if (is_string($result['index']) && $result['index'] !== '') {
            return $result['index'];
        }

        $existing = $this->currentIndexName();
        if ($existing !== null) {
            return $existing;
        }

        throw new RuntimeException("Search index [{$this->alias()}] is being recreated by another process.");
    }

    /**
     * Recreate the versioned Query Engine index and alias over existing hashes when missing.
     *
     * @return array{status: 'present'|'recreated'|'locked', index: ?string}
     */
    public function ensureIndexIfMissing(int $lockSeconds = 30): array
    {
        $existing = $this->currentIndexName();
        if ($existing !== null) {
            return ['status' => 'present', 'index' => $existing];
        }

        $lockKey = $this->ensureLockKey();
        $token = bin2hex(random_bytes(8));
        $acquired = $this->client()->set($lockKey, $token, ['nx', 'ex' => max(1, $lockSeconds)]);
        if (! $acquired) {
            return ['status' => 'locked', 'index' => null];
        }

        try {
            $existing = $this->currentIndexName();
            if ($existing !== null) {
                return ['status' => 'present', 'index' => $existing];
            }

            $indexName = $this->newVersionedIndexName();
            $this->createIndex($indexName);
            try {
                $this->aliasUpdate($indexName);
            } catch (\Throwable $e) {
                $this->dropIndex($indexName, deleteDocs: false);
                throw $e;
            }

            return ['status' => 'recreated', 'index' => $indexName];
        } finally {
            $this->releaseLock($lockKey, $token);
        }
    }

    private function releaseLock(string $lockKey, string $token): void
    {
        try {
            $this->client()->eval(
                "if redis.call('get', KEYS[1]) == ARGV[1] then return redis.call('del', KEYS[1]) else return 0 end",
                [$lockKey, $token],
                1,
            );
        } catch (\Throwable) {
            // Best-effort lock release; TTL bounds lifetime if Redis is unreachable.
        }
    }

    public function newVersionedIndexName(): string
    {
        return $this->alias().'_v'.now('UTC')->format('YmdHis').'_'.substr(bin2hex(random_bytes(3)), 0, 6);
    }

    public function aliasUpdate(string $indexName): void
    {
        $this->raw('FT.ALIASUPDATE', $this->alias(), $indexName);
    }

    public function dropIndex(string $indexName, bool $deleteDocs = false): void
    {
        try {
            if ($deleteDocs) {
                $this->raw('FT.DROPINDEX', $indexName, 'DD');
            } else {
                $this->raw('FT.DROPINDEX', $indexName);
            }
        } catch (\Throwable $e) {
            if (! self::isMissingIndexError($e)) {
                throw $e;
            }
        }
    }

    /** @return array<string, mixed>|null */
    public function info(?string $indexName = null): ?array
    {
        try {
            $raw = $this->raw('FT.INFO', $indexName ?? $this->alias());
        } catch (\Throwable $e) {
            if (self::isMissingIndexError($e)) {
                return null;
            }
            throw $e;
        }

        return is_array($raw) ? self::pairsToMap($raw) : null;
    }

    public function currentIndexName(): ?string
    {
        $info = $this->info($this->alias());

        return is_array($info) && is_string($info['index_name'] ?? null)
            ? $info['index_name']
            : null;
    }

    /**
     * Build hash fields and remaining TTL for an article, or null if outside the retention window.
     *
     * @return array{key: string, fields: array<string, string>, ttl: int, has_vec: bool}|null
     */
    public function articlePayload(Article $article, ?string $vectorBin = null, ?int $now = null): ?array
    {
        $now ??= time();
        $publishedAt = $this->publishedTimestamp($article);
        $ttl = ($publishedAt + ($this->retentionDays() * 86400)) - $now;
        if ($ttl <= 0) {
            return null;
        }

        $title = (string) ($article->title ?? '');
        $summary = (string) ($article->description ?? '');
        $edition = $article->source?->edition;
        $editionTag = Edition::isValid($edition) ? $edition : Edition::VIET_NAM;

        $fields = [
            'title' => TextNormalizer::prepareDocumentText($title, false, 200),
            'title_ascii' => TextNormalizer::prepareDocumentText($title, true, 200),
            'summary' => TextNormalizer::prepareDocumentText($summary, false, 400),
            'summary_ascii' => TextNormalizer::prepareDocumentText($summary, true, 400),
            'category_id' => (string) ($article->category_id ?? ''),
            'source_id' => (string) ($article->source_id ?? ''),
            'edition' => $editionTag,
            'has_vec' => $vectorBin !== null ? '1' : '0',
            'published_at' => (string) $publishedAt,
        ];

        if ($vectorBin !== null) {
            $fields['embedding'] = $vectorBin;
        }

        return [
            'key' => $this->docKey((string) $article->getKey()),
            'fields' => $fields,
            'ttl' => $ttl,
            'has_vec' => $vectorBin !== null,
        ];
    }

    public function upsertArticle(Article $article, ?string $vectorBin = null): bool
    {
        $payload = $this->articlePayload($article, $vectorBin);
        if ($payload === null) {
            $this->deleteArticle((string) $article->getKey());

            return false;
        }

        $client = $this->client();
        $client->hMSet($payload['key'], $payload['fields']);
        if (! $payload['has_vec']) {
            $client->hDel($payload['key'], 'embedding');
        }
        $client->expire($payload['key'], $payload['ttl']);

        return true;
    }

    /**
     * @param  list<array{key: string, fields: array<string, string>, ttl: int, has_vec: bool}>  $items
     */
    public function upsertBatch(array $items): int
    {
        if ($items === []) {
            return 0;
        }

        $pipe = $this->client()->pipeline();
        foreach ($items as $item) {
            $pipe->hMSet($item['key'], $item['fields']);
            if (! $item['has_vec']) {
                $pipe->hDel($item['key'], 'embedding');
            }
            $pipe->expire($item['key'], $item['ttl']);
        }
        $pipe->exec();

        return count($items);
    }

    public function deleteArticle(string $articleId): void
    {
        $this->client()->del($this->docKey($articleId));
    }

    public function getEmbedding(string $articleId): ?string
    {
        $raw = $this->client()->hGet($this->docKey($articleId), 'embedding');

        return is_string($raw) && $raw !== '' ? $raw : null;
    }

    /** @return array<string, mixed> */
    public static function pairsToMap(array $raw): array
    {
        if (! array_is_list($raw)) {
            return $raw;
        }

        $map = [];
        $count = count($raw);
        for ($i = 0; $i + 1 < $count; $i += 2) {
            $key = $raw[$i];
            if (is_string($key) || is_int($key)) {
                $map[(string) $key] = $raw[$i + 1];
            }
        }

        return $map;
    }

    private function publishedTimestamp(Article $article): int
    {
        $pub = $article->published_at;
        if ($pub instanceof CarbonInterface) {
            return $pub->getTimestamp();
        }
        if (is_string($pub) && $pub !== '') {
            $ts = strtotime($pub);
            if ($ts !== false) {
                return $ts;
            }
        }

        return $article->created_at instanceof CarbonInterface
            ? $article->created_at->getTimestamp()
            : time();
    }
}
