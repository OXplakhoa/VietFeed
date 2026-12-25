<?php

namespace App\Support;

use MongoDB\BSON\Regex;
use Normalizer;

/** A text search that ignores case and Vietnamese accents: "bao loi", "báo lỗi" and "Báo Lỗi" find the same names. */
final class AnyAccent
{
    private const LETTERS = [
        'a' => 'aàáảãạăằắẳẵặâầấẩẫậ', 'e' => 'eèéẻẽẹêềếểễệ', 'i' => 'iìíỉĩị', 'o' => 'oòóỏõọôồốổỗộơờớởỡợ',
        'u' => 'uùúủũụưừứửữự', 'y' => 'yỳýỷỹỵ', 'd' => 'dđ',
    ];

    public static function regex(string $text): Regex
    {
        // Only Vietnamese accents go: the marks of other languages ("ö", "ñ", "が") stay part of the letter.
        $plain = preg_replace('/([aeiouy])[\x{0300}-\x{0303}\x{0306}\x{0309}\x{031b}\x{0323}]+/u', '$1', Normalizer::normalize(mb_strtolower($text), Normalizer::FORM_D));
        $plain = str_replace('đ', 'd', Normalizer::normalize($plain, Normalizer::FORM_C));
        $pattern = '';
        foreach (mb_str_split($plain) as $letter) {
            $pattern .= isset(self::LETTERS[$letter])
                // Either case, and either way of writing the accent: one character, or a letter with marks after it.
                ? '['.self::LETTERS[$letter].mb_strtoupper(self::LETTERS[$letter]).'][\x{0300}-\x{036f}]*'
                : preg_quote($letter, '/');
        }

        return new Regex($pattern, 'i');
    }
}
