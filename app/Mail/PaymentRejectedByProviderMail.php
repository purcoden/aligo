<?php

namespace App\Mail;

use App\Models\VipTransaction;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Kasus paling penting untuk diberi tahu admin: uang pelanggan sudah masuk
 * (via Midtrans) tapi VIP Reseller MENOLAK order-nya (saldo habis, layanan
 * kosong mendadak, dsb). Saldo TIDAK terpotong pada kasus ini — provider
 * menolak sebelum memproses — tapi pelanggan sudah bayar dan pesanannya
 * menggantung, butuh penanganan manual (refund atau retry setelah masalah
 * di sisi provider diperbaiki).
 */
class PaymentRejectedByProviderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly VipTransaction $transaction,
        public readonly string $reason,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "‼️ PERLU TINDAKAN: {$this->transaction->reference} — Provider Menolak Order Setelah Lunas",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.payment-rejected-admin',
            with: ['transaction' => $this->transaction, 'reason' => $this->reason],
        );
    }
}
