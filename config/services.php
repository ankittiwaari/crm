<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    'whatsapp' => [
        // Meta Graph API version used for the WhatsApp Cloud API. Credentials live in the Business Profile.
        'graph_version' => env('WHATSAPP_GRAPH_VERSION', 'v26.0'),
        'graph_url' => env('WHATSAPP_GRAPH_URL', 'https://graph.facebook.com'),
    ],

    'social' => [
        // OAuth apps for publishing to your own social accounts. Account tokens live in social_accounts.
        'meta' => [
            'client_id' => env('META_APP_ID'),
            'client_secret' => env('META_APP_SECRET'),
            'graph_version' => env('META_GRAPH_VERSION', 'v26.0'),
            'graph_url' => env('META_GRAPH_URL', 'https://graph.facebook.com'),
        ],
        'linkedin' => [
            'client_id' => env('LINKEDIN_CLIENT_ID'),
            'client_secret' => env('LINKEDIN_CLIENT_SECRET'),
            'api_version' => env('LINKEDIN_API_VERSION', '202609'),
        ],
        'threads' => [
            // The Threads use case has its own app ID and secret (Meta app → Use cases → Threads API → Settings).
            'client_id' => env('THREADS_APP_ID'),
            'client_secret' => env('THREADS_APP_SECRET'),
            'api_version' => env('THREADS_API_VERSION', 'v1.0'),
            'api_url' => env('THREADS_API_URL', 'https://graph.threads.net'),
        ],
    ],

];
