<?php

namespace App\Support;

/**
 * Smaller copies of a publisher's photo, asked from that publisher's own image server.
 * Feeds hand out 1200px originals, while most of our slots are 100 to 500px wide. Rendered by <x-news-image>.
 */
final class NewsImage
{
    /** @var array<string, array{pattern: string, widths: list<int>}> */
    private const SERVERS = [
        'cdn2.tuoitre.vn' => ['pattern' => '#/thumb_w/(\d+)/#', 'widths' => [200, 320, 480, 640, 800, 1200]],
        'images2.thanhnien.vn' => ['pattern' => '#/zoom/(\d+)_(\d+)/#', 'widths' => [200, 320, 480, 640, 800, 1200]],
        'ichef.bbci.co.uk' => ['pattern' => '#/(?:ace|news)/standard/(\d+)/#', 'widths' => [240, 320, 480, 640, 800, 976]],
    ];

    /** Null when the server only serves the address it signed (VnExpress, Dân trí, the Guardian) or is unknown. */
    public static function srcset(?string $url): ?string
    {
        $candidates = self::candidates($url);

        return $candidates === []
            ? null
            : implode(', ', array_map(fn (int $width, string $src): string => "{$src} {$width}w", array_keys($candidates), $candidates));
    }

    /** One copy at least $width wide, for places that cannot use srcset. */
    public static function atLeast(?string $url, int $width): ?string
    {
        foreach (self::candidates($url) as $candidate => $src) {
            if ($candidate >= $width) {
                return $src;
            }
        }

        return $url;
    }

    /** @return array<int, string> width => address */
    private static function candidates(?string $url): array
    {
        $server = self::SERVERS[strtolower((string) parse_url((string) $url, PHP_URL_HOST))] ?? null;

        // A comma or a space would end the address early inside srcset.
        if ($server === null || preg_match('/[\s,]/', $url) === 1 || preg_match($server['pattern'], $url, $size) !== 1 || (int) $size[1] === 0) {
            return [];
        }

        $candidates = [];
        foreach ($server['widths'] as $width) {
            $path = str_replace($size[1].(isset($size[2]) ? '_'.$size[2] : ''), $width.(isset($size[2]) ? '_'.round($width * (int) $size[2] / (int) $size[1]) : ''), $size[0]);
            $candidates[$width] = preg_replace($server['pattern'], $path, $url, 1);
        }

        return $candidates;
    }
}
