<?php

namespace App\Services\Duitku;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Klien resmi Duitku Payment Gateway API v2.
 *
 * Endpoint (docs.duitku.com):
 *  - POST {base_url}/paymentmethod/getpaymentmethod (SHA-256 signature)
 *  - POST {base_url}/v2/inquiry                     (MD5 signature)
 *  - POST {base_url}/transactionStatus              (MD5 signature)
 *
 * API key tidak pernah ditulis ke log, exception, atau payload cache.
 */
class DuitkuClient
{
    public const CACHE_CHANNELS_KEY = 'duitku.payment_methods.v1';

    public function isConfigured(): bool
    {
        return filled($this->merchantCode()) && filled($this->apiKey());
    }

    public function isProduction(): bool
    {
        return (bool) config('duitku.is_production', false);
    }

    public function merchantCode(): string
    {
        return trim((string) config('duitku.merchant_code', ''));
    }

    private function apiKey(): string
    {
        return trim((string) config('duitku.api_key', ''));
    }

    public function baseUrl(): string
    {
        $configured = trim((string) config('duitku.base_url', ''));

        if ($configured !== '') {
            return rtrim($configured, '/');
        }

        return $this->isProduction()
            ? 'https://passport.duitku.com/webapi/api/merchant'
            : 'https://sandbox.duitku.com/webapi/api/merchant';
    }

    /**
     * Daftar metode pembayaran aktif dari Duitku (`paymentmethod/getpaymentmethod`).
     *
     * @return array<int, array{paymentMethod: string, paymentName: string, paymentImage: string, totalFee: int}>
     */
    public function getPaymentMethods(int $amount = 10000): array
    {
        $this->assertConfigured();

        $merchantCode = $this->merchantCode();
        $amount       = max(1000, $amount);
        $datetime     = Carbon::now('Asia/Jakarta')->format('Y-m-d H:i:s');
        $signature    = hash('sha256', $merchantCode . $amount . $datetime . $this->apiKey());

        $response = $this->postJson('/paymentmethod/getpaymentmethod', [
            'merchantCode' => $merchantCode,
            'amount'       => $amount,
            'datetime'     => $datetime,
            'signature'    => $signature,
        ], ambiguousOnFailure: false);

        $code = (string) ($response['responseCode'] ?? '');

        if ($code !== '' && $code !== '00') {
            throw new DuitkuException('Duitku menolak daftar metode pembayaran: ' . ($response['responseMessage'] ?? $code));
        }

        $items = $response['paymentFee'] ?? [];

        if (!is_array($items)) {
            return [];
        }

        $normalized = [];

        foreach ($items as $item) {
            if (!is_array($item) || empty($item['paymentMethod'])) {
                continue;
            }

            $normalized[] = [
                'paymentMethod' => strtoupper(trim((string) $item['paymentMethod'])),
                'paymentName'   => (string) ($item['paymentName'] ?? $item['paymentMethod']),
                'paymentImage'  => (string) ($item['paymentImage'] ?? ''),
                'totalFee'      => (int) ($item['totalFee'] ?? 0),
            ];
        }

        return $normalized;
    }

    /**
     * Daftar kode `paymentMethod` aktif di akun merchant Duitku (di-cache).
     * Mengembalikan null bila belum dikonfigurasi atau Duitku sedang tidak dapat dihubungi.
     *
     * @return array<int, string>|null
     */
    public function activeChannelCodes(): ?array
    {
        if (!$this->isConfigured()) {
            return null;
        }

        $cacheKey = self::CACHE_CHANNELS_KEY . ':' . md5($this->merchantCode() . '|' . $this->baseUrl());
        $cached   = Cache::get($cacheKey);

        if (is_array($cached)) {
            return $cached;
        }

        try {
            $methods = $this->getPaymentMethods(10000);
            $codes   = array_values(array_unique(array_map(
                fn (array $m) => $m['paymentMethod'],
                $methods
            )));

            Cache::put($cacheKey, $codes, now()->addMinutes((int) config('duitku.channel_cache_minutes', 60)));

            return $codes;
        } catch (Throwable $e) {
            Log::warning('Duitku gagal mengambil daftar metode pembayaran (fallback katalog statis).', [
                'error' => $this->redact($e->getMessage()),
            ]);

            return null;
        }
    }

    /**
     * Buat transaksi pembayaran baru di Duitku (`POST /v2/inquiry`).
     *
     * Signature resmi: md5(merchantCode + merchantOrderId + paymentAmount + apiKey)
     *
     * @param  array<string, mixed> $params
     * @return array<string, mixed>
     */
    public function createTransaction(array $params): array
    {
        $this->assertConfigured();

        $merchantCode    = $this->merchantCode();
        $merchantOrderId = trim((string) ($params['merchantOrderId'] ?? ''));
        $paymentAmount   = (int) ($params['paymentAmount'] ?? 0);
        $paymentMethod   = strtoupper(trim((string) ($params['paymentMethod'] ?? '')));

        if ($merchantOrderId === '' || $paymentAmount <= 0 || $paymentMethod === '') {
            throw new DuitkuException('Parameter transaksi Duitku tidak lengkap.');
        }

        $signature = $this->inquirySignature($merchantOrderId, $paymentAmount);

        $payload = [
            'merchantCode'     => $merchantCode,
            'paymentAmount'    => $paymentAmount,
            'paymentMethod'    => $paymentMethod,
            'merchantOrderId'  => $merchantOrderId,
            'productDetails'   => mb_substr((string) ($params['productDetails'] ?? 'Pembayaran ALIGO'), 0, 255),
            'additionalParam'  => (string) ($params['additionalParam'] ?? ''),
            'merchantUserInfo' => mb_substr((string) ($params['merchantUserInfo'] ?? ''), 0, 255),
            'customerVaName'   => mb_substr((string) ($params['customerVaName'] ?? 'Pelanggan ALIGO'), 0, 20),
            'email'            => (string) ($params['email'] ?? ''),
            'phoneNumber'      => (string) ($params['phoneNumber'] ?? ''),
            'itemDetails'      => $params['itemDetails'] ?? [],
            'callbackUrl'      => (string) ($params['callbackUrl'] ?? ''),
            'returnUrl'        => (string) ($params['returnUrl'] ?? ''),
            'signature'        => $signature,
            'expiryPeriod'     => max(15, (int) ($params['expiryPeriod'] ?? config('duitku.expiry_minutes', 60))),
        ];

        $response = $this->postJson('/v2/inquiry', $payload, ambiguousOnFailure: true);

        $statusCode = (string) ($response['statusCode'] ?? '');

        if ($statusCode !== '00') {
            $message = (string) ($response['statusMessage'] ?? $response['Message'] ?? 'Permintaan ditolak oleh Duitku.');
            throw new DuitkuException($this->redact($message));
        }

        return $response;
    }

