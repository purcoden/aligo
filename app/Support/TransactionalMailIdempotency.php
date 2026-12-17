<?php

namespace App\Support;

use App\Models\VipTransaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Penjaga idempotensi atomik dua-fase untuk pengiriman email transaksional pelanggan.
 *
 * Fase 1 (acquire): kunci baris transaksi (`lockForUpdate`) dan tandai event
 *   sebagai `sending` dengan token unik. Pemanggil konkuren melihat `sending`
 *   yang masih aktif (< STALE_LOCK_SECONDS) dan langsung melewati — mencegah
 *   duplikat lintas callback/webhook/worker.
 * Fase 2 (send -> confirm / release): eksekusi pengiriman email DI LUAR kunci
 *   database. Jika berhasil, status diubah menjadi `sent` permanen. Jika
 *   transport gagal/melempar exception, kunci `sending` dilepas (hanya jika
 *   token cocok) sehingga retry/reconcile berikutnya masih dapat mengirim ulang
 *   tanpa kehilangan email pelanggan.
 */
final class TransactionalMailIdempotency
{
    public const EVENT_ORDER_CREATED = 'order_created';
    public const EVENT_PAYMENT_PAID = 'payment_paid';
    public const EVENT_TOPUP_SUCCESS = 'topup_success';
    public const EVENT_TOPUP_FAILED = 'topup_failed';

    public const STALE_LOCK_SECONDS = 120;

    /**
     * Jalankan callback pengiriman tepat sekali per (event, transaksi).
     * Mengembalikan true bila email benar-benar dikirim pada panggilan ini,
     * false bila sudah terkirim atau sedang dikirim oleh proses lain.
     *
     * Jika $send melempar exception, klaim `sending` dilepas sebelum exception
     * diteruskan agar pemanggil dapat mencatat log dan retry tetap dimungkinkan.
     *
     * @param  callable(): void  $send
     */
    public static function sendOnce(string $event, VipTransaction $transaction, callable $send): bool
    {
        $token = self::acquire($event, $transaction);

        if ($token === null) {
            return false;
        }

        try {
            $send();
        } catch (Throwable $e) {
            self::release($event, $transaction, $token);
            throw $e;
        }

        self::markSent($event, $transaction, $token);

        return true;
    }

    /**
     * Klaim langsung berstatus `sent` (dipertahankan untuk kompatibilitas).
     */
    public static function claim(string $event, VipTransaction $transaction): bool
    {
        $token = self::acquire($event, $transaction);

        if ($token === null) {
            return false;
        }

        self::markSent($event, $transaction, $token);

        return true;
    }

    private static function acquire(string $event, VipTransaction $transaction): ?string
    {
        $token = (string) Str::uuid();

        if (! $transaction->exists) {
            $cacheKey = self::cacheKey($event, $transaction);
            if (Cache::get($cacheKey) === 'sent') {
                return null;
            }

            return Cache::add($cacheKey, 'sending:'.$token, self::STALE_LOCK_SECONDS) ? $token : null;
        }

        $acquired = false;

        DB::transaction(function () use ($event, $transaction, $token, &$acquired): void {
            /** @var VipTransaction|null $fresh */
            $fresh = VipTransaction::whereKey($transaction->getKey())
                ->lockForUpdate()
                ->first();

            if ($fresh === null) {
                return;
            }

            $meta = is_array($fresh->meta) ? $fresh->meta : [];
            $sent = is_array($meta['mail_sent'] ?? null) ? $meta['mail_sent'] : [];
            $existing = $sent[$event] ?? null;

            if (self::isAlreadySent($existing) || self::isActiveSendingLock($existing)) {
                return;
            }

            $sent[$event] = [
                'status' => 'sending',
                'at'     => Carbon::now()->toIso8601String(),
                'token'  => $token,
            ];
            $meta['mail_sent'] = $sent;

            $fresh->meta = $meta;
            $fresh->save();

            $transaction->meta = $meta;
            $acquired = true;
        });

        return $acquired ? $token : null;
    }

