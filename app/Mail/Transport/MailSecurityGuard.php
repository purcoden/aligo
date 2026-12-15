<?php

namespace App\Mail\Transport;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mime\Email;
use Throwable;

/**
 * Penjaga keamanan terpusat untuk seluruh jalur pengiriman email keluar
 * (Resend primary, Brevo fallback, maupun direct mailer):
 *
 * 1. Global Emergency Kill Switch (config/env + Cache flag runtime, FAIL-CLOSED
 *    bila backend cache gagal dibaca).
 * 2. Validasi ketat penerima (format email, anti header-injection CR/LF) dan
 *    batas jumlah penerima, panjang subjek, ukuran body, serta attachment.
 * 3. Distributed atomic rate limiting (`Cache::add` + `Cache::increment` pada
 *    fixed window, FAIL-CLOSED bila cache error) untuk melindungi kuota dari
 *    rotasi IP, botnet, dan race condition lintas worker.
 * 4. Pembatasan burst fallback ke Brevo agar failover tidak berubah menjadi
 *    celah pengiriman massal.
 *
 * Seluruh pelanggaran melempar MailProviderException(CATEGORY_SECURITY_BLOCKED)
 * yang bersifat fail-closed dan TIDAK pernah memicu failover.
 */
class MailSecurityGuard
{
    public const KILL_SWITCH_CACHE_KEY = 'mail:emergency_kill_switch';

    public static function isKillSwitchActive(): bool
    {
        if ((bool) config('mail.security.emergency_kill_switch', false)) {
            return true;
        }

        try {
            return (bool) Cache::get(self::KILL_SWITCH_CACHE_KEY, false);
        } catch (Throwable $e) {
            // Fail-closed: bila cache tidak dapat dibaca saat memeriksa kill switch,
            // anggap kill switch aktif agar serangan tidak dapat memanfaatkan gangguan cache.
            Log::alert('mail.security.kill_switch_cache_unavailable', [
                'error_class' => class_basename($e),
            ]);

            return true;
        }
    }

    public static function assertKillSwitchInactive(string $provider = 'mail'): void
    {
        if (! self::isKillSwitchActive()) {
            return;
        }

        Log::alert('mail.security.kill_switch_active', [
            'provider' => $provider,
        ]);

        throw new MailProviderException(
            provider: $provider,
            category: MailProviderException::CATEGORY_SECURITY_BLOCKED,
            message: 'Pengiriman email dihentikan sementara oleh emergency kill switch.',
        );
    }

