<?php

return [
    'panel_timezone' => 'America/Sao_Paulo',

    'pending_media_hours' => 24,

    'max_pending_media' => 30,

    'panel_test_password' => env('PANEL_TEST_PASSWORD'),

    'store_webhook' => [
        'timeout_seconds' => 8,
        'connect_timeout_seconds' => 4,
        'max_response_bytes' => 10240,
        'stale_pending_minutes' => 2,
        'allow_private_hosts' => (bool) env('STORE_WEBHOOK_ALLOW_PRIVATE_HOSTS', false),
    ],

    'demo_store' => [
        'webhook_url' => env('DEMO_STORE_WEBHOOK_URL'),
        'webhook_key' => env('DEMO_STORE_WEBHOOK_KEY'),
    ],
];
