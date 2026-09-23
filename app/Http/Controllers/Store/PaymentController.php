<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\VipTransaction;
use App\Services\Payment\PaymentService;
use App\Support\CustomerOrderStatus;
use App\Support\SafeMessage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;
use App\Support\CustomerValidation;

/**
 * Halaman pembayaran PUBLIK berdasar nomor referensi — pola yang sama
 * persis dengan App\Http\Controllers\Store\InvoiceController (nomor
 * referensi acak 14+ karakter sudah cukup sulit ditebak jadi kunci akses,
 * lihat catatan lengkap di sana). Pelanggan mendarat di sini tepat setelah
 * checkout (lihat purchase-panel.js openPayment()), jadi TIDAK ada langkah
 * "cari nomor invoice" seperti InvoiceController — reference sudah pasti
 * diketahui dari respons checkout.
 */
class PaymentController extends Controller
{
    public function show(VipTransaction $transaction): View
    {
        $transaction->load('manualTransferAccount');

        return view('store.payment.show', [
            'transaction' => $transaction,
            'orderStatus' => CustomerOrderStatus::resolve($transaction),
            'localExpired' => $transaction->payment_status === VipTransaction::PAY_UNPAID
                && $transaction->payment_expired_at !== null
                && $transaction->payment_expired_at->isPast(),
        ]);
    }

    /** Dipoll dari halaman pembayaran tiap beberapa detik supaya pelanggan
     *  tidak perlu me-refresh manual saat menunggu webhook/verifikasi admin. */
    public function status(VipTransaction $transaction): JsonResponse
    {
        return response()->json([
            'data' => [
                'payment_status' => $transaction->payment_status,
                'is_settled'     => $transaction->is_settled,
                'expired'        => $transaction->payment_status === VipTransaction::PAY_UNPAID
                    && $transaction->payment_expired_at !== null
                    && $transaction->payment_expired_at->isPast(),
            ],
        ]);
    }

    /**
     * Konfirmasi pembayaran transfer manual — dipakai pelanggan yang sudah
     * login maupun tamu (rute ini publik, kuncinya nomor referensi).
     *
     * Nominal diminta ulang ke pelanggan meski sistem sudah tahu tagihannya:
     * yang dicocokkan admin dengan mutasi rekening adalah angka yang BENAR-
     * BENAR masuk, dan selisihnya justru sinyal paling berguna (salah ketik
     * nominal, transfer dari bank lain yang kena potongan, dst).
     */
    public function confirm(Request $request, VipTransaction $transaction, PaymentService $payments): RedirectResponse
    {
        $data = $request->validate([
            'sender_name'    => 'required|string|max:120',
            'sender_bank'    => 'required|string|max:60',
            'amount'         => 'required|integer|min:1|max:100000000',
            'transferred_at' => 'required|date|before_or_equal:today|after_or_equal:' . $transaction->created_at->subDay()->toDateString(),
            'note'           => 'nullable|string|max:500',
            'proof'          => 'required|image|mimes:jpg,jpeg,png,webp|max:4096',
        ], CustomerValidation::messages([
            'sender_name.required'    => 'Nama pemilik rekening pengirim wajib diisi.',
            'sender_bank.required'    => 'Bank / e-wallet pengirim wajib diisi.',
            'amount.required'         => 'Nominal yang kamu transfer wajib diisi.',
            'amount.integer'          => 'Nominal hanya boleh berisi angka, tanpa titik atau koma.',
            'transferred_at.required' => 'Tanggal transfer wajib diisi.',
            'transferred_at.before_or_equal'=> 'Tanggal transfer tidak boleh di masa depan.',
            'transferred_at.after_or_equal' => 'Tanggal transfer tidak mungkin lebih awal dari tanggal pesanan.',
            'proof.required'          => 'Unggah bukti transfer terlebih dahulu.',
            'proof.image'             => 'Berkas harus berupa gambar (JPG/PNG/WebP).',
            'proof.max'               => 'Ukuran gambar maksimal 4 MB.',
            'proof.mimes'             => 'Berkas harus berupa gambar (JPG/PNG/WebP).',
            'amount.max'              => 'Nominal terlalu besar. Periksa kembali jumlah transfer.',
            'amount.min'              => 'Nominal transfer tidak valid.',
        ]), CustomerValidation::attributes());

        try {
            $payments->submitManualTransferProof($transaction, $data['proof'], [
                'sender_name'    => $data['sender_name'],
                'sender_bank'    => $data['sender_bank'],
                'amount'         => (int) $data['amount'],
                'transferred_at' => $data['transferred_at'],
                'note'           => $data['note'] ?? null,
            ]);
        } catch (Throwable $e) {
            report($e);

            // Baris ringkas & mudah di-grep, di samping stack trace dari
            // report(): pesan yang dilihat pelanggan sengaja generik (lihat
            // App\Support\SafeMessage), jadi tanpa ini penyebab aslinya
            // tenggelam di antara jejak panjang.
            Log::error(sprintf(
                'Konfirmasi transfer %s gagal [%s]: %s',
                $transaction->reference,
                $e::class,
                $e->getMessage()
            ));

            return back()->withInput()->withErrors(['proof' => SafeMessage::forCustomer(
                $e,
                'Konfirmasi gagal dikirim. Silakan coba lagi beberapa saat lagi.'
            )]);
        }

        return redirect()
            ->route('storefront.payment.show', $transaction->reference)
            ->with('status', 'Konfirmasi pembayaran terkirim. Pesanan diproses begitu admin memverifikasi.');
    }

    public function finish(): View
    {
        return view('store.payment.finish');
    }

    public function failed(): View
    {
        return view('store.payment.failed');
    }
}
