<?php

namespace App\Mail;

use App\Models\VipTransaction;
use App\Support\TransactionalMailIdempotency;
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
 * lewat callback Tripay maupun (bagi transaksi non-web) tidak sama sekali,
 * lihat catatan channel check di pemanggilnya.
 */
class OrderFulfilledMail extends Mailable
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
            subject: "Pembayaran Berhasil — {$this->transaction->reference} | ALIGO",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.order-fulfilled',
            with: [
                'transaction'        => $this->transaction,
                'invoiceUrl'         => route('storefront.invoices.search', ['reference' => $this->transaction->reference]),
                'paymentMethodLabel' => TransactionalMailIdempotency::paymentMethodLabel($this->transaction),
            ],
        );
    }
}
