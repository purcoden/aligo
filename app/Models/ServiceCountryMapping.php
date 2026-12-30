<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class ServiceCountryMapping extends Model
{
    private static ?bool $cachedTableExists = null;

    protected $fillable = [
        'service_category_id',
        'vip_service_id',
        'country_code',
        'region_badge',
        'region_note',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Cek keberadaan tabel `service_country_mappings` dengan memoize per proses
     * di runtime web/CLI (menghemat query INFORMATION_SCHEMA berulang), dan selalu
     * memeriksa langsung saat unit/feature test berjalan agar rollback migration akurat.
     */
    public static function tableExists(): bool
    {
        if (app()->runningUnitTests()) {
            return Schema::hasTable('service_country_mappings');
        }

        return self::$cachedTableExists ??= Schema::hasTable('service_country_mappings');
    }

    public static function resetTableExistsCache(): void
    {
        self::$cachedTableExists = null;
    }

    public function serviceCategory(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(VipService::class, 'vip_service_id');
    }
}
