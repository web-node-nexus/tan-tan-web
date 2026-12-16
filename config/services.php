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

    'twofactor' => [
        'api_key' => env('TWOFACTOR_API_KEY'),
        'template' => env('TWOFACTOR_SMS_TEMPLATE', 'OTP1'),
        'base_url' => env('TWOFACTOR_BASE_URL', 'https://2factor.in/API/V1'),
    ],

    'google' => [
        'maps_key' => env('GOOGLE_MAPS_API_KEY'),
    ],

    'firebase' => [
        'project_id' => env('FIREBASE_PROJECT_ID', 'apun-7f870'),
        // Absolute path, or path relative to backend/ (e.g. storage/app/firebase/service-account.json)
        'credentials' => env('FIREBASE_CREDENTIALS', 'storage/app/firebase/service-account.json'),
        // Optional inline JSON (takes precedence over file path)
        'credentials_json' => env('FIREBASE_CREDENTIALS_JSON'),
    ],

    'tantan' => [
        'ad_expiry_days' => (int) env('TANTAN_AD_EXPIRY_DAYS', 30),
        'free_ad_limit' => (int) env('TANTAN_FREE_AD_LIMIT', 2),
        'extra_ad_fee' => (float) env('TANTAN_EXTRA_AD_FEE', 9),
        'report_hide_threshold' => (int) env('TANTAN_AUTO_HIDE_REPORT_COUNT', 5),
    ],

];
