<?php

return [
    'provider' => env('AI_PROVIDER', 'none'),
    'gemini' => [
        'key' => env('GEMINI_API_KEY', ''),
        'model' => env('GEMINI_MODEL', 'gemini-flash-lite-latest'),
        'thinking_level' => env('GEMINI_THINKING_LEVEL', ''),
        'embedding_model' => env('GEMINI_EMBEDDING_MODEL', 'gemini-embedding-2'),
        'embedding_dim' => max(64, min(3072, (int) env('GEMINI_EMBEDDING_DIM', 768))),
    ],
    'embedding' => [
        'daily_cap' => max(0, (int) env('AI_EMBED_DAILY_CAP', 5000)),
        'query_timeout_ms' => max(50, min(5000, (int) env('AI_EMBED_QUERY_TIMEOUT_MS', 400))),
        'doc_timeout_seconds' => max(1, min(30, (int) env('AI_EMBED_DOC_TIMEOUT_SECONDS', 10))),
        'query_cache_ttl_seconds' => max(0, (int) env('AI_EMBED_QUERY_CACHE_TTL', 600)),
    ],
    'openai' => [
        'base_url' => env('OPENAI_COMPAT_BASE_URL', ''),
        'key' => env('OPENAI_COMPAT_API_KEY', ''),
        'model' => env('OPENAI_COMPAT_MODEL', ''),
    ],
    'timeout_seconds' => max(1, min(60, (int) env('AI_TIMEOUT_SECONDS', 10))),
    'connect_timeout_seconds' => max(1, (int) env('AI_CONNECT_TIMEOUT_SECONDS', 3)),
    'max_evidence' => max(1, min(30, (int) env('AI_MAX_EVIDENCE', 8))),
    'dispatch_spacing_seconds' => max(0, (int) env('AI_DISPATCH_SPACING_SECONDS', 6)),
    'retry_delay_seconds' => max(0, (int) env('AI_RETRY_DELAY_SECONDS', 30)),
    'sync_retry_delay_seconds' => max(0, (int) env('AI_SYNC_RETRY_DELAY_SECONDS', 3)),
    'require_review' => (bool) env('AI_BRIEF_REQUIRE_REVIEW', true),
];
