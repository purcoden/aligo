<?php

namespace App\Mail\Transport;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;

/**
 * Custom Symfony Mailer transport untuk mengirim email melalui Brevo HTTP API v3
 * (`POST https://api.brevo.com/v3/smtp/email`).
 *
 * Fail-closed: menolak pengiriman bila BREVO_API_KEY kosong tanpa mengirim
 * request keluar, serta menyanitasi pesan error agar API key tidak pernah bocor.
 */
class BrevoApiTransport extends AbstractTransport
{
    public const DEFAULT_ENDPOINT = 'https://api.brevo.com/v3/smtp/email';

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
        private readonly bool $enforceRateLimit = true,
        private readonly string $defaultFromEmail = '',
        private readonly string $defaultFromName = '',
    ) {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $apiKey = trim($this->apiKey);
        if ($apiKey === '') {
            throw new TransportException('Brevo API key belum dikonfigurasi.');
        }

        $email = MessageConverter::toEmail($message->getOriginalMessage());
        $envelope = $message->getEnvelope();
        MailSecurityGuard::assertMessageWithinLimits($email, $envelope, 'brevo');
        if ($this->enforceRateLimit) {
            MailSecurityGuard::assertAndConsumeSendQuota($email, $envelope, 'brevo');
        }

        $payload = $this->buildPayload($email, $envelope);

        try {
            $response = Http::acceptJson()
                ->asJson()
                ->timeout(max(1, $this->timeout))
                ->withHeaders([
                    'api-key' => $apiKey,
                ])
                ->post($this->endpoint, $payload);
        } catch (ConnectionException $exception) {
            throw new TransportException(
                $this->redactSecret('Gagal terhubung ke Brevo API (timeout atau gangguan jaringan): '.$exception->getMessage()),
                0,
                $exception
            );
        } catch (\Throwable $exception) {
            throw new TransportException(
                $this->redactSecret('Gagal mengirim email melalui Brevo API: '.$exception->getMessage()),
                is_int($exception->getCode()) ? $exception->getCode() : 0,
                $exception
            );
        }

        if (! $response->successful()) {
            $status = $response->status();
            $body = $response->json();
            $detail = is_array($body)
                ? trim(implode(' — ', array_filter([
                    isset($body['code']) && is_scalar($body['code']) ? (string) $body['code'] : null,
                    isset($body['message']) && is_scalar($body['message']) ? (string) $body['message'] : null,
                ])))
                : '';

            if ($detail === '') {
                $detail = 'Respons tidak berhasil dari provider.';
            }

            throw new TransportException(
                $this->redactSecret(sprintf('Brevo API menolak pengiriman email (HTTP %d): %s', $status, $detail)),
                $status
            );
        }

        $messageId = $response->json('messageId');
        if (is_string($messageId) && trim($messageId) !== '') {
            $message->setMessageId($messageId);

            $original = $message->getOriginalMessage();
            if ($original instanceof Message) {
                $original->getHeaders()->addTextHeader('X-Brevo-Message-ID', $messageId);
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildPayload(Email $email, Envelope $envelope): array
    {
        $sender = $this->resolveSender($email, $envelope);
        $to = $this->formatAddresses($this->resolveToRecipients($email, $envelope));

        if ($to === []) {
            throw new TransportException('Email tidak memiliki penerima yang valid.');
        }

        $html = $this->readBody($email->getHtmlBody());
        $text = $this->readBody($email->getTextBody());

        if ($html === null && $text === null) {
            throw new TransportException('Email tidak memiliki konten HTML maupun teks.');
        }

        $payload = [
            'sender' => $sender,
            'to' => $to,
            'subject' => (string) ($email->getSubject() ?? ''),
        ];

        if ($html !== null) {
            $payload['htmlContent'] = $html;
        }

        if ($text !== null) {
            $payload['textContent'] = $text;
        }

        $cc = $this->formatAddresses($email->getCc());
        if ($cc !== []) {
            $payload['cc'] = $cc;
        }

        $bcc = $this->formatAddresses($email->getBcc());
        if ($bcc !== []) {
            $payload['bcc'] = $bcc;
        }

        $replyTo = $email->getReplyTo();
        if ($replyTo !== []) {
            $payload['replyTo'] = $this->formatAddress($replyTo[0]);
        }

        $headers = $this->extractCustomHeaders($email);
        if ($headers !== []) {
            $payload['headers'] = $headers;
        }

        $attachments = $this->extractAttachments($email);
        if ($attachments !== []) {
            $payload['attachment'] = $attachments;
        }

        return $payload;
    }

    /**
     * @return array{email: string, name?: string}
     */
    protected function resolveSender(Email $email, Envelope $envelope): array
    {
        $from = $email->getFrom();
        if ($from !== []) {
            return $this->formatAddress($from[0]);
        }

        $envelopeSender = $envelope->getSender();
        if ($envelopeSender->getAddress() !== '') {
            return $this->formatAddress($envelopeSender);
        }

        $fallbackAddress = trim($this->defaultFromEmail) ?: trim((string) config('mail.from.address', ''));
        $fallbackName = trim($this->defaultFromName) ?: trim((string) config('mail.from.name', ''));

        if ($fallbackAddress === '') {
            throw new TransportException('Alamat pengirim (MAIL_FROM_ADDRESS) belum dikonfigurasi.');
        }

        return $this->formatAddress(new Address($fallbackAddress, $fallbackName));
    }

    /**
     * Ambil daftar penerima `to` tanpa CC dan BCC, mempertahankan nama dari header `To`.
     *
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
     * @return array<int, array{email: string, name?: string}>
     */
    protected function formatAddresses(array $addresses): array
    {
        return array_values(array_map(fn (Address $address) => $this->formatAddress($address), $addresses));
    }

    /**
     * @return array{email: string, name?: string}
     */
    protected function formatAddress(Address $address): array
    {
        $item = ['email' => $address->getAddress()];
        $name = trim(str_replace(["\r", "\n", '<', '>'], ' ', $address->getName()));

        if ($name !== '') {
            $item['name'] = $name;
        }

        return $item;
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
     * @return array<int, array{name: string, content: string}>
     */
    protected function extractAttachments(Email $email): array
    {
        $attachments = [];

        foreach ($email->getAttachments() as $attachment) {
            $filename = $attachment->getFilename() ?: 'attachment';
            $attachments[] = [
                'name' => $filename,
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
        return 'brevo';
    }
}
