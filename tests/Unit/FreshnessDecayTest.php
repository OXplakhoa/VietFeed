<?php

namespace Tests\Unit;

use App\Search\FreshnessDecay;
use PHPUnit\Framework\TestCase;

class FreshnessDecayTest extends TestCase
{
    public function test_half_life_boosts_newer_hit_while_preserving_fifty_percent_floor(): void
    {
        $now = 1_700_000_000;
        $fresh = FreshnessDecay::apply(10.0, $now, 3.0, $now);
        $threeDaysOld = FreshnessDecay::apply(10.0, $now - (3 * 86400), 3.0, $now);
        $ancient = FreshnessDecay::apply(10.0, $now - (365 * 86400), 3.0, $now);

        $this->assertEqualsWithDelta(10.0, $fresh, 0.0001);
        $this->assertEqualsWithDelta(7.5, $threeDaysOld, 0.0001);
        $this->assertGreaterThanOrEqual(5.0, $ancient);
        $this->assertEqualsWithDelta(5.0, $ancient, 0.0001);

        $reranked = FreshnessDecay::rerank([
            ['doc_id' => 'older', 'score' => 10.0, 'published_at' => $now - (10 * 86400)],
            ['doc_id' => 'newer', 'score' => 9.0, 'published_at' => $now],
        ], 3.0, $now);
        $this->assertSame(['newer', 'older'], array_column($reranked, 'doc_id'));
    }

    public function test_zero_half_life_disables_decay(): void
    {
        $now = 1_700_000_000;
        $this->assertSame(10.0, FreshnessDecay::apply(10.0, $now - (100 * 86400), 0.0, $now));
    }
}
