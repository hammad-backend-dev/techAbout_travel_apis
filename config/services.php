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
'partner' => [
    'key' => env('API_PARTNER_KEY'),
],
'psp' => [
    'url' => env('PSP_URL', 'http://127.0.0.1:8000'),
    'webhook_secret' => env('PSP_WEBHOOK_SECRET'),
],

'airline' => [
    'url' => env('AIRLINE_URL', 'http://127.0.0.1:8000'),
    'timeout' => env('AIRLINE_TIMEOUT', 3),
    'retry_times' => env('AIRLINE_RETRY_TIMES', 1),
            // normal / slow / flaky
        'mode' => env('AIRLINE_MODE', 'normal'),

],
];
