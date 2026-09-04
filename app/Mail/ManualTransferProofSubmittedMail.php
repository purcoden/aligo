<?php

namespace App\Mail;

use App\Models\VipTransaction;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Pelanggan sudah unggah bukti transfer manual — butuh admin buka panel
 *  transaksi dan approve/reject secara manual, lihat VipTransactionController. */
class ManualTransferProofSubmittedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly VipTransaction $transaction) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Bukti Transfer Masuk — {$this->transaction->reference} Perlu Diverifikasi",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.manual-transfer-proof-submitted',
            with: ['transaction' => $this->transaction],
        );
    }
}
