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
     * Buat transaksi Snap.
     *
     * @param  array<string, mixed> $payload
     * @return array{token: string, redirect_url: string}
     */
    public function createSnapTransaction(array $payload): array
    {
        $json = $this->request('post', $this->snapUrl(), $payload);

        $token = (string) data_get($json, 'token');

        if ($token === '') {
            $errors = (array) data_get($json, 'error_messages', []);

            throw new RuntimeException(
                $errors !== []
                    ? 'Midtrans menolak permintaan: ' . implode(' ', $errors)
                    : 'Midtrans tidak mengembalikan token pembayaran.'
            );
        }

        return [
            'token'        => $token,
            'redirect_url' => (string) data_get($json, 'redirect_url'),
        ];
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

    protected function snapUrl(): string
    {
        return (string) config('midtrans.snap_url.' . ($this->isProduction() ? 'production' : 'sandbox'));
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
