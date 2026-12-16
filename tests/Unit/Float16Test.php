<?php

namespace Tests\Unit;

use App\Search\Float16;
use PHPUnit\Framework\TestCase;

class Float16Test extends TestCase
{
    public function test_packs_known_ieee754_half_values_and_768_dim_vectors(): void
    {
        $bin = Float16::pack([0.0, 1.0, -1.0, 0.5, -0.25]);
        $this->assertSame(10, strlen($bin));
        $this->assertSame('0000003c00bc003800b4', bin2hex($bin));

        $roundTrip = Float16::unpack($bin);
        $this->assertEqualsWithDelta([0.0, 1.0, -1.0, 0.5, -0.25], $roundTrip, 0.001);

        $vec = array_fill(0, 768, 0.036084);
        $this->assertSame(1536, strlen(Float16::pack($vec)));
    }
}
