<?php

namespace App\Mail;

use App\Models\VipTransaction;
use App\Support\TransactionalMailIdempotency;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderInvoiceMail extends Mailable
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    public int $maxExceptions = 2;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    public function __construct(public readonly VipTransaction $transaction) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Pesanan Dibuat — {$this->transaction->reference} | ALIGO",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.order-invoice', // GUNAKAN 'view' BUKAN 'markdown'
            with: [
                'transaction'        => $this->transaction,
                'payUrl'             => route('storefront.payment.show', $this->transaction->reference),
                'paymentMethodLabel' => TransactionalMailIdempotency::paymentMethodLabel($this->transaction),
            ],
        );
    }
}
