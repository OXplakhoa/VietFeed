<?php

// Local NoSQL connection stubs (Gate 1 / GitHub #1).
// Env-based only: no secrets committed. Placeholders live in .env.example;
// throwaway dev-defaults live in docker-compose.yml (local-only, 127.0.0.1).
// No client libraries are wired yet (T2 spikes Cassandra first).

return [

    'api_tokens' => [
        'access_ttl_seconds' => env('AUTH_ACCESS_TOKEN_TTL_SECONDS', 900),
        'refresh_ttl_seconds' => env('AUTH_REFRESH_TOKEN_TTL_SECONDS', 2592000),
    ],

    'mongo' => [
        'host' => env('MONGO_HOST', '127.0.0.1'),
        'port' => env('MONGO_PORT', 27017),
        'username' => env('MONGO_ROOT_USER'),
        'password' => env('MONGO_ROOT_PASSWORD'),
        'database' => env('MONGO_DB', 'vietfeed'),
    ],

    'cassandra' => [
        // Local CQL runs WITHOUT auth (loopback-bound dev default, see docker-compose.yml).
        'host' => env('CASSANDRA_HOST', '127.0.0.1'),
        'port' => env('CASSANDRA_PORT', 9042),
        'cluster' => env('CASSANDRA_CLUSTER_NAME', 'vietfeed'),
        'keyspace' => env('CASSANDRA_KEYSPACE', 'vietfeed'),
    ],

    'neo4j' => [
        'host' => env('NEO4J_HOST', '127.0.0.1'),
        'bolt_port' => env('NEO4J_BOLT_PORT', 7687),
        'http_port' => env('NEO4J_HTTP_PORT', 7474),
        'username' => env('NEO4J_USER'),
        'password' => env('NEO4J_PASSWORD'),
        'connect_timeout' => (float) env('NEO4J_CONNECT_TIMEOUT', 2.0),
        'socket_timeout' => (float) env('NEO4J_SOCKET_TIMEOUT', 5.0),
        'read_timeout' => (float) env('NEO4J_READ_TIMEOUT', 3.0),
    ],

    // Backoff base; production default 1s, exponential to 16s, at most five attempts.
    'story_retry_ms' => env('STORY_RETRY_MS', 1000),

    // Gate 9b: moderation audit stream consumer backoff base (same policy as Story).
    'moderation_retry_ms' => env('MODERATION_RETRY_MS', 1000),

    'redis_nosql' => [
        // Ephemeral interaction processing, separate from sessions DB0 and cache DB1.
        'host' => env('REDIS_HOST', '127.0.0.1'),
        'port' => env('REDIS_PORT', 6379),
        'password' => env('REDIS_PASSWORD'),
        'database' => env('REDIS_NOSQL_DB', 2),
    ],

];
