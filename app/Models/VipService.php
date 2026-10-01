<?php

namespace App\Models;

use App\Support\ServiceLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class VipService extends Model
{
    protected $table = 'vip_services';

    public const KIND_GAME    = 'game';
    public const KIND_PREPAID = 'prepaid';
    public const KIND_SOCIAL  = 'social';

    protected $fillable = [
        'kind',
        'service_category_id',
        'code',
        'category',
        'name',
        'note',
        'server',
        'meta',
        'input_type',
        'nominal_group',
        'price_basic',
        'price_premium',
        'price_special',
        'sell_price',
        'status',
        'stock',
        'stock_supported',
        'stock_checked_at',
        'is_active',
        'margin_type',
        'margin_value',
        'last_synced_at',
    ];

    protected $casts = [
        'meta'             => 'array',
        'price_basic'      => 'integer',
        'price_premium'    => 'integer',
        'price_special'    => 'integer',
        'sell_price'       => 'integer',
        'stock'            => 'integer',
        'stock_supported'  => 'boolean',
        'stock_checked_at' => 'datetime',
        'is_active'        => 'boolean',
        'margin_value'     => 'float',
        'last_synced_at'   => 'datetime',
    ];

    /** Kolom yang boleh ditimpa oleh sinkronisasi API. */
    public const SYNCABLE = [
        'category',
        'name',
        'note',
        'server',
        'meta',
        'price_basic',
        'price_premium',
        'price_special',
        'status',
        'last_synced_at',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $service) {
            $service->sell_price = $service->calculateSellPrice();
        });
    }

    public function serviceCategory()
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    /** @return array<string, array<string, string>> */
    public static function kinds(): array
    {
        return config('vipayment.kinds', []);
    }

    public static function isValidKind(?string $kind): bool
    {
        return $kind !== null && array_key_exists($kind, static::kinds());
    }

    /**
     * Kunci preset "Data Tujuan" (config('vipayment.account_fields.presets')).
     * Override per-layanan menang atas default kategori; keduanya kosong berarti
     * pemanggil harus jatuh ke resolver lama. TIDAK pernah diisi oleh sync
     * (bukan bagian dari SYNCABLE) — murni kurasi admin.
     */
    public function effectiveInputType(): ?string
    {
        $type = $this->input_type ?: ($this->serviceCategory?->input_type ?: null);

        return $type !== '' ? $type : null;
    }

    /**
     * Kode game untuk endpoint get-nickname, dicocokkan dari kolom `category`.
     * Null berarti provider tidak menyediakan pencarian nickname untuk game ini.
     *
     * @return array{code: string, zone: bool}|null
     */
    public function nicknameLookup(): ?array
    {
        if ($this->kind !== self::KIND_GAME || data_get($this->meta, 'joki')) {
            return null;
        }

        // Tanda baca pada nama kategori provider ("Honkai: Star Rail") tidak boleh
        // menggagalkan pencocokan substring terhadap pola di config
        // ("honkai star rail"). Semua non-alfanumerik disamakan jadi spasi.
        $haystack = mb_strtolower(trim((string) $this->category));
        $haystack = preg_replace('/[^a-z0-9]+/i', ' ', $haystack) ?? $haystack;
        $haystack = trim(preg_replace('/\s+/', ' ', $haystack) ?? $haystack);

        foreach (config('vipayment.nickname', []) as $entry) {
            if ($haystack !== '' && str_contains($haystack, mb_strtolower($entry['match']))) {
                return ['code' => $entry['code'], 'zone' => (bool) $entry['zone']];
            }
        }

        return null;
    }

    // ------------------------------------------------------------------
    // Harga
    // ------------------------------------------------------------------

    public static function baseColumn(): string
    {
        $tier = config('vipayment.price_tier', 'basic');

        return in_array($tier, ['basic', 'premium', 'special'], true)
            ? 'price_' . $tier
            : 'price_basic';
    }

    public function getBasePriceAttribute(): int
    {
        return (int) $this->{static::baseColumn()};
    }

    /** Margin persen = profit (jual - modal) / harga jual normal * 100 (0 bila harga jual 0). */
    public function getMarginPercentAttribute(): float
    {
        return $this->sell_price > 0
            ? round($this->profit / $this->sell_price * 100, 2)
            : 0.0;
    }

    /**
     * Sumber tunggal rumus harga jual. Versi SQL-nya ada di
     * ServiceCatalogSync::recalculateSellPrices() untuk recompute massal,
     * dan versi JS-nya di index.blade.php untuk preview live di modal.
     */
    public function calculateSellPrice(): int
    {
        $base  = $this->base_price;
        $value = (float) $this->margin_value;

        $price = $this->margin_type === 'flat'
            ? $base + $value
            : $base * (1 + $value / 100);

        $price = (int) max(0, ceil($price));

        $step = (int) config('vipayment.price_rounding', 0);

        return $step > 1 ? (int) (ceil($price / $step) * $step) : $price;
    }

    /**
     * Harga Sosial Media dari provider adalah harga PER 1000 unit (kolom
     * price_* dan sell_price menyimpan angka per 1000), bukan per unit. Katalog
     * lain berharga per satuan pesanan.
     */
    public function quantityUnit(): int
    {
        return $this->kind === self::KIND_SOCIAL ? 1000 : 1;
    }

    /** Harga jual untuk $quantity unit, dibulatkan ke atas ke rupiah penuh. */
    public function sellPriceFor(int $quantity): int
    {
        return (int) ceil($this->sell_price * $quantity / $this->quantityUnit());
    }

    /** Minimum nilai pesanan (rupiah); hanya berlaku untuk Sosial Media. 0 = tanpa minimum. */
    public function minOrderValue(): int
    {
        return $this->kind === self::KIND_SOCIAL
            ? max(0, (int) config('vipayment.social_min_order', 0))
            : 0;
    }

    /** Jumlah terkecil yang memenuhi minimum nilai pesanan (1 bila tidak ada minimum). */
    public function minQuantityForMinOrder(): int
    {
        $min = $this->minOrderValue();

        if ($min <= 0 || $this->sell_price <= 0) {
            return 1;
        }

        return max(1, (int) ceil($min * $this->quantityUnit() / $this->sell_price));
    }

    /** Harga modal untuk $quantity unit, dibulatkan ke atas ke rupiah penuh. */
    public function costPriceFor(int $quantity): int
    {
        return (int) ceil($this->base_price * $quantity / $this->quantityUnit());
    }

    public function getProfitAttribute(): int
    {
        return $this->sell_price - $this->base_price;
    }

    public function getIsSoldOutAttribute(): bool
    {
        return $this->status !== 'available';
    }

    // ------------------------------------------------------------------
    // Tampilan — nama/keterangan tanpa emoji provider (lihat App\Support\ServiceLabel)
    // ------------------------------------------------------------------

    /** Nama layanan siap tampil: emoji provider dibuang. Kolom DB tidak diubah. */
    public function getDisplayNameAttribute(): string
    {
        return ServiceLabel::clean($this->name);
    }

    /** @return array<int, string> note_lines tanpa emoji provider. */
    public function getDisplayNoteLinesAttribute(): array
    {
        return array_values(array_filter(array_map(
            static fn(string $line): string => ServiceLabel::clean($line),
            $this->note_lines,
        )));
    }

    // ------------------------------------------------------------------
    // Field khas per katalog
    // ------------------------------------------------------------------

    /** Satu kolom tabel yang isinya menyesuaikan katalog. */
    public function getInfoSummaryAttribute(): ?string
    {
        return match ($this->kind) {
            self::KIND_GAME    => $this->server,
            self::KIND_PREPAID => data_get($this->meta, 'type'),
            self::KIND_SOCIAL  => $this->quantityRange(),
            default            => null,
        };
    }

    private function quantityRange(): ?string
    {
        $min = data_get($this->meta, 'min');
        $max = data_get($this->meta, 'max');

        if ($min === null && $max === null) {
            return null;
        }

        return number_format((int) $min, 0, ',', '.') . ' - ' . number_format((int) $max, 0, ',', '.');
    }

    /**
     * Isi `meta` untuk ditampilkan di modal tanpa view khusus per katalog.
     *
     * @return array<int, array{label: string, value: string}>
     */
    public function getMetaRowsAttribute(): array
    {
        $labels = [
            'server'      => 'Server',
            'type'        => 'Tipe',
            'group'       => 'Kategori Provider',
            'prepost'     => 'Prabayar / Pascabayar',
            'multi_trx'   => 'Multi Transaksi',
            'maintenance' => 'Jam Maintenance',
            'min'         => 'Minimal Order',
            'max'         => 'Maksimal Order',
        ];

        $rows = [];

        foreach ($labels as $key => $label) {
            $value = $key === 'server' ? $this->server : data_get($this->meta, $key);

            if ($value === null || $value === '' || $value === '-') {
                continue;
            }

            if (is_bool($value)) {
                $value = $value ? 'Ya' : 'Tidak';
            }

            if (in_array($key, ['min', 'max'], true)) {
                $value = number_format((int) $value, 0, ',', '.');
            }

            $rows[] = ['label' => $label, 'value' => (string) $value];
        }

        return $rows;
    }

    /**
     * Keterangan dari API datang sebagai potongan HTML tidak seimbang
     * (mis. "teks</li>\r\n"). Dipecah jadi baris polos supaya aman dirender.
     *
     * @return array<int, string>
     */
    public function getNoteLinesAttribute(): array
    {
        $raw = (string) $this->note;

        if ($raw === '') {
            return [];
        }

        $raw = preg_replace('/<\/(li|p|div)>|<br\s*\/?>/i', "\n", $raw) ?? $raw;
        $raw = html_entity_decode(strip_tags($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return collect(preg_split('/\R/', $raw) ?: [])
            ->map(fn($line) => trim($line))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Ringkasan singkat & aman-tampil dari keterangan provider (kolom `note`),
     * untuk kotak "Informasi" di halaman produk storefront.
     *
     * Konservatif: teks provider TIDAK pernah diteruskan apa adanya. Hanya pola
     * yang terdaftar di config('vipayment.account_fields.notice_rules') yang
     * diubah menjadi kalimat baku milik kita. Note yang cuma mengulang cara
     * mengisi field — atau yang tak cocok pola apa pun — menghasilkan null,
     * sehingga tidak ada kotak Informasi yang muncul.
     */
    public function accountNotice(): ?string
    {
        $raw = trim(ServiceLabel::clean(implode("\n", $this->note_lines)));

        if ($raw === '') {
            return null;
        }

        $said = [];

        foreach (config('vipayment.account_fields.notice_rules', []) as $rule) {
            $pattern = $rule['when'] ?? null;

            if (! is_string($pattern) || ! preg_match($pattern, $raw, $matches)) {
                continue;
            }

            $sentence = preg_replace_callback(
                '/\{(\d+)\}/',
                static fn(array $m): string => trim($matches[(int) $m[1]] ?? ''),
                (string) ($rule['say'] ?? ''),
            );

            $sentence = trim((string) $sentence);

            if ($sentence !== '') {
                $said[$sentence] = true;
            }

            if (count($said) >= 2) {
                break;
            }
        }

        return $said === [] ? null : implode(' ', array_keys($said));
    }

    // ------------------------------------------------------------------
    // Query
    // ------------------------------------------------------------------

    public function scopeKind(Builder $query, string $kind): Builder
    {
        return $query->where('kind', $kind);
    }

    /**
     * Layanan yang boleh dijual di storefront: aktif, tersedia di provider, dan
     * BUKAN joki. Aligo belum membuka joki maupun topup-via-login untuk dijual,
     * jadi SKU joki (meta.joki = true) tidak pernah ikut walau provider
     * menandainya "available". Blokir kategori topup-via-login ada terpisah di
     * config('vipayment.not_sellable') + ServiceCategory::scopeStorefront().
     */
    public function scopeSellable(Builder $query): Builder
    {
        return $this->scopeListable($query)->where('status', 'available');
    }

    /**
     * Layanan yang boleh TAMPIL di storefront: aktif dan bukan joki, apa pun
     * status stok providernya. Yang berstatus empty tampil berlabel "Habis" tetapi
     * tidak bisa dipesan — itu tetap ditegakkan scopeSellable() / OrderService.
     */
    public function scopeListable(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->where(fn(Builder $q) => $q
                ->whereNull('meta->joki')
                ->orWhere('meta->joki', false));
    }

    /** @param array<string, mixed> $filters */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['q'] ?? null, function (Builder $q, string $term) {
                $term = '%' . str_replace(['%', '_'], ['\%', '\_'], $term) . '%';
                $q->where(fn(Builder $w) => $w
                    ->where('code', 'like', $term)
                    ->orWhere('name', 'like', $term)
                    ->orWhere('category', 'like', $term));
            })
            ->when($filters['category'] ?? null, fn(Builder $q, string $c) => $q->where('category', $c))
            ->when($filters['status'] ?? null, fn(Builder $q, string $s) => $q->where('status', $s))
            ->when(
                ($filters['active'] ?? null) !== null && ($filters['active'] ?? '') !== '',
                fn(Builder $q) => $q->where('is_active', (bool) $filters['active'])
            );
    }
}
