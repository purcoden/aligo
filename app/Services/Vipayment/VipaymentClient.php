<?php

namespace App\Services\Vipayment;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;
use Vipayment\Vipayment;

/**
 * Klien VIP Reseller.
 *
 * SDK vipayment/vipayment-php dipakai untuk katalog dan profil. Jalur order
 * dan cek status TIDAK memakai SDK: connect() miliknya tidak menyetel
 * CURLOPT_TIMEOUT sama sekali dan mematikan verifikasi SSL, dua hal yang tidak
 * bisa ditoleransi di jalur yang memotong saldo. Selain itu SDK v1.0.0 memang
 * tidak punya endpoint social-media, joki, get-stock, maupun get-nickname.
 */
class VipaymentClient
{
    protected string $apiId;
    protected string $apiKey;

    private ?Vipayment $sdk = null;

    public function __construct()
    {
        $this->apiId  = (string) config('vipayment.api_id');
        $this->apiKey = (string) config('vipayment.api_key');
    }

    public function isConfigured(): bool
    {
        return $this->apiId !== '' && $this->apiKey !== '';
    }

    /** Nilai yang sama dikirim VIP Reseller pada header X-Client-Signature webhook. */
    public function signature(): string
    {
        return md5($this->apiId . $this->apiKey);
    }

    // ==================================================================
    // Katalog & profil (lewat SDK)
    // ==================================================================

    /** @return array<string, mixed> */
    public function profile(): array
    {
        return $this->unwrapSdk($this->sdk()->profile(), 'profil');
    }

    /** @return array<int, array<string, mixed>> */
    public function gameServices(?string $game = null, ?string $status = null): array
    {
        return $this->rows($this->unwrapSdk($this->sdk()->serviceGame($game, $status), 'daftar layanan game'));
    }

    /** @return array<int, array<string, mixed>> */
    public function prepaidServices(?string $filterType = null, ?string $filterValue = null): array
    {
        return $this->rows($this->unwrapSdk($this->sdk()->servicePrepaid($filterType, $filterValue), 'daftar layanan prepaid'));
    }

    /**
     * Katalog Sosial Media. type-nya 'service' (tunggal), berbeda dari dua
     * katalog lain yang memakai 'services'.
     *
     * @return array<int, array<string, mixed>>
     */
    public function socialServices(?string $category = null): array
    {
        $data = $this->post('social-media', [
            'type'            => 'service',
            'filter_category' => $category,
        ], 'daftar layanan sosial media');

        return $this->rows(is_array($data) ? $data : []);
    }

    /**
     * @return array{username: string, balance: int, level: string}
     */
    public function ping(): array
    {
        try {
            $profile = $this->profile();
        } catch (Throwable $e) {
            throw new RuntimeException('Koneksi ke VIP Reseller gagal: ' . $e->getMessage(), 0, $e);
        }

        return [
            'username' => (string) data_get($profile, 'username', '-'),
            'balance'  => (int) data_get($profile, 'balance', 0),
            'level'    => (string) data_get($profile, 'level', '-'),
        ];
    }

    // ==================================================================
    // Order
    // ==================================================================

    /** @return array<string, mixed> */
    public function orderGame(string $service, string $target, ?string $zone = null, ?string $additional = null): array
    {
        return $this->object($this->post('game-feature', [
            'type'                 => 'order',
            'service'              => $service,
            'data_no'              => $target,
            'data_zone'            => $zone,
            'post_additional_data' => $additional,
        ], 'pemesanan game'));
    }

    /**
     * Joki memakai skema field berbeda dari order game biasa: data_no berisi
     * email/username, data_zone berisi password, dan tambahannya dikirim
     * sebagai additional_data (bukan post_additional_data).
     *
     * @return array<string, mixed>
     */
    public function orderGameJoki(string $service, string $account, string $password, string $additional, int $quantity): array
    {
        return $this->object($this->post('game-feature', [
            'type'            => 'order',
            'service'         => $service,
            'data_no'         => $account,
            'data_zone'       => $password,
            'additional_data' => $additional,
            'quantity'        => $quantity,
        ], 'pemesanan joki'));
    }

    /** @return array<string, mixed> */
    public function orderPrepaid(string $service, string $target): array
    {
        return $this->object($this->post('prepaid', [
            'type'    => 'order',
            'service' => $service,
            'data_no' => $target,
        ], 'pemesanan prepaid'));
    }

    /**
     * Sosial media memakai field 'data' (bukan 'data_no') dan wajib quantity.
     *
     * @return array<string, mixed>
     */
    public function orderSocial(string $service, string $target, int $quantity): array
    {
        return $this->object($this->post('social-media', [
            'type'     => 'order',
            'service'  => $service,
            'data'     => $target,
            'quantity' => $quantity,
        ], 'pemesanan sosial media'));
    }

    // ==================================================================
    // Status
    // ==================================================================

