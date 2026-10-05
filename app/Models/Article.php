<?php

namespace App\Models;

use App\Support\Media;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Konten "Informasi & Berita" (halaman "Kabar" storefront). Sebelumnya
 * statis lewat config('storefront.news') — lihat catatan migrasi
 * (2026_09_04_000100_create_articles_table).
 */
class Article extends Model
{
    protected $fillable = [
        'title',
        'slug',
        'category',
        'excerpt',
        'body',
        'image_path',
        'image_thumb',
        'meta_title',
        'meta_description',
        'og_image_path',
        'priority',
        'is_active',
        'published_at',
        'created_by',
    ];

    /**
     * Body yang aman dirender mentah ({!! !!}) di halaman publik. Disanitasi
     * juga saat dibaca (bukan hanya saat disimpan) supaya artikel lama yang
     * sudah tersimpan tanpa sanitasi ikut terlindungi.
     */
    public function getSafeBodyAttribute(): string
    {
        return \App\Support\HtmlSanitizer::clean($this->body);
    }

    protected function casts(): array
    {
        return [
            'priority'     => 'integer',
            'is_active'    => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Article $article) {
            if (empty($article->slug)) {
                $article->slug = $article->uniqueSlug($article->title);
            }

            if (empty($article->published_at)) {
                $article->published_at = now();
            }
        });

        static::updating(function (Article $article) {
            if (empty($article->slug) || $article->isDirty('title')) {
                $article->slug = $article->uniqueSlug($article->title);
            }
        });
    }

    /** Sama pola dengan ServiceCategory::uniqueSlug() — konsisten satu cara di seluruh aplikasi. */
    public function uniqueSlug(string $title): string
    {
        $base = Str::slug($title) ?: 'artikel';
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

    public function creator(): BelongsTo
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

    /** Dipakai <meta property="og:image">. Fallback ke gambar utama kalau admin tidak mengisi og_image_path. */
    public function getOgImageUrlAttribute(): ?string
    {
        return Media::publicUrl($this->og_image_path ?: $this->image_path);
    }

    /** <title> halaman detail. Fallback ke judul artikel bila meta_title kosong. */
    public function getSeoTitleAttribute(): string
    {
        return $this->meta_title ?: $this->title;
    }

    /** <meta name="description">. Fallback ke excerpt bila meta_description kosong. */
    public function getSeoDescriptionAttribute(): string
    {
        return $this->meta_description ?: $this->excerpt;
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('priority')->orderByDesc('published_at');
    }

    /**
     * Urutan storefront: tanggal terbit terbaru di atas. Tidak memakai
     * priority/ID — artikel baru otomatis paling atas; id hanya tie-breaker
     * untuk published_at yang persis sama.
     */
    public function scopeLatestPublished(Builder $query): Builder
    {
        return $query->orderByDesc('published_at')->orderByDesc('id');
    }

    /** Dipakai storefront: aktif DAN tanggal terbit sudah lewat (menjadwalkan publikasi ke masa depan). */
    public function scopePublished(Builder $query): Builder
    {
        return $query->where('is_active', true)->where('published_at', '<=', now());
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
                $q->where(fn(Builder $w) => $w
                    ->where('title', 'like', $term)
                    ->orWhere('category', 'like', $term));
            })
            ->when(
                ($filters['active'] ?? null) !== null && ($filters['active'] ?? '') !== '',
                fn(Builder $q) => $q->where('is_active', (bool) $filters['active'])
            );
    }

    // ------------------------------------------------------------------
    // Prioritas — identik dengan Banner::placeAt()/move()/resequence()
    // ------------------------------------------------------------------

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

    public static function resequence(): void
    {
        $position = 0;

        static::ordered()->select('id', 'priority')->get()->each(function (self $article) use (&$position) {
            $position++;

            if ($article->priority !== $position) {
                static::whereKey($article->id)->update(['priority' => $position]);
            }
        });
    }
}
