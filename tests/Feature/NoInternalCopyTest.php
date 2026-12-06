<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * DESIGN.md › Copy: reader-facing pages never show demo/test notices or plumbing.
 */
class NoInternalCopyTest extends TestCase
{
    public function test_public_pages_show_no_demo_or_test_notices(): void
    {
        foreach (['/', '/login', '/pricing'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();

            foreach (['4242', 'sandbox', 'Bản demo', 'thử nghiệm', 'nguồn RSS'] as $needle) {
                $this->assertStringNotContainsStringIgnoringCase($needle, $html, "{$url} shows \"{$needle}\"");
            }
        }
    }
}
