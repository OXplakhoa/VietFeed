<?php

return [
    'hosts' => [
        'news.web.nhk',
        'www.asahi.com',
        'www.jiji.com',
    ],

    'user_agent' => 'VietFeedBot/1.0 (+https://vietfeed.app)',

    'timeout_seconds' => 20,

    'max_body_bytes' => 3 * 1024 * 1024,

    'rate_limit' => [
        'requests' => 1,
        'per_seconds' => 2,
    ],
];
