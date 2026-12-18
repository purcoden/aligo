<?php

namespace App\Mail\Transport;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;

/**
 * Custom Symfony Mailer transport untuk mengirim email melalui Resend HTTP API
 * (`POST https://api.resend.com/emails`) tanpa dependency SDK eksternal.
 *
 * Fitur keamanan & reliabilitas:
 * - Fail-closed bila RESEND_API_KEY kosong (tanpa request keluar).
 * - Header `Idempotency-Key` dikirim untuk mencegah duplikasi pada retry.
 * - Klasifikasi error terstruktur via MailProviderException (rate limit, quota,
 *   auth, 5xx, ambiguous timeout, vs invalid recipient/content).
 * - Redaksi secret (`[REDACTED]`) pada seluruh pesan exception.
 */
class ResendApiTransport extends AbstractTransport
{
    public const DEFAULT_ENDPOINT = 'https://api.resend.com/emails';

    private const BYPASS_HEADERS = [
        'from',
        'to',
        'cc',
        'bcc',
        'reply-to',
        'sender',
        'subject',
        'content-type',
        'mime-version',
        'date',
        'message-id',
        'x-mail-idempotency-key',
    ];

    public function __construct(
        private readonly string $apiKey,
        private readonly string $endpoint = self::DEFAULT_ENDPOINT,
        private readonly int $timeout = 10,
        private readonly string $defaultFromEmail = '',
        private readonly string $defaultFromName = '',
        private readonly bool $enforceRateLimit = true,
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $apiKey = trim($this->apiKey);
        if ($apiKey === '') {
            throw new MailProviderException(
                provider: 'resend',
                category: MailProviderException::CATEGORY_AUTH_ERROR,
                message: 'Resend API key belum dikonfigurasi.',
            );
        }

        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $envelope = $message->getEnvelope();
        MailSecurityGuard::assertMessageWithinLimits($email, $envelope, 'resend');
        if ($this->enforceRateLimit) {
            MailSecurityGuard::assertAndConsumeSendQuota($email, $envelope, 'resend');
        }

        $payload = $this->buildPayload($email, $envelope);
        $idempotencyKey = $this->resolveIdempotencyKey($message, $email, $payload);

        $headers = [
            'Authorization' => 'Bearer '.$apiKey,
        ];
        if ($idempotencyKey !== '') {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->timeout(max(1, $this->timeout))
                ->withHeaders($headers)
                ->post($this->endpoint, $payload);
        } catch (ConnectionException $exception) {
            throw new MailProviderException(
                provider: 'resend',
                category: MailProviderException::CATEGORY_AMBIGUOUS_TIMEOUT,
                message: $this->redactSecret('Koneksi ke Resend API mengalami timeout atau gangguan jaringan: '.$exception->getMessage()),
                httpStatus: null,
                previous: $exception,
            );
        } catch (\Throwable $exception) {
            throw new MailProviderException(
                provider: 'resend',
                category: MailProviderException::CATEGORY_PROVIDER_UNAVAILABLE,
                message: $this->redactSecret('Gagal mengirim email melalui Resend API: '.$exception->getMessage()),
                httpStatus: null,
                previous: $exception,
            );
        }

        if (! $response->successful()) {
            $status = $response->status();
            $body = $response->json();
            $errorName = is_array($body) && isset($body['name']) && is_scalar($body['name'])
                ? (string) $body['name']
                : '';
            $errorMessage = is_array($body) && isset($body['message']) && is_scalar($body['message'])
                ? (string) $body['message']
                : '';

            $category = $this->classifyHttpError($status, $errorName, $errorMessage);
            $detail = trim(implode(' — ', array_filter([$errorName, $errorMessage])))
                ?: 'Respons tidak berhasil dari Resend API.';

            throw new MailProviderException(
                provider: 'resend',
                category: $category,
                message: $this->redactSecret(sprintf('Resend API menolak pengiriman email (HTTP %d): %s', $status, $detail)),
                httpStatus: $status,
            );
        }

        $messageId = $response->json('id');
        if (is_string($messageId) && trim($messageId) !== '') {
            $message->setMessageId($messageId);

            $original = $message->getOriginalMessage();
            if ($original instanceof Message) {
                $original->getHeaders()->addTextHeader('X-Resend-Email-ID', $messageId);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildPayload(Email $email, Envelope $envelope): array
    {
        $from = $this->resolveFrom($email, $envelope);
        $to = $this->stringifyAddresses($this->resolveToRecipients($email, $envelope));

        if ($to === []) {
            throw new MailProviderException(
                provider: 'resend',
                category: MailProviderException::CATEGORY_INVALID_RECIPIENT_OR_CONTENT,
                message: 'Email tidak memiliki penerima yang valid.',
            );
        }

        $html = $this->readBody($email->getHtmlBody());
        $text = $this->readBody($email->getTextBody());

        if ($html === null && $text === null) {
            throw new MailProviderException(
                provider: 'resend',
                category: MailProviderException::CATEGORY_INVALID_RECIPIENT_OR_CONTENT,
                message: 'Email tidak memiliki konten HTML maupun teks.',
            );
        }

        $payload = [
            'from' => $from,
            'to' => $to,
            'subject' => (string) ($email->getSubject() ?? ''),
        ];

        if ($html !== null) {
            $payload['html'] = $html;
        }

        if ($text !== null) {
            $payload['text'] = $text;
        }

        $cc = $this->stringifyAddresses($email->getCc());
        if ($cc !== []) {
            $payload['cc'] = $cc;
        }

        $bcc = $this->stringifyAddresses($email->getBcc());
        if ($bcc !== []) {
            $payload['bcc'] = $bcc;
        }

        $replyTo = $this->stringifyAddresses($email->getReplyTo());
        if ($replyTo !== []) {
            $payload['reply_to'] = count($replyTo) === 1 ? $replyTo[0] : $replyTo;
        }

        $headers = $this->extractCustomHeaders($email);
        if ($headers !== []) {
            $payload['headers'] = $headers;
        }

        $attachments = $this->extractAttachments($email);
        if ($attachments !== []) {
            $payload['attachments'] = $attachments;
        }

        return $payload;
    }

    protected function classifyHttpError(int $status, string $errorName, string $errorMessage): string
    {
        $code = strtolower(trim($errorName));
        $msg = mb_strtolower(trim($errorMessage));
        $combined = trim($code.' '.$msg);

        // 1. Cek kode error resmi Resend JSON (`name`) terlebih dahulu — tidak hanya status HTTP.
        if (in_array($code, ['daily_quota_exceeded', 'monthly_quota_exceeded', 'quota_exceeded', 'billing_limit_exceeded'], true)
            || str_contains($combined, 'quota')
            || str_contains($combined, 'billing limit')) {
            return MailProviderException::CATEGORY_QUOTA_EXCEEDED;
        }

        if (in_array($code, ['rate_limit_exceeded', 'too_many_requests'], true)
            || str_contains($combined, 'rate_limit')
            || str_contains($combined, 'too many requests')) {
            return MailProviderException::CATEGORY_RATE_LIMITED;
        }

        if (in_array($code, ['missing_api_key', 'invalid_api_key', 'restricted_api_key', 'unauthorized'], true)) {
            return MailProviderException::CATEGORY_AUTH_ERROR;
        }

        if (in_array($code, ['invalid_from_address', 'domain_not_verified', 'unverified_domain'], true)
            || str_contains($msg, 'domain is not verified')
            || str_contains($msg, 'not verified')) {
            return MailProviderException::CATEGORY_INVALID_SENDER_OR_DOMAIN;
        }

        if (in_array($code, [
            'validation_error',
            'missing_required_field',
            'invalid_to_address',
            'invalid_cc_address',
            'invalid_bcc_address',
            'invalid_reply_to_address',
            'invalid_attachment',
            'invalid_parameter',
            'invalid_idempotency_key',
        ], true)) {
            return MailProviderException::CATEGORY_INVALID_RECIPIENT_OR_CONTENT;
        }

        if (in_array($code, ['application_error', 'internal_server_error', 'service_unavailable'], true)) {
            return MailProviderException::CATEGORY_PROVIDER_UNAVAILABLE;
        }

        // 2. Fallback ke status HTTP hanya bila kode JSON tidak dikenali secara eksplisit.
        if ($status === 401 || $status === 403) {
            return MailProviderException::CATEGORY_AUTH_ERROR;
        }

        if ($status === 402) {
            return MailProviderException::CATEGORY_QUOTA_EXCEEDED;
        }

        if ($status === 429) {
            return MailProviderException::CATEGORY_RATE_LIMITED;
        }

        if ($status >= 500) {
            return MailProviderException::CATEGORY_PROVIDER_UNAVAILABLE;
        }

        // Seluruh 4xx lain (400, 404, 422 non-quota) dianggap kesalahan payload/penerima
        // dan TIDAK dialihkan ke provider cadangan.
        return MailProviderException::CATEGORY_INVALID_RECIPIENT_OR_CONTENT;
    }

    protected function resolveFrom(Email $email, Envelope $envelope): string
    {
        $from = $email->getFrom();
        if ($from !== []) {
            return $this->formatAddressString($from[0]);
        }

        $envelopeSender = $envelope->getSender();
        if ($envelopeSender->getAddress() !== '') {
            return $this->formatAddressString($envelopeSender);
        }

        $fallbackEmail = trim($this->defaultFromEmail) ?: trim((string) config('mail.from.address', ''));
        $fallbackName = trim($this->defaultFromName) ?: trim((string) config('mail.from.name', ''));

        if ($fallbackEmail === '') {
            throw new MailProviderException(
                provider: 'resend',
                category: MailProviderException::CATEGORY_INVALID_RECIPIENT_OR_CONTENT,
                message: 'Alamat pengirim (MAIL_FROM_ADDRESS) belum dikonfigurasi.',
            );
        }

        return $this->formatAddressString(new Address($fallbackEmail, $fallbackName));
    }

    /**
     * @return array<int, Address>
     */
    protected function resolveToRecipients(Email $email, Envelope $envelope): array
    {
        $explicitTo = $email->getTo();
        $toByEmail = [];

        foreach ($explicitTo as $address) {
            $toByEmail[strtolower($address->getAddress())] = $address;
        }

        $excluded = [];
        foreach (array_merge($email->getCc(), $email->getBcc()) as $address) {
            $excluded[strtolower($address->getAddress())] = true;
        }

        $recipients = [];
        foreach ($envelope->getRecipients() as $recipient) {
            $key = strtolower($recipient->getAddress());
            if (isset($excluded[$key])) {
                continue;
            }
            $recipients[] = $toByEmail[$key] ?? $recipient;
        }

        return $recipients !== [] ? $recipients : $explicitTo;
    }

    /**
     * @param  array<int, Address>  $addresses
     * @return array<int, string>
     */
    protected function stringifyAddresses(array $addresses): array
    {
        return array_values(array_map(fn (Address $address) => $this->formatAddressString($address), $addresses));
    }

    protected function formatAddressString(Address $address): string
    {
        $name = trim(str_replace(["\r", "\n", '<', '>'], ' ', $address->getName()));

        // Nama tampilan selalu dikutip: koma/titik koma/kurung dari input tamu
        // tidak boleh membentuk penerima tambahan pada header alamat.
        if ($name === '') {
            return $address->getAddress();
        }

        // Nama polos (huruf/angka/spasi/- _ ') dibiarkan; selain itu dikutip.
        if (! preg_match("/^[\\p{L}\\p{N} _'\\-]+$/u", $name)) {
            $name = '"'.addcslashes($name, '"\\').'"';
        }

        return sprintf('%s <%s>', $name, $address->getAddress());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function resolveIdempotencyKey(SentMessage $message, Email $email, array $payload): string
    {
        $headers = $email->getHeaders();
        if ($headers->has('X-Mail-Idempotency-Key')) {
            $explicit = trim($headers->get('X-Mail-Idempotency-Key')->getBodyAsString());
            if ($explicit !== '') {
                return substr($explicit, 0, 256);
            }
        }

        if ($headers->has('Message-ID')) {
            $messageId = trim($headers->get('Message-ID')->getBodyAsString());
            if ($messageId !== '') {
                return 'favor-'.hash('sha256', $messageId);
            }
        }

        $sentMessageId = trim($message->getMessageId());
        if ($sentMessageId !== '') {
            return 'favor-'.hash('sha256', $sentMessageId);
        }

        return 'favor-'.hash('sha256', json_encode([
            $payload['from'] ?? '',
            $payload['to'] ?? [],
            $payload['subject'] ?? '',
            $payload['html'] ?? '',
            $payload['text'] ?? '',
        ]) ?: '');
    }

    /**
     * @param  resource|string|null  $body
     */
    protected function readBody(mixed $body): ?string
    {
        if (is_resource($body)) {
            $contents = stream_get_contents($body);

            return is_string($contents) && $contents !== '' ? $contents : null;
        }

        if (is_string($body) && $body !== '') {
            return $body;
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    protected function extractCustomHeaders(Email $email): array
    {
        $headers = [];

        foreach ($email->getHeaders()->all() as $name => $header) {
            if (in_array(strtolower((string) $name), self::BYPASS_HEADERS, true)) {
                continue;
            }

            $value = trim($header->getBodyAsString());
            if ($value !== '') {
                $headers[$header->getName()] = $value;
            }
        }

        return $headers;
    }

    /**
     * @return array<int, array{filename: string, content: string}>
     */
    protected function extractAttachments(Email $email): array
    {
        $attachments = [];

        foreach ($email->getAttachments() as $attachment) {
            $attachments[] = [
                'filename' => $attachment->getFilename() ?: 'attachment',
                'content' => base64_encode($attachment->getBody()),
            ];
        }

        return $attachments;
    }

    protected function redactSecret(string $message): string
    {
        $secret = trim($this->apiKey);
        if ($secret === '') {
            return $message;
        }

        return str_replace($secret, '[REDACTED]', $message);
    }

    public function __toString(): string
    {
        return 'resend';
    }
}
