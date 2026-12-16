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
        'endpoint' => env('RESEND_API_ENDPOINT', 'https://api.resend.com/emails'),
        'timeout' => max(1, (int) (env('RESEND_TIMEOUT') ?: env('MAIL_TIMEOUT', 10))),
        'from_email' => env('RESEND_FROM_EMAIL') ?: env('RESEND_SENDER_EMAIL') ?: env('MAIL_FROM_ADDRESS'),
        'from_name' => env('RESEND_FROM_NAME') ?: env('RESEND_SENDER_NAME') ?: env('MAIL_FROM_NAME'),
    ],

    'brevo' => [
        'api_key' => env('BREVO_API_KEY'),
        'endpoint' => env('BREVO_API_ENDPOINT', 'https://api.brevo.com/v3/smtp/email'),
        'timeout' => max(1, (int) (env('BREVO_TIMEOUT') ?: env('MAIL_TIMEOUT', 10))),
        'sender_email' => env('BREVO_SENDER_EMAIL') ?: env('MAIL_FROM_ADDRESS'),
        'sender_name' => env('BREVO_SENDER_NAME') ?: env('MAIL_FROM_NAME'),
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

];
