<?php

namespace App\Services\Security;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Verifikasi server-side Cloudflare Turnstile (siteverify).
 *
 * Hanya dipakai pada form autentikasi publik yang rawan spam/abuse
 * (/masuk, /daftar, /lupa-password, /admin/login) dan TIDAK PERNAH dipakai
 * pada alur checkout, pembayaran, invoice, webhook, atau H2H/API.
 */
class TurnstileVerifier
{
    public const FIELD_NAME = 'cf-turnstile-response';

    public function isEnabled(): bool
    {
        return (bool) config('turnstile.enabled', false)
            && $this->siteKey() !== ''
            && $this->secretKey() !== '';
    }

    public function siteKey(): string
    {
        return trim((string) config('turnstile.site_key', ''));
    }

    private function secretKey(): string
    {
        return trim((string) config('turnstile.secret_key', ''));
    }

    /**
     * Memverifikasi token Turnstile dari request.
     * Melempar ValidationException bila verifikasi gagal (fail-closed).
     *
     * @throws ValidationException
     */
    public function verify(Request $request, string $expectedAction, string $errorField = self::FIELD_NAME): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $token = $request->input(self::FIELD_NAME);

        if (! is_string($token) || trim($token) === '' || strlen($token) > 2048) {
            throw ValidationException::withMessages([
                $errorField => 'Verifikasi keamanan belum selesai. Silakan tunggu sebentar lalu coba lagi.',
            ]);
        }

        $verifyUrl = (string) config('turnstile.verify_url', 'https://challenges.cloudflare.com/turnstile/v0/siteverify');
        $timeout = max(2, (int) config('turnstile.timeout', 5));

        try {
            $response = Http::asForm()
                ->timeout($timeout)
                ->post($verifyUrl, [
                    'secret' => $this->secretKey(),
                    'response' => trim($token),
                    'remoteip' => (string) $request->ip(),
                ]);
        } catch (Throwable $e) {
            Log::warning('turnstile.siteverify.network_error', [
                'action' => $expectedAction,
                'ip' => $request->ip(),
                'error' => $e->getMessage(),
            ]);

            throw ValidationException::withMessages([
                $errorField => 'Verifikasi keamanan sedang mengalami gangguan sementara. Silakan muat ulang halaman dan coba lagi.',
            ]);
        }

        if (! $response->successful()) {
            Log::warning('turnstile.siteverify.http_error', [
                'action' => $expectedAction,
                'ip' => $request->ip(),
                'status' => $response->status(),
            ]);

            throw ValidationException::withMessages([
                $errorField => 'Verifikasi keamanan gagal diproses. Silakan muat ulang halaman dan coba lagi.',
            ]);
        }

        $payload = $response->json();

        if (! is_array($payload) || ($payload['success'] ?? false) !== true) {
            Log::info('turnstile.siteverify.rejected', [
                'action' => $expectedAction,
                'ip' => $request->ip(),
                'error_codes' => is_array($payload) ? ($payload['error-codes'] ?? []) : ['invalid-json'],
            ]);

            throw ValidationException::withMessages([
                $errorField => 'Verifikasi keamanan tidak valid atau sudah kedaluwarsa. Silakan coba lagi.',
            ]);
        }

        $returnedAction = isset($payload['action']) && is_string($payload['action'])
            ? trim($payload['action'])
            : '';

        if ($expectedAction !== '' && $returnedAction !== '' && $returnedAction !== $expectedAction) {
            Log::warning('turnstile.siteverify.action_mismatch', [
                'expected_action' => $expectedAction,
                'returned_action' => $returnedAction,
                'ip' => $request->ip(),
            ]);

            throw ValidationException::withMessages([
                $errorField => 'Verifikasi keamanan tidak sesuai halaman ini. Silakan muat ulang dan coba lagi.',
            ]);
        }

        $expectedHostnames = (array) config('turnstile.expected_hostnames', []);
        if ($expectedHostnames !== []) {
            $returnedHostname = isset($payload['hostname']) && is_string($payload['hostname'])
                ? strtolower(trim($payload['hostname']))
                : '';

            if ($returnedHostname === '' || ! in_array($returnedHostname, $expectedHostnames, true)) {
                Log::warning('turnstile.siteverify.hostname_mismatch', [
                    'action' => $expectedAction,
                    'returned_hostname' => $returnedHostname,
                    'ip' => $request->ip(),
                ]);

                throw ValidationException::withMessages([
                    $errorField => 'Verifikasi keamanan tidak valid untuk domain ini. Silakan muat ulang dan coba lagi.',
                ]);
            }
        }
    }
}
