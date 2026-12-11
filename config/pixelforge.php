<?php

declare(strict_types=1);

return [

    'base_url' => env('PIXELFORGE_BASE_URL', 'https://pixelforge.promptedit.dev/v1'),

    'api_key' => env('PIXELFORGE_API_KEY'),

    'timeout_in_seconds' => (int) env('PIXELFORGE_TIMEOUT_IN_SECONDS', 15),

    'webhook_signing_secret' => env('PIXELFORGE_WEBHOOK_SIGNING_SECRET'),

    'webhook_tolerance_in_seconds' => (int) env('PIXELFORGE_WEBHOOK_TOLERANCE_IN_SECONDS', 300),

    'usage_max_range_in_days' => 92,

    // Pixelforge allows 500 a UTC day per account, shared by every key, so leave room for local testing.
    'daily_generation_limit' => (int) env('PIXELFORGE_DAILY_GENERATION_LIMIT', 400),

    'requests_per_minute' => [
        'generations' => 10,
        'estimates' => 60,
        'credits' => 5,
    ],

    'registrations_per_hour' => 3,

];
