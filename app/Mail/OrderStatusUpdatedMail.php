<?php

namespace App\Mail;

use App\Models\VipTransaction;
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
 * Catatan provider ($transaction->note) disertakan apa adanya karena itulah
 * keterangan resmi VIP Reseller: untuk produk voucher/kode isinya sering
 * berupa kode yang HARUS sampai ke pembeli, untuk kegagalan isinya alasan.
 * Karena itu tidak diringkas, tidak dipotong, dan tidak diterjemahkan.
 */
class OrderStatusUpdatedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly VipTransaction $transaction) {}

    public function envelope(): Envelope
    {
        $subject = $this->transaction->status === VipTransaction::STATUS_SUCCESS
            ? "Pesanan Berhasil — {$this->transaction->reference}"
            : "Pesanan Gagal Diproses — {$this->transaction->reference}";

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'emails.order-status-updated',
            with: [
                'transaction' => $this->transaction,
                'invoiceUrl'  => route('storefront.invoices.search', ['reference' => $this->transaction->reference]),
            ],
        );
    }
}
