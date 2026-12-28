<?php

namespace App\Services\Duitku;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Klien resmi Duitku Payment Gateway API v2 (HMAC-SHA256).
 *
 * Endpoint & formula signature resmi (https://docs.duitku.com/api/id/):
 *  - POST {base_url}/paymentmethod/getpaymentmethod
 *      HMAC-SHA256(merchantCode + amount + datetime, apiKey)
 *  - POST {base_url}/v2/inquiry (signatureVersion = '2' direkomendasikan)
 *      V2: HMAC-SHA256(merchantCode + merchantOrderId + paymentAmount + email + paymentMethod, apiKey)
 *      V1: HMAC-SHA256(merchantCode + merchantOrderId + paymentAmount, apiKey)
 *  - POST {base_url}/transactionStatus
 *      HMAC-SHA256(merchantCode + merchantOrderId, apiKey)
 *  - Callback (POST /webhooks/duitku, application/x-www-form-urlencoded)
 *      V2: HMAC-SHA256(merchantCode + amount + merchantOrderId + reference + paymentCode + resultCode + publisherOrderId, apiKey)
 *      V1: HMAC-SHA256(merchantCode + amount + merchantOrderId, apiKey)
 *
 * Metode MD5 dan SHA-256 biasa sudah deprecated per April 2026.
 * API key tidak pernah ditulis ke log, exception, atau payload cache.
 */
class DuitkuClient
{
    public const CACHE_CHANNELS_KEY = 'duitku.payment_methods.v1';

    /** @var array<string, array<int, string>|null> */
    private array $memoizedChannelCodes = [];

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

    public function signatureVersion(): string
    {
        $version = trim((string) config('duitku.signature_version', '2'));

        return in_array($version, ['1', '2'], true) ? $version : '2';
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
    public function getPaymentMethods(int $amount = 10000, ?int $timeout = null): array
    {
        $this->assertConfigured();

        $merchantCode = $this->merchantCode();
        $amount = max(1000, $amount);
        $datetime = Carbon::now('Asia/Jakarta')->format('Y-m-d H:i:s');
        $signature = hash_hmac('sha256', $merchantCode.$amount.$datetime, $this->apiKey());

        $response = $this->postJson('/paymentmethod/getpaymentmethod', [
            'merchantCode' => $merchantCode,
            'amount' => $amount,
            'datetime' => $datetime,
            'signature' => $signature,
        ], ambiguousOnFailure: false, timeout: $timeout);

        $code = (string) ($response['responseCode'] ?? '');

        if ($code !== '' && $code !== '00') {
            throw new DuitkuException('Duitku menolak daftar metode pembayaran: '.($response['responseMessage'] ?? $code));
        }

        $items = $response['paymentFee'] ?? [];

        if (! is_array($items)) {
            return [];
        }

        $normalized = [];

        foreach ($items as $item) {
            if (! is_array($item) || empty($item['paymentMethod'])) {
                continue;
            }

            $normalized[] = [
                'paymentMethod' => strtoupper(trim((string) $item['paymentMethod'])),
                'paymentName' => (string) ($item['paymentName'] ?? $item['paymentMethod']),
                'paymentImage' => (string) ($item['paymentImage'] ?? ''),
                'totalFee' => (int) ($item['totalFee'] ?? 0),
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
        if (! $this->isConfigured()) {
            return null;
        }

        $cacheKey = self::CACHE_CHANNELS_KEY.':'.md5($this->merchantCode().'|'.$this->baseUrl());

        if (array_key_exists($cacheKey, $this->memoizedChannelCodes)) {
            return $this->memoizedChannelCodes[$cacheKey];
        }

        $cached = Cache::get($cacheKey);

        if (is_array($cached)) {
            return $this->memoizedChannelCodes[$cacheKey] = $cached;
        }

        $failKey = $cacheKey.':failed';

        if (Cache::has($failKey)) {
            return $this->memoizedChannelCodes[$cacheKey] = null;
        }

        $lock = Cache::lock($cacheKey.':lock', 15);
        $acquired = false;

        try {
            $lock->block(2);
            $acquired = true;
        } catch (LockTimeoutException) {
            $recheck = Cache::get($cacheKey);

            return $this->memoizedChannelCodes[$cacheKey] = is_array($recheck) ? $recheck : null;
        }

        try {
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                return $this->memoizedChannelCodes[$cacheKey] = $cached;
            }

            if (Cache::has($failKey)) {
                return $this->memoizedChannelCodes[$cacheKey] = null;
            }

            $channelTimeout = max(2, min(15, (int) config('duitku.channel_timeout', 5)));
            $methods = $this->getPaymentMethods(10000, $channelTimeout);
            $codes = array_values(array_unique(array_map(
                fn (array $m) => $m['paymentMethod'],
                $methods
            )));

            $ttl = $codes === []
                ? now()->addSeconds(max(60, min(120, (int) config('duitku.channel_negative_cache_seconds', 90))))
                : now()->addMinutes(max(1, (int) config('duitku.channel_cache_minutes', 60)));

            Cache::put($cacheKey, $codes, $ttl);
            Cache::forget($failKey);

            return $this->memoizedChannelCodes[$cacheKey] = $codes;
        } catch (Throwable $e) {
            $negativeTtl = max(60, min(120, (int) config('duitku.channel_negative_cache_seconds', 90)));
            Cache::put($failKey, true, now()->addSeconds($negativeTtl));

            Log::warning('Duitku gagal mengambil daftar metode pembayaran (fallback katalog statis).', [
                'error' => $this->redact($e->getMessage()),
            ]);

            return $this->memoizedChannelCodes[$cacheKey] = null;
        } finally {
            if ($acquired) {
                $lock->release();
            }
        }
    }

    /**
     * Buat transaksi pembayaran baru di Duitku (`POST /v2/inquiry`).
     *
     * Signature resmi (HMAC-SHA256 lowercase hex):
     *  - V2 (signatureVersion='2'): hash_hmac('sha256', merchantCode + merchantOrderId + paymentAmount + email + paymentMethod, apiKey)
     *  - V1 (signatureVersion='1'): hash_hmac('sha256', merchantCode + merchantOrderId + paymentAmount, apiKey)
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function createTransaction(array $params): array
    {
        $this->assertConfigured();

        $merchantCode = $this->merchantCode();
        $merchantOrderId = trim((string) ($params['merchantOrderId'] ?? ''));
        $paymentAmount = (int) ($params['paymentAmount'] ?? 0);
        $paymentMethod = strtoupper(trim((string) ($params['paymentMethod'] ?? '')));
        $email = trim((string) ($params['email'] ?? ''));
        $signatureVersion = $this->signatureVersion();

        if ($merchantOrderId === '' || $paymentAmount <= 0 || $paymentMethod === '') {
            throw new DuitkuException('Parameter transaksi Duitku tidak lengkap.');
        }

        $signature = $this->inquirySignature($merchantOrderId, $paymentAmount, $email, $paymentMethod, $signatureVersion);

        $payload = [
            'merchantCode' => $merchantCode,
            'paymentAmount' => $paymentAmount,
            'paymentMethod' => $paymentMethod,
            'merchantOrderId' => $merchantOrderId,
            'productDetails' => mb_substr((string) ($params['productDetails'] ?? 'Pembayaran ALIGO'), 0, 255),
            'additionalParam' => (string) ($params['additionalParam'] ?? ''),
            'merchantUserInfo' => mb_substr((string) ($params['merchantUserInfo'] ?? ''), 0, 255),
            'customerVaName' => mb_substr((string) ($params['customerVaName'] ?? 'Pelanggan ALIGO'), 0, 20),
            'email' => $email,
            'phoneNumber' => (string) ($params['phoneNumber'] ?? ''),
            'itemDetails' => $params['itemDetails'] ?? [],
            'callbackUrl' => (string) ($params['callbackUrl'] ?? ''),
            'returnUrl' => (string) ($params['returnUrl'] ?? ''),
            'signature' => $signature,
            'signatureVersion' => $signatureVersion,
            'expiryPeriod' => max(15, (int) ($params['expiryPeriod'] ?? config('duitku.expiry_minutes', 60))),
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
     * Signature resmi: hash_hmac('sha256', merchantCode + merchantOrderId, apiKey)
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
        $signature = $this->statusSignature($merchantOrderId);

        $response = $this->postJson('/transactionStatus', [
            'merchantCode' => $merchantCode,
            'merchantOrderId' => $merchantOrderId,
            'signature' => $signature,
        ], ambiguousOnFailure: false);

        if (! isset($response['statusCode'])) {
            throw new DuitkuException('Respons transactionStatus Duitku tidak valid.');
        }

        return $response;
    }

    /**
     * Verifikasi signature callback Duitku (fail-closed, timing-safe).
     *
     * Formula resmi Duitku (HMAC-SHA256 lowercase hex):
     *  - V2: hash_hmac('sha256', merchantCode + amount + merchantOrderId + reference + paymentCode + resultCode + publisherOrderId, apiKey)
     *  - V1: hash_hmac('sha256', merchantCode + amount + merchantOrderId, apiKey)
     */
    public function verifyCallbackSignature(
        ?string $merchantCode,
        string|int|null $amount,
        ?string $merchantOrderId,
        ?string $signature,
        ?string $reference = null,
        ?string $paymentCode = null,
        ?string $resultCode = null,
        ?string $publisherOrderId = null,
        ?string $version = null
    ): bool {
        if (! $this->isConfigured()) {
            return false;
        }

        $merchantCode = trim((string) $merchantCode);
        $amountStr = trim((string) $amount);
        $merchantOrderId = trim((string) $merchantOrderId);
        $signature = strtolower(trim((string) $signature));

        if ($merchantCode === '' || $amountStr === '' || $merchantOrderId === '' || $signature === '') {
            return false;
        }

        if (! hash_equals($this->merchantCode(), $merchantCode)) {
            return false;
        }

        $ver = $version ?? $this->signatureVersion();

        if ($ver === '2') {
            $referenceStr = trim((string) ($reference ?? ''));
            $paymentCodeStr = trim((string) ($paymentCode ?? ''));
            $resultCodeStr = trim((string) ($resultCode ?? ''));
            $publisherOrderIdStr = (string) ($publisherOrderId ?? '');

            if ($referenceStr === '' || $paymentCodeStr === '' || $resultCodeStr === '') {
                return false;
            }

            $stringToSign = $merchantCode.$amountStr.$merchantOrderId.$referenceStr.$paymentCodeStr.$resultCodeStr.$publisherOrderIdStr;
        } elseif ($ver === '1') {
            $stringToSign = $merchantCode.$amountStr.$merchantOrderId;
        } else {
            return false;
        }

        $expected = strtolower(hash_hmac('sha256', $stringToSign, $this->apiKey()));

        return hash_equals($expected, $signature);
    }

    public function inquirySignature(
        string $merchantOrderId,
        int $paymentAmount,
        string $email = '',
        string $paymentMethod = '',
        ?string $version = null
    ): string {
        $ver = $version ?? $this->signatureVersion();

        $stringToSign = $ver === '1'
            ? $this->merchantCode().$merchantOrderId.$paymentAmount
            : $this->merchantCode().$merchantOrderId.$paymentAmount.$email.$paymentMethod;

        return hash_hmac('sha256', $stringToSign, $this->apiKey());
    }

    public function statusSignature(string $merchantOrderId): string
    {
        return hash_hmac('sha256', $this->merchantCode().$merchantOrderId, $this->apiKey());
    }

    private function assertConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new DuitkuException('Kredensial Duitku (DUITKU_MERCHANT_CODE / DUITKU_API_KEY) belum dikonfigurasi.');
        }
    }

    private function http(?int $timeout = null): PendingRequest
    {
        $effectiveTimeout = $timeout !== null ? max(2, $timeout) : (int) config('duitku.timeout', 20);
        $connectTimeout = min(10, $effectiveTimeout);

        $request = Http::acceptJson()
            ->asJson()
            ->timeout($effectiveTimeout)
            ->connectTimeout($connectTimeout);

        $caBundle = config('duitku.ca_bundle');
        if (is_string($caBundle) && $caBundle !== '' && is_file($caBundle)) {
            $request = $request->withOptions(['verify' => $caBundle]);
        }

        return $request;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function postJson(string $path, array $payload, bool $ambiguousOnFailure, ?int $timeout = null): array
    {
        $url = $this->baseUrl().$path;

        try {
            $response = $this->http($timeout)->post($url, $payload);
        } catch (ConnectionException $e) {
            throw new DuitkuAmbiguousException('Koneksi ke Duitku terputus atau timeout.', 0, $e);
        } catch (Throwable $e) {
            $msg = 'Gagal menghubungi Duitku: '.$this->redact($e->getMessage());
            throw $ambiguousOnFailure ? new DuitkuAmbiguousException($msg, 0, $e) : new DuitkuException($msg, 0, $e);
        }

        $status = $response->status();
        $json = $response->json();

        if ($status >= 500) {
            throw new DuitkuAmbiguousException("Duitku mengembalikan HTTP {$status}.");
        }

        if (! is_array($json)) {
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
