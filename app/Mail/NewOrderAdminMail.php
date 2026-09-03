<?php

namespace App\Mail;

use App\Models\VipTransaction;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Notifikasi ke admin setiap kali pesanan storefront baru dibuat. */
class NewOrderAdminMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly VipTransaction $transaction) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Order Baru {$this->transaction->reference} — {$this->transaction->buyer_name}",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.new-order-admin',
            with: ['transaction' => $this->transaction],
        );
    }
}
