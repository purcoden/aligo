<?php

namespace App\Services\Vipayment;

use App\Support\DevSimulator;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Klien VIP Reseller.
 *
 * Semua permintaan — termasuk katalog & profil — memakai Http:: (klien HTTP
 * Laravel, verifikasi TLS aktif secara default) lewat postRaw()/post(). Dulu
 * katalog & profil memakai SDK vipayment/vipayment-php, tapi SDK itu mematikan
 * verifikasi SSL sepenuhnya (CURLOPT_SSL_VERIFYPEER/VERIFYHOST = false) dan
 * tidak menyetel CURLOPT_TIMEOUT — dua hal yang tidak bisa ditoleransi untuk
 * request apa pun ke provider, bukan cuma jalur order. Dependency SDK sudah
 * tidak dipakai lagi di kelas ini.
 */
class VipaymentClient
{
    protected string $apiId;
    protected string $apiKey;

    public function __construct()
    {
        $this->apiId  = (string) config('vipayment.api_id');
        $this->apiKey = (string) config('vipayment.api_key');
    }

    /** Sakelar tunggal: tanpa ini HTTP/simulasi VIPayment tidak boleh jalan sama sekali. */
    public static function isEnabled(): bool
    {
        return (bool) config('vipayment.enabled', false);
    }

    protected function guardEnabled(): void
    {
        if (!static::isEnabled()) {
            throw new VipaymentDisabledException();
        }
    }

    public function isConfigured(): bool
    {
        return $this->apiId !== '' && $this->apiKey !== '';
    }

    public function isSimulated(): bool
    {
        return !$this->isConfigured() && DevSimulator::isActive('vipayment');
    }

    /** Nilai yang sama dikirim VIP Reseller pada header X-Client-Signature webhook. */
    public function signature(): string
    {
        return md5($this->apiId . $this->apiKey);
    }

    // ==================================================================
    // Katalog & profil
    // ==================================================================

    /** @return array<string, mixed> */
    public function profile(): array
    {
        $this->guardEnabled();
        if ($this->isSimulated()) {
            return [
                'username' => 'favor-dev-simulator',
                'balance'  => 99999999,
                'level'    => 'development',
            ];
        }

        return $this->post('profile', [], 'profil');
    }

    /** @return array<int, array<string, mixed>> */
    public function gameServices(?string $game = null, ?string $status = null): array
    {
        $this->guardEnabled();
        return $this->rows($this->post('game-feature', [
            'type'          => 'services',
            'filter_game'   => $game,
            'filter_status' => $status,
        ], 'daftar layanan game'));
    }

    /** @return array<int, array<string, mixed>> */
    public function prepaidServices(?string $filterType = null, ?string $filterValue = null): array
    {
        $this->guardEnabled();
        return $this->rows($this->post('prepaid', [
            'type'          => 'services',
            'filter_type'   => $filterType,
            'filter_value'  => $filterValue,
        ], 'daftar layanan prepaid'));
    }

    /**
     * Katalog Sosial Media. type-nya 'service' (tunggal), berbeda dari dua
     * katalog lain yang memakai 'services'.
     *
     * @return array<int, array<string, mixed>>
     */
    public function socialServices(?string $category = null): array
    {
        $this->guardEnabled();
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
        $this->guardEnabled();
        if ($this->isSimulated()) {
            return [
                'trxid'   => 'DEV-VIP-G-' . strtoupper(substr(md5($service . $target . microtime(true)), 0, 10)),
                'data'    => $target,
                'zone'    => $zone,
                'service' => $service,
                'status'  => 'success',
                'note'    => '[DEV SIMULATOR] Pesanan game disimulasikan berhasil.',
            ];
        }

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
        $this->guardEnabled();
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
        $this->guardEnabled();
        if ($this->isSimulated()) {
            return [
                'trxid'   => 'DEV-VIP-P-' . strtoupper(substr(md5($service . $target . microtime(true)), 0, 10)),
                'data'    => $target,
                'service' => $service,
                'status'  => 'success',
                'note'    => '[DEV SIMULATOR] SN: DEV-' . rand(100000, 999999),
            ];
        }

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
        $this->guardEnabled();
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

    /**
     * @param  int|null $timeout Detik. Null = default 'timeout' (order/reconcile).
     *                           Pemanggil webhook real-time meneruskan
     *                           config('vipayment.webhook_status_timeout') secara eksplisit
     *                           — lihat Reconciler::verifyAndApply().
     * @return array<string, mixed>|null
     */
    public function status(string $kind, string $trxId, ?int $timeout = null): ?array
    {
        $this->guardEnabled();
        if ($this->isSimulated()) {
            return [
                'trxid'  => $trxId,
                'status' => 'success',
                'note'   => '[DEV SIMULATOR] Status transaksi berhasil.',
            ];
        }

        $endpoint = $this->endpointFor($kind);

        $data = $this->post($endpoint, [
            'type'  => 'status',
            'trxid' => $trxId,
        ], 'cek status', $timeout);

        // Endpoint status selalu membalas array walau hanya satu transaksi.
        $rows = $this->rows(is_array($data) ? $data : []);

        return $rows[0] ?? (is_array($data) && isset($data['trxid']) ? $data : null);
    }

    // ==================================================================
    // Utilitas game
    // ==================================================================

    /** @return array<string, mixed> */
    public function gameStock(string $serviceCode, ?int $timeout = null): array
    {
        $this->guardEnabled();
        return $this->object($this->post('game-feature', [
            'type'    => 'service-stock',
            'service' => $serviceCode,
        ], 'cek stok', $timeout));
    }

    /**
     * Nickname akun game. Balasannya berupa string pada 'data', dan khusus
     * Mobile Legends ada 'country' di level atas respons.
     *
     * @return array{nickname: string, country: string|null}
     */
    public function gameNickname(string $serviceCode, string $target, ?string $zone = null): array
    {
        $this->guardEnabled();
        if ($this->isSimulated()) {
            return [
                'nickname' => 'DevPlayer_' . preg_replace('/[^A-Za-z0-9]/', '', substr($target, 0, 8)),
                'country'  => 'Indonesia',
            ];
        }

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

    /**
     * @param  array<string, mixed> $params
     * @return array<mixed>
     */
    protected function post(string $path, array $params, string $context, ?int $timeout = null): array
    {
        $this->guardEnabled();
        $json = $this->postRaw($path, $params, $timeout);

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
    protected function postRaw(string $path, array $params, ?int $timeout = null): array
    {
        $this->guardEnabled();
        $this->assertConfigured();

        $payload = array_filter(
            $params + ['key' => $this->apiKey, 'sign' => $this->signature()],
            fn($v) => $v !== null && $v !== ''
        );

        try {
            $response = Http::asForm()
                ->connectTimeout(10)
                ->timeout($timeout ?? config('vipayment.timeout', 60))
                ->post(rtrim(config('vipayment.base_url'), '/') . '/' . $path, $payload);
        } catch (Throwable $e) {
            // Sengaja tidak di-retry: order bukan operasi idempoten, mengulang
            // request yang mungkin sudah diterima berisiko dobel potong saldo.
            // Tipe khusus supaya OrderService bisa menandai hasilnya ambigu.
            throw new VipaymentAmbiguousException("Gagal menghubungi endpoint /{$path}: " . $e->getMessage(), 0, $e);
        }

        if ($response->failed()) {
            throw new VipaymentAmbiguousException("Endpoint /{$path} membalas HTTP {$response->status()}.");
        }

        $json = $response->json();

        if (!is_array($json)) {
            throw new VipaymentAmbiguousException("Endpoint /{$path} membalas dengan format yang bukan JSON.");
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
