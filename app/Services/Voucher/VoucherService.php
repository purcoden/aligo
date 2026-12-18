<?php

namespace App\Services\Voucher;

use App\Models\VipTransaction;
use App\Models\Voucher;
use App\Models\VoucherRedemption;
use App\Support\ClientIp;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Validasi, penerapan, dan pelepasan voucher.
 *
 * Penerapan (redeem) berjalan di dalam transaksi pembuatan pesanan: baris voucher dikunci
 * (lockForUpdate), kuota dihitung dari pemakaian AKTIF, lalu baris pemakaian dibuat. Dua unique
 * index di database menjadi sabuk pengaman terakhir bila ada permintaan bersamaan yang lolos
 * pemeriksaan aplikasi. Harga pesanan (sell_price) disimpan SESUDAH potongan, sehingga tagihan
 * dan invoice memakai angka yang tersimpan saat pesanan dibuat.
 */
class VoucherService
{
    /** @var (\Closure(): void)|null Hook uji beban; selalu null di produksi. */
    public static ?\Closure $testHook = null;

    public static function normalizeCode(string $code): string
    {
        return strtoupper(preg_replace('/\s+/', '', trim($code)) ?? '');
    }

    /** Email kanonik: huruf kecil, tanpa "+tag"; untuk Gmail juga tanpa titik. */
    public static function canonicalEmail(string $email): string
    {
        $email = mb_strtolower(trim($email));

        if (!str_contains($email, '@')) {
            return $email;
        }

        [$local, $domain] = explode('@', $email, 2);
        $local = explode('+', $local, 2)[0];

        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            $local = str_replace('.', '', $local);
            $domain = 'gmail.com';
        }

