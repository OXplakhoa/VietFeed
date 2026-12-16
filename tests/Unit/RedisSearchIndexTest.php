<?php

namespace Tests\Unit;

use App\Search\RedisSearchIndex;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class RedisSearchIndexTest extends TestCase
{
    public function test_detects_missing_index_errors_across_redis_versions(): void
    {
        $this->assertTrue(RedisSearchIndex::isMissingIndexError(new RuntimeException('vf_articles_dev: no such index')));
        $this->assertTrue(RedisSearchIndex::isMissingIndexError(new RuntimeException('No such index vf_articles_dev')));
        $this->assertTrue(RedisSearchIndex::isMissingIndexError(new RuntimeException('Unknown Index name')));
        $this->assertTrue(RedisSearchIndex::isMissingIndexError(new RuntimeException('unknown index name')));
        $this->assertFalse(RedisSearchIndex::isMissingIndexError(new RuntimeException('WRONGTYPE Operation against a key holding the wrong kind of value')));
    }
}
