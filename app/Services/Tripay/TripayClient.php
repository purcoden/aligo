<?php

namespace App\Services\Tripay;

use App\Support\DevSimulator;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Klien HTTP tipis untuk API Tripay (closed payment).
 *
 * Semua respons Tripay berbentuk {success, message, data}. success=false
 * diperlakukan sebagai kegagalan — pesan mentahnya dicatat ke log, pelanggan
 * hanya menerima pesan yang aman.
 */
class TripayClient
{
    private string $apiKey;
    private string $privateKey;
    private string $merchantCode;

    public function __construct()
    {
        $this->apiKey       = (string) config('tripay.api_key');
        $this->privateKey   = (string) config('tripay.private_key');
        $this->merchantCode = (string) config('tripay.merchant_code');
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '' && $this->privateKey !== '' && $this->merchantCode !== '';
    }

    public function isSimulated(): bool
    {
        return !$this->isConfigured() && DevSimulator::isActive('tripay');
    }

    public function isProduction(): bool
    {
        return (bool) config('tripay.is_production');
    }

    /**
     * POST transaction/create.
     *
     * @param  array<string, mixed> $payload tanpa signature — ditambahkan di sini
     * @return array<string, mixed> isi `data`
     */
    public function createTransaction(array $payload): array
    {
        if ($this->isSimulated()) {
            $ref    = (string) ($payload['merchant_ref'] ?? ('DEV-' . time()));
            $method = strtoupper((string) ($payload['method'] ?? 'QRIS'));
            $amount = (int) ($payload['amount'] ?? 0);

            return [
                'reference'     => 'DEV-T-' . strtoupper(substr(md5($ref . microtime(true)), 0, 12)),
                'merchant_ref'  => $ref,
                'payment_method'=> $method,
                'amount'        => $amount,
                'status'        => 'UNPAID',
                'pay_code'      => '8800' . substr(preg_replace('/\D/', '', md5($ref)), 0, 12),
                'checkout_url'  => url('/pembayaran/' . $ref),
                'expired_time'  => now()->addMinutes((int) config('tripay.expiry_minutes', 60))->timestamp,
                'instructions'  => [
                    [
                        'title' => '[DEV SIMULATOR] Instruksi Pembayaran Lokal',
                        'steps' => [
                            'Ini adalah transaksi simulator development (tanpa panggilan API Tripay).',
                            'Gunakan metode ini hanya untuk verifikasi alur lokal sebelum integrasi production.',
                        ],
                    ],
                ],
            ];
        }

        $payload['signature'] = $this->transactionSignature(
            (string) $payload['merchant_ref'],
            (int) $payload['amount']
        );

        $json = $this->send('post', 'transaction/create', $payload);

        if (!data_get($json, 'success')) {
            Log::warning('Tripay transaction/create ditolak', [
                'merchant_ref' => $payload['merchant_ref'],
                'method'       => $payload['method'] ?? null,
                'message'      => data_get($json, 'message'),
            ]);

            throw new RuntimeException(
                'Metode pembayaran yang dipilih sedang tidak dapat diproses. '
                . 'Silakan pilih metode lain atau coba lagi beberapa saat lagi.'
            );
        }

        return (array) data_get($json, 'data', []);
    }

    /**
     * GET transaction/detail — status resmi, dipakai memverifikasi ulang
     * callback lunas dan oleh tripay:reconcile.
     *
     * @return array<string, mixed>
     */
    public function transactionDetail(string $tripayReference): array
    {
        if ($this->isSimulated()) {
            return [
                'reference' => $tripayReference,
                'status'    => 'UNPAID',
            ];
        }

        $json = $this->send('get', 'transaction/detail', ['reference' => $tripayReference]);

        if (!data_get($json, 'success')) {
            throw new RuntimeException('Tripay transaction/detail: ' . (string) data_get($json, 'message', 'gagal'));
        }

        return (array) data_get($json, 'data', []);
    }

    /**
     * Cari tagihan milik kita lewat merchant_ref (merchant/transactions).
     * Dipakai memulihkan transaction/create yang jawabannya tidak sampai.
     *
     * Mengembalikan baris tagihan yang merchant_ref-nya SAMA PERSIS, atau null
     * bila Tripay menjawab dengan pasti bahwa tidak ada. Gagal menghubungi
     * Tripay melempar exception (= belum bisa dipastikan), bukan null.
     *
     * @return array<string, mixed>|null
     */
    public function findByMerchantRef(string $merchantRef): ?array
    {
        $json = $this->send('get', 'merchant/transactions', ['merchant_ref' => $merchantRef, 'per_page' => 5]);

        if (!data_get($json, 'success')) {
            throw new RuntimeException('Tripay merchant/transactions: ' . (string) data_get($json, 'message', 'gagal'));
        }

        foreach ((array) data_get($json, 'data', []) as $row) {
            if ((string) data_get($row, 'merchant_ref') === $merchantRef) {
                return (array) $row;
            }
        }

        return null;
    }

