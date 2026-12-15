<?php

namespace App\Models;

use App\Services\ImageOptimization\DerivativeResolver;
use App\Support\Media;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class Banner extends Model
{
    protected $table = 'banners';

    protected $fillable = [
        'title',
        'link',
        'image_path',
        'image_thumb',
        'priority',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'priority'  => 'integer',
        'is_active' => 'boolean',
    ];

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getImageUrlAttribute(): ?string
    {
        return Media::publicUrl($this->image_path);
    }

    public function getThumbUrlAttribute(): ?string
    {
        return Media::publicUrl($this->image_thumb ?: $this->image_path);
    }

    /**
     * srcset hanya valid bila thumbnail benar-benar ada; tanpa thumbnail
     * browser cukup memakai src (original).
     */
    public function getSrcsetAttribute(): ?string
    {
        if (!$this->image_thumb || !$this->image_path) {
            return null;
        }

        // Kandidat: thumbnail (960w) + varian responsif yang SUDAH 'ready' (mis. 1280w) + original.
        // Varian belum ready/tidak ada => tidak dicantumkan, jadi srcset tidak pernah memuat URL yang 404.
        // Descriptor harus mengikuti lebar FILE sebenarnya (thumbnail lama bisa 480px walau config 960):
        // pakai lebar nyata dari ledger bila sudah tercatat (media:optimize), jika belum baru config.
        $resolver   = new DerivativeResolver();
        $thumbWidth = $resolver->knownWidth(config('media.disk', 'public'), $this->image_thumb) ?? (int) config('media.banner.thumb_width');
        $origWidth  = $resolver->knownWidth(config('media.disk', 'public'), $this->image_path) ?? (int) config('media.banner.width');

        $candidates = [
            $thumbWidth => $this->thumb_url,
            $origWidth  => $this->image_url,
        ];

        foreach ($resolver->variants(config('media.disk', 'public'), $this->image_path) as $width => $path) {
            if (!isset($candidates[$width])) {
                $candidates[$width] = Media::publicUrl($path);
            }
        }

        ksort($candidates);

        return collect($candidates)->map(fn($url, $width) => "{$url} {$width}w")->implode(', ');
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('priority')->orderBy('id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /** @param array<string, mixed> $filters */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        return $query
            ->when($filters['q'] ?? null, function (Builder $q, string $term) {
                $term = '%' . str_replace(['%', '_'], ['\%', '\_'], $term) . '%';
                $q->where(fn(Builder $w) => $w->where('title', 'like', $term)->orWhere('link', 'like', $term));
            })
            ->when(
                ($filters['active'] ?? null) !== null && ($filters['active'] ?? '') !== '',
                fn(Builder $q) => $q->where('is_active', (bool) $filters['active'])
            );
    }

    // ------------------------------------------------------------------
    // Prioritas
    // ------------------------------------------------------------------

    /**
     * Sisipkan baris pada posisi tertentu: baris lain yang berada di posisi
     * itu atau setelahnya digeser turun, lalu seluruh daftar dinomori ulang.
     */
    public function placeAt(int $position): void
    {
        DB::transaction(function () use ($position) {
            $position = max(1, $position);

            static::query()
                ->when($this->exists, fn(Builder $q) => $q->whereKeyNot($this->getKey()))
                ->where('priority', '>=', $position)
                ->increment('priority');

            $this->priority = $position;
            $this->save();

            static::resequence();
        });

        $this->refresh();
    }

    /** Geser satu langkah dengan menukar prioritas terhadap tetangga terdekat. */
    public function move(string $direction): bool
    {
        return DB::transaction(function () use ($direction) {
            static::resequence();
            $this->refresh();

            $neighbour = static::query()
                ->when(
                    $direction === 'up',
                    fn(Builder $q) => $q->where('priority', '<', $this->priority)->orderByDesc('priority'),
                    fn(Builder $q) => $q->where('priority', '>', $this->priority)->orderBy('priority')
                )
                ->first();

            if (!$neighbour) {
                return false;
            }

            $current = $this->priority;

            $this->update(['priority' => $neighbour->priority]);
            $neighbour->update(['priority' => $current]);

            return true;
        });
    }

    /** Rapikan prioritas menjadi 1..n tanpa celah maupun nilai kembar. */
    public static function resequence(): void
    {
        $position = 0;

        static::ordered()->select('id', 'priority')->get()->each(function (self $banner) use (&$position) {
            $position++;

            if ($banner->priority !== $position) {
                static::whereKey($banner->id)->update(['priority' => $position]);
            }
        });
    }
}
