<?php

namespace App\Models;

use App\Http\Controllers\Store\StorefrontController;
use App\Support\ServiceLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class VipService extends Model
{
    protected $table = 'vip_services';

    public const KIND_GAME    = 'game';
    public const KIND_PREPAID = 'prepaid';
    public const KIND_SOCIAL  = 'social';

    public const PROVIDER_VIPAYMENT = 'vipayment';
    public const PROVIDER_DIGIFLAZZ = 'digiflazz';

    public const SCOPE_ID     = 'ID';
    public const SCOPE_INTL   = 'INTL';
    public const SCOPE_GLOBAL = 'GLOBAL';

    /** Saat sinkronisasi massal, hindari invalidasi cache per baris; flush sekali di akhir hanya jika ada perubahan. */
    public static bool $suppressCacheFlush = false;

    protected $fillable = [
        'kind',
        'provider',
        'service_category_id',
        'code',
        'category',
        'provider_category',
        'provider_type',
        'country_scope',
        'seller_name',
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
        'multi',
        'unlimited_stock',
        'buyer_product_status',
        'seller_product_status',
        'start_cut_off',
        'end_cut_off',
        'is_active',
        'margin_type',
        'margin_value',
        'last_synced_at',
    ];

    protected $casts = [
        'meta'                  => 'array',
        'price_basic'           => 'integer',
        'price_premium'         => 'integer',
        'price_special'         => 'integer',
        'sell_price'            => 'integer',
        'stock'                 => 'integer',
        'stock_supported'       => 'boolean',
        'stock_checked_at'      => 'datetime',
        'multi'                 => 'boolean',
        'unlimited_stock'       => 'boolean',
        'buyer_product_status'  => 'boolean',
        'seller_product_status' => 'boolean',
        'is_active'             => 'boolean',
        'margin_value'          => 'float',
        'last_synced_at'        => 'datetime',
    ];

    /**
     * Kolom yang boleh ditimpa oleh sinkronisasi API provider (VIPayment / Digiflazz).
     * Kolom kurasi admin (service_category_id, input_type, nominal_group, margin_type,
     * margin_value, is_active) SENGAJA tidak masuk agar tidak pernah tertimpa oleh sync.
     */
    public const SYNCABLE = [
        'category',
        'provider_category',
        'provider_type',
        'seller_name',
        'name',
        'note',
        'server',
        'meta',
        'price_basic',
        'price_premium',
        'price_special',
        'status',
        'stock',
        'multi',
        'unlimited_stock',
        'buyer_product_status',
        'seller_product_status',
        'start_cut_off',
        'end_cut_off',
        'last_synced_at',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $service) {
            if ($service->provider === self::PROVIDER_DIGIFLAZZ && (int) $service->price_basic > 0) {
                $sell = $service->calculateProgressiveSellPrice();
                $service->margin_type = 'flat';
                $service->margin_value = max(0, $sell - (int) $service->price_basic);
                $service->sell_price = $sell;

                return;
            }

            $service->sell_price = $service->calculateSellPrice();
        });

        static::saved(function () {
            if (! static::$suppressCacheFlush) {
                StorefrontController::forgetSearchIndexCache();
            }
        });

        static::deleted(function () {
            if (! static::$suppressCacheFlush) {
                StorefrontController::forgetSearchIndexCache();
            }
        });

        // Produk yang pernah dipakai pada transaksi TIDAK BOLEH dihapus fisik;
        // nonaktifkan via is_active = false / status = 'empty' agar riwayat tetap utuh.
        static::deleting(function (self $service) {
            if ($service->transactions()->exists()) {
                throw new \RuntimeException(
                    "Layanan [{$service->code}] pernah dipakai transaksi dan tidak boleh dihapus fisik; nonaktifkan saja."
                );
            }
        });
    }

    public function serviceCategory()
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    public function transactions()
    {
        return $this->hasMany(VipTransaction::class, 'vip_service_id');
    }

    public function priceHistories()
    {
        return $this->hasMany(ServicePriceHistory::class, 'vip_service_id');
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
     * Sumber tunggal rumus harga jual.
     * - Digiflazz (ID & INTL): selalu AUTO ProgressivePricing (margin_type = flat, margin minimum terlindungi).
     * - Provider legacy (VIPayment): rumus margin historis.
     */
    public function calculateSellPrice(): int
    {
        if ($this->provider === self::PROVIDER_DIGIFLAZZ && (int) $this->price_basic > 0) {
            return $this->calculateProgressiveSellPrice();
        }

        $base  = $this->base_price;
        $value = (float) $this->margin_value;

        $price = $this->margin_type === 'flat'
            ? $base + $value
            : $base * (1 + $value / 100);

        // round(..., 6) membuang galat floating-point (12000 x 1,10 = 13200,000000000002 jangan jadi 13201 lalu 13300).
        $price = (int) max(0, ceil(round($price, 6)));

        $step = $this->roundingStep();

        return $step > 1 ? (int) (ceil($price / $step) * $step) : $price;
    }

    /**
     * Hitung harga jual AUTO ProgressivePricing untuk SKU Digiflazz (Indonesia & Internasional).
     * Menjamin sell_price tidak pernah di bawah modal + margin minimum ProgressivePricing.
     */
    public function calculateProgressiveSellPrice(): int
    {
        $cost = (int) $this->price_basic;
        if ($cost <= 0) {
            return 0;
        }

        $categorySlug = $this->serviceCategory?->slug
            ?? \Illuminate\Support\Str::slug((string) ($this->category ?? ''));

        return \App\Support\ProgressivePricing::calculateSellPrice($cost, $categorySlug);
    }

    /** Kelipatan pembulatan harga jual: Digiflazz memakai pembulatan progresif ProgressivePricing, VIPayment tetap memakai konfigurasi lamanya. */
    public function roundingStep(): int
    {
        return $this->provider === self::PROVIDER_DIGIFLAZZ
            ? \App\Support\ProgressivePricing::roundingStepForCost((int) $this->base_price)
            : (int) config('vipayment.price_rounding', 0);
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

    /** Label provider untuk admin: Digiflazz = operasional, VIPayment = data historis (legacy). */
    public function getProviderLabelAttribute(): string
    {
        return match ($this->provider) {
            self::PROVIDER_DIGIFLAZZ => 'Digiflazz',
            self::PROVIDER_VIPAYMENT => 'VIPayment (legacy)',
            default                  => (string) $this->provider,
        };
    }

    /** Ringkasan stok untuk admin. */
    public function getStockLabelAttribute(): ?string
    {
        if ($this->provider === self::PROVIDER_DIGIFLAZZ) {
            return $this->unlimited_stock ? 'Stok: unlimited' : 'Stok: ' . (int) $this->stock;
        }

        return $this->stock_supported ? 'Stok: ' . (int) $this->stock : null;
    }

    /**
     * Ketersediaan stok murni dari katalog/provider — TIDAK memeriksa apakah
     * fulfillment provider sudah dibuka (lihat getIsOrderLockedAttribute()).
     */
    public function getIsOutOfStockAttribute(): bool
    {
        if ($this->status !== 'available') {
            return true;
        }

        if ($this->provider === self::PROVIDER_DIGIFLAZZ) {
            if ($this->unlimited_stock) {
                return false;
            }

            return $this->stock !== null && (int) $this->stock <= 0;
        }

        if ($this->stock_supported) {
            return (int) ($this->stock ?? 0) <= 0;
        }

        return false;
    }

    /**
     * True bila provider layanan belum diizinkan menerima pesanan (mis.
     * DIGIFLAZZ_FULFILLMENT_ENABLED=false), terlepas dari stok katalog.
     */
    public function getIsOrderLockedAttribute(): bool
    {
        return !in_array($this->provider ?: self::PROVIDER_VIPAYMENT, static::fulfillableProviders(), true);
    }

    /** True bila stok tersedia DAN provider siap menerima pesanan. */
    public function getIsOrderableAttribute(): bool
    {
        return !$this->is_out_of_stock && !$this->is_order_locked;
    }

    /**
     * Gerbang gabungan lama (stok habis ATAU fulfillment terkunci).
     * Dipertahankan untuk kompatibilitas pemanggil lama; untuk tampilan UI dan
     * pesan error gunakan is_out_of_stock dan is_order_locked secara terpisah.
     */
    public function getIsSoldOutAttribute(): bool
    {
        return $this->is_out_of_stock || $this->is_order_locked;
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
        if (mb_strtolower(trim((string) $this->provider_category)) === 'bundling') {
            return 'Masukkan nomor HP sesuai operator. Paket data langsung aktif dan instruksi redeem Free Fire Diamonds akan dikirim melalui SMS ke nomor tujuan.';
        }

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
        return $this->scopeDisplayable($query)
            ->whereIn('provider', static::fulfillableProviders());
    }

    /**
     * Layanan yang boleh DITAMPILKAN sebagai tersedia (katalog, harga "mulai dari"):
     * listable dan berstatus available. TIDAK memeriksa apakah provider-nya boleh menerima
     * pesanan; itu urusan scopeSellable() dan is_sold_out (gerbang pembelian di backend).
     * Menampilkan tidak berarti boleh dibeli.
     */
    public function scopeDisplayable(Builder $query): Builder
    {
        return $this->scopeListable($query)->where('vip_services.status', 'available');
    }

    /**
     * Provider yang boleh MENERIMA PESANAN: Digiflazz hanya bila fulfillment dibuka
     * (config digiflazz.fulfillment_enabled, default false), VIPayment hanya bila
     * kill switch vipayment.enabled menyala (default false: provider lama nonaktif).
     *
     * @return array<int, string>
     */
    public static function fulfillableProviders(): array
    {
        $providers = [];

        if (config('vipayment.enabled')) {
            $providers[] = self::PROVIDER_VIPAYMENT;
        }

        if (config('digiflazz.fulfillment_enabled')) {
            $providers[] = self::PROVIDER_DIGIFLAZZ;
        }

        return $providers;
    }

    /**
     * Provider yang SKU-nya boleh tampil di storefront: Digiflazz (provider operasional)
     * selalu; VIPayment hanya bila diaktifkan kembali. SKU legacy VIPayment tetap ada
     * di database dan admin, tetapi tidak tampil ke pelanggan.
     *
     * @return array<int, string>
     */
    public static function operationalProviders(): array
    {
        return array_values(array_filter([
            self::PROVIDER_DIGIFLAZZ,
            config('vipayment.enabled') ? self::PROVIDER_VIPAYMENT : null,
        ]));
    }

    /**
     * Layanan yang boleh TAMPIL di storefront: aktif dan bukan joki, apa pun
     * status stok providernya. Yang berstatus empty tampil berlabel "Habis" tetapi
     * tidak bisa dipesan — itu tetap ditegakkan scopeSellable() / OrderService.
     */
    public function scopeListable(Builder $query): Builder
    {
        return $query
            ->where('vip_services.is_active', true)
            ->whereIn('vip_services.provider', static::operationalProviders())
            ->where(fn(Builder $q) => $q
                ->whereNull('vip_services.meta->joki')
                ->orWhere('vip_services.meta->joki', false));
    }

    /**
     * Relasi pemetaan negara untuk SKU internasional (MY, TH, SG, dst.).
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<\App\Models\ServiceCountryMapping, $this>
     */
    public function countryMappings(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ServiceCountryMapping::class, 'vip_service_id');
    }

    /**
     * Scope filter SKU internasional berdasarkan kode negara pada service_country_mappings.
     */
    public function scopeForCountry(Builder $query, string $countryCode): Builder
    {
        $code = strtoupper(trim($countryCode));

        return $this->scopeListable($query)
            ->where('country_scope', self::SCOPE_INTL)
            ->whereHas('countryMappings', fn (Builder $m) => $m
                ->where('country_code', $code)
                ->where('is_active', true));
    }

    /** @param array<string, mixed> $filters */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        $rawQuery = isset($filters['q']) ? trim((string) $filters['q']) : '';
        $hasMappingsTable = ServiceCountryMapping::tableExists();

        return $query
            ->when($rawQuery !== '', function (Builder $q) use ($rawQuery, $hasMappingsTable) {
                $term = '%' . str_replace(['%', '_'], ['\%', '\_'], $rawQuery) . '%';
                $q->where(function (Builder $w) use ($term, $hasMappingsTable) {
                    $w->where('code', 'like', $term)
                        ->orWhere('name', 'like', $term)
                        ->orWhere('category', 'like', $term)
                        ->orWhere('provider_category', 'like', $term)
                        ->orWhere('seller_name', 'like', $term)
                        ->orWhereHas('serviceCategory', fn(Builder $c) => $c
                            ->where('name', 'like', $term)
                            ->orWhere('label', 'like', $term)
                            ->orWhere('provider_brand', 'like', $term)
                            ->orWhere('slug', 'like', $term));

                    if ($hasMappingsTable) {
                        $w->orWhereHas('countryMappings', function (Builder $m) use ($term) {
                            $m->where('country_code', 'like', $term)
                                ->orWhereHas('serviceCategory', fn(Builder $mc) => $mc
                                    ->where('name', 'like', $term)
                                    ->orWhere('label', 'like', $term)
                                    ->orWhere('slug', 'like', $term));
                        });
                    }
                });
            })
            ->when(!empty($filters['category_id']), function (Builder $q) use ($filters, $hasMappingsTable) {
                $catId = (int) $filters['category_id'];
                $q->where(function (Builder $sub) use ($catId, $hasMappingsTable) {
                    $sub->where('service_category_id', $catId);
                    if ($hasMappingsTable) {
                        $sub->orWhereHas('countryMappings', fn(Builder $m) => $m->where('service_category_id', $catId));
                    }
                });
            })
            ->when($filters['category'] ?? null, function (Builder $q, string $c) use ($hasMappingsTable) {
                $q->where(function (Builder $sub) use ($c, $hasMappingsTable) {
                    $sub->where('category', $c)
                        ->orWhereHas('serviceCategory', fn(Builder $sc) => $sc
                            ->where('name', $c)
                            ->orWhere('label', $c));
                    if ($hasMappingsTable) {
                        $sub->orWhereHas('countryMappings.serviceCategory', fn(Builder $mc) => $mc
                            ->where('name', $c)
                            ->orWhere('label', $c));
                    }
                });
            })
            ->when(!empty($filters['country']), function (Builder $q) use ($filters, $hasMappingsTable) {
                $cc = strtoupper(trim((string) $filters['country']));
                if ($cc === self::SCOPE_ID) {
                    $q->where(function (Builder $sub) {
                        $sub->whereNull('country_scope')
                            ->orWhere('country_scope', '')
                            ->orWhere('country_scope', self::SCOPE_ID);
                    });
                } elseif ($cc === self::SCOPE_INTL) {
                    $q->where('country_scope', self::SCOPE_INTL);
                } elseif (preg_match('/^[A-Z]{2}$/', $cc) === 1) {
                    $q->where(function (Builder $sub) use ($cc, $hasMappingsTable) {
                        $sub->whereHas('serviceCategory', fn(Builder $sc) => $sc->where('country_code', $cc));
                        if ($hasMappingsTable) {
                            $sub->orWhereHas('countryMappings', fn(Builder $m) => $m->where('country_code', $cc));
                        }
                    });
                }
            })
            ->when($filters['status'] ?? null, fn(Builder $q, string $s) => $q->where('status', $s))
            ->when($filters['provider'] ?? null, fn(Builder $q, string $p) => $q->where('provider', $p))
            ->when(
                ($filters['active'] ?? null) !== null && ($filters['active'] ?? '') !== '',
                fn(Builder $q) => $q->where('is_active', (bool) $filters['active'])
            );
    }
}
