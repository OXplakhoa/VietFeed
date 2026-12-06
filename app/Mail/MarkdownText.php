<?php

namespace App\Mail;

/**
 * User-controlled text interpolated into a Markdown mail. Blade's {{ }} escapes HTML, but CommonMark still parses
 * the result, so a name like "[Nhận quà](https://evil.example)" would become a real link in a genuine mail.
 */
final class MarkdownText
{
    public static function escape(string $text): string
    {
        // One line only (no headings, lists or tables from injected newlines), then backslash-escape Markdown
        // punctuation. `<`, `>`, `&` and quotes are left to Blade's HTML escaping.
        $line = trim((string) preg_replace('/[\p{Cc}\p{Zl}\p{Zp}]+/u', ' ', $text));

        return (string) preg_replace('/([\\\\`*_{}\[\]()#+\-.!|~=:])/', '\\\\$1', $line);
    }
}