    public static function assertMessageWithinLimits(Email $email, Envelope $envelope, string $provider = 'mail'): void
    {
        self::assertKillSwitchInactive($provider);

        $cfg = (array) config('mail.security', []);
        $maxRecipients = max(1, (int) ($cfg['max_recipients'] ?? 10));
        $maxSubjectLen = max(32, (int) ($cfg['max_subject_length'] ?? 255));
        $maxPayloadBytes = max(1024, (int) ($cfg['max_payload_bytes'] ?? 524288));
        $maxAttachments = max(0, (int) ($cfg['max_attachments'] ?? 5));
        $maxAttachmentBytes = max(0, (int) ($cfg['max_attachment_bytes'] ?? 5242880));

        // 1. Subjek bebas CR/LF dan dalam batas panjang.
        $subject = (string) ($email->getSubject() ?? '');
        if (preg_match('/[\r\n]/', $subject) === 1 || mb_strlen($subject) > $maxSubjectLen) {
            Log::warning('mail.security.invalid_subject_blocked', [
                'provider' => $provider,
                'subject_length' => mb_strlen($subject),
            ]);

            throw new MailProviderException(
                provider: $provider,
                category: MailProviderException::CATEGORY_SECURITY_BLOCKED,
                message: 'Subjek email melampaui batas aman atau mengandung karakter tidak diizinkan.',
            );
        }

        // 2. Kumpulkan seluruh penerima unik (To, Cc, Bcc, Envelope) dan validasi ketat.
        $allRecipients = [];
        foreach (array_merge($email->getTo(), $email->getCc(), $email->getBcc(), $envelope->getRecipients()) as $addr) {
            $raw = trim($addr->getAddress());
            if ($raw === '') {
                continue;
            }
            if (preg_match('/[\r\n]/', $raw) === 1
                || preg_match('/[\r\n]/', $addr->getName()) === 1
                || filter_var($raw, FILTER_VALIDATE_EMAIL) === false) {
                Log::warning('mail.security.invalid_recipient_blocked', [
                    'provider' => $provider,
                ]);

                throw new MailProviderException(
                    provider: $provider,
                    category: MailProviderException::CATEGORY_SECURITY_BLOCKED,
                    message: 'Alamat penerima email tidak valid atau mengandung karakter tidak diizinkan.',
                );
            }
            $allRecipients[strtolower($raw)] = true;
        }

        $recipientCount = count($allRecipients);
        if ($recipientCount === 0 || $recipientCount > $maxRecipients) {
            Log::warning('mail.security.recipient_limit_exceeded', [
                'provider' => $provider,
                'recipient_count' => $recipientCount,
                'max_recipients' => $maxRecipients,
            ]);

            throw new MailProviderException(
                provider: $provider,
                category: MailProviderException::CATEGORY_SECURITY_BLOCKED,
                message: sprintf('Jumlah penerima email (%d) melampaui batas maksimum (%d).', $recipientCount, $maxRecipients),
            );
        }

        // 3. Ukuran payload HTML + teks.
        $html = $email->getHtmlBody();
        $text = $email->getTextBody();
        $htmlBytes = is_string($html) ? strlen($html) : 0;
        $textBytes = is_string($text) ? strlen($text) : 0;
        $payloadBytes = $htmlBytes + $textBytes;

        if ($payloadBytes > $maxPayloadBytes) {
            Log::warning('mail.security.payload_limit_exceeded', [
                'provider' => $provider,
                'payload_bytes' => $payloadBytes,
                'max_payload_bytes' => $maxPayloadBytes,
            ]);

            throw new MailProviderException(
                provider: $provider,
                category: MailProviderException::CATEGORY_SECURITY_BLOCKED,
                message: sprintf('Ukuran konten email (%d byte) melampaui batas maksimum (%d byte).', $payloadBytes, $maxPayloadBytes),
            );
        }

        // 4. Jumlah & ukuran total attachment.
        $attachments = $email->getAttachments();
        if (count($attachments) > $maxAttachments) {
            Log::warning('mail.security.attachment_count_exceeded', [
                'provider' => $provider,
                'attachment_count' => count($attachments),
                'max_attachments' => $maxAttachments,
            ]);

            throw new MailProviderException(
                provider: $provider,
                category: MailProviderException::CATEGORY_SECURITY_BLOCKED,
                message: sprintf('Jumlah lampiran (%d) melampaui batas maksimum (%d).', count($attachments), $maxAttachments),
            );
        }

        $totalAttachmentBytes = 0;
        foreach ($attachments as $attachment) {
            $totalAttachmentBytes += strlen($attachment->getBody());
        }

        if ($totalAttachmentBytes > $maxAttachmentBytes) {
            Log::warning('mail.security.attachment_size_exceeded', [
                'provider' => $provider,
                'attachment_bytes' => $totalAttachmentBytes,
                'max_attachment_bytes' => $maxAttachmentBytes,
            ]);

            throw new MailProviderException(
                provider: $provider,
                category: MailProviderException::CATEGORY_SECURITY_BLOCKED,
                message: sprintf('Ukuran total lampiran (%d byte) melampaui batas maksimum (%d byte).', $totalAttachmentBytes, $maxAttachmentBytes),
            );
        }
    }

