<?php

namespace Tests\Concerns;

use Illuminate\Redis\Connections\Connection;
use Illuminate\Support\Facades\Redis;

trait GuardsRedisTestDatabase
{
    protected function isolateRedis(array $names): void
    {
        foreach ($names as $name) {
            config(["database.redis.$name.url" => null, "database.redis.$name.database" => 15]);

        }
        $this->app->forgetInstance('redis');
        Redis::clearResolvedInstance('redis');
        foreach ($names as $name) {
            $this->assertSame(15, Redis::connection($name)->client()->getDbNum());
        }
    }

    protected function flushTestDatabase(Connection $connection): void
    {
        $client = $connection->client();
        $this->assertSame(15, $client->getDbNum(), 'Refusing to flush Redis outside DB15.');

        // Clear DB15 via SCAN + DEL instead of FLUSHDB: in Redis 8.4 Query Engine,
        // FLUSHDB on DB15 triggers the module flush hook and drops FT indexes on DB0.
        $prefix = $client->getOption(\Redis::OPT_PREFIX);
        if (is_string($prefix) && $prefix !== '') {
            $client->setOption(\Redis::OPT_PREFIX, '');
        }

        try {
            $iterator = null;
            do {
                $keys = $client->scan($iterator, '*', 500);
                if (is_array($keys) && $keys !== []) {
                    $client->del($keys);
                }
            } while ($iterator > 0);
        } finally {
            if (is_string($prefix) && $prefix !== '') {
                $client->setOption(\Redis::OPT_PREFIX, $prefix);
            }
        }
    }
}
