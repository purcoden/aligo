<?php

namespace App\Services\Digiflazz;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Klien Digiflazz Buyer API (Phase 1: cek saldo & daftar harga, read-only).
 *
 * - Semua request POST JSON ke {base_url}/{endpoint}.
 * - sign = md5(username . apiKey . <suffix>) sesuai dokumentasi resmi.
 * - API Key dan sign TIDAK pernah masuk log, exception, atau output.
 * - Tidak ada transaksi top up di kelas ini.
 */
class DigiflazzClient
{
    private const ALLOWED_HOSTS = ['api.digiflazz.com'];

    private string $mode;
    private string $username;
    private string $apiKey;

    public function __construct()
    {
        $this->mode = strtolower((string) config('digiflazz.mode', 'development'));

        $creds = (array) config('digiflazz.credentials.' . $this->mode, []);
        $this->username = (string) ($creds['username'] ?? '');
        $this->apiKey = (string) ($creds['api_key'] ?? '');
    }

    public function mode(): string
    {
        return $this->mode;
    }

    public function isConfigured(): bool
    {
        return $this->username !== '' && $this->apiKey !== '';
    }

    public function maskedUsername(): string
    {
        $u = $this->username;

        return strlen($u) <= 4 ? str_repeat('*', strlen($u)) : substr($u, 0, 2) . str_repeat('*', strlen($u) - 4) . substr($u, -2);
    }

    /** @return array{deposit: float|int} */
    public function balance(): array
    {
        $data = $this->post('cek-saldo', ['cmd' => 'deposit'], 'depo', 'cek saldo');

        if (!array_key_exists('deposit', $data)) {
            throw new DigiflazzException('Response cek saldo tidak memuat field "deposit".');
        }

        return ['deposit' => $data['deposit'] + 0];
    }

    /**
     * Daftar harga prepaid. Dibatasi Digiflazz 1x/5 menit (RC 83), jadi hasil
     * di-cache; $fresh=true melewati cache (tetap kena batas dari server).
     *
     * @param  array{category?: string, brand?: string, type?: string, code?: string}  $filters
     * @return array{items: array<int, array<string, mixed>>, cached: bool, fetched_at: ?int}
     */
    public function priceList(array $filters = [], bool $fresh = false): array
    {
        $filters = array_filter(array_intersect_key($filters, array_flip(['category', 'brand', 'type', 'code'])), fn ($v) => $v !== null && $v !== '');
        ksort($filters);

        $cache = Cache::store('file');
        $set = $this->pricelistCredentialSet();
        $key = 'digiflazz:pricelist:' . $set . ':' . md5($this->credentials($set)['username'] . json_encode($filters));
        $configuredTtl = max(0, (int) config('digiflazz.pricelist_cache_seconds', 300));
        $ttl = $configuredTtl > 0 ? max(300, $configuredTtl) : 0;
        $failKey = 'digiflazz:pricelist:failed:' . $set;
        $lockKey = 'digiflazz:pricelist:lock:' . $set;

        $readCached = static function () use ($cache, $key): ?array {
            $hit = $cache->get($key);
            if (! is_array($hit)) {
                return null;
            }

            $items = array_key_exists('items', $hit) ? $hit['items'] : $hit;

            return ['items' => $items, 'cached' => true, 'fetched_at' => (int) ($hit['at'] ?? 0) ?: null];
        };

        if (!$fresh && $ttl > 0) {
            if (($cached = $readCached()) !== null) {
                return $cached;
            }

            if ($cache->has($failKey)) {
                throw new DigiflazzException('Daftar harga sedang dalam masa tunggu cooldown setelah kegagalan upstream sebelumnya.');
            }
        }

        $lock = $cache->lock($lockKey, 35);
        $acquired = false;

        try {
            $lock->block(3);
            $acquired = true;
        } catch (LockTimeoutException) {
            if (!$fresh && $ttl > 0 && ($cached = $readCached()) !== null) {
                return $cached;
            }

            throw new DigiflazzException('Permintaan sinkronisasi daftar harga lain sedang berlangsung.');
        }

        try {
            if (!$fresh && $ttl > 0) {
                if (($cached = $readCached()) !== null) {
                    return $cached;
                }

                if ($cache->has($failKey)) {
                    throw new DigiflazzException('Daftar harga sedang dalam masa tunggu cooldown setelah kegagalan upstream sebelumnya.');
                }
            }

            try {
                $data = $this->post('price-list', ['cmd' => 'prepaid'] + $filters, 'pricelist', 'daftar harga', $set);
            } catch (DigiflazzException $e) {
                if ($ttl > 0) {
                    $cooldown = $e->rc === '83' ? max(300, $ttl) : 60;
                    $cache->put($failKey, ['rc' => $e->rc, 'at' => time()], $cooldown);
                }

                throw $e;
            }

            // Sukses = list produk; error = object berisi rc/message (ditangani di post()).
            if (!array_is_list($data)) {
                throw new DigiflazzException('Response daftar harga bukan list produk.');
            }

            $now = time();

            if ($ttl > 0) {
                $cache->put($key, ['at' => $now, 'items' => $data], $ttl);
                $cache->forget($failKey);
            }

            return ['items' => $data, 'cached' => false, 'fetched_at' => $now];
        } finally {
            if ($acquired) {
                $lock->release();
            }
        }
    }