    private static function markSent(string $event, VipTransaction $transaction, string $token): void
    {
        if (! $transaction->exists) {
            Cache::put(self::cacheKey($event, $transaction), 'sent', now()->addDays(7));

            return;
        }

        DB::transaction(function () use ($event, $transaction, $token): void {
            /** @var VipTransaction|null $fresh */
            $fresh = VipTransaction::whereKey($transaction->getKey())
                ->lockForUpdate()
                ->first();

            if ($fresh === null) {
                return;
            }

            $meta = is_array($fresh->meta) ? $fresh->meta : [];
            $sent = is_array($meta['mail_sent'] ?? null) ? $meta['mail_sent'] : [];

            $sent[$event] = [
                'status' => 'sent',
                'at'     => Carbon::now()->toIso8601String(),
                'token'  => $token,
            ];
            $meta['mail_sent'] = $sent;

            $fresh->meta = $meta;
            $fresh->save();

            $transaction->meta = $meta;
        });
    }

    private static function release(string $event, VipTransaction $transaction, string $token): void
    {
        if (! $transaction->exists) {
            $cacheKey = self::cacheKey($event, $transaction);
            if (Cache::get($cacheKey) === 'sending:'.$token) {
                Cache::forget($cacheKey);
            }

            return;
        }

        try {
            DB::transaction(function () use ($event, $transaction, $token): void {
                /** @var VipTransaction|null $fresh */
                $fresh = VipTransaction::whereKey($transaction->getKey())
                    ->lockForUpdate()
                    ->first();

                if ($fresh === null) {
                    return;
                }

                $meta = is_array($fresh->meta) ? $fresh->meta : [];
                $sent = is_array($meta['mail_sent'] ?? null) ? $meta['mail_sent'] : [];
                $current = $sent[$event] ?? null;

                if (is_array($current)
                    && ($current['status'] ?? null) === 'sending'
                    && ($current['token'] ?? null) === $token) {
                    unset($sent[$event]);
                    $meta['mail_sent'] = $sent;
                    $fresh->meta = $meta;
                    $fresh->save();
                    $transaction->meta = $meta;
                }
            });
        } catch (Throwable) {
            // Jangan menutupi exception transport asli bila pelepasan kunci gagal.
        }
    }

    private static function isAlreadySent(mixed $entry): bool
    {
        if (is_string($entry) && trim($entry) !== '') {
            return true;
        }

        return is_array($entry) && ($entry['status'] ?? null) === 'sent';
    }

    private static function isActiveSendingLock(mixed $entry): bool
    {
        if (! is_array($entry) || ($entry['status'] ?? null) !== 'sending') {
            return false;
        }

        $at = $entry['at'] ?? null;
        if (! is_string($at) || trim($at) === '') {
            return false;
        }

        try {
            return Carbon::parse($at)->diffInSeconds(Carbon::now()) < self::STALE_LOCK_SECONDS;
        } catch (Throwable) {
            return false;
        }
    }

    private static function cacheKey(string $event, VipTransaction $transaction): string
    {
        return 'mail:tx:'.$event.':'.($transaction->reference ?: spl_object_id($transaction));
    }

    /**
     * Format label metode pembayaran yang bersih dan mudah dibaca pelanggan.
     */
    public static function paymentMethodLabel(VipTransaction $transaction): string
    {
        $method = trim((string) ($transaction->payment_method ?? ''));
        $channel = trim((string) ($transaction->payment_channel ?? ''));
        $group = trim((string) ($transaction->payment_group ?? ''));

        if ($group === VipTransaction::GROUP_MANUAL_TRANSFER) {
            $bank = $transaction->manualTransferAccount?->bank_name;

            return filled($bank) ? 'Transfer Bank '.strtoupper($bank) : 'Transfer Bank Manual';
        }

        if ($group === VipTransaction::GROUP_QRIS_MANUAL) {
            return 'QRIS Manual';
        }

        if ($method !== '') {
            return $method;
        }

        if ($channel !== '') {
            $configured = config("payment_channels.groups.{$group}.methods.{$channel}.label");
            if (is_string($configured) && trim($configured) !== '') {
                return trim($configured);
            }

            return strtoupper(str_replace(['_', '-'], ' ', $channel));
        }

        return match ($group) {
            VipTransaction::GROUP_QRIS => 'QRIS',
            VipTransaction::GROUP_EWALLET => 'E-Wallet',
            VipTransaction::GROUP_VA => 'Virtual Account',
            VipTransaction::GROUP_CONVENIENCE_STORE => 'Gerai Retail',
            default => 'Pembayaran Otomatis',
        };
    }
}
