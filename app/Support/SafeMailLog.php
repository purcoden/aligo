<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Pencatatan kegagalan pengiriman email yang aman: tidak pernah menuliskan
 * alamat email, API key, password, token, atau potongan payload sensitif ke log.
 */
final class SafeMailLog
{
    /** @param array<string, mixed> $context */
    public static function error(string $message, Throwable $e, array $context = []): void
    {
        Log::error($message, array_merge($context, [
            'error' => class_basename($e),
            'detail' => self::scrub($e->getMessage()),
        ]));
    }

    public static function scrub(string $raw): string
    {
        $clean = preg_replace('/\b([a-z][a-z0-9+.\-]*:\/\/)([^\/\s:@]+):([^\/\s@]+)@/i', '$1[redacted]@', $raw) ?? '';
        $clean = preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[email]', $clean) ?? '';
        $clean = preg_replace('/\b((?:Bearer|Basic)\s+\S+|xkeysib-[A-Za-z0-9\-_]+|sk-[A-Za-z0-9\-_]+)\b/i', '[redacted]', $clean) ?? '';
        $clean = preg_replace('/\b(password|passwd|secret|api[_\-]?key|token)\s*[:=]\s*\S+/i', '$1=[redacted]', $clean) ?? '';

        return mb_substr(trim(preg_replace('/\s+/', ' ', $clean) ?? ''), 0, 160);
    }
}
