<?php

return [
    'url' => env('STALWART_URL'),
    'api_key' => env('STALWART_API_KEY'),
    'webhook_secret' => env('STALWART_WEBHOOK_SECRET'),
    'metrics_token' => env('METRICS_TOKEN') ?: null,
];
