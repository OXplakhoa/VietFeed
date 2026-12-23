<?php

namespace App\Support;

/** Marks the times, places and figures of a Vietnamese article, at most two per paragraph and each one once. */
class KeyPhrases
{
    private const PER_PARAGRAPH = 2;

    private static ?string $pattern = null;

    /**
     * @param  array<int, string>  $paragraphs
     * @return array<int, string> escaped HTML
     */
    public static function mark(array $paragraphs): array
    {
        $seen = [];

        return array_map(function (string $text) use (&$seen): string {
            // Broken UTF-8 matches nothing: the paragraph is then shown as it is.
            if (! preg_match_all(self::pattern(), $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL)) {
                return e($text);
            }

            $found = [];
            foreach ($matches as $match) {
                [$phrase, $offset] = $match[0];
                $rank = $match['when'][0] !== null ? 0 : ($match['figure'][0] !== null ? 1 : 2);
                $found[mb_strtolower($phrase)] ??= [$rank, $offset, $phrase];
            }
            $found = array_diff_key($found, $seen);
            uasort($found, fn (array $a, array $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
            $found = array_slice($found, 0, self::PER_PARAGRAPH, true);
            $seen += $found;
            usort($found, fn (array $a, array $b) => $a[1] <=> $b[1]);

            $html = '';
            $at = 0;
            foreach ($found as [, $offset, $phrase]) {
                $html .= e(substr($text, $at, $offset - $at)).'<span class="vf-key">'.e($phrase).'</span>';
                $at = $offset + strlen($phrase);
            }

            return $html.e(substr($text, $at));
        }, $paragraphs);
    }

    private static function pattern(): string
    {
        if (self::$pattern !== null) {
            return self::$pattern;
        }

        $part = '(?:rạng sáng|sáng sớm|sáng|trưa|chiều tối|chiều|tối|đêm|khuya)';
        $relative = '(?:\s+(?:hôm\s+)?(?:nay|mai|qua|kia))?';
        $date = '(?:0?[1-9]|[12]\d|3[01])[-\/.](?:0?[1-9]|1[0-2])(?:[-\/.]20\d\d)?';
        $clock = '(?:[01]?\d|2[0-4])\s?(?:h|giờ)(?:\s?[0-5]\d)?(?!\w)(?:\s?phút)?';
        $day = "(?:(?:ngày|{$part}|hôm nay|hôm qua|thứ (?:hai|ba|tư|năm|sáu|bảy)|chủ nhật){$relative}\s*,?\s*(?:ngày\s*)?(?:{$date}|\({$date}\)))";
        $moment = "{$clock}(?:\s*(?:{$day}|{$part}{$relative}|hôm nay|hôm qua|{$date}))?";
        $when = "(?:{$moment}(?:\s*(?:-|–|đến)\s*{$moment})?|{$day}(?:\s*(?:-|–|đến)\s*(?:ngày\s*)?{$date})?)";
        $name = '\p{Lu}\p{L}*';
        // The city comes first and alone, so that the name of a person after it is left out.
        $where = "TP\.?\s?HCM|(?:phường|quận|huyện|xã|thị trấn|thị xã|tỉnh|thành phố|TP\.?|đảo|sân bay|bệnh viện)\s?(?:{$name}|\d{1,2})(?:\s{$name}){0,3}";
        $figure = '(?:(?:hơn|gần|khoảng|trên|dưới)\s)?\d[\d.,]*\s?(?:%|(?:nghìn|ngàn|triệu|tỉ|tỷ)(?:\s(?:đồng|USD|người|euro))?|đồng|USD|người(?=\s(?:chết|thiệt|bị|tử|mất|thương)))';

        return self::$pattern = "/(?<![\p{L}\d.,])(?:(?<when>{$when})|(?<where>{$where})|(?<figure>{$figure}))(?![\p{L}\d])/u";
    }
}
