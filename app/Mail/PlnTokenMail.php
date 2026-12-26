<?php

namespace App\Mail;

use App\Models\VipTransaction;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PlnTokenMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly VipTransaction $transaction,
        public readonly string $tokenFormatted,
        public readonly string $tokenDigits,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Token Listrik PLN Anda — ' . $this->transaction->reference . ' | ALIGO',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.pln-token',
            with: [
                'transaction' => $this->transaction,
                'tokenFormatted' => $this->tokenFormatted,
                'tokenDigits' => $this->tokenDigits,
                'customerName' => data_get($this->transaction->meta, 'pln_customer_name')
                    ?: ($this->transaction->buyer_name ?: 'Pelanggan ALIGO'),
                'segmentPower' => data_get($this->transaction->meta, 'pln_segment_power'),
                'orderUrl' => url('/pembayaran/' . $this->transaction->reference),
            ],
        );
    }
}
