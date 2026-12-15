<?php

namespace App\Services\Vipayment;

use App\Models\ServiceCategory;
use App\Models\VipService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class ServiceCatalogSync
{
    public function __construct(private readonly VipaymentClient $client) {}

    /**
     * Tarik satu katalog lalu simpan ke tabel lokal.
     *
     * Kolom margin dan is_active tidak ikut ditimpa supaya pengaturan harga
     * jual tidak hilang setiap sinkronisasi.
     *
     * Sync tidak pernah menyalakan layanan. Penonaktifan otomatis layanan empty
     * (deactivateEmpty) hanya jalan bila config('vipayment.deactivate_empty_on_sync')
     * menyala — default mati.
     *
     * @return array{kind: string, fetched: int, created: int, updated: int, retired: int, deactivated: int, categories: int}
     */
    public function sync(string $kind, ?string $filter = null): array
    {
        if (!VipService::isValidKind($kind)) {
            throw new InvalidArgumentException("Katalog '{$kind}' tidak dikenal.");
        }

        $startedAt = Carbon::now();
        $rows      = $this->fetch($kind, $filter);

        if ($rows === []) {
            throw new RuntimeException("VIP Reseller tidak mengembalikan satu pun layanan untuk katalog {$kind}.");
        }

        $payload = $this->normalize($kind, $rows, $startedAt);

        if ($payload === []) {
            throw new RuntimeException("Semua baris katalog {$kind} tidak memiliki kode layanan yang valid.");
        }

        $before = VipService::kind($kind)->where('provider', VipService::PROVIDER_VIPAYMENT)->count();

        // nominal_group BUKAN bagian dari SYNCABLE (override admin tidak boleh
        // tertimpa) — tapi baris LAMA yang belum pernah di-override (masih NULL)
        // harus tetap kebagian hasil heuristik dari sync ini, bukan cuma baris
        // baru. CASE WHEN ... IS NULL memastikan itu tanpa mengganggu nilai
        // yang sudah pernah diisi admin. Hanya berlaku untuk kind game — payload
        // prepaid/social tidak punya kolom ini sama sekali di baris insert-nya,
        // jadi VALUES(nominal_group) akan gagal (kolom tak dikenal) bila ikut
        // disertakan untuk kind lain.
        $update = $kind === VipService::KIND_GAME
            ? array_merge(VipService::SYNCABLE, [
                'nominal_group' => DB::raw(
                    'CASE WHEN `nominal_group` IS NULL THEN VALUES(`nominal_group`) ELSE `nominal_group` END'
                ),
            ])
            : VipService::SYNCABLE;

        DB::transaction(function () use ($payload, $update) {
            foreach (array_chunk($payload, 500) as $chunk) {
                VipService::upsert($chunk, ['kind', 'code'], $update);
            }
        });

        $created = max(0, VipService::kind($kind)->where('provider', VipService::PROVIDER_VIPAYMENT)->count() - $before);

        // Layanan yang hilang dari katalog dianggap habis. Hanya berlaku pada
        // sinkronisasi penuh — sinkronisasi terfilter tidak melihat katalog utuh.
        $retired = 0;
        if ($filter === null) {
            $retired = VipService::kind($kind)
                ->where('provider', VipService::PROVIDER_VIPAYMENT)
                ->where('last_synced_at', '<', $startedAt)
                ->where('status', '!=', 'empty')
                ->update(['status' => 'empty', 'updated_at' => Carbon::now()]);
        }

        $deactivated = config('vipayment.deactivate_empty_on_sync')
            ? $this->deactivateEmpty($kind, $filter === null ? null : $startedAt)
            : 0;

        // upsert() melewati event model, jadi hook saving() tidak jalan.
        $this->recalculateSellPrices($kind);

        // Kategori baru dari provider langsung dibuat dan ditautkan supaya
        // modul Kategori Layanan tidak perlu ditarik manual tiap sinkronisasi.
        $categories = ServiceCategory::syncFromServices($kind);

        return [
            'kind'       => $kind,
            'fetched'    => count($payload),
            'created'    => $created,
            'updated'    => count($payload) - $created,
            'retired'    => $retired,
            'deactivated' => $deactivated,
            'categories' => $categories['created'],
        ];
    }

    /**
     * Matikan layanan berstatus empty yang masih aktif. Hanya menyentuh
     * is_active (tidak pernah menyalakan). Bila $syncedSince diisi (sinkronisasi
     * terfilter), hanya baris yang ikut tersinkron pada run itu yang dipertimbangkan.
     */
    public function deactivateEmpty(string $kind, ?Carbon $syncedSince = null): int
    {
        return VipService::kind($kind)
            ->where('provider', VipService::PROVIDER_VIPAYMENT)
            ->where('status', 'empty')
            ->where('is_active', true)
            ->when($syncedSince, fn($q, $t) => $q->where('last_synced_at', '>=', $t))
            ->update(['is_active' => false, 'updated_at' => Carbon::now()]);
    }

    /**
     * Versi SQL dari VipService::calculateSellPrice(), untuk menghitung ulang
     * banyak baris dalam satu statement. Kedua rumus harus tetap sinkron.
     */
    public function recalculateSellPrices(?string $kind = null): int
    {
        $base = VipService::baseColumn();          // sudah divalidasi ke whitelist
        $step = (int) config('vipayment.price_rounding', 0);

        $raw = "CASE WHEN margin_type = 'flat'
                     THEN {$base} + margin_value
                     ELSE {$base} * (1 + margin_value / 100)
                END";

        $expr = $step > 1
            ? "CEIL(CEIL({$raw}) / {$step}) * {$step}"
            : "CEIL({$raw})";

        return DB::table('vip_services')
            ->where('provider', VipService::PROVIDER_VIPAYMENT)   // harga Digiflazz dihitung model (aturan margin/pembulatan sendiri)
            ->when($kind, fn($q, $k) => $q->where('kind', $k))
            ->update(['sell_price' => DB::raw("GREATEST(0, {$expr})")]);
    }

    /** @return array<int, array<string, mixed>> */
    private function fetch(string $kind, ?string $filter): array
    {
        return match ($kind) {
            VipService::KIND_GAME    => $this->client->gameServices($filter),
            VipService::KIND_PREPAID => $this->client->prepaidServices($filter ? 'brand' : null, $filter),
            VipService::KIND_SOCIAL  => $this->client->socialServices($filter),
        };
    }

    /**
     * Ketiga katalog punya bentuk respons berbeda; di sinilah perbedaannya
     * diratakan menjadi satu skema.
     *
     * @param  array<int, array<string, mixed>> $rows
     * @return array<int, array<string, mixed>>
     */
    private function normalize(string $kind, array $rows, Carbon $syncedAt): array
    {
        $defaultMargin = config('vipayment.default_margin');
        $seen          = [];
        $payload       = [];

        foreach ($rows as $row) {
            $mapped = $this->map($kind, $row);

            if ($mapped === null || isset($seen[$mapped['code']])) {
                continue;
            }

            $seen[$mapped['code']] = true;

            $payload[] = $mapped + [
                'kind'           => $kind,
                'price_basic'    => (int) data_get($row, 'price.basic', 0),
                'price_premium'  => (int) data_get($row, 'price.premium', 0),
                'price_special'  => (int) data_get($row, 'price.special', 0),
                'status'         => data_get($row, 'status') === 'available' ? 'available' : 'empty',
                'last_synced_at' => $syncedAt,

                // Hanya terpakai saat baris pertama kali dibuat.
                'sell_price'     => 0,
                'is_active'      => true,
                'margin_type'    => $defaultMargin['type'],
                'margin_value'   => $defaultMargin['value'],
            ];
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed> $row
     * @return array<string, mixed>|null
     */
    private function map(string $kind, array $row): ?array
    {
        $mapped = match ($kind) {
            VipService::KIND_GAME => [
                'code'     => trim((string) data_get($row, 'code')),
                // Nama game provider dipakai APA ADANYA sebagai kategori — satu
                // nama game/region provider = satu ServiceCategory (sama seperti
                // PUBG/Free Fire). Tidak ada penggabungan varian di sini lagi.
                'category' => $this->normalizeCategory((string) data_get($row, 'game', '-')),
                'name'     => (string) data_get($row, 'name'),
                'note'     => data_get($row, 'description'),
                'server'   => $this->nullableString(data_get($row, 'server')),
                // Joki memakai skema field order yang berbeda, tapi API tidak
                // menandainya. Deteksi lewat nama — heuristik, bukan jaminan.
                'meta'     => ['joki' => $this->looksLikeJoki($row)],
                // Hanya terpakai saat baris pertama kali dibuat (lihat catatan
                // di bawah, sama seperti margin/is_active).
                'nominal_group' => $this->detectNominalGroup((string) data_get($row, 'name', '')),
            ],

            VipService::KIND_PREPAID => [
                'code'     => trim((string) data_get($row, 'code')),
                'category' => $this->normalizeCategory((string) data_get($row, 'brand', '-')),
                'name'     => (string) data_get($row, 'name'),
                'note'     => data_get($row, 'note'),
                'server'   => null,
                'meta'     => array_filter([
                    'type'        => $this->nullableString(data_get($row, 'type')),
                    'group'       => $this->nullableString(data_get($row, 'category')),
                    'prepost'     => $this->nullableString(data_get($row, 'prepost')),
                    'multi_trx'   => (bool) data_get($row, 'multi_trx', false),
                    'maintenance' => $this->nullableString(data_get($row, 'maintenance')),
                ], fn($v) => $v !== null),
            ],

            // Sosial Media memakai "id" sebagai kode layanan, bukan "code".
            VipService::KIND_SOCIAL => [
                'code'     => trim((string) data_get($row, 'id')),
                'category' => $this->normalizeCategory((string) data_get($row, 'category', '-')),
                'name'     => (string) data_get($row, 'name'),
                'note'     => data_get($row, 'note'),
                'server'   => null,
                'meta'     => array_filter([
                    'min' => data_get($row, 'min') !== null ? (int) data_get($row, 'min') : null,
                    'max' => data_get($row, 'max') !== null ? (int) data_get($row, 'max') : null,
                ], fn($v) => $v !== null),
            ],
        };

        // Katalog prepaid mengandung baris kosong (code dan name string kosong).
        if ($mapped['code'] === '' || $mapped['name'] === '') {
            return null;
        }

        if (is_array($mapped['meta'])) {
            $mapped['meta'] = json_encode($mapped['meta'], JSON_UNESCAPED_UNICODE);
        }

        return $mapped;
    }

    /**
     * Rapikan whitespace nama kategori mentah dari provider. TIDAK menyamakan
     * varian game apa pun (dulu semua "Mobile Legend*" dipaksa jadi satu nama
     * "Mobile Legends" di sini — dihapus supaya tiap game/region provider,
     * termasuk Mobile Legends A/B/PH/MY/Global/dll, jadi kategori sendiri-
     * sendiri, sama seperti PUBG dan Free Fire).
     */
    private function normalizeCategory(string $category): string
    {
        $category = trim($category);

        return $category === '' ? '-' : $category;
    }

    /** @param array<string, mixed> $row */
    private function looksLikeJoki(array $row): bool
    {
        $haystack = strtolower((string) data_get($row, 'game') . ' ' . (string) data_get($row, 'name'));

        return str_contains($haystack, 'joki');
    }

    /**
     * Deteksi awal grup nominal (kind='game') dari nama layanan provider —
     * heuristik kata kunci, bukan jaminan. Hanya dipakai untuk mengisi nilai
     * default saat baris BARU pertama kali dibuat (kolom tidak ada di
     * SYNCABLE), supaya admin tetap bisa mengoreksi lewat panel tanpa
     * tertimpa sinkronisasi berikutnya. Null berarti nominal reguler
     * (top-up murni), yang di storefront tampil tanpa heading grup khusus.
     */
    private function detectNominalGroup(string $name): ?string
    {
        $haystack = strtolower($name);

        return match (true) {
            (bool) preg_match('/\bweekly\b|\bmingguan\b/', $haystack) => 'Weekly Pass',
            (bool) preg_match('/\bmonthly\b|\bbulanan\b/', $haystack) => 'Monthly Bundle',
            (bool) preg_match('/\btwilight\s*pass\b/', $haystack)     => 'Twilight Pass',
            (bool) preg_match('/\bpass\b/', $haystack)                => 'Pass',
            (bool) preg_match('/\bbundle\b|\bpaket\b/', $haystack)    => 'Bundle',
            (bool) preg_match('/\bmember(ship)?\b/', $haystack)       => 'Membership',
            default                                                   => null,
        };
    }

    private function nullableString(mixed $value): ?string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value === '' || $value === '-' ? null : $value;
    }
}
