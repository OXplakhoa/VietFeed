<?php

namespace App\Support;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Text;

class ArticleExtractor
{
    private const EXCLUDED_ANCESTORS = 'nav, footer, aside, header, figure:not([data-spacefinder-type$="KeyTakeawaysBlockElement"]), figcaption, script, style, noscript';

    /** VnExpress photo stories print every caption twice: once for the full-screen viewer, hidden, and once under the photo. */
    private const HIDDEN = '[hidden], [style*="display:none" i], [style*="display: none" i]';

    private const MAX_FEED_HTML_BYTES = 524288;

    private const EMPTY_FEED_TEXT = ['paragraphs' => [], 'byline' => null, 'republished' => false, 'authors' => [], 'translators' => [], 'original_url' => null];

    /** "Republished under a content-sharing agreement", as the English and the Japanese edition write it. */
    private const REPUBLISHED = '/\b(?:originally|first) (?:published|appeared) (?:by|on|in|at) (?!Global Voices)|\brepublish(?:ed|ing)\b'
        .'|コンテンツ共有(?:契約|合意)|(?:転載|再公開)(?:する|します|した|しました|している|しています)/iu';

    private const FEED_BLOCK_SELECTOR = 'p, h2, h3, h4, li, blockquote';

    private const FEED_BLOCK_TAGS = ['p', 'h2', 'h3', 'h4', 'li', 'blockquote'];

    private const FEED_EXCLUDED_ELEMENTS = 'script, style, noscript, template, iframe, object, embed, svg, canvas, audio, video, '
        .'figure, figcaption, nav, footer, aside, header, form, rt, rp, '
        .'.wp-caption, .wp-caption-text, .wp-block-image, .originally-published, '
        .'.wp-block-embed, .wp-embedded-content, .embed-container, .fluid-width-video-wrapper, '
        .'.twitter-tweet, .instagram-media, .tiktok-embed';

    /**
     * Extract cleaned paragraphs from the first selector yielding at least two usable paragraphs.
     * Falls back to the first non-empty match if no selector yields two or more paragraphs.
     *
     * @param  array<int, string>  $selectors
     * @return array<int, string>
     */
    public static function paragraphs(HTMLDocument $doc, array $selectors): array
    {
        $minChars = max(1, (int) config('study.min_paragraph_chars', 20));
        $fallback = [];

        // VnExpress puts the place in its own element, glued to the first sentence: "Áo" + "Một người…".
        foreach ($doc->querySelectorAll('p .location-stamp') as $place) {
            $name = trim((string) $place->textContent, " \n\r\t-–");
            $place->textContent = $name === '' ? '' : $name.' - ';
        }

        foreach ($selectors as $selector) {
            $selector = trim((string) $selector);
            if ($selector === '') {
                continue;
            }

            try {
                $containers = $doc->querySelectorAll($selector);
            } catch (\Throwable) {
                continue;
            }

            foreach ($containers as $container) {
                if (! $container instanceof Element) {
                    continue;
                }

                $cleaned = self::extractFromContainer($container, $minChars);

                if (count($cleaned) >= 2) {
                    return $cleaned;
                }

                if ($fallback === [] && $cleaned !== []) {
                    $fallback = $cleaned;
                }
            }
        }

        return $fallback;
    }

    /**
     * Plain-text paragraphs of untrusted feed HTML, who wrote them if the text says so, and whether another publisher owns them.
     * `authors`, `translators` and `original_url` come from the credit box Global Voices puts at the end; the URL is unchecked.
     *
     * @return array{paragraphs: array<int, string>, byline: ?string, republished: bool, authors: list<string>, translators: list<string>, original_url: ?string}
     */
    public static function fromFeedHtml(string $html): array
    {
        $maxBytes = max(1, (int) config('reading_time.max_feed_html_bytes', self::MAX_FEED_HTML_BYTES));
        if ($html === '' || strlen($html) > $maxBytes) {
            return self::EMPTY_FEED_TEXT;
        }

        try {
            $doc = HTMLDocument::createFromString(
                '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body>'.$html.'</body></html>',
                LIBXML_NOERROR,
                'UTF-8',
            );
        } catch (\Throwable) {
            return self::EMPTY_FEED_TEXT;
        }

        $body = $doc->body;
        if (! $body instanceof Element) {
            return self::EMPTY_FEED_TEXT;
        }

        $credits = self::feedCredits($body);

        // Remove hostile, embedded, image/caption, and boilerplate subtrees before reading any text.
        foreach ($body->querySelectorAll(self::FEED_EXCLUDED_ELEMENTS) as $excluded) {
            $excluded->parentNode?->removeChild($excluded);
        }

        $rawParagraphs = [];
        $byline = null;

        foreach ($body->querySelectorAll(self::FEED_BLOCK_SELECTOR) as $block) {
            if (! $block instanceof Element) {
                continue;
            }

            $text = trim((string) preg_replace('/[\p{Z}\s]+/u', ' ', self::ownTextWithoutNestedBlocks($block)));
            if ($text === '') {
                continue;
            }

            if ($byline === null && count($rawParagraphs) <= 1 && strtolower($block->localName) === 'p') {
                $detectedByline = self::extractByline($text);
                if ($detectedByline !== null) {
                    $byline = $detectedByline;

                    continue;
                }
            }

            if (preg_match('/^Written by [^.]{2,80}$/u', $text)) { // the site's own sign-off, already kept as the author
                continue;
            }

            $rawParagraphs[] = $text;
        }

        $opening = implode("\n", array_slice($rawParagraphs, 0, 4));
        if ($byline === null && preg_match('/^This (?:post|article|story|piece),? (?:written )?by ((?:\p{Lu}[\p{L}\p{M}.\'’-]*)(?: (?:(?:de|da|do|dos|van|von|der|bin|al) )*\p{Lu}[\p{L}\p{M}.\'’-]*){0,5})/mu', $opening, $credit)) {
            $byline = $credit[1];
        }

        return [
            'paragraphs' => StudyText::clean($rawParagraphs),
            'byline' => $byline,
            'republished' => (bool) preg_match(self::REPUBLISHED, $opening),
            ...$credits,
        ];
    }

