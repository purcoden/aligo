<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;

/**
 * Email kode verifikasi (OTP). Sengaja dibuat sederhana demi keterkiriman pada
 * domain pengirim yang reputasinya masih baru:
 *  - transaksional murni: satu tujuan, tanpa promosi, tanpa gambar/logo, tanpa tombol
 *    ajakan, tanpa tautan pelacak;
 *  - versi HTML + teks polos (multipart);
 *  - pengirim dan nama merek konsisten (config registration.mail) + Reply-To valid;
 *  - kode TIDAK ada di subjek (tidak muncul di pratinjau layar kunci) dan TIDAK
 *    dicatat di log.
 *
 * Tidak pernah diantrekan: objek ini memuat kode polos dan hanya hidup selama
 * satu panggilan kirim sinkron.
 */
class CustomerEmailOtpMail extends Mailable
{
    public function __construct(
        public readonly string $code,
        public readonly int $ttlMinutes,
        public readonly string $recipientName,
        public readonly string $purpose = 'register',
        public readonly string $idempotencyKey = '',
    ) {}

    public function envelope(): Envelope
    {
        $cfg         = config('registration.mail');
        $fromAddress = trim((string) ($cfg['from_address'] ?? '')) ?: (string) config('mail.from.address', '');
        $fromName    = trim((string) ($cfg['from_name'] ?? '')) ?: (string) config('mail.from.name', 'ALIGO');
        $replyTo     = trim((string) ($cfg['reply_to'] ?? ''));

        return new Envelope(
            from: new Address($fromAddress, $fromName),
            replyTo: array_filter([$replyTo !== '' ? new Address($replyTo, $fromName) : null]),
            subject: $this->purpose === 'email_change'
                ? 'Kode verifikasi email baru — ALIGO'
                : 'Kode verifikasi email — ALIGO',
        );
    }

    public function content(): Content
    {
        $cfg   = config('registration.mail');
        $brand = trim((string) ($cfg['from_name'] ?? '')) ?: (string) config('mail.from.name', 'ALIGO');

        return new Content(
            view: 'emails.customer-email-otp',
            text: 'emails.customer-email-otp-text',
            with: [
                'code'      => $this->code,
                'ttl'       => $this->ttlMinutes,
                'name'      => $this->recipientName,
                'isChange'  => $this->purpose === 'email_change',
                'brand'     => $brand,
                'replyTo'   => config('registration.mail.reply_to'),
            ],
        );
    }

    public function headers(): Headers
    {
        $headers = [
            // Cegah balasan otomatis (out-of-office) menumpuk ke kotak balasan.
            'X-Auto-Response-Suppress' => 'OOF, AutoReply',
        ];

        if (trim($this->idempotencyKey) !== '') {
            $headers['X-Mail-Idempotency-Key'] = trim($this->idempotencyKey);
        }

        return new Headers(text: $headers);
    }
}
