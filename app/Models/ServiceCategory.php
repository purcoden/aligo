<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ServiceCategory extends Model
{
    use HasFactory;

    protected $table = 'service_categories';

    protected $fillable = [
        'kind',
        'name',
        'label',
        'publisher',
        'server_options',
        'input_type',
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
        return $query
            ->when(!empty($params['q']), function ($q) use ($params) {
                $q->where(function ($sub) use ($params) {
                    $sub->where('name', 'LIKE', '%' . $params['q'] . '%')
                        ->orWhere('label', 'LIKE', '%' . $params['q'] . '%');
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
            });
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order', 'asc')->orderBy('name', 'asc');
    }

    /**
     * Kategori yang layak tampil di storefront: aktif, punya minimal satu
     * layanan yang benar-benar bisa dibeli (VipService::scopeSellable — sudah
     * mengecualikan joki), dan TIDAK ada di config('vipayment.not_sellable').
     *
     * `not_sellable` menampung kategori topup-via-login yang belum dibuka Aligo
     * (kredensial akun) dan kategori uji internal — sengaja lewat config, bukan
     * ubah kolom DB produksi.
     */
    public function scopeStorefront($query)
    {
        return $query
            ->where('service_categories.is_active', true)
            ->whereNotIn('service_categories.id', config('vipayment.not_sellable', []))
            ->whereHas('services', fn($sub) => $sub->sellable());
    }

    /*
    |--------------------------------------------------------------------------
    | ACCESSORS
    |--------------------------------------------------------------------------
    */

    public function getImageUrlAttribute(): ?string
    {
        return $this->image_path ? asset('storage/' . $this->image_path) : null;
    }

    public function getThumbUrlAttribute(): ?string
    {
        return $this->image_thumb ? asset('storage/' . $this->image_thumb) : $this->image_url;
    }

    /**
     * Selalu mengembalikan gambar yang bisa dipasang di <img>. Placeholder-nya
     * SVG lokal berukuran 400x600 (rasio 2:3, sama dengan kartu katalog), jadi
     * kategori tanpa gambar tidak merusak tinggi baris grid.
     */
    public function getDisplayImageAttribute(): string
    {
        return $this->thumb_url ?? asset('assets/images/general/category-placeholder.svg');
    }

    public function getKindLabelAttribute(): string
    {
        return (string) config("vipayment.storefront.{$this->kind}.label", $this->kind);
    }

    /**
     * Kunci grup fungsional kategori ini (config('catalog_groups.groups')).
     * SATU sumber kebenaran dengan tab filter katalog — lihat resolveGroupKey().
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
            ->sellable()
            ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(meta, '$.type')) as meta_type, COUNT(*) as total")
            ->groupBy('meta_type')
            ->orderByDesc('total')
            ->value('meta_type');

        return static::resolveGroupKey($this, $hint);
    }

    /**
     * Label grup untuk kartu/etalase (kartu populer, hero produk, indeks cari,
     * judul halaman). Menggantikan kind_label yang terlalu kasar — mis. Netflix
     * / Canva yang kind-nya "game" tidak lagi terbaca "Topup Game".
     */
    public function getGroupLabelAttribute(): string
    {
        $groups = config('catalog_groups.groups', []);

        return (string) ($groups[$this->group_key]
            ?? $groups[config('catalog_groups.fallback', 'lainnya')]
            ?? $this->kind_label);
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
     * Baris kedua kartu storefront. Penerbit dipakai kalau admin sudah
     * mengisinya; kalau belum, label katalog jauh lebih baik daripada baris
     * kosong yang membuat kartu terlihat rusak.
     */
    public function getSubtitleAttribute(): string
    {
        return $this->publisher ?: $this->group_label;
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

    public static function normalizeCategoryName(string $name, string $kind = 'game'): string
    {
        $name = trim($name);

        if ($name === '' || $name === '-') {
            return '-';
        }

        // Penggabungan Mobile Legends hanya berlaku jika tipe katalognya adalah Game
        if ($kind === 'game' && Str::contains(strtolower($name), 'mobile legend')) {
            return 'Mobile Legends';
        }

        return $name;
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

    public static function relink(string $kind): void
    {
        $categories = static::where('kind', $kind)->get();

        foreach ($categories as $category) {
            if ($kind === 'game' && Str::contains(strtolower($category->name), 'mobile legend')) {
                VipService::kind($kind)
                    ->where(function ($query) {
                        $query->where('category', 'LIKE', '%Mobile Legend%')
                            ->orWhere('category', 'LIKE', '%Mobile Legends%');
                    })
                    ->update([
                        'service_category_id' => $category->id,
                        'category'            => 'Mobile Legends',
                    ]);
            } else {
                VipService::kind($kind)
                    ->where('category', $category->name)
                    ->update(['service_category_id' => $category->id]);
            }
        }
    }

    public static function cleanupDuplicates(string $kind = 'game'): void
    {
        // Jika bukan katalog Game, hapus kategori Mobile Legends kosong yang salah buat di Prepaid/Social Media
        if ($kind !== 'game') {
            static::where('kind', $kind)
                ->where('name', 'LIKE', '%Mobile Legend%')
                ->whereDoesntHave('services')
                ->delete();

            return;
        }

        // Logika khusus penggabungan Mobile Legends untuk katalog Game
        $mainCategory = static::where('kind', $kind)
            ->where(function ($query) {
                $query->where('name', 'Mobile Legends')
                    ->orWhere('name', 'Mobile Legend');
            })
            ->first();

        if (!$mainCategory) {
            $firstDuplicate = static::where('kind', $kind)
                ->where('name', 'LIKE', '%Mobile Legend%')
                ->first();

            if ($firstDuplicate) {
                $firstDuplicate->update([
                    'name'  => 'Mobile Legends',
                    'label' => 'Mobile Legends',
                    'slug'  => Str::slug('Mobile Legends'),
                ]);
                $mainCategory = $firstDuplicate;
            } else {
                $mainCategory = static::firstOrCreate(
                    [
                        'kind' => $kind,
                        'name' => 'Mobile Legends',
                    ],
                    [
                        'label'      => 'Mobile Legends',
                        'slug'       => Str::slug('Mobile Legends'),
                        'sort_order' => 1,
                        'is_active'  => true,
                    ]
                );
            }
        } else {
            if ($mainCategory->name !== 'Mobile Legends') {
                $mainCategory->update([
                    'name'  => 'Mobile Legends',
                    'label' => 'Mobile Legends',
                    'slug'  => Str::slug('Mobile Legends'),
                ]);
            }
        }

        $duplicates = static::where('kind', $kind)
            ->where('id', '!=', $mainCategory->id)
            ->where('name', 'LIKE', '%Mobile Legend%')
            ->get();

        foreach ($duplicates as $duplicate) {
            VipService::where('service_category_id', $duplicate->id)
                ->update(['service_category_id' => $mainCategory->id]);

            $duplicate->delete();
        }

        VipService::where('kind', $kind)
            ->where('category', 'LIKE', '%Mobile Legend%')
            ->update([
                'category'            => 'Mobile Legends',
                'service_category_id' => $mainCategory->id,
            ]);
    }
}
