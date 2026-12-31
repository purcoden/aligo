<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\VipTransaction;
use App\Support\CustomerOrderStatus;
use App\Support\CustomerValidation;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Cek Transaksi — halaman publik untuk melacak status pesanan asli dari database.
 *
 * Keamanan & privasi:
 * - Tidak pernah menampilkan daftar transaksi milik pengguna lain kepada tamu.
 *   Pelanggan yang sudah login dapat melihat riwayat transaksinya sendiri (terpaginasi).
 * - Pencarian menggunakan nomor referensi/kode pesanan (dan opsional email untuk
 *   verifikasi tambahan). Bila email diberikan dan tidak cocok, respons identik
 *   "tidak ditemukan" agar tidak membocorkan keberadaan transaksi orang lain.
 * - Nomor HP dan data tujuan dimasking untuk tamu; hanya tampil penuh bagi pemilik
 *   yang login atau terverifikasi lewat kecocokan email.
 * - Dibatasi rate limit per IP dan per referensi untuk mencegah brute force.
 */
class InvoiceController extends Controller
{
    public function show(Request $request): View
    {
        return view('store.invoices.index', [
            'customerTransactions' => $this->customerTransactions($request),
        ]);
    }

    public function search(Request $request): View|RedirectResponse
    {
        // Kompatibilitas tautan lama ?invoice=REF -> langsung ke halaman pembayaran.
        if (! $request->filled('reference') && $request->filled('invoice')) {
            $legacyRef = trim((string) $request->query('invoice'));
            if ($legacyRef !== '' && preg_match('/^[A-Za-z0-9\-_]{3,60}$/', $legacyRef) === 1) {
                return redirect()->route('storefront.payment.show', $legacyRef);
            }
        }

        $data = $request->validate([
            'reference' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9\-_]+$/'],
            'email' => ['nullable', 'email', 'max:190'],
        ], CustomerValidation::messages([
            'reference.required' => 'Masukkan nomor invoice terlebih dahulu.',
            'reference.regex' => 'Format nomor invoice tidak valid.',
            'email.email' => 'Format alamat email tidak valid.',
        ]), CustomerValidation::attributes());

        $reference = trim((string) $data['reference']);
        $inputEmail = isset($data['email']) && trim((string) $data['email']) !== ''
            ? mb_strtolower(trim((string) $data['email']))
            : null;

        // Rate limit per IP (20/menit) + per referensi (30/menit) anti brute-force/scraping.
        $ipKey = 'invoice-search:'.$request->ip();
        $refKey = 'invoice-search-ref:'.sha1(mb_strtolower($reference));

        foreach ([[$ipKey, 20], [$refKey, 30]] as [$limitKey, $max]) {
            if (RateLimiter::tooManyAttempts($limitKey, $max)) {
                throw ValidationException::withMessages([
                    'reference' => 'Terlalu banyak percobaan. Coba lagi dalam '.RateLimiter::availableIn($limitKey).' detik.',
                ]);
            }
        }

        RateLimiter::hit($ipKey, 60);
        RateLimiter::hit($refKey, 60);

        /** @var VipTransaction|null $transaction */
        $transaction = VipTransaction::query()
            ->with(['manualTransferAccount', 'customer'])
            ->where('reference', $reference)
            ->first();

        $customerTransactions = $this->customerTransactions($request);

        if ($transaction === null) {
            return view('store.invoices.index', [
                'searched' => $reference,
                'searchedEmail' => $inputEmail,
                'notFound' => true,
                'customerTransactions' => $customerTransactions,
            ]);
        }

        if ($transaction->isOwnerReplacement()) {
            $original = $transaction->replacesOriginalTransaction();
            if ($original !== null) {
                return redirect()->route('storefront.invoices.search', array_filter([
                    'reference' => $original->reference,
                    'email'     => $inputEmail,
                ], static fn ($v) => $v !== null && $v !== ''));
            }
        }

        $trxEmail = mb_strtolower(trim((string) ($transaction->customer_email ?? $transaction->customer?->email ?? '')));
        if ($inputEmail !== null && ($trxEmail === '' || ! hash_equals($trxEmail, $inputEmail))) {
            // Jangan bocorkan bahwa referensi ada untuk email lain.
            return view('store.invoices.index', [
                'searched' => $reference,
                'searchedEmail' => $inputEmail,
                'notFound' => true,
                'customerTransactions' => $customerTransactions,
            ]);
        }

