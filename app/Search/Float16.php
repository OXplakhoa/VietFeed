<?php

namespace App\Search;

/**
 * Pure-PHP IEEE 754 binary32 <-> little-endian binary16 (FLOAT16) encoder/decoder
 * for Redis 8 Query Engine HNSW vector blobs.
 */
final class Float16
{
    /** @param array<int, float|int> $floats */
    public static function pack(array $floats): string
    {
        $out = '';
        foreach ($floats as $value) {
            $out .= pack('v', self::floatToHalf((float) $value));
        }

        return $out;
    }

    /** @return list<float> */
    public static function unpack(string $binary): array
    {
        $len = strlen($binary);
        $out = [];
        for ($i = 0; $i + 1 < $len; $i += 2) {
            $bits = unpack('v', substr($binary, $i, 2))[1];
            $out[] = self::halfToFloat($bits);
        }

        return $out;
    }

    public static function floatToHalf(float $value): int
    {
        $bits = unpack('V', pack('g', $value))[1];
        $sign = ($bits >> 16) & 0x8000;
        $exp = (($bits >> 23) & 0xFF) - 127 + 15;
        $mant = $bits & 0x007FFFFF;

        if (($bits & 0x7FFFFFFF) === 0) {
            return $sign;
        }

        // NaN or Inf in float32
        if ((($bits >> 23) & 0xFF) === 0xFF) {
            if ($mant === 0) {
                return $sign | 0x7C00;
            }

            return $sign | 0x7E00 | (($mant >> 13) & 0x03FF);
        }

        // Overflow -> +/- Inf
        if ($exp >= 31) {
            return $sign | 0x7C00;
        }

        // Subnormal or underflow
        if ($exp <= 0) {
            if ($exp < -10) {
                return $sign;
            }
            $mant |= 0x00800000;
            $shift = 14 - $exp;
            $halfMant = $mant >> $shift;
            $rem = $mant & ((1 << $shift) - 1);
            $halfway = 1 << ($shift - 1);
            if ($rem > $halfway || ($rem === $halfway && ($halfMant & 1) === 1)) {
                $halfMant++;
            }

            return $sign | $halfMant;
        }

        // Normal number: round to nearest even
        $halfMant = $mant >> 13;
        $rem = $mant & 0x1FFF;
        if ($rem > 0x1000 || ($rem === 0x1000 && ($halfMant & 1) === 1)) {
            $halfMant++;
            if (($halfMant & 0x0400) !== 0) {
                $halfMant = 0;
                $exp++;
                if ($exp >= 31) {
                    return $sign | 0x7C00;
                }
            }
        }

        return $sign | ($exp << 10) | ($halfMant & 0x03FF);
    }

    public static function halfToFloat(int $bits): float
    {
        $sign = ($bits & 0x8000) !== 0 ? -1.0 : 1.0;
        $exp = ($bits >> 10) & 0x1F;
        $mant = $bits & 0x03FF;

        if ($exp === 0) {
            if ($mant === 0) {
                return $sign === -1.0 ? -0.0 : 0.0;
            }

            return $sign * ($mant / 1024.0) * (2.0 ** -14);
        }

        if ($exp === 31) {
            return $mant === 0 ? $sign * INF : NAN;
        }

        return $sign * (1.0 + ($mant / 1024.0)) * (2.0 ** ($exp - 15));
    }
}
