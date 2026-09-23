<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\VipTransaction;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use App\Support\CustomerValidation;

/**
 * Pintu masuk "Konfirmasi Pembayaran" untuk pembayaran manual — transfer
 * bank maupun QRIS statis merchant (VipTransaction::MANUAL_GROUPS).
 *
 * Halaman /pembayaran/{reference} sudah bisa menerima konfirmasi, tapi hanya
 * bisa dicapai lewat tautan hasil checkout atau email. Tamu yang menutup tab
 * setelah transfer — kasus paling umum pada transfer manual, karena jeda
 * antara pesan dan bayar bisa berjam-jam — tidak punya jalan kembali. Menu
 * ini memberi jalan itu: cukup nomor referensi.
 *
 * Polanya sengaja sama dengan InvoiceController (cari lalu redirect), bukan
 * form konfirmasi yang berdiri sendiri — supaya hanya ada SATU tempat
 * konfirmasi diterima dan divalidasi (Store\PaymentController::confirm).
 */
class PaymentConfirmationController extends Controller
{
    /** Percobaan pencarian per IP per menit. Menebak referensi 14+ karakter
     *  acak tidak realistis, tapi enumerasi tetap tidak perlu difasilitasi. */
    private const MAX_ATTEMPTS = 15;

    public function show(): View
    {
        return view('store.payment.confirm', [
            'reference'   => null,
            'transaction' => null,
        ]);
    }

    public function search(Request $request): RedirectResponse|View
    {
        $data = $request->validate([
            'reference' => 'required|string|max:40',
        ], CustomerValidation::messages([
            'reference.required' => 'Masukkan nomor referensi pesanan terlebih dahulu.',
        ]), CustomerValidation::attributes());

        $key = 'confirm-lookup:' . $request->ip();

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            return back()
                ->withInput()
                ->withErrors(['reference' => 'Terlalu banyak percobaan. Coba lagi dalam ' . RateLimiter::availableIn($key) . ' detik.']);
        }

        RateLimiter::hit($key, 60);

        $reference = strtoupper(trim($data['reference']));

        /** @var VipTransaction|null $transaction */
        $transaction = VipTransaction::where('reference', $reference)->first();

        if ($transaction === null) {
            return view('store.payment.confirm', [
                'reference'   => $reference,
                'transaction' => null,
                'notFound'    => true,
            ]);
        }

        if (!in_array($transaction->payment_group, VipTransaction::MANUAL_GROUPS, true)) {
            // Pesanan gateway tidak perlu konfirmasi manual; halaman
            // pembayarannya sendiri sudah menampilkan status terkini.
            return redirect()->route('storefront.payment.show', $transaction->reference);
        }

        RateLimiter::clear($key);

        return redirect()->route('storefront.payment.show', $transaction->reference);
    }
}
