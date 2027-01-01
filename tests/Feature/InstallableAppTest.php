<?php

namespace Tests\Feature;

use Tests\TestCase;

class InstallableAppTest extends TestCase
{
    public function test_pages_are_installable_and_the_offline_page_stands_alone(): void
    {
        $manifest = json_decode(file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('standalone', $manifest['display']);
        foreach ($manifest['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim(parse_url($icon['src'], PHP_URL_PATH), '/')));
        }
        $this->assertFileExists(public_path('sw.js'));

        $this->get('/login')->assertOk()
            ->assertSee('rel="manifest"', false)
            ->assertSee('apple-touch-icon', false);

        $offline = $this->get('/offline')->assertOk()->assertSee('Bạn đang offline');
        // Served from the cache with no network: no external CSS, fonts or app bundle.
        $this->assertDoesNotMatchRegularExpression('#<(link|script)[^>]+(https?:|/build/)#', $offline->getContent());
    }
}
