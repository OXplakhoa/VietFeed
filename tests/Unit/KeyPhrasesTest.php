<?php

namespace Tests\Unit;

use App\Support\KeyPhrases;
use PHPUnit\Framework\TestCase;

class KeyPhrasesTest extends TestCase
{
    public function test_marks_times_places_and_figures_at_most_two_per_paragraph_and_each_once(): void
    {
        $html = KeyPhrases::mark([
            'Nước ngưng từ 22h ngày 23-12 đến 5h sáng 24-12 tại phường Tân Hòa, khoảng 300 triệu đồng.',
            'Người dân phường Tân Hòa được báo trước.',
            'Người dân phường Tân Hòa lấy nước miễn phí.',
        ]);

        $this->assertSame(2, substr_count($html[0], 'class="vf-key"'));
        $this->assertStringContainsString('<span class="vf-key">22h ngày 23-12 đến 5h sáng 24-12</span>', $html[0]);
        $this->assertStringContainsString('<span class="vf-key">khoảng 300 triệu đồng</span>', $html[0]);
        $this->assertStringContainsString('<span class="vf-key">phường Tân Hòa</span>', $html[1]);
        $this->assertStringNotContainsString('vf-key', $html[2]);
    }

    public function test_leaves_out_the_name_after_the_city_and_never_lets_markup_through(): void
    {
        $html = KeyPhrases::mark(['Bí thư TP.HCM Trần Quang Lâm nói <script>alert(1)</script> & tăng 18%.', "Hỏng \xB1 mã"]);

        $this->assertSame(
            'Bí thư <span class="vf-key">TP.HCM</span> Trần Quang Lâm nói &lt;script&gt;alert(1)&lt;/script&gt; &amp; tăng <span class="vf-key">18%</span>.',
            $html[0],
        );
        $this->assertStringNotContainsString('vf-key', $html[1]);
    }
}