    /**
     * Transaksi top up (POST /transaction). TERKUNCI ke mode Development dengan
     * `testing: true` sesuai dokumentasi; mode production ditolak kecuali
     * DIGIFLAZZ_ALLOW_PRODUCTION_TRANSACTIONS=true (default false, tidak diaktifkan).
     *
     * Mengembalikan `data` MENTAH (status Sukses/Pending/Gagal + rc) tanpa melempar
     * untuk RC aplikasi; pemanggil (DigiflazzFulfillmentService) yang menafsirkannya.
     * Kegagalan jaringan / respons tak terbaca dilempar sebagai DigiflazzException
     * dengan rc = null (hasilnya AMBIGU; kirim ulang hanya dengan ref_id yang sama).
     *
     * @param  array{ref_id: string, buyer_sku_code: string, customer_no: string, max_price?: int|null}  $order
     * @return array<string, mixed>
     */
    public function transaction(array $order): array
    {
        if ($this->mode !== 'development' && !config('digiflazz.allow_production_transactions')) {
            throw new DigiflazzException('Transaksi Digiflazz hanya diizinkan pada mode development (production terkunci).');
        }

        $body = [
            'buyer_sku_code' => (string) $order['buyer_sku_code'],
            'customer_no' => (string) $order['customer_no'],
            'ref_id' => (string) $order['ref_id'],
        ];

        if ($this->mode === 'development') {
            $body['testing'] = true;
        }

        if (!empty($order['max_price'])) {
            $body['max_price'] = (int) $order['max_price'];
        }

        // sign = md5(username + apiKey + ref_id); tanpa retry otomatis di level HTTP.
        return $this->request('transaction', $body, (string) $order['ref_id'], 'transaksi', $this->mode, 0)['data'];
    }

    /**
     * Validasi nama pelanggan Token PLN via API resmi Digiflazz (gratis / read-only):
     * POST https://api.digiflazz.com/v1/inquiry-pln
     * sign = md5(username + apiKey + customer_no), tanpa retry otomatis.
     *
     * @return array<string, mixed>
     */
    public function inquiryPln(string $customerNo): array
    {
        $normalized = preg_replace('/\D+/', '', trim($customerNo)) ?? '';

        return $this->request(
            'inquiry-pln',
            ['customer_no' => $normalized],
            $normalized,
            'inquiry PLN',
            $this->pricelistCredentialSet(),
            0
        )['data'];
    }

    /**
     * Inquiry tagihan Pascabayar (POST /transaction, commands: inq-pasca).
     * sign = md5(username + apiKey + ref_id), tanpa retry otomatis.
     *
     * @return array<string, mixed>
     */
    public function inquiryPostpaid(string $buyerSkuCode, string $customerNo, string $refId): array
    {
        $normalized = preg_replace('/\D+/', '', trim($customerNo)) ?? '';
        $body = [
            'commands' => 'inq-pasca',
            'buyer_sku_code' => $buyerSkuCode,
            'customer_no' => $normalized,
            'ref_id' => $refId,
        ];

        if ($this->mode === 'development' && $this->pricelistCredentialSet() !== 'production') {
            $body['testing'] = true;
        }

        return $this->request(
            'transaction',
            $body,
            $refId,
            'inquiry pascabayar',
            $this->pricelistCredentialSet(),
            0
        )['data'];
    }

