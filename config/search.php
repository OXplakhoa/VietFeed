<?php

return [
    'driver' => env('SEARCH_DRIVER', 'like'), // like | redis | legacy
    'redis' => [
        'connection' => env('SEARCH_REDIS_CONNECTION', 'search'),
        'env_namespace' => env('SEARCH_ENV', env('APP_ENV', 'local') === 'production' ? 'demo' : 'dev'),
        'index_alias' => env('SEARCH_INDEX_ALIAS'),
        'key_prefix' => env('SEARCH_KEY_PREFIX'),
        'retention_days' => max(1, (int) env('SEARCH_RETENTION_DAYS', 30)),
        'hnsw_m' => max(4, (int) env('SEARCH_HNSW_M', 16)),
        'hnsw_ef_construction' => max(32, (int) env('SEARCH_HNSW_EF_CONSTRUCTION', 200)),
        'rrf_constant' => max(1, (int) env('SEARCH_RRF_CONSTANT', 60)),
        'rrf_window' => max(10, (int) env('SEARCH_RRF_WINDOW', 100)),
        'vsim_knn' => max(10, (int) env('SEARCH_VSIM_KNN', 50)),
    ],
    'fresh_half_life' => (float) env('SEARCH_FRESH_HALF_LIFE', env('VIETFEED_SEARCH_FRESH_HALF_LIFE', 3)),
    'like_topup_min' => max(0, (int) env('SEARCH_LIKE_TOPUP_MIN', 10)),
    'queue' => env('SEARCH_QUEUE', 'search'),
];
