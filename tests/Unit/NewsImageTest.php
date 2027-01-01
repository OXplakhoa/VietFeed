<?php

namespace Tests\Unit;

use App\Support\NewsImage;
use PHPUnit\Framework\TestCase;

class NewsImageTest extends TestCase
{
    public function test_offers_smaller_copies_from_servers_that_resize(): void
    {
        $tuoitre = NewsImage::srcset('https://cdn2.tuoitre.vn/thumb_w/1200/47158/2027/1/1/anh-1200-crop.jpg');
        $this->assertStringContainsString('https://cdn2.tuoitre.vn/thumb_w/320/47158/2027/1/1/anh-1200-crop.jpg 320w', $tuoitre);

        // The picture keeps its shape: 600x315 becomes 320x168.
        $thanhnien = NewsImage::srcset('https://images2.thanhnien.vn/zoom/600_315/52806/2027/1/1/anh.jpg');
        $this->assertStringContainsString('https://images2.thanhnien.vn/zoom/320_168/52806/2027/1/1/anh.jpg 320w', $thanhnien);

        $this->assertSame(
            'https://ichef.bbci.co.uk/ace/standard/240/cpsprodpb/x/live/a.jpg',
            NewsImage::atLeast('https://ichef.bbci.co.uk/ace/standard/976/cpsprodpb/x/live/a.jpg', 160),
        );
    }

    public function test_leaves_signed_unknown_and_missing_addresses_alone(): void
    {
        $signed = 'https://i1-vnexpress.vnecdn.net/2026/12/31/a.jpg?w=1200&h=0&q=100&s=YMWYDUgybLU5';

        $this->assertNull(NewsImage::srcset($signed));
        $this->assertSame($signed, NewsImage::atLeast($signed, 160));
        $this->assertNull(NewsImage::srcset('https://cdn2.tuoitre.vn/other/a.jpg'));
        $this->assertNull(NewsImage::srcset('https://cdn2.tuoitre.vn/thumb_w/1200/a, b.jpg'));
        $this->assertNull(NewsImage::srcset(null));
        $this->assertNull(NewsImage::atLeast(null, 160));
    }
}