    /**
     * Pembayaran tagihan Pascabayar (POST /transaction, commands: pay-pasca).
     * Wajib menggunakan ref_id yang SAMA dengan inq-pasca.
     *
     * @param  array{ref_id: string, buyer_sku_code: string, customer_no: string}  $order
     * @return array<string, mixed>
     */
    public function payPostpaid(array $order): array
    {
        if ($this->mode !== 'development' && !config('digiflazz.allow_production_transactions')) {
            throw new DigiflazzException('Transaksi Digiflazz hanya diizinkan pada mode development (production terkunci).');
        }

        $body = [
            'commands' => 'pay-pasca',
            'buyer_sku_code' => (string) $order['buyer_sku_code'],
            'customer_no' => (string) $order['customer_no'],
            'ref_id' => (string) $order['ref_id'],
        ];

        if ($this->mode === 'development') {
            $body['testing'] = true;
        }

        return $this->request('transaction', $body, (string) $order['ref_id'], 'bayar pascabayar', $this->mode, 0)['data'];
    }

    /**
     * Cek status transaksi Pascabayar (POST /transaction, commands: status-pasca).
     *
     * @param  array{ref_id: string, buyer_sku_code: string, customer_no: string}  $order
     * @return array<string, mixed>
     */
    public function checkPostpaidStatus(array $order): array
    {
        if ($this->mode !== 'development' && !config('digiflazz.allow_production_transactions')) {
            throw new DigiflazzException('Transaksi Digiflazz hanya diizinkan pada mode development (production terkunci).');
        }

        $body = [
            'commands' => 'status-pasca',
            'buyer_sku_code' => (string) $order['buyer_sku_code'],
            'customer_no' => (string) $order['customer_no'],
            'ref_id' => (string) $order['ref_id'],
        ];

        if ($this->mode === 'development') {
            $body['testing'] = true;
        }

        return $this->request('transaction', $body, (string) $order['ref_id'], 'cek status pascabayar', $this->mode, 0)['data'];
    }

    /** Waktu (timestamp) data price-list di cache lokal, atau null bila tidak ada / sudah kedaluwarsa. */
    public function cachedPriceListAt(): ?int
    {
        $set = $this->pricelistCredentialSet();
        $key = 'digiflazz:pricelist:' . $set . ':' . md5($this->credentials($set)['username'] . json_encode([]));
        $hit = Cache::store('file')->get($key);

        return is_array($hit) && isset($hit['at']) ? (int) $hit['at'] : null;
    }

