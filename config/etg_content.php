<?php

return [
    'local_reader' => env('ETG_CONTENT_LOCAL_READER_ENABLED', false),
    'enabled' => env('ETG_CONTENT_ENABLED', false),
    'environment' => env('ETG_CONTENT_ENV'),
    'key_id' => env('ETG_CONTENT_KEY_ID'),
    'api_key' => env('ETG_CONTENT_API_KEY'),
    'filters' => env('ETG_CONTENT_FILTERS'),
    'languages' => env('ETG_CONTENT_LANGUAGES'),
    'interval_ms' => env('ETG_CONTENT_INTERVAL_MS'),
    'batch_size' => env('ETG_CONTENT_BATCH_SIZE', 10),
    'pages' => env('ETG_CONTENT_PAGES_PER_RUN', 5),
    'max_ids' => env('ETG_CONTENT_MAX_IDS', 1000),
    'max_rows' => env('ETG_CONTENT_MAX_TRANSLATIONS', 2000),
    'retries' => env('ETG_CONTENT_RETRIES', 2),
    'cron' => env('ETG_CONTENT_CRON'),
];
