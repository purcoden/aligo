<?php

namespace App\Mail\Transport;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;
use Throwable;

/**
 * Failover Mail Transport terpusat FAVOR Digital:
 *   PRIMARY  : ResendApiTransport
 *   FALLBACK : BrevoApiTransport
 *
 * Kebijakan:
 * - Hanya mengalihkan ke Brevo bila Resend gagal karena error yang memenuhi syarat
 *   (rate limit, kuota habis, auth/key error, 5xx provider unavailable).
 * - TIDAK melakukan fallback untuk kesalahan penerima/konten (400/422 non-quota)
 *   maupun ambiguous timeout (ConnectionException) karena email mungkin sudah diterima
 *   Resend — mencegah pengiriman email ganda.
 * - Menggunakan kunci idempotensi di Cache agar retry atas pesan yang sama tidak
 *   pernah mengirim email dua kali.
 * - Logging operasional aman: hanya mencatat provider, kategori error, status HTTP,
 *   dan domain penerima (tanpa OTP, API key, alamat lengkap, atau isi email).
 */
class ResendBrevoFailoverTransport extends AbstractTransport
{
    public function __construct(
        private readonly TransportInterface $primary,
        private readonly TransportInterface $fallback,
        private readonly int $dedupTtlSeconds = 300,
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $original = $message->getOriginalMessage();
        $envelope = $message->getEnvelope();
        $email = MessageConverter::toEmail($original);

        // Fail-closed: hentikan segera bila emergency kill switch aktif atau payload melanggar batas aman.
        MailSecurityGuard::assertMessageWithinLimits($email, $envelope, 'failover');

        $dedupSeed = $this->dedupSeed($email);
        $deliveredKey = $dedupSeed !== null ? 'mail:delivered:'.$dedupSeed : null;
        $inFlightKey = $dedupSeed !== null ? 'mail:inflight:'.$dedupSeed : null;
        $ambiguousKey = $dedupSeed !== null ? 'mail:ambiguous:'.$dedupSeed : null;

        if ($deliveredKey !== null && Cache::has($deliveredKey)) {
            Log::info('mail.failover.duplicate_skipped', [
                'recipient_domain' => $this->recipientDomain($email),
            ]);

            return;
        }

        // Atomic in-flight guard (Cache::add atomik di driver database/redis/array):
        // mencegah dua worker paralel mengirim pesan dengan kunci idempotensi identik.
        $acquiredInFlight = false;
        if ($inFlightKey !== null) {
            if (! Cache::add($inFlightKey, 1, 60)) {
                Log::info('mail.failover.inflight_duplicate_skipped', [
                    'recipient_domain' => $this->recipientDomain($email),
                ]);

                return;
            }
            $acquiredInFlight = true;
        }

        $previouslyAmbiguous = $ambiguousKey !== null && Cache::has($ambiguousKey);

        try {
            MailSecurityGuard::assertAndConsumeSendQuota($email, $envelope, 'failover');

            $primarySent = $this->primary->send($original, $envelope);
            $this->copySentMetadata($message, $primarySent, 'resend');
            $this->markDelivered($deliveredKey, 'resend');
            if ($ambiguousKey !== null) {
                Cache::forget($ambiguousKey);
            }

            return;
        } catch (MailProviderException $primaryException) {
            if ($primaryException->category === MailProviderException::CATEGORY_AMBIGUOUS_TIMEOUT && $ambiguousKey !== null) {
                Cache::put($ambiguousKey, 1, max(60, $this->dedupTtlSeconds));
            }

            // Jangan pernah fallback ke Brevo bila:
            // 1. Error tidak layak fallback (invalid recipient/payload, invalid sender/domain, ambiguous timeout), ATAU
            // 2. Pesan dengan kunci ini sebelumnya pernah mengalami ambiguous timeout di Resend
            //    (Resend mungkin sudah mengirimnya; retry hanya aman diulangi ke Resend dengan Idempotency-Key sama).
            if (! $primaryException->shouldFallback() || $previouslyAmbiguous) {
                Log::warning('mail.failover.no_fallback', [
                    'provider' => $primaryException->provider,
                    'category' => $primaryException->category,
                    'http_status' => $primaryException->httpStatus,
                    'previously_ambiguous' => $previouslyAmbiguous,
                    'recipient_domain' => $this->recipientDomain($email),
                ]);

                throw $primaryException;
            }

            Log::warning('mail.failover.switching_to_fallback', [
                'from' => $primaryException->provider,
                'to' => 'brevo',
                'category' => $primaryException->category,
                'http_status' => $primaryException->httpStatus,
                'recipient_domain' => $this->recipientDomain($email),
            ]);

            $this->sendViaFallback($message, $deliveredKey, $email, $primaryException);
        } catch (Throwable $primaryException) {
            if ($previouslyAmbiguous) {
                throw $primaryException;
            }

            // Error tak terduga dari primary transport (di luar klasifikasi invalid/timeout).
            Log::warning('mail.failover.switching_to_fallback', [
                'from' => 'resend',
                'to' => 'brevo',
                'category' => 'unexpected_error',
                'error_class' => class_basename($primaryException),
                'recipient_domain' => $this->recipientDomain($email),
            ]);

            $this->sendViaFallback($message, $deliveredKey, $email, $primaryException);
        } finally {
            if ($acquiredInFlight && $inFlightKey !== null) {
                Cache::forget($inFlightKey);
            }
        }
    }