    /** @return array<string, mixed>|null */
    public function status(string $kind, string $trxId): ?array
    {
        $endpoint = $this->endpointFor($kind);

        $data = $this->post($endpoint, [
            'type'  => 'status',
            'trxid' => $trxId,
        ], 'cek status');

        // Endpoint status selalu membalas array walau hanya satu transaksi.
        $rows = $this->rows(is_array($data) ? $data : []);

        return $rows[0] ?? (is_array($data) && isset($data['trxid']) ? $data : null);
    }

    // ==================================================================
    // Utilitas game
    // ==================================================================

    /** @return array<string, mixed> */
    public function gameStock(string $serviceCode): array
    {
        return $this->object($this->post('game-feature', [
            'type'    => 'service-stock',
            'service' => $serviceCode,
        ], 'cek stok'));
    }

    /**
     * Nickname akun game. Balasannya berupa string pada 'data', dan khusus
     * Mobile Legends ada 'country' di level atas respons.
     *
     * @return array{nickname: string, country: string|null}
     */
    public function gameNickname(string $serviceCode, string $target, ?string $zone = null): array
    {
        $json = $this->postRaw('game-feature', [
            'type'              => 'get-nickname',
            'code'              => $serviceCode,
            'target'            => $target,
            'additional_target' => $zone,
        ]);

        // Dibedakan dari RuntimeException yang dilempar postRaw() untuk jaringan
        // putus atau HTTP error: di sini provider MENJAWAB, jawabannya saja yang
        // negatif. Pemanggil butuh membedakan keduanya — ID tidak ketemu adalah
        // hasil pencarian yang sah, sedangkan IP belum di-whitelist adalah
        // kesalahan konfigurasi yang harus dilaporkan.
        if (($json['result'] ?? false) !== true) {
            throw new VipaymentRejectedException($json['message'] ?? 'Nickname tidak ditemukan.');
        }

        return [
            'nickname' => (string) ($json['data'] ?? ''),
            'country'  => data_get($json, 'country.name'),
        ];
    }

    // ==================================================================

    protected function endpointFor(string $kind): string
    {
        return match ($kind) {
            'game'    => 'game-feature',
            'prepaid' => 'prepaid',
            'social'  => 'social-media',
            default   => throw new RuntimeException("Katalog '{$kind}' tidak dikenal."),
        };
    }

    protected function sdk(): Vipayment
    {
        $this->assertConfigured();

        return $this->sdk ??= new Vipayment($this->apiId, $this->apiKey);
    }

    /**
     * @param  array<string, mixed> $params
     * @return array<mixed>
     */
    protected function post(string $path, array $params, string $context): array
    {
        $json = $this->postRaw($path, $params);

        if (($json['result'] ?? false) !== true) {
            throw new VipaymentRejectedException(
                "VIP Reseller menolak permintaan {$context}: " . ($json['message'] ?? 'tanpa keterangan')
            );
        }

        $data = $json['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /**
     * @param  array<string, mixed> $params
     * @return array<string, mixed>
     */
    protected function postRaw(string $path, array $params): array
    {
        $this->assertConfigured();

        $payload = array_filter(
            $params + ['key' => $this->apiKey, 'sign' => $this->signature()],
            fn($v) => $v !== null && $v !== ''
        );

        try {
            $response = Http::asForm()
                ->connectTimeout(10)
                ->timeout(config('vipayment.timeout', 60))
                ->post(rtrim(config('vipayment.base_url'), '/') . '/' . $path, $payload);
        } catch (Throwable $e) {
            // Sengaja tidak di-retry: order bukan operasi idempoten, mengulang
            // request yang mungkin sudah diterima berisiko dobel potong saldo.
            throw new RuntimeException("Gagal menghubungi endpoint /{$path}: " . $e->getMessage(), 0, $e);
        }

        if ($response->failed()) {
            throw new RuntimeException("Endpoint /{$path} membalas HTTP {$response->status()}.");
        }

        $json = $response->json();

        if (!is_array($json)) {
            throw new RuntimeException("Endpoint /{$path} membalas dengan format yang bukan JSON.");
        }

        return $json;
    }

    protected function assertConfigured(): void
    {
        if (!$this->isConfigured()) {
            throw new RuntimeException(
                'Kredensial VIP Reseller belum diisi. Lengkapi VIPAYMENT_API_ID dan VIPAYMENT_API_KEY pada file .env.'
            );
        }
    }

    /**
     * @param  array<string, mixed> $response
     * @return array<mixed>
     */
    protected function unwrapSdk(array $response, string $context): array
    {
        if (($response['status'] ?? false) !== true) {
            throw new VipaymentRejectedException(
                "VIP Reseller menolak permintaan {$context}: " . ($response['message'] ?? 'tanpa keterangan')
            );
        }

        $data = $response['data'] ?? [];

        return is_array($data) ? $data : [];
    }

    /**
     * @param  array<mixed> $data
     * @return array<string, mixed>
     */
    protected function object(array $data): array
    {
        // Sebagian endpoint membungkus objek tunggal dalam array.
        return isset($data[0]) && is_array($data[0]) ? $data[0] : $data;
    }

    /**
     * @param  array<mixed> $data
     * @return array<int, array<string, mixed>>
     */
    protected function rows(array $data): array
    {
        return array_values(array_filter($data, 'is_array'));
    }
}