        return $local . '@' . $domain;
    }

    /** @return array{hash: ?string, masked: ?string} */
    public static function ipKeys(?string $ip): array
    {
        if (!config('vouchers.ip_limit.enabled', true) || $ip === null || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return ['hash' => null, 'masked' => null];
        }

        $masked = self::mask($ip);

        if (!config('vouchers.ip_limit.allow_private', false) && ClientIp::isProxyAddress($ip)) {
            Log::warning('Batas IP voucher dilewati: request->ip() berisi IP proxy/privat. Set TRUSTED_PROXIES yang benar.');

            return ['hash' => null, 'masked' => $masked];
        }

        return ['hash' => hash_hmac('sha256', 'voucher|' . ClientIp::normalize($ip), (string) config('app.key')), 'masked' => $masked];
    }

    private static function mask(string $ip): string
    {
        $packed = @inet_pton($ip);

        if ($packed !== false && strlen($packed) === 4) {
            $p = explode('.', $ip);

            return "{$p[0]}.{$p[1]}.{$p[2]}.0";
        }

        $groups = explode(':', (string) inet_ntop($packed ?: ''));

        return implode(':', array_slice($groups, 0, 3)) . '::';
    }

    /**
     * Hitung potongan. Melempar VoucherException bila syarat harga tidak terpenuhi.
     *
     * @return array{discount: int, final: int}
     */
    public function quote(Voucher $voucher, int $price, int $cost): array
    {
        if ($price < (int) $voucher->min_purchase) {
            throw new VoucherException('Minimum pembelian Rp' . number_format((int) $voucher->min_purchase, 0, ',', '.') . ' untuk memakai voucher ini.');
        }

        $discount = $voucher->type === Voucher::TYPE_PERCENT
            ? (int) floor($price * min(100, (int) $voucher->value) / 100)
            : (int) $voucher->value;

        if ($voucher->max_discount !== null && (int) $voucher->max_discount > 0) {
            $discount = min($discount, (int) $voucher->max_discount);
        }

        $discount = min($discount, $price - 1);   // harga akhir minimal Rp1

        if (config('vouchers.floor_at_cost', true) && $cost > 0) {
            $discount = min($discount, $price - $cost);   // tidak pernah di bawah modal
        }

        if ($discount <= 0) {
            throw new VoucherException('Voucher tidak dapat dipakai untuk produk ini karena harganya sudah di batas terendah.');
        }

        return ['discount' => $discount, 'final' => $price - $discount];
    }

    /**
     * Keadaan voucher (aktif, jendela waktu, kuota).
     *
     * $lock = true (jalur penerapan): kuota dihitung dengan LOCKING READ (FOR UPDATE). Di MySQL/MariaDB
     * REPEATABLE READ, pembacaan biasa memakai snapshot yang bisa sudah dibuat SEBELUM voucher dikunci
     * (mis. pembacaan tabel lain dalam transaksi yang sama lebih dulu) sehingga pemakaian yang baru di-commit
     * proses lain tidak terlihat dan kuota terlampaui. Locking read selalu membaca data terbaru.
     */
    private function assertUsable(?Voucher $voucher, bool $lock = false): Voucher
    {
        if ($voucher === null) {
            throw new VoucherException('Kode voucher tidak ditemukan.');
        }

        if (!$voucher->is_active) {
            throw new VoucherException('Voucher ini sedang tidak aktif.');
        }

        if ($voucher->starts_at !== null && $voucher->starts_at->isFuture()) {
            throw new VoucherException('Voucher belum berlaku. Mulai berlaku ' . $voucher->starts_at->translatedFormat('d M Y H:i') . '.');
        }

        if ($voucher->expires_at !== null && $voucher->expires_at->isPast()) {
            throw new VoucherException('Voucher sudah kedaluwarsa.');
        }

        if ($voucher->quota !== null) {
            $active = $lock ? $voucher->activeRedemptions()->lockForUpdate()->count() : $voucher->activeRedemptions()->count();

            if ($active >= (int) $voucher->quota) {
                throw new VoucherException('Kuota voucher sudah habis.');
            }
        }

        return $voucher;
    }

    private function assertNotUsed(Voucher $voucher, ?string $emailKey, ?string $ipKey, bool $lock = false): void
    {
        $q = fn () => $lock ? $voucher->activeRedemptions()->lockForUpdate() : $voucher->activeRedemptions();

        if ($emailKey !== null && $q()->where('active_email_key', $emailKey)->exists()) {
            throw new VoucherException('Voucher ini sudah pernah kamu gunakan dengan email ini.');
        }

        if ($ipKey !== null && $q()->where('active_ip_key', $ipKey)->exists()) {
            throw new VoucherException('Voucher ini sudah digunakan dari koneksi internet ini.');
        }
    }

    /**
     * Pratinjau untuk checkout (tanpa menyimpan apa pun).
     *
     * @return array{code: string, discount: int, price_before: int, price_after: int, message: string}
     */
    public function preview(string $code, int $price, int $cost, ?string $email, ?string $ip): array
    {
        $voucher = $this->assertUsable(Voucher::where('code', self::normalizeCode($code))->first());
        $quote = $this->quote($voucher, $price, $cost);

        $emailKey = filled($email) ? hash('sha256', self::canonicalEmail((string) $email)) : null;
        // Pratinjau tanpa pesan spesifik email/IP agar tidak menjadi oracle
        // pemakaian voucher per alamat email milik orang lain.
        try {
            $this->assertNotUsed($voucher, $emailKey, self::ipKeys($ip)['hash']);
        } catch (VoucherException) {
            throw new VoucherException('Voucher tidak dapat digunakan untuk data pesanan ini.');
        }

        return [
            'code' => $voucher->code,
            'discount' => $quote['discount'],
            'price_before' => $price,
            'price_after' => $quote['final'],
            'message' => 'Voucher ' . $voucher->code . ' berhasil dipakai. Potongan Rp' . number_format($quote['discount'], 0, ',', '.') . '.',
        ];
    }

    /**
     * Terapkan voucher pada pesanan yang BARU dibuat. Panggil di dalam DB::transaction yang
     * sama dengan pembuatan pesanan; melempar VoucherException membatalkan seluruh pesanan.
     *
     * @param  array{code: string, email: ?string, ip: ?string, customer_id?: ?int}  $ctx
     */
    public function redeem(array $ctx, VipTransaction $transaction): VoucherRedemption
    {
        $email = trim((string) ($ctx['email'] ?? ''));

        if ($email === '') {
            throw new VoucherException('Email diperlukan untuk memakai voucher.');
        }

        $voucher = Voucher::where('code', self::normalizeCode((string) $ctx['code']))->lockForUpdate()->first();
        $this->assertUsable($voucher, lock: true);

        $price = (int) $transaction->sell_price;
        $quote = $this->quote($voucher, $price, (int) $transaction->cost_price);

        $emailKey = hash('sha256', self::canonicalEmail($email));
        $ip = self::ipKeys($ctx['ip'] ?? null);
        $this->assertNotUsed($voucher, $emailKey, $ip['hash'], lock: true);

        // Hanya untuk uji beban (vouchers:race-test): memperlebar jendela antara pemeriksaan dan insert.
        if (self::$testHook !== null) {
            (self::$testHook)();
        }

        try {
            $redemption = DB::transaction(fn () => VoucherRedemption::create([
                'voucher_id' => $voucher->id,
                'vip_transaction_id' => $transaction->id,
                'customer_id' => $ctx['customer_id'] ?? null,
                'email' => mb_strtolower($email),
                'active_email_key' => $emailKey,
                'active_ip_key' => $ip['hash'],
                'ip_masked' => $ip['masked'],
                'original_amount' => $price,
                'discount_amount' => $quote['discount'],
                'final_amount' => $quote['final'],
                'redeemed_at' => Carbon::now(),
            ]));
        } catch (UniqueConstraintViolationException) {
            // Permintaan bersamaan lolos pemeriksaan aplikasi; unique index database yang menolak.
            throw new VoucherException('Voucher ini sudah digunakan (email atau koneksi internet yang sama).');
        }

        $transaction->sell_price = $quote['final'];
        $transaction->meta = array_merge((array) ($transaction->meta ?? []), ['voucher' => [
            'code' => $voucher->code,
            'discount' => $quote['discount'],
            'original_price' => $price,
            'redemption_id' => $redemption->id,
        ]]);
        $transaction->save();

        return $redemption;
    }

    /** Lepas pemakaian voucher milik pesanan yang batal/kedaluwarsa/gagal/dihapus sebelum dibayar. */
    public function release(VipTransaction $transaction, string $reason): int
    {
        return VoucherRedemption::where('vip_transaction_id', $transaction->id)
            ->whereNull('released_at')
            ->update([
                'released_at' => Carbon::now(),
                'release_reason' => mb_substr($reason, 0, 30),
                'active_email_key' => null,
                'active_ip_key' => null,
                'updated_at' => Carbon::now(),
            ]);
    }
}
