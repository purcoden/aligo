<?php

namespace App\Mail;

use App\Models\VipTransaction;
use App\Services\Fulfillment\CustomerFulfillmentPresenter;
use App\Services\Fulfillment\OrderAccess;
use App\Support\PlnTokenExtractor;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Dikirim ke pelanggan saat status transaksi mencapai status FINAL provider
 * (success/error) — beda dari OrderFulfilledMail yang dikirim begitu order
 * diteruskan ke VIP Reseller (status masih pending/processing, trx_id baru
 * terbit, belum tentu berhasil).
 *
 * Ini titik yang tahu hasil akhir sesungguhnya: dipicu dari
 * TransactionUpdater::apply() begitu status masuk VipTransaction::FINAL_STATUSES,
 * baik lewat webhook VIP Reseller maupun polling vipayment:reconcile — jadi
 * berlaku sama untuk transaksi web maupun input admin.
 *
 * Hasil pesanan (token/kode/link/akses) diambil dari CustomerFulfillmentPresenter
 * — sumber yang sama dengan halaman pembayaran — BUKAN dari catatan mentah
 * provider (kolom note transaksi), yang bisa memuat pesan internal atau sisa
 * catatan lama. Yang tidak dikenali parser tidak ikut terkirim.
 */
class OrderStatusUpdatedMail extends Mailable
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    public int $maxExceptions = 2;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    public function __construct(public readonly VipTransaction $transaction) {}

    public function envelope(): Envelope
    {
        $isSuccess = $this->transaction->status === VipTransaction::STATUS_SUCCESS;
        $isPlnPrepaid = PlnTokenExtractor::isPlnPrepaid($this->transaction);
        $isPlnPostpaid = !empty(data_get($this->transaction->meta, 'pln_postpaid'));

        if ($isSuccess && $isPlnPrepaid) {
            $subject = "Token Listrik PLN Anda — {$this->transaction->reference} | ALIGO";
        } elseif ($isSuccess && $isPlnPostpaid) {
            $subject = "Tagihan Listrik PLN Lunas — {$this->transaction->reference} | ALIGO";
        } elseif ($isSuccess) {
            $subject = "Pembelian Berhasil — {$this->transaction->reference} | ALIGO";
        } else {
            $subject = "Pesanan Belum Berhasil — {$this->transaction->reference} | ALIGO";
        }

        return new Envelope(subject: $subject);
    }

    /** @return array<string, mixed> */
    private function result(): array
    {
        // Penerima email adalah pemilik (dikirim ke customer_email transaksi).
        return app(CustomerFulfillmentPresenter::class)->present($this->transaction, true);
    }

    public function content(): Content
    {
        $isSuccess = $this->transaction->status === VipTransaction::STATUS_SUCCESS;
        $isPlnPrepaid = PlnTokenExtractor::isPlnPrepaid($this->transaction);
        $plnToken = ($isSuccess && $isPlnPrepaid)
            ? PlnTokenExtractor::extract($this->transaction->note)
            : null;
        $plnPostpaid = data_get($this->transaction->meta, 'pln_postpaid');

        return new Content(
            view: 'emails.order-status-updated',
            with: [
                'transaction'     => $this->transaction,
                'invoiceUrl'      => route('storefront.invoices.search', ['reference' => $this->transaction->reference]),
                'refundPolicyUrl' => url('/refund-policy'),
                'result'          => $this->result(),
                'resultUrl'       => app(OrderAccess::class)->signedUrl($this->transaction),
                'includeSecrets'  => (bool) config('fulfillment_results.email_include_secrets', true),
                'plnToken'        => $plnToken,
                'plnPostpaid'     => is_array($plnPostpaid) ? $plnPostpaid : null,
                'plnCustomerName' => data_get($this->transaction->meta, 'pln_customer_name'),
                'plnSegmentPower' => data_get($this->transaction->meta, 'pln_segment_power'),
            ],
        );
    }
}