    private function sendViaFallback(
        SentMessage $message,
        ?string $dedupKey,
        Email $email,
        Throwable $primaryException,
    ): void {
        try {
            MailSecurityGuard::assertAndConsumeFallbackQuota();

            $fallbackSent = $this->fallback->send($message->getOriginalMessage(), $message->getEnvelope());
            $this->copySentMetadata($message, $fallbackSent, 'brevo');
            $this->markDelivered($dedupKey, 'brevo');

            Log::info('mail.failover.fallback_succeeded', [
                'provider' => 'brevo',
                'recipient_domain' => $this->recipientDomain($email),
            ]);
        } catch (Throwable $fallbackException) {
            Log::error('mail.failover.both_providers_failed', [
                'primary' => 'resend',
                'primary_error_class' => class_basename($primaryException),
                'fallback' => 'brevo',
                'fallback_error_class' => class_basename($fallbackException),
                'recipient_domain' => $this->recipientDomain($email),
            ]);

            throw new TransportException(
                sprintf(
                    'Pengiriman email gagal pada Resend (%s) dan Brevo (%s).',
                    $primaryException->getMessage(),
                    $fallbackException->getMessage(),
                ),
                is_int($fallbackException->getCode()) ? $fallbackException->getCode() : 0,
                $fallbackException,
            );
        }
    }

    private function copySentMetadata(SentMessage $target, ?SentMessage $source, string $provider): void
    {
        if ($source !== null && $source->getMessageId() !== '') {
            $target->setMessageId($source->getMessageId());
        }

        $original = $target->getOriginalMessage();
        if ($original instanceof Message) {
            $original->getHeaders()->remove('X-Mail-Provider');
            $original->getHeaders()->addTextHeader('X-Mail-Provider', $provider);
        }
    }

    private function dedupSeed(Email $email): ?string
    {
        $headers = $email->getHeaders();
        $seed = '';

        if ($headers->has('X-Mail-Idempotency-Key')) {
            $seed = trim($headers->get('X-Mail-Idempotency-Key')->getBodyAsString());
        } elseif ($headers->has('Message-ID')) {
            $seed = trim($headers->get('Message-ID')->getBodyAsString());
        }

        if ($seed === '') {
            return null;
        }

        return hash('sha256', $seed);
    }

    private function markDelivered(?string $dedupKey, string $provider): void
    {
        if ($dedupKey === null) {
            return;
        }

        Cache::put($dedupKey, [
            'provider' => $provider,
            'at' => now()->toIso8601String(),
        ], max(30, $this->dedupTtlSeconds));
    }

    private function recipientDomain(Email $email): string
    {
        $to = $email->getTo();
        if ($to === []) {
            return 'unknown';
        }

        $addr = $to[0]->getAddress();
        $pos = strpos($addr, '@');

        return $pos !== false ? strtolower(substr($addr, $pos + 1)) : 'unknown';
    }

    public function __toString(): string
    {
        return 'resend+brevo';
    }
}
