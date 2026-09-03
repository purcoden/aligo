<?php

namespace App\Mail;

use App\Models\VipTransaction;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Saldo VIP Reseller habis saat pesanan yang sudah lunas hendak diteruskan.
 *
 * Dipisahkan dari PaymentRejectedByProviderMail karena penanganannya berbeda:
 * penolakan biasa (zone salah, layanan kosong) butuh keputusan refund, sedangkan
 * ini cuma butuh isi saldo lalu kirim ulang. Pesanannya sengaja dibiarkan
 * `pending`, bukan `error`, supaya tombol Kirim Ulang tetap bisa dipakai.
 */
class ProviderBalanceShortageMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly VipTransaction $transaction,
        public readonly string $reason,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "💰 SALDO HABIS: {$this->transaction->reference} menunggu diisi ulang",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.provider-balance-shortage',
            with: [
                'transaction' => $this->transaction,
                'reason'      => $this->reason,
            ],
        );
    }
}