    /**
     * Daftar channel merchant (merchant/payment-channel), di-cache. Null bila
     * Tripay tidak bisa dihubungi — pemanggil memutuskan sendiri.
     *
     * @return array<int, array<string, mixed>>|null
     */
    public function paymentChannels(bool $fresh = false): ?array
    {
        if ($this->isSimulated()) {
            return [
                ['code' => 'QRIS',     'name' => 'QRIS (Dev Simulator)',        'group' => 'E-Wallet',        'active' => true, 'minimum_amount' => 1000,  'maximum_amount' => 10000000],
                ['code' => 'BRIVA',    'name' => 'BRI Virtual Account (Dev)',   'group' => 'Virtual Account', 'active' => true, 'minimum_amount' => 10000, 'maximum_amount' => 50000000],
                ['code' => 'BCAVA',    'name' => 'BCA Virtual Account (Dev)',   'group' => 'Virtual Account', 'active' => true, 'minimum_amount' => 10000, 'maximum_amount' => 50000000],
                ['code' => 'BNIVA',    'name' => 'BNI Virtual Account (Dev)',   'group' => 'Virtual Account', 'active' => true, 'minimum_amount' => 10000, 'maximum_amount' => 50000000],
                ['code' => 'MANDIRIVA','name' => 'Mandiri VA (Dev)',            'group' => 'Virtual Account', 'active' => true, 'minimum_amount' => 10000, 'maximum_amount' => 50000000],
                ['code' => 'DANA',     'name' => 'DANA (Dev Simulator)',        'group' => 'E-Wallet',        'active' => true, 'minimum_amount' => 1000,  'maximum_amount' => 10000000],
                ['code' => 'OVO',      'name' => 'OVO (Dev Simulator)',         'group' => 'E-Wallet',        'active' => true, 'minimum_amount' => 1000,  'maximum_amount' => 10000000],
                ['code' => 'ALFAMART', 'name' => 'Alfamart (Dev Simulator)',    'group' => 'Convenience Store','active' => true, 'minimum_amount' => 10000, 'maximum_amount' => 5000000],
            ];
        }

        if (!$this->isConfigured()) {
            return null;
        }

        $key = 'tripay:payment-channels:' . ($this->isProduction() ? 'prod' : 'sandbox');

        if ($fresh) {
            Cache::forget($key);
        }

        $cached = Cache::get($key);

        if (is_array($cached)) {
            return $cached;
        }

        try {
            $json = $this->send('get', 'merchant/payment-channel');
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        if (!data_get($json, 'success')) {
            Log::warning('Tripay merchant/payment-channel gagal', ['message' => data_get($json, 'message')]);

            return null;
        }

        $channels = array_values((array) data_get($json, 'data', []));

        Cache::put($key, $channels, now()->addMinutes(max(1, (int) config('tripay.channel_cache_minutes', 30))));

        return $channels;
    }

    /**
     * Data satu channel (termasuk minimum_amount/maximum_amount) dari daftar
     * yang di-cache. Null bila tidak ada atau daftar tidak bisa diambil.
     *
     * @return array<string, mixed>|null
     */
    public function channel(string $code): ?array
    {
        foreach ($this->paymentChannels() ?? [] as $channel) {
            if ((string) data_get($channel, 'code') === $code) {
                return (array) $channel;
            }
        }

        return null;
    }

    /**
     * Kode channel yang AKTIF di akun merchant. Null = tidak diketahui.
     *
     * @return array<int, string>|null
     */
    public function activeChannelCodes(): ?array
    {
        $channels = $this->paymentChannels();

        if ($channels === null) {
            return null;
        }

        return collect($channels)
            ->filter(fn($channel) => (bool) data_get($channel, 'active'))
            ->pluck('code')
            ->map(fn($code) => (string) $code)
            ->values()
            ->all();
    }

    /** HMAC-SHA256(merchantCode + merchantRef + amount, privateKey). */
    public function transactionSignature(string $merchantRef, int $amount): string
    {
        return hash_hmac('sha256', $this->merchantCode . $merchantRef . $amount, $this->privateKey);
    }

    /** X-Callback-Signature = HMAC-SHA256(raw JSON body, privateKey). */
    public function callbackSignatureValid(string $rawBody, ?string $signature): bool
    {
        if ($signature === null || $signature === '' || $this->privateKey === '') {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $this->privateKey), $signature);
    }

    /**
     * @param  array<string, mixed> $data query (GET) atau body JSON (POST)
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $data = []): array
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('Kredensial Tripay (TRIPAY_API_KEY/PRIVATE_KEY/MERCHANT_CODE) belum diisi di .env.');
        }

        $url = rtrim((string) config('tripay.base_url.' . ($this->isProduction() ? 'production' : 'sandbox')), '/') . '/' . $path;

        try {
            $response = $method === 'get'
                ? $this->http()->get($url, $data)
                : $this->http()->asJson()->post($url, $data);
        } catch (Throwable $e) {
            throw new TripayAmbiguousException('Gagal menghubungi Tripay: ' . $e->getMessage(), 0, $e);
        }

        // 5xx: Tripay bisa saja sudah memproses permintaannya sebelum gagal.
        if ($response->status() >= 500) {
            throw new TripayAmbiguousException("Tripay membalas HTTP {$response->status()}.");
        }

        $json = $response->json();

        // Tripay menyertakan {success:false, message} juga pada 4xx — tetap
        // dikembalikan supaya pesannya bisa dicatat pemanggil.
        if (!is_array($json)) {
            throw new TripayAmbiguousException("Tripay membalas HTTP {$response->status()} dengan format bukan JSON.");
        }

        return $json;
    }

    private function http(): PendingRequest
    {
        return Http::withToken($this->apiKey)
            ->acceptJson()
            ->connectTimeout(10)
            ->timeout((int) config('tripay.timeout', 30));
    }
}
