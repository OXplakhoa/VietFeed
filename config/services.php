<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'exchangerate' => [
        'key' => env('EXCHANGERATE_API_KEY', ''),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

    // External ranked search service (vietfeed-search: Hadoop MapReduce inverted index, TF-IDF/BM25).
    // Off by default; when off, down or slow, search falls back to the LIKE query.
    'vietfeed_search' => [
        'enabled' => (bool) env('VIETFEED_SEARCH_ENABLED', false),
        'url' => env('VIETFEED_SEARCH_URL', 'http://127.0.0.1:8090'),
        'corpus' => env('VIETFEED_SEARCH_CORPUS', 'vietfeed'),
        'timeout' => (float) env('VIETFEED_SEARCH_TIMEOUT', 0.8),
        'connect_timeout' => (float) env('VIETFEED_SEARCH_CONNECT_TIMEOUT', 0.3),
        // Freshness boost for /search: score × (0.5 + 0.5 × 0.5^(age_days / half_life)). 0 turns it off.
        'fresh_half_life' => (float) env('VIETFEED_SEARCH_FRESH_HALF_LIFE', 3),
    ],

    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'pro_price_id' => env('STRIPE_PRO_PRICE_ID'),
    ],

];