    /**
     * Pembatasan laju pengiriman atomik di layer transport (melindungi kuota dari
     * serangan lintas rotasi IP, concurrent workers, atau bug loop pengiriman).
     */
    public static function assertAndConsumeSendQuota(Email $email, Envelope $envelope, string $provider = 'failover'): void
    {
        if (! (bool) config('mail.security.rate_limit_enabled', true)) {
            return;
        }

        $cfg = (array) config('mail.security', []);
        $perRecipientHourly = max(1, (int) ($cfg['per_recipient_hourly'] ?? 20));
        $globalPerMinute = max(1, (int) ($cfg['global_per_minute'] ?? 60));
        $globalDaily = max(1, (int) ($cfg['global_daily'] ?? 2000));

        $recipientHashes = [];
        foreach (array_merge($email->getTo(), $email->getCc(), $email->getBcc(), $envelope->getRecipients()) as $addr) {
            $normalized = strtolower(trim($addr->getAddress()));
            if ($normalized !== '') {
                $recipientHashes[sha1($normalized)] = true;
            }
        }

        $minuteBucket = (int) floor(time() / 60);
        $hourBucket = (int) floor(time() / 3600);
        $dayBucket = gmdate('Ymd');

        // 1. Konsumsi atomik per penerima lebih dulu agar spam ke 1 alamat tidak menguras kuota global.
        foreach (array_keys($recipientHashes) as $hash) {
            $recipientKey = 'mail:rl:rcpt:'.$hash.':'.$hourBucket;
            if (! self::consumeAtomicCounter($recipientKey, $perRecipientHourly, 3660, $provider)) {
                Log::warning('mail.security.recipient_hourly_limit_exceeded', [
                    'provider' => $provider,
                    'limit' => $perRecipientHourly,
                ]);

                throw new MailProviderException(
                    provider: $provider,
                    category: MailProviderException::CATEGORY_SECURITY_BLOCKED,
                    message: 'Batas pengiriman email per penerima per jam terlampaui.',
                );
            }
        }

        // 2. Konsumsi atomik global per menit.
        $globalMinuteKey = 'mail:rl:global:min:'.$minuteBucket;
        if (! self::consumeAtomicCounter($globalMinuteKey, $globalPerMinute, 120, $provider)) {
            Log::warning('mail.security.global_minute_limit_exceeded', [
                'provider' => $provider,
                'limit' => $globalPerMinute,
            ]);

            throw new MailProviderException(
                provider: $provider,
                category: MailProviderException::CATEGORY_SECURITY_BLOCKED,
                message: 'Batas pengiriman email global per menit terlampaui.',
            );
        }

        // 3. Konsumsi atomik global harian.
        $globalDailyKey = 'mail:rl:global:day:'.$dayBucket;
        if (! self::consumeAtomicCounter($globalDailyKey, $globalDaily, 90000, $provider)) {
            Log::warning('mail.security.global_daily_limit_exceeded', [
                'provider' => $provider,
                'limit' => $globalDaily,
            ]);

            throw new MailProviderException(
                provider: $provider,
                category: MailProviderException::CATEGORY_SECURITY_BLOCKED,
                message: 'Batas pengiriman email global harian terlampaui.',
            );
        }
    }

    /**
     * Pembatasan burst atomik khusus jalur fallback (Resend -> Brevo) agar failover
     * tidak dapat dimanfaatkan untuk pengiriman massal ke provider cadangan.
     */
    public static function assertAndConsumeFallbackQuota(): void
    {
        self::assertKillSwitchInactive('brevo');

        if (! (bool) config('mail.security.rate_limit_enabled', true)) {
            return;
        }

        $fallbackPerMinute = max(1, (int) config('mail.security.fallback_per_minute', 30));
        $minuteBucket = (int) floor(time() / 60);
        $key = 'mail:rl:fallback:min:'.$minuteBucket;

        if (! self::consumeAtomicCounter($key, $fallbackPerMinute, 120, 'brevo')) {
            Log::warning('mail.security.fallback_minute_limit_exceeded', [
                'provider' => 'brevo',
                'limit' => $fallbackPerMinute,
            ]);

            throw new MailProviderException(
                provider: 'brevo',
                category: MailProviderException::CATEGORY_SECURITY_BLOCKED,
                message: 'Batas laju failover ke Brevo per menit terlampaui.',
            );
        }
    }

    /**
     * Increment counter secara atomik (Cache::add + Cache::increment) untuk menutup
     * celah TOCTOU race condition lintas proses/worker. Fail-closed bila cache error.
     */
    private static function consumeAtomicCounter(string $key, int $limit, int $ttlSeconds, string $provider): bool
    {
        try {
            Cache::add($key, 0, $ttlSeconds);
            $current = Cache::increment($key);

            if (! is_int($current) && ! is_numeric($current)) {
                return false;
            }

            return (int) $current <= $limit;
        } catch (Throwable $e) {
            Log::alert('mail.security.rate_limit_cache_unavailable', [
                'provider' => $provider,
                'error_class' => class_basename($e),
            ]);

            throw new MailProviderException(
                provider: $provider,
                category: MailProviderException::CATEGORY_SECURITY_BLOCKED,
                message: 'Layanan pembatas laju email sementara tidak tersedia (fail-closed).',
                httpStatus: null,
                previous: $e,
            );
        }
    }
}
