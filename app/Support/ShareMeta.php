<?php

namespace App\Support;

use App\Content\Edition;
use App\Models\Article;
use Illuminate\Support\Str;

/** Values for link previews (Zalo, Facebook, X) and canonical URLs. Rendered by <x-share-meta>. */
final class ShareMeta
{
    public const DEFAULT_IMAGE = '/images/share-default.png';

    private const DESCRIPTION_LIMIT = 200;

    private const OG_LOCALES = ['vi' => 'vi_VN', 'en' => 'en_US', 'ja' => 'ja_JP'];

    /**
     * Public address of a route, always on APP_URL: the request host can be a tunnel, an IP or a spoofed header,
     * and every copy of a page must name the same canonical address.
     */
    public static function url(string $route, mixed $parameters = [], int $page = 1): string
    {
        $url = rtrim((string) config('app.url'), '/').route($route, $parameters, false);

        return $page > 1 ? $url.'?page='.$page : $url;
    }

    /** Plain one-line text. Feed excerpts can carry HTML tags, entities and line breaks. */
    public static function description(?string $text, string $fallback = ''): string
    {
        $decoded = html_entity_decode((string) $text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // strip_tags() drops everything after a bare "<", as in "lãi suất <5%".
        $tagsOnly = preg_replace('/<(?![a-z\/!?])/i', "\u{FFFC}", $decoded) ?? $decoded;
        $plain = Str::squish(str_replace("\u{FFFC}", '<', strip_tags($tagsOnly)));

        return Str::limit($plain !== '' ? $plain : $fallback, self::DESCRIPTION_LIMIT, '…', preserveWords: true);
    }

    /** The publisher's photo when it is a usable https address, otherwise the VietFeed card. */
    public static function image(?string $url): string
    {
        return is_string($url) && str_starts_with($url, 'https://') && filter_var($url, FILTER_VALIDATE_URL)
            ? $url
            : rtrim((string) config('app.url'), '/').self::DEFAULT_IMAGE;
    }

    public static function isDefaultImage(string $url): bool
    {
        return str_ends_with($url, self::DEFAULT_IMAGE);
    }

    /** Language of the content being shared: an article keeps its own, other pages follow the interface. */
    public static function locale(?Article $article = null): string
    {
        $locale = $article !== null
            ? Edition::localeFor($article->source?->edition ?? Edition::VIET_NAM)
            : app()->getLocale();

        return self::OG_LOCALES[$locale] ?? self::OG_LOCALES['vi'];
    }
}
