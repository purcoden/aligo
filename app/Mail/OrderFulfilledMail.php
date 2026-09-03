<?php

namespace App\Mail;

use App\Models\VipTransaction;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Konfirmasi ke pelanggan setelah pembayaran lunas DAN pesanan berhasil
 * diteruskan ke VIP Reseller (trx_id terbit). Berbeda dari OrderInvoiceMail
 * yang dikirim di titik checkout — ini melapor hasil nyata, bukan tagihan.
 *
 * Dikirim dari OrderService::fulfill(), bukan dari PaymentService, karena
 * fulfill() adalah titik tunggal tempat trx_id benar-benar terbit — baik
 * lewat webhook Midtrans maupun (bagi transaksi non-web) tidak sama sekali,
 * lihat catatan channel check di pemanggilnya.
 */
class OrderFulfilledMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly VipTransaction $transaction) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Pesanan {$this->transaction->reference} Sedang Diproses — ALIGO",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.order-fulfilled',
            with: ['transaction' => $this->transaction],
        );
    }
}
