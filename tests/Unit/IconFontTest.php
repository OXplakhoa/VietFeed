<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class IconFontTest extends TestCase
{
    /** The icon font holds only the listed icons: one that is missing shows nothing at all, without any error. */
    public function test_every_icon_the_code_names_is_in_the_icon_font(): void
    {
        $root = dirname(__DIR__, 2);
        $styles = (string) file_get_contents("$root/resources/css/icons.css");
        $missing = [];
        foreach (["$root/resources/views", "$root/resources/js", "$root/app"] as $folder) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                preg_match_all('/(?<![\w-])bi-([a-z0-9]+(?:-[a-z0-9]+)*)(?![\w-])/', (string) file_get_contents($file->getPathname()), $found);
                foreach ($found[1] as $icon) {
                    if (! str_contains($styles, ".bi-$icon::before")) {
                        $missing[$icon] = $file->getFilename();
                    }
                }
            }
        }

        $this->assertSame([], $missing, 'Add the names to scripts/fonts/icons.txt and run scripts/fonts/build.py.');
    }
}
