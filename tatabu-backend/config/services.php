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

    'salla' => [
        'client_id' => env('SALLA_OAUTH_CLIENT_ID'),
        'client_secret' => env('SALLA_OAUTH_CLIENT_SECRET'),
        'redirect' => env('SALLA_OAUTH_CLIENT_REDIRECT_URI'),
        'webhook_secret' => env('SALLA_WEBHOOK_SECRET'),
        'authorization_mode' => env('SALLA_AUTHORIZATION_MODE', 'easy'),
        'install_url' => env('SALLA_INSTALL_URL'),
    ],

    'zid' => [
        'client_id' => env('ZID_CLIENT_ID'),
        'client_secret' => env('ZID_CLIENT_SECRET'),
        'redirect' => env('ZID_REDIRECT_URI', env('APP_URL').'/oauth/zid/callback'),
        'webhook_user' => env('ZID_WEBHOOK_USER'),
        'webhook_password' => env('ZID_WEBHOOK_PASSWORD'),
        'install_url' => env('ZID_INSTALL_URL'),
    ],

    'tiktok' => [
        'app_id' => env('TIKTOK_APP_ID'),
        'app_secret' => env('TIKTOK_APP_SECRET'),
        'redirect' => env('TIKTOK_REDIRECT_URI', env('APP_URL').'/oauth/tiktok/callback'),
    ],

];
