<?php

return [
    'panel_timezone' => 'America/Sao_Paulo',

    'pending_media_hours' => 24,

    'qr_link_base' => env('QR_LINK_BASE', 'https://aprov-web.vercel.app/q'),

    'password_reset_link_base' => env('PASSWORD_RESET_LINK_BASE', 'https://aprov-web.vercel.app/redefinir-senha'),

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

    'antifraud' => [
        'reward_hold_days' => 3,
        'verified_reward_hold_days' => 1,
        'verified_xp_bonus' => 10,
        'daily_review_limit' => 5,
        'strike_days' => 90,
        'strikes_to_block' => 3,
        'block_days' => 7,
        'strikes_to_flag' => 5,
    ],

    'guided_camera' => [
        'url' => env('CV_SERVICE_URL'),
        'key' => env('CV_SERVICE_KEY'),
        'timeout_seconds' => 3,
        'max_frame_kb' => 1024,
    ],
];
