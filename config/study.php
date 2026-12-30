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

    // The papers on the newsstand at /hoc: publisher name in `sources` => the name the paper prints.
    'newsstand' => [
        'ja' => ['Asahi' => '朝日新聞', 'Jiji' => '時事通信', 'NHK' => 'NHK', 'Global Voices' => 'Global Voices'],
        'en' => ['The Guardian' => 'The Guardian', 'BBC' => 'BBC', 'The New York Times' => 'The New York Times', 'Global Voices' => 'Global Voices'],
    ],

    // Publishers whose fetched text may be shown in the public reader. Remove a line to switch one off.
    'reader_publishers' => [
        'The Guardian',
        'BBC',
        'Jiji',
        'Global Voices',
    ],

    // Not offered by "Chọn giúp mình": many Vietnamese networks cannot open bbc.com.
    'newsstand_not_random' => ['BBC'],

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
        // Off: words come from the offline dictionary, sentences from the browser's own translator.
        // On: anything the dictionary does not have is sent to Gemini (needs GEMINI_API_KEY).
        'ai' => (bool) env('STUDY_LOOKUP_AI', false),
        // null falls back to config('ai.gemini.model') at runtime.
        'model' => env('STUDY_LOOKUP_MODEL') ?: null,
        'daily_cap' => (int) env('STUDY_LOOKUP_DAILY_CAP', 200),
        'max_sentence_chars' => 400,
        'max_word_chars' => 30,
        'timeout' => 10,
    ],
];
