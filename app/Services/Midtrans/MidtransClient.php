<?php

namespace App\Services\Midtrans;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class MidtransClient
{
    protected string $serverKey;

    public function __construct()
    {
        $this->serverKey = (string) config('midtrans.server_key');
    }

    public function isConfigured(): bool
    {
        return $this->serverKey !== '';
    }

    public function clientKey(): string
    {
        return (string) config('midtrans.client_key');
    }

    public function isProduction(): bool
    {
        return (bool) config('midtrans.is_production');
    }

    /**
     * Charge Core API (v2/charge) — dipakai untuk semua kanal selain
     * transfer manual (VA, cstore, QRIS, e-wallet). Berbeda dari Snap:
     * kanal sudah dipilih pelanggan SEBELUM permintaan ini, jadi respons
     * langsung berisi detail pembayaran (nomor VA / kode toko / qr_string /
     * actions) tanpa popup pihak ketiga — lihat PaymentService::charge().
     *
     * @param  array<string, mixed> $payload
     * @return array<string, mixed>
     */
    public function charge(array $payload): array
    {
        $json = $this->request('post', $this->apiUrl() . '/charge', $payload);

        $statusCode = (string) data_get($json, 'status_code');

        // Core API membalas 2xx dengan status_code di body, bukan status
        // HTTP — 201/200 sukses, selainnya (mis. 400/406 validasi/fraud)
        // adalah penolakan yang pesannya lebih berguna daripada kode HTTP.
        if (!in_array($statusCode, ['200', '201'], true)) {
            $message = (string) data_get($json, 'status_message', 'Midtrans menolak permintaan charge.');

            throw new RuntimeException($message);
        }

        return $json;
    }

    /**
     * Status resmi dari Midtrans. Dipakai untuk memverifikasi ulang
     * notifikasi dan sebagai jaring pengaman bila webhook tidak pernah tiba.
     *
     * @return array<string, mixed>
     */
    public function status(string $orderId): array
    {
        return $this->request('get', $this->apiUrl() . '/' . rawurlencode($orderId) . '/status');
    }

    /**
     * Verifikasi keaslian notifikasi: SHA512(order_id + status_code +
     * gross_amount + serverKey). Dibandingkan dengan hash_equals supaya
     * tidak bocor lewat waktu perbandingan.
     *
     * @param  array<string, mixed> $payload
     */
    public function signatureValid(array $payload): bool
    {
        $signature = (string) data_get($payload, 'signature_key');

        if ($signature === '' || !$this->isConfigured()) {
            return false;
        }

        $expected = hash('sha512',
            (string) data_get($payload, 'order_id')
            . (string) data_get($payload, 'status_code')
            . (string) data_get($payload, 'gross_amount')
            . $this->serverKey
        );

        return hash_equals($expected, $signature);
    }

    protected function apiUrl(): string
    {
        return (string) config('midtrans.api_url.' . ($this->isProduction() ? 'production' : 'sandbox'));
    }

    /**
     * @param  array<string, mixed> $payload
     * @return array<string, mixed>
     */
    protected function request(string $method, string $url, array $payload = []): array
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException('MIDTRANS_SERVER_KEY belum diisi pada file .env.');
        }

        try {
            $request = Http::withBasicAuth($this->serverKey, '')
                ->acceptJson()
                ->connectTimeout(10)
                ->timeout((int) config('midtrans.timeout', 30));

            $response = $method === 'get'
                ? $request->get($url)
                : $request->asJson()->post($url, $payload);
        } catch (Throwable $e) {
            throw new RuntimeException('Gagal menghubungi Midtrans: ' . $e->getMessage(), 0, $e);
        }

        $json = $response->json();

        if (!is_array($json)) {
            throw new RuntimeException("Midtrans membalas HTTP {$response->status()} dengan format bukan JSON.");
        }

        // 4xx tetap dikembalikan supaya pemanggil bisa membaca error_messages
        // milik Midtrans, yang jauh lebih berguna daripada kode status saja.
        if ($response->serverError()) {
            throw new RuntimeException("Midtrans membalas HTTP {$response->status()}.");
        }

        return $json;
    }
}