        /** @var Customer|null $loggedIn */
        $loggedIn = auth('customer')->user();
        $isVerifiedOwner = ($loggedIn !== null && $transaction->customer_id !== null && (int) $transaction->customer_id === (int) $loggedIn->id)
            || ($inputEmail !== null && $trxEmail !== '' && hash_equals($trxEmail, $inputEmail));

        $orderStatus = CustomerOrderStatus::resolve($transaction);

        $localExpired = $transaction->payment_status === VipTransaction::PAY_UNPAID
            && $transaction->payment_expired_at !== null
            && $transaction->payment_expired_at->isPast();

        $displayAmount = (int) ($transaction->payment_amount ?: $transaction->sell_price);
        $rawPhone = $transaction->customer_phone ?? $transaction->customer?->phone;

        return view('store.invoices.index', [
            'searched' => $reference,
            'searchedEmail' => $inputEmail,
            'transaction' => $transaction,
            'orderStatus' => $orderStatus,
            'paymentMethodLabel' => $this->resolvePaymentMethodLabel($transaction),
            'displayAmount' => $displayAmount,
            'displayTarget' => $isVerifiedOwner ? (string) $transaction->target : $this->maskTarget((string) $transaction->target),
            'maskedPhone' => $this->maskPhone($rawPhone),
            'localExpired' => $localExpired,
            'isVerifiedOwner' => $isVerifiedOwner,
            'customerTransactions' => $customerTransactions,
        ]);
    }

    /**
     * Riwayat transaksi milik pelanggan yang sedang login (terpaginasi).
     * Mengembalikan null untuk tamu agar tidak pernah membocorkan transaksi orang lain.
     */
    private function customerTransactions(Request $request): ?LengthAwarePaginator
    {
        /** @var Customer|null $customer */
        $customer = auth('customer')->user();
        if ($customer === null) {
            return null;
        }

        return VipTransaction::query()
            ->where('customer_id', $customer->id)
            ->excludeOwnerReplacements()
            ->latest('id')
            ->paginate(10, ['id', 'reference', 'kind', 'service_name', 'sell_price', 'payment_amount', 'payment_group', 'payment_channel_code', 'status', 'payment_status', 'refund_status', 'meta', 'created_at'])
            ->withQueryString();
    }

    private function resolvePaymentMethodLabel(VipTransaction $transaction): string
    {
        if ($transaction->payment_group === VipTransaction::GROUP_MANUAL_TRANSFER) {
            $bank = $transaction->manualTransferAccount?->bank_name;

            return $bank ? "Transfer Manual ({$bank})" : 'Transfer Manual';
        }

        if ($transaction->payment_group === VipTransaction::GROUP_QRIS_MANUAL) {
            return 'QRIS Manual';
        }

        $groupLabel = config("payment_channels.groups.{$transaction->payment_group}.label");
        $channel = trim((string) ($transaction->payment_channel_code ?: $transaction->payment_method ?: ''));

        if ($groupLabel && $channel !== '') {
            return "{$groupLabel} ({$channel})";
        }

        if ($channel !== '') {
            return $channel;
        }

        return is_string($groupLabel) && $groupLabel !== '' ? $groupLabel : '-';
    }

    /**
     * "6281234567890" -> "6281****890".
     */
    private function maskPhone(?string $phone): ?string
    {
        if (blank($phone)) {
            return $phone;
        }

        // Nomor dipakai sebagai rahasia verifikasi kepemilikan (OrderAccess):
        // hanya 2 digit terakhir yang boleh terlihat oleh tamu.
        $end = strlen($phone) > 4 ? substr($phone, -2) : '';

        return str_repeat('*', max(6, strlen($phone) - strlen($end))).$end;
    }

    /**
     * Sensor sebagian ID/tujuan akun bagi tamu yang belum memverifikasi kepemilikan.
     */
    private function maskTarget(string $target): string
    {
        $target = trim($target);
        $len = mb_strlen($target);

        if ($len <= 4) {
            return str_repeat('*', max(1, $len));
        }

        return mb_substr($target, 0, 2).str_repeat('*', max(3, $len - 4)).mb_substr($target, -2);
    }
}
