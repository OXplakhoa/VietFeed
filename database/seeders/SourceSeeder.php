<?php

namespace Database\Seeders;

use App\Content\Edition;
use App\Models\Category;
use App\Models\Source;
use Illuminate\Database\Seeder;

class SourceSeeder extends Seeder
{
    public function run(): void
    {
        // Resolve category IDs once
        $cats = Category::pluck('id', 'slug');

        $sources = [
            // ── VnExpress (prestige 5) ─────────────────────────────────────────
            [
                'name' => 'VnExpress – Thời sự',
                'url' => 'https://vnexpress.net',
                'feed_url' => 'https://vnexpress.net/rss/thoi-su.rss',
                'logo_url' => 'https://s1.vnecdn.net/vnexpress/restapi/i/v526/logo_vne_desktop.svg',
                'category_slug' => 'thoi-su',
                'prestige' => 5,
            ],
            [
                'name' => 'VnExpress – Thế giới',
                'url' => 'https://vnexpress.net',
                'feed_url' => 'https://vnexpress.net/rss/the-gioi.rss',
                'logo_url' => 'https://s1.vnecdn.net/vnexpress/restapi/i/v526/logo_vne_desktop.svg',
                'category_slug' => 'the-gioi',
                'prestige' => 5,
            ],
            [
                'name' => 'VnExpress – Kinh doanh',
                'url' => 'https://vnexpress.net',
                'feed_url' => 'https://vnexpress.net/rss/kinh-doanh.rss',
                'logo_url' => 'https://s1.vnecdn.net/vnexpress/restapi/i/v526/logo_vne_desktop.svg',
                'category_slug' => 'kinh-doanh',
                'prestige' => 5,
            ],
            [
                'name' => 'VnExpress – Công nghệ',
                'url' => 'https://vnexpress.net',
                'feed_url' => 'https://vnexpress.net/rss/cong-nghe.rss',
                'logo_url' => 'https://s1.vnecdn.net/vnexpress/restapi/i/v526/logo_vne_desktop.svg',
                'category_slug' => 'cong-nghe',
                'prestige' => 5,
            ],
            [
                'name' => 'VnExpress – Thể thao',
                'url' => 'https://vnexpress.net',
                'feed_url' => 'https://vnexpress.net/rss/the-thao.rss',
                'logo_url' => 'https://s1.vnecdn.net/vnexpress/restapi/i/v526/logo_vne_desktop.svg',
                'category_slug' => 'the-thao',
                'prestige' => 5,
            ],
            [
                'name' => 'VnExpress – Giải trí',
                'url' => 'https://vnexpress.net',
                'feed_url' => 'https://vnexpress.net/rss/giai-tri.rss',
                'logo_url' => 'https://s1.vnecdn.net/vnexpress/restapi/i/v526/logo_vne_desktop.svg',
                'category_slug' => 'giai-tri',
                'prestige' => 5,
            ],
            [
                'name' => 'VnExpress – Sức khỏe',
                'url' => 'https://vnexpress.net',
                'feed_url' => 'https://vnexpress.net/rss/suc-khoe.rss',
                'logo_url' => 'https://s1.vnecdn.net/vnexpress/restapi/i/v526/logo_vne_desktop.svg',
                'category_slug' => 'suc-khoe',
                'prestige' => 5,
            ],
            [
                'name' => 'VnExpress – Giáo dục',
                'url' => 'https://vnexpress.net',
                'feed_url' => 'https://vnexpress.net/rss/giao-duc.rss',
                'logo_url' => 'https://s1.vnecdn.net/vnexpress/restapi/i/v526/logo_vne_desktop.svg',
                'category_slug' => 'giao-duc',
                'prestige' => 5,
            ],

            // ── Tuổi Trẻ (prestige 5) ──────────────────────────────────────────
            [
                'name' => 'Tuổi Trẻ – Thời sự',
                'url' => 'https://tuoitre.vn',
                'feed_url' => 'https://tuoitre.vn/rss/thoi-su.rss',
                'logo_url' => null,
                'category_slug' => 'thoi-su',
                'prestige' => 5,
            ],
            [
                'name' => 'Tuổi Trẻ – Thế giới',
                'url' => 'https://tuoitre.vn',
                'feed_url' => 'https://tuoitre.vn/rss/the-gioi.rss',
                'logo_url' => null,
                'category_slug' => 'the-gioi',
                'prestige' => 5,
            ],
            [
                'name' => 'Tuổi Trẻ – Kinh tế',
                'url' => 'https://tuoitre.vn',
                'feed_url' => 'https://tuoitre.vn/rss/kinh-doanh.rss',
                'logo_url' => null,
                'category_slug' => 'kinh-doanh',
                'prestige' => 5,
            ],
            [
                'name' => 'Tuổi Trẻ – Công nghệ',
                'url' => 'https://tuoitre.vn',
                'feed_url' => 'https://tuoitre.vn/rss/nhip-song-so.rss',
                'logo_url' => null,
                'category_slug' => 'cong-nghe',
                'prestige' => 5,
            ],
            [
                'name' => 'Tuổi Trẻ – Thể thao',
                'url' => 'https://tuoitre.vn',
                'feed_url' => 'https://tuoitre.vn/rss/the-thao.rss',
                'logo_url' => null,
                'category_slug' => 'the-thao',
                'prestige' => 5,
            ],
            [
                'name' => 'Tuổi Trẻ – Giải trí',
                'url' => 'https://tuoitre.vn',
                'feed_url' => 'https://tuoitre.vn/rss/giai-tri.rss',
                'logo_url' => null,
                'category_slug' => 'giai-tri',
                'prestige' => 5,
            ],

            // ── Thanh Niên (prestige 4) ────────────────────────────────────────
            [
                'name' => 'Thanh Niên – Thời sự',
                'url' => 'https://thanhnien.vn',
                'feed_url' => 'https://thanhnien.vn/rss/thoi-su.rss',
                'logo_url' => null,
                'category_slug' => 'thoi-su',
                'prestige' => 4,
            ],
            [
                'name' => 'Thanh Niên – Thế giới',
                'url' => 'https://thanhnien.vn',
                'feed_url' => 'https://thanhnien.vn/rss/the-gioi.rss',
                'logo_url' => null,
                'category_slug' => 'the-gioi',
                'prestige' => 4,
            ],
            [
                'name' => 'Thanh Niên – Công nghệ',
                'url' => 'https://thanhnien.vn',
                'feed_url' => 'https://thanhnien.vn/rss/cong-nghe.rss',
                'logo_url' => null,
                'category_slug' => 'cong-nghe',
                'prestige' => 4,
            ],
            [
                'name' => 'Thanh Niên – Thể thao',
                'url' => 'https://thanhnien.vn',
                'feed_url' => 'https://thanhnien.vn/rss/the-thao.rss',
                'logo_url' => null,
                'category_slug' => 'the-thao',
                'prestige' => 4,
            ],

            // ── Dân Trí (prestige 4) ───────────────────────────────────────────
            [
                'name' => 'Dân Trí – Thời sự',
                'url' => 'https://dantri.com.vn',
                'feed_url' => 'https://dantri.com.vn/rss/thoi-su.rss',
                'logo_url' => null,
                'category_slug' => 'thoi-su',
                'prestige' => 4,
            ],
            [
                'name' => 'Dân Trí – Kinh doanh',
                'url' => 'https://dantri.com.vn',
                'feed_url' => 'https://dantri.com.vn/rss/kinh-doanh.rss',
                'logo_url' => null,
                'category_slug' => 'kinh-doanh',
                'prestige' => 4,
            ],
            [
                'name' => 'Dân Trí – Sức khỏe',
                'url' => 'https://dantri.com.vn',
                'feed_url' => 'https://dantri.com.vn/rss/suc-khoe.rss',
                'logo_url' => null,
                'category_slug' => 'suc-khoe',
                'prestige' => 4,
            ],
            [
                'name' => 'Dân Trí – Giáo dục',
                'url' => 'https://dantri.com.vn',
                'feed_url' => 'https://dantri.com.vn/rss/giao-duc.rss',
                'logo_url' => null,
                'category_slug' => 'giao-duc',
                'prestige' => 4,
            ],
            [
                'name' => 'Dân Trí – Giải trí',
                'url' => 'https://dantri.com.vn',
                'feed_url' => 'https://dantri.com.vn/rss/giai-tri.rss',
                'logo_url' => null,
                'category_slug' => 'giai-tri',
                'prestige' => 4,
            ],

            // ── VietNamNet (prestige 4) ────────────────────────────────────────
            [
                'name' => 'VietNamNet – Thời sự',
                'url' => 'https://vietnamnet.vn',
                'feed_url' => 'https://vietnamnet.vn/rss/thoi-su.rss',
                'logo_url' => null,
                'category_slug' => 'thoi-su',
                'prestige' => 4,
            ],
            [
                'name' => 'VietNamNet – Kinh doanh',
                'url' => 'https://vietnamnet.vn',
                'feed_url' => 'https://vietnamnet.vn/rss/kinh-doanh.rss',
                'logo_url' => null,
                'category_slug' => 'kinh-doanh',
                'prestige' => 4,
            ],
            [
                'name' => 'VietNamNet – Công nghệ',
                'url' => 'https://vietnamnet.vn',
                'feed_url' => 'https://vietnamnet.vn/cong-nghe.rss',
                'logo_url' => null,
                'category_slug' => 'cong-nghe',
                'prestige' => 4,
            ],

            // ── Ấn bản Quốc tế: public RSS of international papers (ADR 0001) ──
            [
                'name' => 'BBC – Thế giới',
                'url' => 'https://www.bbc.com',
                'feed_url' => 'https://feeds.bbci.co.uk/news/world/rss.xml',
                'logo_url' => null,
                'category_slug' => 'the-gioi',
                'prestige' => 5,
                'edition' => Edition::QUOC_TE,
            ],
            [
                'name' => 'BBC – Kinh doanh',
                'url' => 'https://www.bbc.com',
                'feed_url' => 'https://feeds.bbci.co.uk/news/business/rss.xml',
                'logo_url' => null,
                'category_slug' => 'kinh-doanh',
                'prestige' => 5,
                'edition' => Edition::QUOC_TE,
            ],
            [
                'name' => 'BBC – Công nghệ',
                'url' => 'https://www.bbc.com',
                'feed_url' => 'https://feeds.bbci.co.uk/news/technology/rss.xml',
                'logo_url' => null,
                'category_slug' => 'cong-nghe',
                'prestige' => 5,
                'edition' => Edition::QUOC_TE,
            ],
            [
                'name' => 'BBC – Sức khỏe',
                'url' => 'https://www.bbc.com',
                'feed_url' => 'https://feeds.bbci.co.uk/news/health/rss.xml',
                'logo_url' => null,
                'category_slug' => 'suc-khoe',
                'prestige' => 5,
                'edition' => Edition::QUOC_TE,
            ],
            [
                'name' => 'BBC – Giải trí',
                'url' => 'https://www.bbc.com',
                'feed_url' => 'https://feeds.bbci.co.uk/news/entertainment_and_arts/rss.xml',
                'logo_url' => null,
                'category_slug' => 'giai-tri',
                'prestige' => 5,
                'edition' => Edition::QUOC_TE,
            ],
            [
                'name' => 'BBC – Thể thao',
                'url' => 'https://www.bbc.com',
                'feed_url' => 'https://feeds.bbci.co.uk/sport/rss.xml',
                'logo_url' => null,
                'category_slug' => 'the-thao',
                'prestige' => 5,
                'edition' => Edition::QUOC_TE,
            ],
            [
                'name' => 'The Guardian – Thế giới',
                'url' => 'https://www.theguardian.com',
                'feed_url' => 'https://www.theguardian.com/world/rss',
                'logo_url' => null,
                'category_slug' => 'the-gioi',
                'prestige' => 5,
                'edition' => Edition::QUOC_TE,
            ],
            [
                'name' => 'The Guardian – Công nghệ',
                'url' => 'https://www.theguardian.com',
                'feed_url' => 'https://www.theguardian.com/technology/rss',
                'logo_url' => null,
                'category_slug' => 'cong-nghe',
                'prestige' => 5,
                'edition' => Edition::QUOC_TE,
            ],
            [
                'name' => 'The Guardian – Kinh doanh',
                'url' => 'https://www.theguardian.com',
                'feed_url' => 'https://www.theguardian.com/business/rss',
                'logo_url' => null,
                'category_slug' => 'kinh-doanh',
                'prestige' => 5,
                'edition' => Edition::QUOC_TE,
            ],
            [
                'name' => 'The Guardian – Thể thao',
                'url' => 'https://www.theguardian.com',
                'feed_url' => 'https://www.theguardian.com/sport/rss',
                'logo_url' => null,
                'category_slug' => 'the-thao',
                'prestige' => 4,
                'edition' => Edition::QUOC_TE,
            ],
            [
                'name' => 'The Guardian – Giáo dục',
                'url' => 'https://www.theguardian.com',
                'feed_url' => 'https://www.theguardian.com/education/rss',
                'logo_url' => null,
                'category_slug' => 'giao-duc',
                'prestige' => 4,
                'edition' => Edition::QUOC_TE,
            ],
            [
                'name' => 'The New York Times – Thế giới',
                'url' => 'https://www.nytimes.com',
                'feed_url' => 'https://rss.nytimes.com/services/xml/rss/nyt/World.xml',
                'logo_url' => null,
                'category_slug' => 'the-gioi',
                'prestige' => 5,
                'edition' => Edition::QUOC_TE,
            ],
            [
                'name' => 'The New York Times – Công nghệ',
                'url' => 'https://www.nytimes.com',
                'feed_url' => 'https://rss.nytimes.com/services/xml/rss/nyt/Technology.xml',
                'logo_url' => null,
                'category_slug' => 'cong-nghe',
                'prestige' => 5,
                'edition' => Edition::QUOC_TE,
            ],
            [
                'name' => 'The New York Times – Sức khỏe',
                'url' => 'https://www.nytimes.com',
                'feed_url' => 'https://rss.nytimes.com/services/xml/rss/nyt/Health.xml',
                'logo_url' => null,
                'category_slug' => 'suc-khoe',
                'prestige' => 5,
                'edition' => Edition::QUOC_TE,
            ],
            [
                'name' => 'Global Voices – Thế giới',
                'url' => 'https://globalvoices.org',
                'feed_url' => 'https://globalvoices.org/feed/',
                'logo_url' => null,
                'category_slug' => 'the-gioi',
                'prestige' => 4,
                'edition' => Edition::QUOC_TE,
            ],

            // ── Ấn bản Nhật Bản: public RSS of Japanese papers (ADR 0001) ──
            [
                'name' => 'NHK – Thời sự',
                'url' => 'https://news.web.nhk',
                'feed_url' => 'https://news.web.nhk/n-data/conf/na/rss/cat1.xml',
                'logo_url' => null,
                'category_slug' => 'thoi-su',
                'prestige' => 5,
                'edition' => Edition::NHAT_BAN,
            ],
            [
                'name' => 'NHK – Chính trị',
                'url' => 'https://news.web.nhk',
                'feed_url' => 'https://news.web.nhk/n-data/conf/na/rss/cat4.xml',
                'logo_url' => null,
                'category_slug' => 'thoi-su',
                'prestige' => 5,
                'edition' => Edition::NHAT_BAN,
            ],
            [
                'name' => 'NHK – Kinh doanh',
                'url' => 'https://news.web.nhk',
                'feed_url' => 'https://news.web.nhk/n-data/conf/na/rss/cat5.xml',
                'logo_url' => null,
                'category_slug' => 'kinh-doanh',
                'prestige' => 5,
                'edition' => Edition::NHAT_BAN,
            ],
            [
                'name' => 'NHK – Thế giới',
                'url' => 'https://news.web.nhk',
                'feed_url' => 'https://news.web.nhk/n-data/conf/na/rss/cat6.xml',
                'logo_url' => null,
                'category_slug' => 'the-gioi',
                'prestige' => 5,
                'edition' => Edition::NHAT_BAN,
            ],
            [
                'name' => 'NHK – Khoa học',
                'url' => 'https://news.web.nhk',
                'feed_url' => 'https://news.web.nhk/n-data/conf/na/rss/cat3.xml',
                'logo_url' => null,
                'category_slug' => 'cong-nghe',
                'prestige' => 5,
                'edition' => Edition::NHAT_BAN,
            ],
            [
                'name' => 'NHK – Thể thao',
                'url' => 'https://news.web.nhk',
                'feed_url' => 'https://news.web.nhk/n-data/conf/na/rss/cat7.xml',
                'logo_url' => null,
                'category_slug' => 'the-thao',
                'prestige' => 5,
                'edition' => Edition::NHAT_BAN,
            ],
            [
                'name' => 'Asahi – Tin chính',
                'url' => 'https://www.asahi.com',
                'feed_url' => 'https://www.asahi.com/rss/asahi/newsheadlines.rdf',
                'logo_url' => null,
                'category_slug' => 'thoi-su',
                'prestige' => 5,
                'edition' => Edition::NHAT_BAN,
            ],
            [
                'name' => 'Jiji – Đọc nhiều',
                'url' => 'https://www.jiji.com',
                'feed_url' => 'https://www.jiji.com/rss/ranking.rdf',
                'logo_url' => null,
                'category_slug' => 'thoi-su',
                'prestige' => 4,
                'edition' => Edition::NHAT_BAN,
            ],
            [
                'name' => 'Global Voices – Tiếng Nhật',
                'url' => 'https://jp.globalvoices.org',
                'feed_url' => 'https://jp.globalvoices.org/feed/',
                'logo_url' => null,
                'category_slug' => 'the-gioi',
                'prestige' => 4,
                'edition' => Edition::NHAT_BAN,
            ],
        ];

        foreach ($sources as $data) {
            $categoryId = $cats[$data['category_slug']] ?? null;
            if (! $categoryId) {
                continue;
            }

            Source::updateOrCreate(
                ['feed_url' => $data['feed_url']],
                [
                    'name' => $data['name'],
                    'url' => $data['url'],
                    'logo_url' => $data['logo_url'],
                    'category_id' => $categoryId,
                    'is_active' => true,
                    'prestige' => $data['prestige'] ?? 3,
                    'edition' => $data['edition'] ?? Edition::VIET_NAM,
                ]
            );
        }
    }
}
