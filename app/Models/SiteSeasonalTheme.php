<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class SiteSeasonalTheme extends Model
{
    public const CACHE_KEY = 'aligo.site_seasonal_theme.v1';

    private static ?self $resolvedCurrent = null;

    protected $table = 'site_seasonal_themes';

    protected $fillable = [
        'is_enabled',
        'active_theme',
        'updated_by',
    ];

    protected $casts = [
        'is_enabled' => 'boolean',
    ];

    public static function current(): self
    {
        if (self::$resolvedCurrent !== null) {
            return self::$resolvedCurrent;
        }

        $default = new self([
            'is_enabled'   => true,
            'active_theme' => (string) config('seasonal_themes.default_theme', 'christmas'),
        ]);

        try {
            if (!Schema::hasTable('site_seasonal_themes')) {
                return self::$resolvedCurrent = $default;
            }
        } catch (\Throwable) {
            return self::$resolvedCurrent = $default;
        }

        return self::$resolvedCurrent = Cache::remember(self::CACHE_KEY, 300, static function () use ($default) {
            return static::query()->first() ?? $default;
        });
    }

    public static function flushCache(): void
    {
        self::$resolvedCurrent = null;
        Cache::forget(self::CACHE_KEY);
    }

    protected static function booted(): void
    {
        static::saved(static fn () => self::flushCache());
        static::deleted(static fn () => self::flushCache());
    }

    /**
     * Resolve active theme key (or preview theme for authenticated admin/local testing).
     * Returns null when decoration is disabled (normal view).
     */
    public static function resolvedThemeKey(?Request $request = null): ?string
    {
        $request ??= request();
        $themes = (array) config('seasonal_themes.themes', []);

        $preview = trim((string) $request->query('preview_theme', ''));
        if ($preview !== '' && (app()->environment(['local', 'testing']) || auth()->check())) {
            if ($preview === 'none') {
                return null;
            }
            if (array_key_exists($preview, $themes)) {
                return $preview;
            }
        }

        $setting = self::current();
        if (!$setting->is_enabled) {
            return null;
        }

        return array_key_exists($setting->active_theme, $themes)
            ? $setting->active_theme
            : (string) config('seasonal_themes.default_theme', 'christmas');
    }

    public static function resolvedAssetPath(?Request $request = null): ?string
    {
        $key = self::resolvedThemeKey($request);
        if ($key === null) {
            return null;
        }

        return config("seasonal_themes.themes.{$key}.asset");
    }
}
