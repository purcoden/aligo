<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/** Rekening tujuan transfer manual. Prioritas/urutan meniru pola Banner
 *  persis (placeAt/move/resequence) — lihat App\Models\Banner. */
class ManualTransferAccount extends Model
{
    protected $table = 'manual_transfer_accounts';

    protected $fillable = [
        'bank_code',
        'bank_name',
        'account_number',
        'account_holder',
        'note',
        'priority',
        'is_active',
        'created_by',
    ];

    protected $casts = [
        'priority'  => 'integer',
        'is_active' => 'boolean',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function getLogoUrlAttribute(): string
    {
        $code = strtolower(trim((string) $this->bank_code));
        $name = (string) $this->bank_name;

        // Rekening blu by BCA Digital yang terlanjur disimpan dengan bank_code
        // 'bca' atau 'other' sebelum opsi 'blu' tersedia tetap memakai logo blu
        // yang terpisah dari logo BCA reguler.
        if (in_array($code, ['blu', 'blu_bca', 'bca_digital'], true)
            || (in_array($code, ['', 'bca', 'other'], true) && preg_match('/\b(blu|blue\s*bca|bca\s*digital)\b/i', $name) === 1)) {
            $file = config('payment_channels.bank_logos.blu', 'blu-bca.svg');

            return \App\Support\Media::publicUrl('assets/images/payment/' . $file) ?? asset('assets/images/payment/' . $file);
        }

        $file = config('payment_channels.bank_logos.' . $code)
            ?? config('payment_channels.bank_logos.other');

        return \App\Support\Media::publicUrl('assets/images/payment/' . $file) ?? asset('assets/images/payment/' . $file);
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
                $q->where(fn(Builder $w) => $w
                    ->where('bank_name', 'like', $term)
                    ->orWhere('account_number', 'like', $term)
                    ->orWhere('account_holder', 'like', $term));
            })
            ->when(
                ($filters['active'] ?? null) !== null && ($filters['active'] ?? '') !== '',
                fn(Builder $q) => $q->where('is_active', (bool) $filters['active'])
            );
    }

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

        static::ordered()->select('id', 'priority')->get()->each(function (self $account) use (&$position) {
            $position++;

            if ($account->priority !== $position) {
                static::whereKey($account->id)->update(['priority' => $position]);
            }
        });
    }
}
