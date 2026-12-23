<?php

namespace App\Http\Controllers\Admin;

use App\Helpers\LogHelper;
use App\Http\Controllers\Controller;
use App\Models\SiteSeasonalTheme;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SeasonalThemeController extends Controller
{
    public function edit(): View
    {
        return view('admin.seasonal-themes.edit', [
            'setting' => SiteSeasonalTheme::current(),
            'themes'  => (array) config('seasonal_themes.themes', []),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $allowedKeys = array_keys((array) config('seasonal_themes.themes', []));

        $data = $request->validate([
            'is_enabled'   => 'sometimes|boolean',
            'active_theme' => ['required', 'string', Rule::in($allowedKeys)],
        ]);

        $setting = SiteSeasonalTheme::query()->first() ?? new SiteSeasonalTheme();
        $setting->fill([
            'is_enabled'   => $request->boolean('is_enabled'),
            'active_theme' => $data['active_theme'],
            'updated_by'   => auth()->id(),
        ]);
        $setting->save();

        $themeName = config("seasonal_themes.themes.{$setting->active_theme}.name", $setting->active_theme);
        $statusLabel = $setting->is_enabled ? "Aktif ({$themeName})" : 'Nonaktif (Normal)';
        LogHelper::storeLog('Update Seasonal Theme', "Mengubah Dekorasi Website menjadi: {$statusLabel}.");

        return back()->with('status', "Pengaturan Dekorasi Website berhasil disimpan: {$statusLabel}.");
    }
}
