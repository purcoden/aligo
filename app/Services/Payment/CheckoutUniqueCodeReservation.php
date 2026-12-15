<?php

namespace App\Services\Payment;

use App\Models\Customer;
use App\Models\ManualTransferAccount;
use App\Models\PaymentSetting;
use App\Models\VipTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Reservasi kode unik pembayaran manual (transfer bank & QRIS manual) di sisi SERVER
 * sejak halaman checkout dibuka, sebelum pelanggan menekan tombol konfirmasi.
 *
 * Jaminan:
 * - Kode unik selalu dibuat dan dikelola oleh server (bukan random frontend).
 * - Tetap sama ketika halaman di-refresh atau request quote diulang oleh sesi yang sama.
 * - Atomik via Cache::add() per slot (group, scope, code) + pengecekan real-time terhadap
 *   transaksi aktif di vip_transactions agar dua checkout bersamaan tidak mendapat kode sama.
 * - Otomatis kedaluwarsa setelah TTL (default 30 menit) bila checkout dibatalkan/gagal,
 *   dan dilepas dari cache segera setelah transaksi sah tersimpan di database.
 */
class CheckoutUniqueCodeReservation
{
    public const RESERVATION_TTL_SECONDS = 1800;

    public static function isManualGroup(string $group): bool
    {
        return in_array($group, [
            VipTransaction::GROUP_MANUAL_TRANSFER,
            VipTransaction::GROUP_QRIS_MANUAL,
        ], true);
    }

    public static function scopeFor(string $group, ?int $manualAccountId = null): ?int
    {
        if ($group === VipTransaction::GROUP_QRIS_MANUAL) {
            return 0;
        }

        if ($group === VipTransaction::GROUP_MANUAL_TRANSFER && $manualAccountId !== null && $manualAccountId > 0) {
            return $manualAccountId;
        }

        return null;
    }

    public static function ownerIdFromRequest(Request $request, ?Customer $customer = null): string
    {
        if ($request->hasSession()) {
            $token = $request->session()->get('checkout_uc_owner');
            if (! is_string($token) || $token === '') {
                $token = Str::random(32);
                $request->session()->put('checkout_uc_owner', $token);
            }

            return 'session:'.$token;
        }

        if ($customer !== null) {
            return 'customer:'.$customer->getKey();
        }

        return 'ip:'.sha1((string) $request->ip().'|'.(string) $request->userAgent());
    }

    /**
     * Reservasi atau ambil kembali kode unik milik sesi untuk satu scope.
     *
     * @return array{code: ?int, expires_at: ?int}
     */
    public function reserve(string $ownerId, string $group, int $scope): array
    {
        if (! self::isManualGroup($group)) {
            return ['code' => null, 'expires_at' => null];
        }

        $ownerHash = $this->ownerHash($ownerId);
        $maxCode = max(1, (int) config('payment.manual_unique_code_max', 999));
        $ownerKey = $this->ownerKey($ownerHash, $group, $scope);

        $usedInDb = $this->activeDbCodes($group, $scope);

        // 1. Jika sesi ini sudah memegang reservasi aktif yang belum bentrok dengan DB, pakai ulang!
        $existing = Cache::get($ownerKey);
        if (is_array($existing)
            && isset($existing['code'], $existing['expires_at'])
            && (int) $existing['expires_at'] > time()) {
            $existingCode = (int) $existing['code'];
            $slotHolder = Cache::get($this->slotKey($group, $scope, $existingCode));

            if ($existingCode >= 1
                && $existingCode <= $maxCode
                && $slotHolder === $ownerHash
                && ! in_array($existingCode, $usedInDb, true)) {
                return [
                    'code' => $existingCode,
                    'expires_at' => (int) $existing['expires_at'],
                ];
            }
        }

        // 2. Pilih kandidat yang belum dipakai DB dan klaim slot secara atomik (Cache::add).
        $candidates = array_values(array_diff(range(1, $maxCode), $usedInDb));
        shuffle($candidates);

        $expiresAt = time() + self::RESERVATION_TTL_SECONDS;
        foreach ($candidates as $candidate) {
            $slotKey = $this->slotKey($group, $scope, $candidate);
            if (Cache::add($slotKey, $ownerHash, self::RESERVATION_TTL_SECONDS)) {
                Cache::put($ownerKey, [
                    'code' => $candidate,
                    'expires_at' => $expiresAt,
                ], self::RESERVATION_TTL_SECONDS);

                return [
                    'code' => $candidate,
                    'expires_at' => $expiresAt,
                ];
            }
        }

        return ['code' => null, 'expires_at' => null];
    }

