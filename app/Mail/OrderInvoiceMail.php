<?php

namespace App\Mail;

use App\Models\VipTransaction;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Tagihan pesanan, dikirim segera setelah checkout — sebelum pembayaran
 * dikonfirmasi. Isinya karena itu bukan bukti lunas, melainkan link Snap
 * dan batas waktu bayar. Judul dan isi sengaja tidak memakai kata "lunas"
 * atau "berhasil" untuk menghindari kesan pembayaran sudah diterima.
 */
class OrderInvoiceMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly VipTransaction $transaction,
        public readonly ?string $snapRedirectUrl = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Tagihan Pesanan {$this->transaction->reference} — ALIGO",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.order-invoice',
            with: [
                'transaction' => $this->transaction,
                'payUrl'      => $this->snapRedirectUrl,
            ],
        );
    }
}
