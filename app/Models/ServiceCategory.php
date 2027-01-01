<?php

namespace App\Models;

use App\Http\Controllers\Store\StorefrontController;
use App\Services\ImageOptimization\DerivativeResolver;
use App\Support\Media;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ServiceCategory extends Model
{
    use HasFactory;

    protected $table = 'service_categories';

    protected $fillable = [
        'kind',
        'country_code',
        'name',
        'provider_brand',
        'label',
        'publisher',
        'server_options',
        'input_type',
        'catalog_filter_id',
        'slug',
        'icon',
        'image_path',
        'image_thumb',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'is_active'  => 'boolean',
        'sort_order' => 'integer',
    ];

    /**
     * Boot model events untuk otomatis mengisi kolom slug sebelum disimpan ke database.
     */
    protected static function booted(): void
    {
        static::creating(function (ServiceCategory $category) {
            if (empty($category->slug)) {
                $category->slug = $category->uniqueSlug($category->name);
            }
        });

        static::updating(function (ServiceCategory $category) {
            if (empty($category->slug) || $category->isDirty('name')) {
                $category->slug = $category->uniqueSlug($category->name);
            }
        });

        static::saved(function () {
            StorefrontController::forgetSearchIndexCache();
        });

        static::deleted(function () {
            StorefrontController::forgetSearchIndexCache();
        });
    }

    /**
     * Slug adalah kunci URL storefront, dan Str::slug() meratakan tanda baca
     * sehingga "Honkai: Star Rail" dan "Honkai Star Rail" bertabrakan padahal
     * keduanya sah menurut kunci unik (kind, name).
     */
    public function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'kategori';
        $slug = $base;
        $suffix = 2;

        while (
            static::where('slug', $slug)
                ->when($this->exists, fn($query) => $query->whereKeyNot($this->getKey()))
                ->exists()
        ) {
            $slug = $base . '-' . $suffix++;
        }

        return $slug;
    }

    /**
     * Relasi ke VipService
     */
    public function services(): HasMany
    {
        return $this->hasMany(VipService::class, 'service_category_id');
    }

    /**
     * Relasi many-to-many ke VipService untuk kategori katalog internasional per
     * negara tujuan (mis. SKU Global yang dipetakan ke MY/TH/SG/JP tanpa
     * menduplikasi baris di vip_services).
     */
    public function mappedServices(): BelongsToMany
    {
        return $this->belongsToMany(
            VipService::class,
            'service_country_mappings',
            'service_category_id',
            'vip_service_id'
        )
            ->withPivot(['country_code', 'region_badge', 'region_note', 'is_active'])
            ->wherePivot('is_active', true)
            ->where('vip_services.country_scope', VipService::SCOPE_INTL);
    }

    public function isGlobalCategory(): bool
    {
        return strtoupper(trim((string) ($this->country_code ?? ''))) === VipService::SCOPE_GLOBAL;
    }

    /**
     * Metadata badge bendera negara (regional) atau badge GLOBAL untuk kartu & hero produk.
     * SELALU null untuk produk Indonesia (country_code null atau 'ID') agar
     * tampilan produk Indonesia tetap 100% identik tanpa badge negara.
     *
     * @return array{code: string, name: string, short_label: string, aria_label: string, is_global?: bool}|null
     */
    public function getCountryBadgeAttribute(): ?array
    {
        $code = strtoupper(trim((string) ($this->country_code ?? '')));
        if ($code === '' || $code === VipService::SCOPE_ID) {
            return null;
        }

        if ($code === VipService::SCOPE_GLOBAL) {
            $globalMeta = (array) config('international_catalog.global', []);
            if (! ($globalMeta['enabled'] ?? true)) {
                return null;
            }

            $name = (string) ($globalMeta['name'] ?? 'Global');
            $short = (string) ($globalMeta['short_label'] ?? 'GLOBAL');

            return [
                'code'        => VipService::SCOPE_GLOBAL,
                'name'        => $name,
                'short_label' => $short,
                'aria_label'  => (string) ($globalMeta['badge_label'] ?? 'Region Global (Lintas Negara)'),
                'is_global'   => true,
            ];
        }

        $countries = (array) config('international_catalog.countries', []);
        $meta = $countries[$code] ?? null;
        if (! is_array($meta) || ! ($meta['enabled'] ?? false)) {
            return null;
        }

        $name = (string) ($meta['name'] ?? $code);
        $short = (string) ($meta['short_label'] ?? $code);

        return [
            'code'        => $code,
            'name'        => $name,
            'short_label' => $short,
            'aria_label'  => "Region {$name} ({$short})",
        ];
    }

    /**
     * Nama tampilan bersih untuk storefront:
     * - Katalog Global: nama brand bersih (badge 🌐 GLOBAL tampil terpisah di UI).
     * - Katalog internasional regional: nama brand bersih + kode ISO 2 huruf uppercase (MY/SG/TH/JP/KR).
     * - Katalog Indonesia: 100% identik dengan label/name existing tanpa kode negara.
     */
    public function getDisplayLabelAttribute(): string
    {
        $base = (string) ($this->label ?: $this->name);
        $badge = $this->country_badge;
        if ($badge === null || ($badge['code'] ?? '') === VipService::SCOPE_GLOBAL) {
            return $base;
        }

        return \App\Support\ServiceLabel::formatInternationalCategoryName($base, $badge['code']);
    }

    /**
     * Filter katalog (tab beranda) yang di-assign Admin — lihat
     * App\Models\CatalogFilter. NULL berarti belum di-assign, jatuh ke
     * fallback "Lainnya" di StorefrontController::catalogTabs().
     */
    public function catalogFilter(): BelongsTo
    {
        return $this->belongsTo(CatalogFilter::class, 'catalog_filter_id');
    }

    /*
    |--------------------------------------------------------------------------
    | SCOPES (Dibutuhkan oleh Controller & DataTables)
    |--------------------------------------------------------------------------
    */

    public function scopeKind($query, string $kind)
    {
        return $query->where('kind', $kind);
    }

    public function scopeFilter($query, array $params)
    {
        $rawQuery = isset($params['q']) ? trim((string) $params['q']) : '';

        return $query
            ->when($rawQuery !== '', function ($q) use ($rawQuery) {
                $term = '%' . str_replace(['%', '_'], ['\%', '\_'], $rawQuery) . '%';
                $q->where(function ($sub) use ($term) {
                    $sub->where('name', 'LIKE', $term)
                        ->orWhere('label', 'LIKE', $term)
                        ->orWhere('provider_brand', 'LIKE', $term)
                        ->orWhere('slug', 'LIKE', $term);
                });
            })
            ->when(isset($params['active']) && $params['active'] !== null, function ($q) use ($params) {
                $q->where('is_active', (bool) $params['active']);
            })
            ->when(!empty($params['image']), function ($q) use ($params) {
                if ($params['image'] === 'with') {
                    $q->whereNotNull('image_path');
                } elseif ($params['image'] === 'without') {
                    $q->whereNull('image_path');
                }
            })
            ->when(!empty($params['country']), function ($q) use ($params) {
                $cc = strtoupper(trim((string) $params['country']));
                if ($cc === VipService::SCOPE_ID) {
                    $q->where(function ($sub) {
                        $sub->whereNull('country_code')
                            ->orWhere('country_code', '')
                            ->orWhere('country_code', VipService::SCOPE_ID);
                    });
                } elseif ($cc === VipService::SCOPE_GLOBAL) {
                    $q->where('country_code', VipService::SCOPE_GLOBAL);
                } elseif ($cc === VipService::SCOPE_INTL) {
                    $q->whereNotNull('country_code')
                        ->where('country_code', '!=', '')
                        ->where('country_code', '!=', VipService::SCOPE_ID)
                        ->where('country_code', '!=', VipService::SCOPE_GLOBAL);
                } elseif (preg_match('/^[A-Z]{2}$/', $cc) === 1) {
                    $q->where('country_code', $cc);
                }
            });
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order', 'asc')->orderBy('name', 'asc');
    }

    /**
     * Kategori yang layak tampil di storefront: aktif, punya minimal satu
     * layanan yang boleh tampil (VipService::scopeListable — aktif, bukan joki;
     * yang berstatus empty tampil berlabel "Habis" tapi tidak bisa dipesan), TIDAK ada di config('vipayment.not_sellable'), dan
     * bukan kategori via-login (lihat looksLikeViaLogin()).
     *
     * `not_sellable` menampung kategori topup-via-login yang belum dibuka Aligo
     * (kredensial akun) dan kategori uji internal — sengaja lewat config, bukan
     * ubah kolom DB produksi. Filter nama "Vilog" di sini adalah pengaman
     * OTOMATIS tambahan supaya kategori via-login BARU dari sync tidak perlu
     * menunggu id-nya ditambahkan manual ke config dulu sebelum tersembunyi.
     */
    public function scopeStorefront($query)
    {
        $query->where('service_categories.is_active', true);

        $blockedIds = config('vipayment.not_sellable', []);
        if (is_array($blockedIds) && $blockedIds !== []) {
            $query->whereNotIn('service_categories.id', $blockedIds);
        }

        foreach (static::blockedNamePatterns() as $pattern) {
            $query->where('service_categories.name', 'NOT LIKE', '%' . $pattern . '%');
        }

        if (! ServiceCountryMapping::tableExists()) {
            return $query->whereHas('services', fn($sub) => $sub->listable());
        }

        return $query->where(function ($subQuery) {
            $subQuery->where(function ($idCat) {
                $idCat->where(function ($c) {
                    $c->whereNull('service_categories.country_code')
                        ->orWhere('service_categories.country_code', '')
                        ->orWhere('service_categories.country_code', VipService::SCOPE_ID);
                })->whereHas('services', fn ($sub) => $sub->listable()->where(function ($s) {
                    $s->whereNull('vip_services.country_scope')
                        ->orWhere('vip_services.country_scope', VipService::SCOPE_ID);
                }));
            })->orWhere(function ($globalCat) {
                $globalCat->where('service_categories.country_code', VipService::SCOPE_GLOBAL)
                    ->whereHas('services', fn ($sub) => $sub
                        ->listable()
                        ->where('vip_services.country_scope', VipService::SCOPE_GLOBAL));
            })->orWhere(function ($intlCat) {
                $intlCat->whereNotNull('service_categories.country_code')
                    ->where('service_categories.country_code', '!=', '')
                    ->where('service_categories.country_code', '!=', VipService::SCOPE_ID)
                    ->where('service_categories.country_code', '!=', VipService::SCOPE_GLOBAL)
                    ->whereHas('mappedServices', fn ($sub) => $sub
                        ->listable()
                        ->whereColumn('service_country_mappings.country_code', 'service_categories.country_code'));
            });
        });
    }

    /*
    |--------------------------------------------------------------------------
    | ACCESSORS
    |--------------------------------------------------------------------------
    */

    public function getImageUrlAttribute(): ?string
    {
        return Media::publicUrl($this->image_path);
    }

    public function getThumbUrlAttribute(): ?string
    {
        return Media::publicUrl($this->image_thumb) ?? $this->image_url;
    }

    /**
     * Selalu mengembalikan gambar yang bisa dipasang di <img>. Jika kategori belum
     * memiliki image_path (atau produk baru hasil sync), resolver akan memetakan
     * ke kartu resmi brand/template kategori ALIGO (750x1000, rasio 3:4) sebelum
     * jatuh ke placeholder SVG lokal.
     */
    public function getDisplayImageAttribute(): string
    {
        return $this->thumb_url
            ?? \App\Support\CatalogImageResolver::resolveUrl($this)
            ?? Media::publicUrl('assets/images/general/category-placeholder.svg')
            ?? asset('assets/images/general/category-placeholder.svg');
    }

    /**
     * Cara gambar mengisi kartu poster (rasio portrait). Gambar poster/portrait/persegi diisi penuh
     * ('cover'); logo lebar (landscape) ditampilkan utuh ('contain') supaya tidak terpotong
     * sampai tak terbaca. Hanya untuk berkas lokal; hasilnya di-cache per berkas.
     */
    public function getImageFitAttribute(): string
    {
        $path = $this->image_thumb ?: $this->image_path;

        if (!$path) {
            return 'cover';
        }

        $file = public_path(ltrim($path, '/'));

        if (!is_file($file)) {
            return 'cover';
        }

        return \Illuminate\Support\Facades\Cache::rememberForever('category-image-fit:' . md5($file . '|' . filemtime($file)), function () use ($file) {
            $size = @getimagesize($file);

            return $size && $size[1] > 0 && ($size[0] / $size[1]) >= 0.95 ? 'contain' : 'cover';
        });
    }

    /**
     * srcset kartu katalog: thumbnail (lebar nyata dari ledger, atau config) + varian yang SUDAH 'ready'.
     * Null bila tidak ada varian siap / tidak ada thumbnail: kartu memakai src saja (perilaku lama).
     * Original sengaja tidak dimasukkan (jauh lebih besar dari kebutuhan kartu).
     */
    public function getDisplaySrcsetAttribute(): ?string
    {
        return $this->buildSrcset((array) config('media.service_category.card_widths', []));
    }

    /** srcset kartu populer (thumbnail kecil ~56-68px): varian lebih kecil dari kartu katalog. Aturan sama dengan display_srcset. */
    public function getPopularSrcsetAttribute(): ?string
    {
        return $this->buildSrcset((array) config('media.service_category.popular_widths', []));
    }

    /** @param int[] $allowedWidths varian 'ready' di luar daftar ini diabaikan */
    private function buildSrcset(array $allowedWidths): ?string
    {
        if (!$this->image_thumb || !$this->image_path) {
            return null;
        }

        $resolver = new DerivativeResolver();
        $variants = array_intersect_key($resolver->variants(config('media.disk', 'public'), $this->image_path), array_flip($allowedWidths));
        if ($variants === []) {
            return null;
        }

        $thumbWidth = $resolver->knownWidth(config('media.disk', 'public'), $this->image_thumb) ?? (int) config('media.service_category.thumb_width');
        $candidates = [$thumbWidth => $this->thumb_url];

        foreach ($variants as $width => $path) {
            $candidates[$width] ??= Media::publicUrl($path);
        }

        ksort($candidates);

        return collect($candidates)->map(fn($url, $width) => "{$url} {$width}w")->implode(', ');
    }

    /**
     * Kunci grup fungsional LAMA (config('catalog_groups.groups')).
     *
     * Sejak Filter Katalog (App\Models\CatalogFilter, catalog_filter_id) ada,
     * tab beranda TIDAK LAGI memakai accessor ini — lihat
     * StorefrontController::catalogTabs(). Accessor ini sekarang HANYA
     * dipakai `catalog-filters:backfill` untuk memetakan data lama. Untuk label filter yang aktual dipakai storefront (search,
     * judul halaman produk), lihat filter_label di bawah.
     *
     * Hemat kueri: id/nama dicoba lebih dulu (mayoritas kategori cocok di sini);
     * meta.type dominan hanya dihitung untuk kategori prepaid yang belum
     * terdaftar dan kalau tidak, jatuh ke fallback.
     */
    public function getGroupKeyAttribute(): string
    {
        $key      = static::resolveGroupKey($this);
        $fallback = config('catalog_groups.fallback', 'lainnya');

        if ($key !== $fallback || $this->kind !== 'prepaid') {
            return $key;
        }

        $hint = $this->services()
            ->displayable()
            ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(meta, '$.type')) as meta_type, COUNT(*) as total")
            ->groupBy('meta_type')
            ->orderByDesc('total')
            ->value('meta_type');

        return static::resolveGroupKey($this, $hint);
    }

    /**
     * Label Filter Katalog (App\Models\CatalogFilter) — SATU sumber kebenaran
     * dengan tab beranda (StorefrontController::catalogTabs()). Dipakai
     * search() dan judul halaman produk (purchasePayload() -> kindLabel)
     * supaya label yang tampil di ketiganya selalu konsisten dan bisa diubah
     * Admin lewat /admin/catalog-filters tanpa deploy kode.
     *
     * Kategori yang belum di-assign (catalog_filter_id null) ATAU assigned ke
     * filter yang sedang nonaktif jatuh ke label fallback sistem "Lainnya" —
     * aturan yang SAMA dengan catalogTabs(), supaya kategori tidak pernah
     * tampil dengan label berbeda antara beranda dan halaman produknya
     * sendiri.
     *
     * Pemanggil yang memetakan banyak baris sekaligus (mis. search()) WAJIB
     * eager-load relasi `catalogFilter` (->with('catalogFilter')) supaya
     * baris ini tidak N+1 — accessor ini sendiri tidak melakukannya.
     */
    public function getFilterLabelAttribute(): string
    {
        return ($this->catalogFilter && $this->catalogFilter->is_active)
            ? $this->catalogFilter->label
            : CatalogFilter::fallbackLabel();
    }

    /**
     * Pilihan server untuk dropdown di halaman produk.
     *
     * Satu baris per pilihan, "Label|nilai" atau cukup "Label". Baris kosong
     * diabaikan supaya salah ketik enter di form admin tidak menghasilkan
     * opsi hantu.
     *
     * @return array<int, array{label: string, value: string}>
     */
    public function getServerChoicesAttribute(): array
    {
        $raw = trim((string) $this->server_options);

        if ($raw === '') {
            return [];
        }

        return collect(preg_split('/\R/', $raw) ?: [])
            ->map(fn(string $line) => trim($line))
            ->filter()
            ->map(function (string $line) {
                [$label, $value] = array_pad(explode('|', $line, 2), 2, null);
                $label = trim($label);
                $value = $value === null ? $label : trim($value);

                return ['label' => $label, 'value' => $value];
            })
            ->filter(fn(array $option) => $option['label'] !== '' && $option['value'] !== '')
            ->values()
            ->all();
    }

    /**
     * Baris kedua kartu storefront (kartu katalog, popular card, hero halaman
     * produk). Penerbit dipakai kalau admin sudah mengisinya; kalau belum,
     * filter_label (Filter Katalog — SATU sumber kebenaran dengan tab beranda
     * dan search()/kindLabel, lihat filter_label di atas) jauh lebih baik
     * daripada baris kosong yang membuat kartu terlihat rusak.
     *
     * Pemanggil yang memetakan banyak kategori sekaligus sebaiknya eager-load
     * `catalogFilter` (lihat catatan di filter_label) supaya tidak N+1.
     */
    public function getSubtitleAttribute(): string
    {
        return $this->publisher ?: $this->filter_label;
    }

    /*
    |--------------------------------------------------------------------------
    | LOGIC & SINKRONISASI KATEGORI
    |--------------------------------------------------------------------------
    */

    /**
     * Grup fungsional (tab katalog storefront) untuk kategori ini.
     *
     * Config-driven lewat config/catalog_groups.php dan SENGAJA tidak menebak
     * dari substring nama: kunci yang dipakai berurutan adalah id kategori,
     * nama kategori (persis), lalu — khusus kind prepaid — meta.type dominan
     * milik provider yang dikirim lewat $dominantMetaType. Kategori yang tidak
     * cocok kunci mana pun jatuh ke grup fallback ("lainnya"), tidak pernah
     * dipaksa masuk grup lain. Aman dijalankan berulang kali walau Admin
     * melakukan sync — tidak ada state yang ditulis.
     */
    public static function resolveGroupKey(self $category, ?string $dominantMetaType = null): string
    {
        $config   = config('catalog_groups', []);
        $fallback = $config['fallback'] ?? 'lainnya';

        $byId = $config['by_id'] ?? [];
        if ($category->getKey() !== null && isset($byId[$category->getKey()])) {
            return $byId[$category->getKey()];
        }

        $byName = $config['by_name'] ?? [];
        $nameKey = mb_strtolower(trim((string) $category->name));
        if ($nameKey !== '' && isset($byName[$nameKey])) {
            return $byName[$nameKey];
        }

        if ($category->kind === 'social') {
            return $config['social_group'] ?? $fallback;
        }

        // Sinyal struktural, bukan tebakan nama: input_type sudah dipakai
        // storefront/checkout sendiri untuk menentukan bentuk isian "Data
        // Tujuan" (App\Support\DataTujuanField) — kategori dengan nilai yang
        // sama otomatis punya arti fungsional yang sama, tak peduli id/nama
        // barunya apa. Kategori kode-redeem/voucher digital baru dari sync
        // (mis. rebuild id, rename provider) langsung masuk grup yang benar
        // tanpa perlu ditambahkan manual ke by_id/by_name di atas.
        $byInputType = $config['input_type'] ?? [];
        if ($category->input_type !== null && isset($byInputType[$category->input_type])) {
            return $byInputType[$category->input_type];
        }

        if ($category->kind === 'prepaid' && $dominantMetaType !== null) {
            $map = $config['prepaid_meta_type'] ?? [];
            if (isset($map[$dominantMetaType])) {
                return $map[$dominantMetaType];
            }
        }

        return $fallback;
    }

    public static function uncategorizedQuery(string $kind)
    {
        return VipService::where('kind', $kind)
            ->whereNull('service_category_id')
            ->where(function ($query) {
                $query->whereNull('category')
                    ->orWhere('category', '')
                    ->orWhere('category', '-');
            });
    }

    /**
     * Rapikan whitespace nama kategori. TIDAK menyamakan varian game apa pun —
     * dulu semua "Mobile Legend*" dipaksa jadi satu nama "Mobile Legends" di
     * sini, sekarang setiap nama game/region provider (mis. Mobile Legends A,
     * Mobile Legends (Malaysia), PUBG Mobile (GLOBAL), Free Fire Max, ...)
     * jadi kategorinya sendiri — satu nama provider = satu ServiceCategory.
     */
    public static function normalizeCategoryName(string $name, string $kind = 'game'): string
    {
        $name = trim($name);

        return $name === '' ? '-' : $name;
    }

    public static function syncFromServices(string $kind): array
    {
        static::cleanupDuplicates($kind);

        $names = VipService::kind($kind)
            ->pluck('category')
            ->map(fn($name) => static::normalizeCategoryName((string) $name, $kind))
            ->filter(fn(string $name) => $name !== '' && $name !== '-')
            ->unique()
            ->values();

        $maxOrder = (int) static::where('kind', $kind)->max('sort_order') ?: 0;
        $created  = 0;

        foreach ($names as $name) {
            $category = static::firstOrCreate(
                [
                    'kind' => $kind,
                    'name' => $name,
                ],
                [
                    'label'      => $name,
                    'slug'       => Str::slug($name),
                    'sort_order' => ++$maxOrder,
                    'is_active'  => true,
                ]
            );

            if ($category->wasRecentlyCreated) {
                $created++;
            }
        }

        static::relink($kind);

        $totalCategories = static::where('kind', $kind)->count();
        $linkedServices  = VipService::kind($kind)->whereNotNull('service_category_id')->count();
        $uncategorized   = static::uncategorizedQuery($kind)->count();

        return [
            'created'       => $created,
            'linked'        => $linkedServices,
            'total'         => $totalCategories,
            'uncategorized' => $uncategorized,
        ];
    }

    /**
     * Tautkan tiap VipService ke ServiceCategory dengan nama PERSIS sama
     * (per kind). Tidak ada lagi kasus khusus per game di sini — satu nama
     * kategori provider = satu ServiceCategory, sama untuk semua game.
     */
    public static function relink(string $kind): void
    {
        static::where('kind', $kind)->get()->each(
            fn(self $category) => VipService::kind($kind)
                ->where('category', $category->name)
                ->update(['service_category_id' => $category->id])
        );
    }

    /**
     * Bersihkan sisa bug lama: kategori "Mobile Legend*" kosong yang salah
     * kebuat di kind Prepaid/Social (bukan Game) sebelum kategori ini
     * di-audit. Sejak normalizeCategoryName() tidak lagi menggabungkan
     * varian game apa pun, tidak ada lagi pembersihan duplikat untuk
     * kind='game' di sini — tiap varian (Mobile Legends A/B/PH/MY/Global/dll)
     * memang SENGAJA jadi kategori terpisah.
     */
    public static function cleanupDuplicates(string $kind = 'game'): void
    {
        if ($kind === 'game') {
            return;
        }

        static::where('kind', $kind)
            ->where('name', 'LIKE', '%Mobile Legend%')
            ->whereDoesntHave('services')
            ->delete();
    }

    /**
     * Kategori topup-VIA-LOGIN yang provider tandai lewat akhiran "Vilog"
     * pada nama game (konvensi VIP Reseller yang sudah teraudit: "Free Fire
     * Vilog", "Genshin Impact Vilog", "eFootball 2023 Vilog", dst). Aligo
     * belum membuka alur kredensial akun untuk kategori ini — lihat
     * config('vipayment.not_sellable').
     *
     * Ini pengaman OTOMATIS di samping daftar id eksplisit not_sellable:
     * kategori Vilog BARU dari sync (mis. "Mobile Legends Vilog", bila
     * providernya memisahkan varian itu) langsung terblokir dari storefront
     * tanpa perlu menambahkan id-nya manual ke config lebih dulu.
     */
    /**
     * Pola nama kategori yang dilarang tampil/dijual (case-insensitive, portabel
     * lintas DB tanpa ID auto-increment hardcode).
     *
     * @return array<int, string>
     */
    public static function blockedNamePatterns(): array
    {
        $patterns = config('vipayment.not_sellable_patterns', ['vilog', 'z - test api', 'test api']);

        return array_values(array_unique(array_filter(array_map(
            static fn ($p) => strtolower(trim((string) $p)),
            is_array($patterns) ? $patterns : []
        ))));
    }

    public static function looksLikeViaLogin(?string $name): bool
    {
        return $name !== null && Str::contains(strtolower($name), 'vilog');
    }

    public static function looksLikeBlockedName(?string $name): bool
    {
        if ($name === null || trim($name) === '') {
            return false;
        }

        $lower = strtolower($name);

        foreach (static::blockedNamePatterns() as $pattern) {
            if (Str::contains($lower, $pattern)) {
                return true;
            }
        }

        return false;
    }

    /** Gabungan dua pengaman: pola nama terlarang (Vilog, Test API) + daftar id override bila ada. */
    public function getIsBlockedFromSaleAttribute(): bool
    {
        return in_array($this->id, config('vipayment.not_sellable', []), true)
            || static::looksLikeBlockedName($this->name);
    }
}
