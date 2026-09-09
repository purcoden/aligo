<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\VipTransaction;
use App\Services\Midtrans\PaymentService;
use App\Support\CustomerOrderStatus;
use App\Support\SafeMessage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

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

    public function uploadProof(Request $request, VipTransaction $transaction, PaymentService $payments): RedirectResponse
    {
        $data = $request->validate([
            'proof' => 'required|image|mimes:jpg,jpeg,png,webp|max:4096',
        ], [
            'proof.required' => 'Unggah bukti transfer terlebih dahulu.',
            'proof.image'    => 'Berkas harus berupa gambar (JPG/PNG/WebP).',
            'proof.max'      => 'Ukuran gambar maksimal 4 MB.',
        ]);

        try {
            $payments->submitManualTransferProof($transaction, $data['proof']);
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['proof' => SafeMessage::forUser(
                $e,
                'Bukti transfer gagal dikirim. Silakan coba lagi beberapa saat lagi.'
            )]);
        }

        return redirect()
            ->route('storefront.payment.show', $transaction->reference)
            ->with('status', 'Bukti transfer berhasil dikirim. Pesanan diproses begitu admin memverifikasi.');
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
