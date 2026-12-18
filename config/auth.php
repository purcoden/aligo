<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | This option defines the default authentication "guard" and password
    | reset "broker" for your application. You may change these values
    | as required, but they're a perfect start for most applications.
    |
    */

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | 'web'      : session guard untuk USER panel admin (App\Models\User).
    |              Dipakai di seluruh routes/web.php di bawah prefix /admin.
    |
    | 'customer' : session guard TERPISAH untuk PELANGGAN storefront
    |              (App\Models\Customer). Sengaja tidak digabung dengan 'web'
    |              — satu kebocoran sesi tidak boleh menembus dua sisi
    |              sekaligus. Dipakai oleh Store\AuthController untuk login
    |              /register/logout berbasis session (halaman /masuk, /daftar),
    |              berdampingan dengan guard 'sanctum' yang sudah ada untuk
    |              /api/v1/* (dipakai aplikasi non-browser / token Bearer).
    |
    | Session dan Sanctum boleh hidup bersamaan untuk model yang sama:
    | Customer memakai trait HasApiTokens (untuk API) SEKALIGUS bisa login
    | lewat guard session ini (untuk halaman web storefront). Keduanya
    | independen — logout dari satu tidak memengaruhi yang lain.
    |
    */

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],

        'customer' => [
            'driver' => 'session',
            'provider' => 'customers',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Providers
    |--------------------------------------------------------------------------
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | If you have multiple user tables or models you may configure multiple
    | providers to represent the model / table. These providers may then
    | be assigned to any extra authentication guards you have defined.
    |
    | Supported: "database", "eloquent"
    |
    */

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => env('AUTH_MODEL', App\Models\User::class),
        ],

        'customers' => [
            'driver' => 'eloquent',
            'model' => App\Models\Customer::class,
        ],

        // 'users' => [
        //     'driver' => 'database',
        //     'table' => 'users',
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Resetting Passwords
    |--------------------------------------------------------------------------
    |
    | These configuration options specify the behavior of Laravel's password
    | reset functionality, including the table utilized for token storage
    | and the user provider that is invoked to actually retrieve users.
    |
    | The expiry time is the number of minutes that each reset token will be
    | considered valid. This security feature keeps tokens short-lived so
    | they have less time to be guessed. You may change this as needed.
    |
    | The throttle setting is the number of seconds a user must wait before
    | generating more password reset tokens. This prevents the user from
    | quickly generating a very large amount of password reset tokens.
    |
    */

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],

        // Belum dipakai — reset password pelanggan belum diimplementasikan
        // di paket ini (lihat catatan "Yang belum dikerjakan" di panduan).
        // Disiapkan di sini supaya tinggal aktif saat fiturnya dibangun.
        'customers' => [
            'provider' => 'customers',
            // Tabel terpisah dari broker admin: token reset pelanggan tidak boleh
            // dipakai/ditimpa di /admin/reset-password (email yang sama).
            'table' => 'customer_password_reset_tokens',
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Password Confirmation Timeout
    |--------------------------------------------------------------------------
    |
    | Here you may define the number of seconds before a password confirmation
    | window expires and users are asked to re-enter their password via the
    | confirmation screen. By default, the timeout lasts for three hours.
    |
    */

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

];
