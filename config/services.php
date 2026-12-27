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
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],


    ],



        'openai' => [
        'key' => env('OPENAI_API_KEY'),
        'url' => env('OPENAI_BASE_URL', 'https://api.openai.com/v1'),
    ],

    // GitHub scan: public repositories only. The token is optional (no scopes needed):
    // without it GitHub allows 60 requests an hour per server, with it 5000.
    'github' => [
        'token' => env('GITHUB_TOKEN'),
        'url' => env('GITHUB_API_URL', 'https://api.github.com'),
        'raw_url' => 'https://raw.githubusercontent.com',
    ],

    'elevenlabs' => [
        'key' => env('ELEVENLABS_API_KEY'),
        'url' => env('ELEVENLABS_BASE_URL', 'https://api.elevenlabs.io/v1'),
    ],

];
