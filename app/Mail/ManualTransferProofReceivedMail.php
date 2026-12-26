<?php

namespace App\Mail;

use App\Models\VipTransaction;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tanda terima ke PELANGGAN (member maupun tamu) begitu konfirmasi transfer
 * manual masuk. Pasangannya ManualTransferProofSubmittedMail yang ke admin —
 * peristiwanya sama, penerimanya beda, isinya beda: pelanggan butuh kepastian
 * bahwa kirimannya sampai, admin butuh data untuk dicocokkan dengan mutasi.
 *
 * Bukan konfirmasi lunas. Status masih PAY_AWAITING_VERIFICATION di titik
 * ini; kabar lunas dikirim OrderFulfilledMail setelah admin menyetujui.
 */
class ManualTransferProofReceivedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly VipTransaction $transaction) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Konfirmasi Pembayaran Diterima — {$this->transaction->reference} | ALIGO",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.manual-transfer-proof-received',
            with: [
                'transaction' => $this->transaction,
                'statusUrl'   => route('storefront.payment.show', $this->transaction->reference),
            ],
        );
    }
}
