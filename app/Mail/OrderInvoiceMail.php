<?php

namespace App\Mail;

use App\Models\VipTransaction;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderInvoiceMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly VipTransaction $transaction) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Tagihan Pesanan {$this->transaction->reference} — ALIGO",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.order-invoice', // GUNAKAN 'view' BUKAN 'markdown'
            with: [
                'transaction' => $this->transaction,
                'payUrl'      => route('storefront.payment.show', $this->transaction->reference),
            ],
        );
    }
}
