<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Support\SafeMailLog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;
use Throwable;

class PasswordResetLinkController extends Controller
{
    /**
     * Display the password reset link request view.
     */
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Handle an incoming password reset link request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email', 'max:190'],
        ]);

        // Batas per email (anti IP-rotation) + atomic lock + respons generik anti-enumeration.
        $emailHash = sha1(mb_strtolower(trim((string) $request->input('email'))));
        $emailKey = 'admin-password-reset-email:' . $emailHash;
        $emailDailyKey = 'admin-password-reset-email-daily:' . $emailHash;
        $lockKey = 'admin-password-reset-lock:' . $emailHash;
        $genericStatus = 'Bila alamat email terdaftar, tautan reset kata sandi telah dikirim.';

        if (
            RateLimiter::tooManyAttempts($emailKey, 3)
            || RateLimiter::tooManyAttempts($emailDailyKey, 6)
            || ! Cache::add($lockKey, 1, 10)
        ) {
            return back()->with('status', $genericStatus);
        }

        RateLimiter::hit($emailKey, 900);
        RateLimiter::hit($emailDailyKey, 86400);

        // We will send the password reset link to this user.
        try {
            Password::sendResetLink(
                $request->only('email')
            );
        } catch (Throwable $e) {
            SafeMailLog::error('mail.admin.password_reset_failed', $e);

            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'Layanan email sedang tidak tersedia. Coba lagi beberapa saat lagi.']);
        } finally {
            Cache::forget($lockKey);
        }

        return back()->with('status', $genericStatus);
    }
}