    /**
     * Reservasi kode unik di server untuk seluruh metode manual aktif saat halaman checkout dibuka.
     *
     * @return array<string, int> peta "{group}:{scope}" => kode unik
     */
    public function reserveAllForCheckout(string $ownerId): array
    {
        $codes = [];
        $settings = PaymentSetting::current();

        if ($settings->isActive('qris_manual')) {
            $res = $this->reserve($ownerId, VipTransaction::GROUP_QRIS_MANUAL, 0);
            if ($res['code'] !== null) {
                $codes[VipTransaction::GROUP_QRIS_MANUAL.':0'] = $res['code'];
            }
        }

        if ($settings->isActive('manual_transfer')) {
            $accountIds = ManualTransferAccount::query()
                ->where('is_active', true)
                ->pluck('id');

            foreach ($accountIds as $accountId) {
                $scope = (int) $accountId;
                $res = $this->reserve($ownerId, VipTransaction::GROUP_MANUAL_TRANSFER, $scope);
                if ($res['code'] !== null) {
                    $codes[VipTransaction::GROUP_MANUAL_TRANSFER.':'.$scope] = $res['code'];
                }
            }
        }

        return $codes;
    }

    /**
     * Ambil kode unik yang sudah direservasi untuk sesi ini (tanpa membuat kode baru).
     */
    public function reservedCode(string $ownerId, string $group, int $scope): ?int
    {
        if (! self::isManualGroup($group)) {
            return null;
        }

        $ownerHash = $this->ownerHash($ownerId);
        $existing = Cache::get($this->ownerKey($ownerHash, $group, $scope));

        if (! is_array($existing)
            || ! isset($existing['code'], $existing['expires_at'])
            || (int) $existing['expires_at'] <= time()) {
            return null;
        }

        $code = (int) $existing['code'];
        if (Cache::get($this->slotKey($group, $scope, $code)) !== $ownerHash) {
            return null;
        }

        return $code;
    }

    /**
     * True bila kode sedang direservasi oleh sesi checkout lain.
     */
    public function isReservedByOther(string $group, int $scope, int $code, ?string $ownerId = null): bool
    {
        $holder = Cache::get($this->slotKey($group, $scope, $code));
        if (! is_string($holder) || $holder === '') {
            return false;
        }

        if ($ownerId === null) {
            return true;
        }

        return $holder !== $this->ownerHash($ownerId);
    }

    /**
     * Lepas reservasi dari cache (setelah transaksi berhasil masuk DB atau saat dibatalkan).
     */
    public function release(string $ownerId, string $group, int $scope): void
    {
        $ownerHash = $this->ownerHash($ownerId);
        $ownerKey = $this->ownerKey($ownerHash, $group, $scope);
        $existing = Cache::get($ownerKey);

        if (is_array($existing) && isset($existing['code'])) {
            $slotKey = $this->slotKey($group, $scope, (int) $existing['code']);
            if (Cache::get($slotKey) === $ownerHash) {
                Cache::forget($slotKey);
            }
        }

        Cache::forget($ownerKey);
    }

    /** @return array<int, int> */
    private function activeDbCodes(string $group, int $scope): array
    {
        return VipTransaction::query()
            ->where('payment_group', $group)
            ->where('payment_unique_scope', $scope)
            ->where(fn ($q) => $q
                ->where('payment_status', VipTransaction::PAY_AWAITING_VERIFICATION)
                ->orWhere(fn ($q) => $q
                    ->where('payment_status', VipTransaction::PAY_UNPAID)
                    ->where(fn ($q) => $q->whereNull('payment_expired_at')->orWhere('payment_expired_at', '>', Carbon::now()))))
            ->whereNotNull('payment_unique_code')
            ->pluck('payment_unique_code')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    private function ownerHash(string $ownerId): string
    {
        return sha1($ownerId);
    }

    private function ownerKey(string $ownerHash, string $group, int $scope): string
    {
        return "checkout:uc:owner:{$ownerHash}:{$group}:{$scope}";
    }

    private function slotKey(string $group, int $scope, int $code): string
    {
        return "checkout:uc:slot:{$group}:{$scope}:{$code}";
    }
}