    /** @return array{authors: list<string>, translators: list<string>, original_url: ?string} */
    private static function feedCredits(Element $body): array
    {
        $credits = ['authors' => [], 'translators' => [], 'original_url' => null];

        $boxes = $body->querySelectorAll('.gv-rss-footer');
        $box = $boxes->item($boxes->length - 1);
        if (! $box instanceof Element) {
            return $credits;
        }

        foreach ($box->querySelectorAll('.text-credits-section') as $section) {
            $label = (string) $section->querySelector('.credit-label')?->textContent;
            $role = preg_match('/translat|翻訳/iu', $label) ? 'translators' : 'authors';
            foreach ($section->querySelectorAll('a.user-link') as $person) {
                $credits[$role][] = (string) $person->textContent;
            }
        }

        $credits['original_url'] = $box->querySelector('.source-link a[href]')?->getAttribute('href');

        return $credits;
    }

    /**
     * @return array<int, string>
     */
    private static function extractFromContainer(Element $container, int $minChars): array
    {
        $rawParagraphs = [];

        foreach ($container->querySelectorAll('p') as $paragraph) {
            if ($paragraph->closest(self::EXCLUDED_ANCESTORS) !== null || $paragraph->closest(self::HIDDEN) !== null) {
                continue;
            }

            $text = trim((string) preg_replace('/[\p{Z}\s]+/u', ' ', (string) $paragraph->textContent));
            if (self::isOnlyALink($paragraph, $text)) {
                continue; // "related article" headlines placed between paragraphs
            }
            if (mb_strlen($text, 'UTF-8') >= $minChars) {
                $rawParagraphs[] = $text;
            }
        }

        return StudyText::clean($rawParagraphs);
    }

    private static function isOnlyALink(Element $paragraph, string $text): bool
    {
        if ($text === '') {
            return false;
        }

        if ($paragraph->closest('a') !== null) {
            return true;
        }

        $linked = '';
        foreach ($paragraph->querySelectorAll('a') as $link) {
            $linked .= (string) $link->textContent;
        }

        return trim((string) preg_replace('/[\p{Z}\s]+/u', ' ', $linked)) === $text;
    }

    private static function ownTextWithoutNestedBlocks(Element $element): string
    {
        $parts = [];

        foreach ($element->childNodes as $child) {
            if ($child instanceof Element) {
                $tag = strtolower($child->localName);
                if (in_array($tag, self::FEED_BLOCK_TAGS, true)) {
                    continue;
                }
                if ($tag === 'br') {
                    $parts[] = ' ';

                    continue;
                }

                $parts[] = self::ownTextWithoutNestedBlocks($child);
            } elseif ($child instanceof Text) {
                $parts[] = $child->data;
            }
        }

        return implode('', $parts);
    }

    private static function extractByline(string $text): ?string
    {
        if (! preg_match('/^(?:written\s+)?by\s*:?\s+(.+)$/iu', $text, $matches)) {
            return null;
        }

        $name = trim($matches[1]);
        $length = mb_strlen($name, 'UTF-8');
        if ($length < 2 || $length > 100) {
            return null;
        }

        // Require an uppercase or caseless-script leading letter and reject sentence punctuation or digits.
        if (! preg_match('/^[\p{Lu}\p{Lo}]/u', $name) || preg_match('/\d|[!?。？！]/u', $name)) {
            return null;
        }

        if (str_ends_with($name, '.') && ! preg_match('/\b(?:Jr|Sr|[A-Z])\.$/u', $name)) {
            return null;
        }

        $words = preg_split('/\s+/u', $name) ?: [];
        if (count($words) > 10) {
            return null;
        }

        return $name;
    }
}
