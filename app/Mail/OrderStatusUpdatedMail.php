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

    public function __construct(
        public readonly VipTransaction $transaction,
        public readonly ?VipTransaction $replacementTransaction = null,
        public readonly bool $isCorrection = false,
    ) {}

    private function isEffectivelySuccess(): bool
    {
        return $this->transaction->isEffectivelySuccess()
            || ($this->replacementTransaction !== null && $this->replacementTransaction->status === VipTransaction::STATUS_SUCCESS);
    }

    private function resolvedProviderSn(): ?string
    {
        $sn = $this->transaction->effectiveProviderSn();
        if (filled($sn)) {
            return $sn;
        }

        if ($this->replacementTransaction !== null) {
            $repSn = $this->replacementTransaction->effectiveProviderSn() ?: $this->replacementTransaction->note;
            if (filled($repSn)) {
                return (string) $repSn;
            }
        }

        return null;
    }

    public function envelope(): Envelope
    {
        $isSuccess = $this->isEffectivelySuccess();
        $isPlnPrepaid = PlnTokenExtractor::isPlnPrepaid($this->transaction);
        $isPlnPostpaid = !empty(data_get($this->transaction->meta, 'pln_postpaid'));

        if ($isSuccess && $isPlnPrepaid) {
            $subject = "Token Listrik PLN Anda — {$this->transaction->reference} | ALIGO";
        } elseif ($isSuccess && $isPlnPostpaid) {
            $subject = "Tagihan Listrik PLN Lunas — {$this->transaction->reference} | ALIGO";
        } elseif ($isSuccess && $this->isCorrection) {
            $subject = "Konfirmasi Pembelian Berhasil (Pembaruan Detail) — {$this->transaction->reference} | ALIGO";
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
        $isSuccess = $this->isEffectivelySuccess();
        $isPlnPrepaid = PlnTokenExtractor::isPlnPrepaid($this->transaction);
        $providerSn = $isSuccess ? $this->resolvedProviderSn() : null;
        $plnToken = ($isSuccess && $isPlnPrepaid)
            ? PlnTokenExtractor::extract($providerSn ?: $this->transaction->note)
            : null;
        $plnPostpaid = data_get($this->transaction->meta, 'pln_postpaid');
        $completedAt = $this->transaction->effectiveFinishedAt()
            ?? $this->replacementTransaction?->effectiveFinishedAt();

        return new Content(
            view: 'emails.order-status-updated',
            with: [
                'transaction'     => $this->transaction,
                'isSuccess'       => $isSuccess,
                'isCorrection'    => $this->isCorrection,
                'providerSn'      => $providerSn,
                'completedAt'     => $completedAt,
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
