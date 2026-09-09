<?php

namespace App\Services\Midtrans;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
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
        // HTTP — 201/200 sukses, selainnya (mis. 400/406 validasi/fraud,
        // atau 5xx kanal belum aktif di akun merchant) adalah penolakan yang
        // pesannya lebih berguna daripada kode HTTP semata.
        if (!in_array($statusCode, ['200', '201'], true)) {
            $errorMessages = (array) data_get($json, 'error_messages', []);

            $detail = $errorMessages !== []
                ? implode(' ', $errorMessages)
                : (string) data_get($json, 'status_message', 'no status_message');

            // Detail mentah Midtrans (biasanya Bahasa Inggris, mis. "Payment
            // channel is not activated") berguna untuk developer, bukan untuk
            // pelanggan — dicatat ke log, lalu dilempar pesan yang aman.
            Log::warning('Midtrans charge ditolak', [
                'status_code' => $statusCode,
                'detail'      => $detail,
                'order_id'    => data_get($payload, 'transaction_details.order_id'),
                'payment_type' => data_get($payload, 'payment_type'),
            ]);

            throw new RuntimeException(
                'Metode pembayaran yang dipilih sedang tidak dapat diproses. '
                . 'Silakan pilih metode lain atau coba lagi beberapa saat lagi.'
            );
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

        // 4xx DAN 5xx tetap dikembalikan ke pemanggil (charge() yang membaca
        // status_message) — bukan dilempar generik di sini. Midtrans hampir
        // selalu menyertakan status_message/error_messages yang jauh lebih
        // berguna daripada sekadar kode status, termasuk pada error 5xx
        // (mis. kanal belum diaktifkan di akun merchant) yang sebelumnya
        // sempat tertelan di sini dan hanya tampil sebagai "HTTP 500".
        return $json;
    }
}
