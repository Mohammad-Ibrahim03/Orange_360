<?php

return [
    'branch' => env('ORANGE_BRANCH', 'amman'),
    'irbid_database' => env('DB_DATABASE') === 'orange360_demo'
        ? 'orange360_demo_irbid'
        : env('ORANGE_IRBID_DATABASE'),
    'ai_url' => env('ORANGE_AI_URL'),
    'ai_key' => env('ORANGE_AI_KEY'),
    'ai_model' => env('ORANGE_AI_MODEL'),
    'ai_requests_per_minute' => (int) env('ORANGE_AI_REQUESTS_PER_MINUTE', 5),
];

