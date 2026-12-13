<?php

return [
    // Shares the worker queue for slow publisher-page fetches, so feed fetches on `default` never wait.
    'queue' => 'images',

    'hosts' => [
        'bbc.com' => 'article',
        'bbc.co.uk' => 'article',
        'learningenglish.voanews.com' => 'div.wsw',
        'voanews.com' => 'div.wsw',
    ],

    'fallback_selectors' => [
        'main',
        'article',
    ],

    'min_paragraph_chars' => 20,

    'max_title_chars' => 300,

    'max_paragraphs' => 200,

    'max_total_chars' => 40000,

    'user_agent' => 'VietFeedBot/1.0 (+https://vietfeed.app)',

    'timeout_seconds' => 10,

    'max_body_bytes' => 3 * 1024 * 1024,

    'rate_limit' => [
        'requests' => 1,
        'per_seconds' => 2,
    ],

    'lookup' => [
        // null falls back to config('ai.gemini.model') at runtime.
        'model' => env('STUDY_LOOKUP_MODEL') ?: null,
        'daily_cap' => (int) env('STUDY_LOOKUP_DAILY_CAP', 200),
        'max_sentence_chars' => 400,
        'max_word_chars' => 30,
        'timeout' => 10,
    ],
];
