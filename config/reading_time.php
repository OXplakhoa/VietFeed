<?php

return [
    'hosts' => [
        'vnexpress.net' => 'article.fck_detail',
        'tuoitre.vn' => 'div.detail-content',
        'thanhnien.vn' => 'div.detail-content',
        'vietnamnet.vn' => 'div.maincontent',
        'dantri.com.vn' => 'article',
        'bbc.co.uk' => 'article',
        'bbc.com' => 'article',
        'theguardian.com' => 'div[data-gu-name=body]',
        'jiji.com' => 'div.ArticleText',
    ],

    'excluded_paths' => [
        'bbc.co.uk' => ['/videos/', '/iplayer/', '/sounds/', '/live/', '/av/'],
        'bbc.com' => ['/videos/', '/iplayer/', '/sounds/', '/live/', '/av/'],
        'theguardian.com' => ['/live/', '/video/', '/audio/', '/gallery/'],
        'dantri.com.vn' => ['/dt360/'],
    ],

    'fallback_selectors' => [
        '[itemprop="articleBody"]',
        'article',
    ],

    'words_per_minute' => 220,

    'min_words' => 80,

    'user_agent' => 'VietFeedBot/1.0 (+https://vietfeed.app)',

    'timeout_seconds' => 10,

    'max_body_bytes' => 3 * 1024 * 1024,

    'rate_limit' => [
        'requests' => 1,
        'per_seconds' => 2,
    ],
];
