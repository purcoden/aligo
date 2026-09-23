<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\VipTransaction;
use App\Support\CustomerOrderStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use App\Support\CustomerValidation;

/**
 * Cek Transaksi — halaman PUBLIK, tanpa login. Siapa pun yang tahu nomor
 * invoice-nya sendiri (dikirim lewat email tagihan/konfirmasi, atau
 * terlihat di halaman pembayaran Tripay) bisa memeriksa statusnya.
 *
 * Desain statis (aligo-static/Cek Transaksi) punya tabel "Transaksi
 * Real-Time" yang menampilkan SEMUA order terbaru ke siapa saja — nomor
 * HP lengkap, nama, tujuan top up, semuanya publik. Itu TIDAK dibuat di
 * sini: itu bukan fitur, itu kebocoran data pelanggan. Nomor invoice
 * (App\Models\VipTransaction::newReference(), 14+ karakter acak+timestamp)
 * sudah cukup sulit ditebak untuk jadi kunci pencarian sendiri — sama seperti
 * kebanyakan halaman "lacak pesanan" di toko online lain — tapi menampilkannya
 * ke SEMUA pengunjung tanpa diminta adalah hal yang berbeda sama sekali.
 *
 * Nomor telepon di hasil pencarian DITUTUPI sebagian (lihat maskPhone()):
 * pemilik invoice tahu nomornya sendiri dan bisa mengonfirmasi dari potongan
 * yang terlihat, tapi siapa pun yang kebetulan menebak/melihat nomor invoice
 * orang lain tidak mendapat nomor HP utuh.
 */
class InvoiceController extends Controller
{
    public function show(): View
    {
        return view('store.invoices.index');
    }

    public function search(Request $request): View
    {
        $data = $request->validate([
            'reference' => 'required|string|max:60',
        ], CustomerValidation::messages([
            'reference.required' => 'Masukkan nomor invoice terlebih dahulu.',
        ]), CustomerValidation::attributes());

        // Dibatasi per IP, bukan per nomor invoice: nomor invoice sudah
        // acak, jadi risikonya bukan satu nomor ditebak berkali-kali,
        // melainkan satu IP mencoba banyak kombinasi berturut-turut.
        $key = 'invoice-search:' . $request->ip();

        if (RateLimiter::tooManyAttempts($key, 20)) {
            throw ValidationException::withMessages([
                'reference' => 'Terlalu banyak percobaan. Coba lagi dalam ' . RateLimiter::availableIn($key) . ' detik.',
            ]);
        }

        RateLimiter::hit($key, 60);

        $reference = trim($data['reference']);

        $transaction = VipTransaction::where('reference', $reference)->first();

        if ($transaction === null) {
            return view('store.invoices.index', [
                'searched'   => $reference,
                'notFound'   => true,
            ]);
        }

        $orderStatus = CustomerOrderStatus::resolve($transaction);

        // Kedaluwarsa hanya berlaku untuk kanal gateway (VA/QRIS/dst) yang
        // punya batas waktu Tripay — transfer manual tidak punya expiry,
        // pelanggan boleh upload bukti kapan saja sebelum diverifikasi.
        $localExpired = $transaction->payment_status === VipTransaction::PAY_UNPAID
            && $transaction->payment_expired_at !== null
            && $transaction->payment_expired_at->isPast();

        return view('store.invoices.index', [
            'searched'    => $reference,
            'transaction' => $transaction,
            'orderStatus' => $orderStatus,
            'maskedPhone' => $this->maskPhone($transaction->customer_phone ?? $transaction->customer?->phone),
            'localExpired' => $localExpired,
        ]);
    }

    /**
     * "6281234567890" -> "6281****890". Empat digit pertama setelah kode
     * negara dan tiga digit terakhir tetap terlihat — cukup untuk pemilik
     * nomor mengenali miliknya sendiri, tidak cukup untuk orang lain
     * memakainya kembali di tempat lain.
     */
    private function maskPhone(?string $phone): ?string
    {
        if (blank($phone) || strlen($phone) < 8) {
            return $phone;
        }

        $start = substr($phone, 0, 6);
        $end   = substr($phone, -3);

        return $start . str_repeat('*', max(3, strlen($phone) - 9)) . $end;
    }
}