    /**
     * Cek status transaksi resmi di Duitku (`POST /transactionStatus`).
     *
     * Signature resmi: md5(merchantCode + merchantOrderId + apiKey)
     * statusCode: 00 = Success, 01 = Process/Pending, 02 = Canceled/Expired
     *
     * @return array<string, mixed>
     */
    public function transactionStatus(string $merchantOrderId): array
    {
        $this->assertConfigured();

        $merchantOrderId = trim($merchantOrderId);

        if ($merchantOrderId === '') {
            throw new DuitkuException('merchantOrderId wajib diisi untuk cek status Duitku.');
        }

        $merchantCode = $this->merchantCode();
        $signature    = $this->statusSignature($merchantOrderId);

        $response = $this->postJson('/transactionStatus', [
            'merchantCode'    => $merchantCode,
            'merchantOrderId' => $merchantOrderId,
            'signature'       => $signature,
        ], ambiguousOnFailure: false);

        if (!isset($response['statusCode'])) {
            throw new DuitkuException('Respons transactionStatus Duitku tidak valid.');
        }

        return $response;
    }

    /**
     * Verifikasi signature callback Duitku (fail-closed).
     *
     * Formula resmi Duitku: md5(merchantCode + amount + merchantOrderId + apiKey)
     */
    public function verifyCallbackSignature(
        ?string $merchantCode,
        string|int|null $amount,
        ?string $merchantOrderId,
        ?string $signature
    ): bool {
        if (!$this->isConfigured()) {
            return false;
        }

        $merchantCode    = trim((string) $merchantCode);
        $amountStr       = trim((string) $amount);
        $merchantOrderId = trim((string) $merchantOrderId);
        $signature       = strtolower(trim((string) $signature));

        if ($merchantCode === '' || $amountStr === '' || $merchantOrderId === '' || $signature === '') {
            return false;
        }

        if (!hash_equals($this->merchantCode(), $merchantCode)) {
            return false;
        }

        $expected = strtolower(md5($merchantCode . $amountStr . $merchantOrderId . $this->apiKey()));

        return hash_equals($expected, $signature);
    }

    public function inquirySignature(string $merchantOrderId, int $paymentAmount): string
    {
        return md5($this->merchantCode() . $merchantOrderId . $paymentAmount . $this->apiKey());
    }

    public function statusSignature(string $merchantOrderId): string
    {
        return md5($this->merchantCode() . $merchantOrderId . $this->apiKey());
    }

    private function assertConfigured(): void
    {
        if (!$this->isConfigured()) {
            throw new DuitkuException('Kredensial Duitku (DUITKU_MERCHANT_CODE / DUITKU_API_KEY) belum dikonfigurasi.');
        }
    }

    private function http(): PendingRequest
    {
        $request = Http::acceptJson()
            ->asJson()
            ->timeout((int) config('duitku.timeout', 20))
            ->connectTimeout(10);

        $caBundle = config('duitku.ca_bundle');
        if (is_string($caBundle) && $caBundle !== '' && is_file($caBundle)) {
            $request = $request->withOptions(['verify' => $caBundle]);
        }

        return $request;
    }

    /**
     * @param  array<string, mixed> $payload
     * @return array<string, mixed>
     */
    private function postJson(string $path, array $payload, bool $ambiguousOnFailure): array
    {
        $url = $this->baseUrl() . $path;

        try {
            $response = $this->http()->post($url, $payload);
        } catch (ConnectionException $e) {
            throw new DuitkuAmbiguousException('Koneksi ke Duitku terputus atau timeout.', 0, $e);
        } catch (Throwable $e) {
            $msg = 'Gagal menghubungi Duitku: ' . $this->redact($e->getMessage());
            throw $ambiguousOnFailure ? new DuitkuAmbiguousException($msg, 0, $e) : new DuitkuException($msg, 0, $e);
        }

        $status = $response->status();
        $json   = $response->json();

        if ($status >= 500) {
            throw new DuitkuAmbiguousException("Duitku mengembalikan HTTP {$status}.");
        }

        if (!is_array($json)) {
            $msg = "Respons Duitku bukan JSON valid (HTTP {$status}).";
            throw $ambiguousOnFailure ? new DuitkuAmbiguousException($msg) : new DuitkuException($msg);
        }

        if ($status >= 400) {
            $detail = (string) ($json['Message'] ?? $json['statusMessage'] ?? $json['responseMessage'] ?? "HTTP {$status}");
            throw new DuitkuException($this->redact($detail));
        }

        return $json;
    }

    private function redact(string $message): string
    {
        $key = $this->apiKey();

        if ($key !== '') {
            $message = str_replace($key, '[REDACTED]', $message);
        }

        return $message;
    }
}
