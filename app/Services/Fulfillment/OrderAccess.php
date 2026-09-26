<?php

namespace App\Services\Fulfillment;

use App\Models\Customer;
use App\Models\VipTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;

/**
 * Siapa yang boleh MELIHAT HASIL (token/kode/akun/link) sebuah pesanan.
 *
 * Nomor referensi hanya membuka STATUS. Hasil butuh salah satu bukti:
 *   1. login sebagai pemilik pesanan (guard customer);
 *   2. sesi browser yang membuat pesanan (dicatat saat checkout);
 *   3. tautan bertanda tangan dari email (grant() saat diklik);
 *   4. verifikasi email/nomor WhatsApp yang dipakai saat checkout.
 *
 * Bukti 2–4 disimpan di sesi. Menebak referensi tidak cukup.
 */
class OrderAccess
{
    private const SESSION_KEY = 'fulfillment.granted';
    private const MAX_GRANTS  = 50;

    public function grant(Request $request, VipTransaction $transaction): void
    {
        if (!$request->hasSession()) {
            return;
        }

        $granted = (array) $request->session()->get(self::SESSION_KEY, []);

        $granted[$transaction->reference] = now()->getTimestamp();

        if (count($granted) > self::MAX_GRANTS) {
            asort($granted);
            $granted = array_slice($granted, -self::MAX_GRANTS, null, true);
        }

        $request->session()->put(self::SESSION_KEY, $granted);
    }

    public function allows(Request $request, VipTransaction $transaction): bool
    {
        $customer = auth('customer')->user();

        if ($customer !== null && $transaction->customer_id !== null
            && (int) $transaction->customer_id === (int) $customer->getAuthIdentifier()) {
            return true;
        }

        if ($request->hasSession()) {
            $granted = (array) $request->session()->get(self::SESSION_KEY, []);

            return isset($granted[$transaction->reference]);
        }

        return false;
    }

    /** Email (persis, tanpa beda huruf) atau nomor WhatsApp yang sama dengan transaksi. */
    public function verifyContact(VipTransaction $transaction, string $contact): bool
    {
        $contact = trim($contact);

        if ($contact === '') {
            return false;
        }

        if (str_contains($contact, '@')) {
            return filled($transaction->customer_email)
                && hash_equals(mb_strtolower((string) $transaction->customer_email), mb_strtolower($contact));
        }

        $phone = Customer::normalizePhone($contact);

        return filled($phone) && filled($transaction->customer_phone)
            && hash_equals((string) Customer::normalizePhone($transaction->customer_phone), (string) $phone);
    }

    /** Tautan "Lihat hasil" untuk email: bertanda tangan, kedaluwarsa. */
    public function signedUrl(VipTransaction $transaction): string
    {
        return URL::temporarySignedRoute(
            'storefront.order.access',
            now()->addDays(max(1, (int) config('fulfillment_results.access_link_days', 90))),
            ['transaction' => $transaction->reference]
        );
    }
}
