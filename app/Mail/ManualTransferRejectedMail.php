<?php

namespace App\Mail;

use App\Models\VipTransaction;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Kebalikan dari OrderFulfilledMail (yang dikirim OrderService::fulfill()
 *  saat transfer manual DISETUJUI) — ini dikirim saat DITOLAK, dari
 *  PaymentService::rejectManualTransfer(). */
class ManualTransferRejectedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly VipTransaction $transaction,
        public readonly string $reason,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Bukti Transfer Ditolak — {$this->transaction->reference} | ALIGO",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.manual-transfer-rejected',
            with: ['transaction' => $this->transaction, 'reason' => $this->reason],
        );
    }
}
