<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Mailer
    |--------------------------------------------------------------------------
    |
    | This option controls the default mailer that is used to send all email
    | messages unless another mailer is explicitly specified when sending
    | the message. All additional mailers can be configured within the
    | "mailers" array. Examples of each type of mailer are provided.
    |
    */

    'default' => env('MAIL_MAILER', 'log'),

    /*
    |--------------------------------------------------------------------------
    | Mailer Configurations
    |--------------------------------------------------------------------------
    |
    | Here you may configure all of the mailers used by your application plus
    | their respective settings. Several examples have been configured for
    | you and you are free to add your own as your application requires.
    |
    | Laravel supports a variety of mail "transport" drivers that can be used
    | when delivering an email. You may specify which one you're using for
    | your mailers below. You may also add additional mailers if needed.
    |
    | Supported: "smtp", "sendmail", "mailgun", "ses", "ses-v2",
    |            "postmark", "resend", "log", "array",
    |            "failover", "roundrobin"
    |
    */

    'mailers' => [

        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 2525),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => max(1, (int) (env('MAIL_TIMEOUT') ?: 10)),
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

        'ses' => [
            'transport' => 'ses',
        ],

        'postmark' => [
            'transport' => 'postmark',
            // 'message_stream_id' => env('POSTMARK_MESSAGE_STREAM_ID'),
            // 'client' => [
            //     'timeout' => 5,
            // ],
        ],

        'resend' => [
            'transport' => 'resend',
        ],

        'brevo' => [
            'transport' => 'brevo',
        ],

        'sendmail' => [
            'transport' => 'sendmail',
            'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i'),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        'array' => [
            'transport' => 'array',
        ],

        'failover' => [
            'transport' => 'resend_failover',
            'mailers' => [
                'resend',
                'brevo',
            ],
            'dedup_ttl_seconds' => max(30, (int) env('MAIL_DEDUP_TTL_SECONDS', 300)),
        ],

        'roundrobin' => [
            'transport' => 'roundrobin',
            'mailers' => [
                'ses',
                'postmark',
            ],
            'retry_after' => 60,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Global "From" Address
    |--------------------------------------------------------------------------
    |
    | You may wish for all emails sent by your application to be sent from
    | the same address. Here you may specify a name and address that is
    | used globally for all emails that are sent by your application.
    |
    */

    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'hello@example.com'),
        'name' => env('MAIL_FROM_NAME', 'Example'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Mail Security & Anti-Abuse Guard
    |--------------------------------------------------------------------------
    |
    | Pengaman terpusat untuk seluruh transport (Resend, Brevo, Failover):
    | - emergency_kill_switch: hentikan seluruh pengiriman keluar secara fail-closed.
    | - max_recipients / max_payload_bytes / max_attachments: cegah abuse payload/mass-send.
    | - rate_limit_enabled + batas per penerima, global, dan fallback burst ke Brevo.
    |
    */

    'security' => [
        'emergency_kill_switch' => (bool) env('MAIL_EMERGENCY_KILL_SWITCH', false),
        'rate_limit_enabled' => (bool) env('MAIL_SECURITY_RATE_LIMIT_ENABLED', true),
        'max_recipients' => max(1, (int) env('MAIL_SECURITY_MAX_RECIPIENTS', 10)),
        'max_subject_length' => max(32, (int) env('MAIL_SECURITY_MAX_SUBJECT_LENGTH', 255)),
        'max_payload_bytes' => max(1024, (int) env('MAIL_SECURITY_MAX_PAYLOAD_BYTES', 524288)),
        'max_attachments' => max(0, (int) env('MAIL_SECURITY_MAX_ATTACHMENTS', 5)),
        'max_attachment_bytes' => max(0, (int) env('MAIL_SECURITY_MAX_ATTACHMENT_BYTES', 5242880)),
        'per_recipient_hourly' => max(1, (int) env('MAIL_SECURITY_PER_RECIPIENT_HOURLY', 20)),
        'global_per_minute' => max(1, (int) env('MAIL_SECURITY_GLOBAL_PER_MINUTE', 60)),
        'global_daily' => max(1, (int) env('MAIL_SECURITY_GLOBAL_DAILY', 2000)),
        'fallback_per_minute' => max(1, (int) env('MAIL_SECURITY_FALLBACK_PER_MINUTE', 30)),
    ],

    /*
    |--------------------------------------------------------------------------
    | Markdown Mail Settings
    |--------------------------------------------------------------------------
    |
    | Theme ALIGO kustom di resources/views/vendor/mail/themes/default.css,
    | menggantikan tema bawaan Laravel — dipakai semua email @component('mail::message').
    |
    */

    'markdown' => [
        'theme' => 'default',
        'paths' => [
            resource_path('views/vendor/mail'),
        ],
    ],

];
