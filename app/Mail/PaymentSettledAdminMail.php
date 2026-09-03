<?php

namespace App\Mail;

use App\Models\VipTransaction;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Notifikasi ke admin: pembayaran lunas dan saldo VIP Reseller sudah terpotong. */
class PaymentSettledAdminMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly VipTransaction $transaction) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Lunas & Diproses: {$this->transaction->reference} — {$this->transaction->buyer_name}",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.payment-settled-admin',
            with: ['transaction' => $this->transaction],
        );
    }
}
