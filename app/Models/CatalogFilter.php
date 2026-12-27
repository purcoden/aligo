<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Filter katalog storefront (tab beranda), dikelola Admin. Menggantikan
 * config/catalog_groups.php sebagai sumber data — lihat
 * StorefrontController::catalogTabs().
 *
 * Urutan/toggle aktif meniru pola ManualTransferAccount/Banner persis
 * (placeAt/move/resequence), field `priority` di sana disebut `sort_order`
 * di sini.
 */
class CatalogFilter extends Model
{
    protected $table = 'catalog_filters';

    /** Filter fallback sistem — kategori yang belum di-assign Admin jatuh ke sini. */
    public const FALLBACK_KEY = 'layanan';

    /**
     * `key` SENGAJA tidak mass-assignable: dikunci sekali saat dibuat lewat
     * uniqueKey() (lihat booted()), tidak pernah dari input form.
     *
     * `is_system` fillable secara teknis, tapi CatalogFilterController TIDAK
     * PERNAH menerimanya dari request — hanya diisi lewat ensureDefaults()
     * (dipanggil migration 2026_09_18_000100 & sebagai pengaman idempotent).
     * Admin tidak bisa membuat filter custom yang is_system=true.
     */
    protected $fillable = [
        'label',
        'sort_order',
        'is_active',
        'is_system',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active'  => 'boolean',
        'is_system'  => 'boolean',
    ];

    /** Default eksplisit — filter custom baru (dibuat Admin) TIDAK PERNAH is_system. */
    protected $attributes = [
        'is_active' => true,
        'is_system' => false,
    ];

    protected static function booted(): void
    {
        static::creating(function (self $filter) {
            if (empty($filter->key)) {
                $filter->key = $filter->uniqueKey($filter->label);
            }
        });
    }

    public function categories(): HasMany
    {
        return $this->hasMany(ServiceCategory::class, 'catalog_filter_id');
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** True untuk fallback "Lainnya" — extra-protected, lihat FALLBACK_KEY. */
    public function getIsFallbackAttribute(): bool
    {
        return $this->key === self::FALLBACK_KEY;
    }

    /**
     * Filter default (GAME/STREAMING/VOUCHER/Lainnya) dijamin ada lewat
     * migration create_catalog_filters_table. Method ini murni pengaman
     * idempotent untuk skenario lain (mis. skema tes yang dibangun manual
     * lewat Schema::create tanpa menjalankan migration itu) — aman dipanggil
     * berkali-kali, tidak menimpa filter yang sudah ada/sudah diubah Admin.
     *
     * @return array<int, self>
     */
    public static function ensureDefaults(): array
    {
        $defaults = [
            ['key' => 'semua',          'label' => 'Semua',             'sort_order' => 1],
            ['key' => 'game',           'label' => 'Game',              'sort_order' => 2],
            ['key' => 'e-wallet',       'label' => 'E-Wallet',          'sort_order' => 3],
            ['key' => 'internet-pulsa', 'label' => 'Internet & Pulsa',  'sort_order' => 4],
            ['key' => self::FALLBACK_KEY, 'label' => 'Voucher & Layanan', 'sort_order' => 5],
        ];

        return array_map(function (array $row) {
            $existing = static::query()->where('key', $row['key'])->first();
            if ($existing !== null) {
                return $existing;
            }

            $filter = new static([
                'label'      => $row['label'],
                'sort_order' => $row['sort_order'],
                'is_active'  => true,
                'is_system'  => true,
            ]);
            $filter->key = $row['key'];
            $filter->save();

            return $filter;
        }, $defaults);
    }

    public static function fallback(): self
    {
        return static::ensureDefaults()[4];
    }

    /**
     * Label filter fallback saja (string), di-cache statis untuk sekali
     * request — dipakai ServiceCategory::getFilterLabelAttribute() yang bisa
     * terpanggil ratusan kali per request (mis. StorefrontController::search()
     * atas semua kategori storefront). Sengaja TIDAK lewat fallback()/
     * ensureDefaults() (4 query firstOrCreate setiap panggilan) — cukup satu
     * query indeks-unik ringan pada cache-miss pertama.
     */
    private static ?string $cachedFallbackLabel = null;

    public static function fallbackLabel(): string
    {
        return static::$cachedFallbackLabel ??= (
            static::query()->where('key', self::FALLBACK_KEY)->value('label') ?? 'Lainnya'
        );
    }

    /**
     * Reset cache statis di atas. Dipanggil test yang membangun ulang tabel
     * catalog_filters per kasus (PHPUnit menjalankan semua test class dalam
     * satu proses — tanpa ini, label "Lainnya" dari test SEBELUMNYA bisa
     * bocor ke test lain yang mengubah labelnya).
     */
    public static function forgetFallbackLabelCache(): void
    {
        static::$cachedFallbackLabel = null;
    }

    /** Sisipkan pada posisi tertentu — geser yang lain, lalu rapikan (pola Banner/ManualTransferAccount). */
    public function placeAt(int $position): void
    {
        DB::transaction(function () use ($position) {
            $position = max(1, $position);

            static::query()
                ->when($this->exists, fn(Builder $q) => $q->whereKeyNot($this->getKey()))
                ->where('sort_order', '>=', $position)
                ->increment('sort_order');

            $this->sort_order = $position;
            $this->save();

            static::resequence();
        });

        $this->refresh();
    }

    /** Geser satu langkah dengan menukar sort_order terhadap tetangga terdekat. */
    public function move(string $direction): bool
    {
        return DB::transaction(function () use ($direction) {
            static::resequence();
            $this->refresh();

            $neighbour = static::query()
                ->when(
                    $direction === 'up',
                    fn(Builder $q) => $q->where('sort_order', '<', $this->sort_order)->orderByDesc('sort_order'),
                    fn(Builder $q) => $q->where('sort_order', '>', $this->sort_order)->orderBy('sort_order')
                )
                ->first();

            if (!$neighbour) {
                return false;
            }

            $current = $this->sort_order;

            $this->update(['sort_order' => $neighbour->sort_order]);
            $neighbour->update(['sort_order' => $current]);

            return true;
        });
    }

    /** Rapikan sort_order menjadi 1..n tanpa celah maupun nilai kembar. */
    public static function resequence(): void
    {
        $position = 0;

        static::ordered()->select('id', 'sort_order')->get()->each(function (self $filter) use (&$position) {
            $position++;

            if ($filter->sort_order !== $position) {
                static::whereKey($filter->id)->update(['sort_order' => $position]);
            }
        });
    }

    /** Slug internal unik dari label — dikunci sekali saat dibuat, tidak berubah saat label diedit. */
    private function uniqueKey(string $label): string
    {
        $base = Str::slug($label) ?: 'filter';
        $key = $base;
        $suffix = 2;

        while (static::where('key', $key)->exists()) {
            $key = $base . '-' . $suffix++;
        }

        return $key;
    }
}
