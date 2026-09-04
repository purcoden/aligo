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
 * dikonfirmasi. Isinya karena itu bukan bukti lunas, melainkan instruksi
 * bayar (nomor VA / QR / kode toko / rekening tujuan, tergantung kanal yang
 * dipilih pelanggan) dan batas waktu bayar. Judul dan isi sengaja tidak
 * memakai kata "lunas" atau "berhasil" untuk menghindari kesan pembayaran
 * sudah diterima.
 *
 * Link pembayaran dihitung dari reference transaksi sendiri (BUKAN
 * parameter terpisah seperti snapRedirectUrl versi Snap lama) — halaman
 * /pembayaran/{reference} selalu ada dan selalu menampilkan instruksi yang
 * sesuai kanal apa pun yang dipakai, jadi tidak ada lagi nilai yang perlu
 * dioper dari pemanggil.
 */
class OrderInvoiceMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly VipTransaction $transaction) {}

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
                'payUrl'      => route('storefront.payment.show', $this->transaction->reference),
            ],
        );
    }
}