    /**
     * Baca satu item SKU dari cache price-list lokal tanpa memicu request HTTP.
     *
     * @return array<string, mixed>|null
     */
    public function cachedPriceListItem(string $sku): ?array
    {
        $sku = trim($sku);
        if ($sku === '') {
            return null;
        }

        $set = $this->pricelistCredentialSet();
        $key = 'digiflazz:pricelist:' . $set . ':' . md5($this->credentials($set)['username'] . json_encode([]));
        $hit = Cache::store('file')->get($key);

        if (!is_array($hit)) {
            return null;
        }

        $items = array_key_exists('items', $hit) ? $hit['items'] : $hit;
        if (!is_array($items)) {
            return null;
        }

        $cachedAt = isset($hit['at']) ? (int) $hit['at'] : null;

        foreach ($items as $item) {
            if (is_array($item) && trim((string) ($item['buyer_sku_code'] ?? '')) === $sku) {
                if ($cachedAt !== null) {
                    $item['_cached_at'] = $cachedAt;
                }

                return $item;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<mixed>
     */
    private function post(string $endpoint, array $body, string $signSuffix, string $label, ?string $credentialSet = null): array
    {
        $data = $this->request($endpoint, $body, $signSuffix, $label, $credentialSet)['data'];

        // Error aplikasi: data berupa object dengan rc selain 00.
        if (!array_is_list($data) && isset($data['rc']) && !in_array((string) $data['rc'], ['00'], true)) {
            $rc = (string) $data['rc'];
            $this->logFailure($endpoint, null, $rc, 'rc_error');
            throw new DigiflazzException("Digiflazz menolak {$label}: " . self::describeRc($rc, (string) ($data['message'] ?? '')), $rc);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{data: array<mixed>, http: int}
     */
    private function request(string $endpoint, array $body, string $signSuffix, string $label, ?string $credentialSet = null, ?int $retries = null): array
    {
        $set = $credentialSet ?? $this->mode;
        $this->guard($set);
        $creds = $this->credentials($set);

        $payload = ['username' => $creds['username'], 'sign' => md5($creds['username'] . $creds['api_key'] . $signSuffix)] + $body;
        $url = rtrim((string) config('digiflazz.base_url'), '/') . '/' . $endpoint;
        $retries ??= max(0, (int) config('digiflazz.retry_times', 2));

        try {
            /** @var Response $res */
            $res = Http::asJson()->acceptJson()
                ->withOptions(['verify' => $this->verifyOption()])
                ->timeout(max(1, (int) config('digiflazz.timeout', 30)))
                ->retry(
                    $retries + 1,
                    (int) config('digiflazz.retry_sleep_ms', 500),
                    // Hanya ulang bila koneksi gagal (timeout/jaringan). Respons HTTP/RC aplikasi tidak diulang.
                    fn (Throwable $e) => $e instanceof ConnectionException,
                    throw: false
                )
                ->post($url, $payload);
        } catch (ConnectionException $e) {
            $this->logFailure($endpoint, null, null, 'connection');
            throw new DigiflazzException("Koneksi ke Digiflazz gagal saat {$label} (timeout/jaringan).", null, null, $e);
        }

        $json = $res->json();
        $data = is_array($json) ? ($json['data'] ?? null) : null;

        if (!is_array($data)) {
            $this->logFailure($endpoint, $res->status(), null, 'invalid_body');
            throw new DigiflazzException("Response {$label} dari Digiflazz tidak valid (HTTP {$res->status()}).", null, $res->status());
        }

        return ['data' => $data, 'http' => $res->status()];
    }

    /** @return bool|string true (default sistem) atau path CA bundle; tidak pernah false. */
    private function verifyOption(): bool|string
    {
        $ca = (string) config('digiflazz.ca_bundle', '');

        return $ca !== '' && is_file($ca) ? $ca : true;
    }

    /** Set kredensial untuk price-list: 'production' hanya bila diminta eksplisit; selain itu ikut mode. */
    private function pricelistCredentialSet(): string
    {
        return strtolower((string) config('digiflazz.pricelist_credentials', 'mode')) === 'production' ? 'production' : $this->mode;
    }

    /** @return array{username: string, api_key: string} */
    private function credentials(string $set): array
    {
        $c = (array) config('digiflazz.credentials.' . $set, []);

        return ['username' => (string) ($c['username'] ?? ''), 'api_key' => (string) ($c['api_key'] ?? '')];
    }

    private function guard(string $set): void
    {
        if (!in_array($this->mode, ['development', 'production'], true) || !in_array($set, ['development', 'production'], true)) {
            throw new DigiflazzException("Mode/kredensial Digiflazz tidak valid.");
        }

        // Production diblokir kecuali: (a) allow_production aktif, atau (b) set production
        // dipakai lewat pricelistCredentialSet() saat mode development (price-list read-only).
        $pricelistOverride = $set === 'production' && $this->mode === 'development';
        if ($set === 'production' && !$pricelistOverride && !config('digiflazz.allow_production')) {
            throw new DigiflazzException('Mode production diblokir (DIGIFLAZZ_ALLOW_PRODUCTION=false).');
        }

        $creds = $this->credentials($set);
        if ($creds['username'] === '' || $creds['api_key'] === '') {
            throw new DigiflazzException("Kredensial Digiflazz set {$set} belum diisi di .env.");
        }

        $host = parse_url((string) config('digiflazz.base_url'), PHP_URL_HOST);
        $scheme = parse_url((string) config('digiflazz.base_url'), PHP_URL_SCHEME);
        if ($scheme !== 'https' || !in_array($host, self::ALLOWED_HOSTS, true)) {
            throw new DigiflazzException('DIGIFLAZZ_BASE_URL harus https://api.digiflazz.com/...');
        }
    }

    private function logFailure(string $endpoint, ?int $status, ?string $rc, string $reason): void
    {
        // Hanya metadata aman; tanpa payload, sign, username lengkap, atau key.
        Log::warning('digiflazz.request_failed', [
            'endpoint' => $endpoint,
            'mode' => $this->mode,
            'http' => $status,
            'rc' => $rc,
            'reason' => $reason,
        ]);
    }

    public static function describeRc(string $rc, string $message = ''): string
    {
        $known = [
            '40' => 'payload error',
            '41' => 'signature tidak valid (cek username/API Key sesuai mode Development/Production)',
            '42' => 'username belum sesuai',
            '45' => 'IP tidak dikenali (whitelist IP server/laptop pada mode yang sama)',
            '61' => 'belum pernah deposit',
            '82' => 'akun belum terverifikasi',
            '83' => 'limit cek price-list (maks 1x/5 menit)',
            '88' => 'akun tidak dapat melakukan aksi ini',
        ];

        $text = $known[$rc] ?? trim($message);

        return "RC {$rc}" . ($text !== '' ? " - {$text}" : '');
    }
}
