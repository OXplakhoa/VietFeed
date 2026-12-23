<?php

namespace App\Support;

use Dom\Element;
use Dom\HTMLDocument;

class ArticleExtractor
{
    private const EXCLUDED_ANCESTORS = 'nav, footer, aside, header, figure:not([data-spacefinder-type$="KeyTakeawaysBlockElement"]), figcaption, script, style, noscript';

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
     * @return array<int, string>
     */
    private static function extractFromContainer(Element $container, int $minChars): array
    {
        $rawParagraphs = [];

        foreach ($container->querySelectorAll('p') as $paragraph) {
            if ($paragraph->closest(self::EXCLUDED_ANCESTORS) !== null) {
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
}
