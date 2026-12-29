<?php

namespace App\Http\Controllers\Admin;

use App\Helpers\LogHelper;
use App\Http\Controllers\Controller;
use App\Models\SiteMaintenanceSetting;
use App\Services\ImageUploadService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class MaintenanceSettingController extends Controller
{
    public function edit(): View
    {
        return view('maintenance.edit', [
            'setting' => SiteMaintenanceSetting::current()->load('updatedBy:id,name'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'checkout_enabled' => ['nullable', 'boolean'],
            'checkout_disabled_message' => ['required', 'string', 'max:255'],

            'popup_enabled' => ['nullable', 'boolean'],
            'popup_title' => ['nullable', 'string', 'max:120'],
            'popup_message' => ['nullable', 'string', 'max:2000'],
            'popup_starts_at' => ['nullable', 'date'],
            'popup_ends_at' => ['nullable', 'date', 'after_or_equal:popup_starts_at'],
            'popup_bump_version' => ['nullable', 'boolean'],

            'full_maintenance_enabled' => ['nullable', 'boolean'],
            'full_maintenance_title' => ['required', 'string', 'max:120'],
            'full_maintenance_message' => ['nullable', 'string', 'max:2000'],
            'full_maintenance_image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048'],
            'remove_full_maintenance_image' => ['nullable', 'boolean'],
        ], [
            'checkout_disabled_message.required' => 'Pesan saat checkout dinonaktifkan wajib diisi.',
            'popup_ends_at.after_or_equal' => 'Waktu berakhir popup harus sama dengan atau setelah waktu mulai.',
            'full_maintenance_title.required' => 'Judul halaman Full Maintenance wajib diisi.',
            'full_maintenance_image.image' => 'Ilustrasi Full Maintenance harus berupa file gambar yang valid.',
            'full_maintenance_image.mimes' => 'Format ilustrasi harus JPG, PNG, atau WebP.',
            'full_maintenance_image.mimetypes' => 'Tipe file ilustrasi tidak didukung. Gunakan JPG, PNG, atau WebP.',
            'full_maintenance_image.max' => 'Ukuran ilustrasi maksimal 2 MB.',
        ]);

        $setting = SiteMaintenanceSetting::current();

        $mediaDisk = (string) config('media.disk', 'public');
        $imagePath = $setting->full_maintenance_image_path;
        $oldImagePath = $setting->full_maintenance_image_path;
        $imageChanged = false;

        if ($request->hasFile('full_maintenance_image')) {
            $uploaded = $request->file('full_maintenance_image');
            $imageInfo = @getimagesize((string) $uploaded->getRealPath());
            if ($imageInfo === false || ! in_array($imageInfo[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true)) {
                return back()
                    ->withInput()
                    ->withErrors(['full_maintenance_image' => 'File gambar tidak valid atau rusak. Gunakan gambar JPG, PNG, atau WebP.']);
            }

            $stored = app(ImageUploadService::class)->store($uploaded, 'maintenance/illustrations', null, null, $mediaDisk);
            $imagePath = $stored['path'];
            $imageChanged = true;
        } elseif ($request->boolean('remove_full_maintenance_image') && filled($imagePath)) {
            $imagePath = null;
            $imageChanged = true;
        }

        $checkoutEnabled = $request->boolean('checkout_enabled');
        $popupEnabled = $request->boolean('popup_enabled');
        $fullMaintenanceEnabled = $request->boolean('full_maintenance_enabled');

        $newTitle = isset($data['popup_title']) ? trim((string) $data['popup_title']) : null;
        $newMessage = isset($data['popup_message']) ? trim((string) $data['popup_message']) : null;

        if ($popupEnabled && ($newTitle === null || $newTitle === '') && ($newMessage === null || $newMessage === '')) {
            return back()
                ->withInput()
                ->withErrors(['popup_title' => 'Isi judul atau pesan pengumuman sebelum mengaktifkan Maintenance Popup.']);
        }

        // Bump versi otomatis bila konten pengumuman berubah atau admin meminta tampilkan ulang
        $contentChanged = $newTitle !== $setting->popup_title || $newMessage !== $setting->popup_message;
        $popupVersion = ($contentChanged || $request->boolean('popup_bump_version'))
            ? 'v-' . now()->format('YmdHis') . '-' . Str::lower(Str::random(4))
            : ($setting->popup_version ?: 'v1');

        $changes = [];
        if ((bool) $setting->checkout_enabled !== $checkoutEnabled) {
            $changes[] = 'Checkout: ' . ($checkoutEnabled ? 'ON' : 'OFF');
        }
        if ((bool) $setting->popup_enabled !== $popupEnabled) {
            $changes[] = 'Popup: ' . ($popupEnabled ? 'ON' : 'OFF');
        }
        if ((bool) $setting->full_maintenance_enabled !== $fullMaintenanceEnabled) {
            $changes[] = 'Full Maintenance: ' . ($fullMaintenanceEnabled ? 'ON' : 'OFF');
        }

        if ($imageChanged) {
            $changes[] = $imagePath !== null ? 'Ilustrasi Full Maintenance: Diperbarui' : 'Ilustrasi Full Maintenance: Kembali ke bawaan';
        }

        $setting->forceFill([
            'checkout_enabled' => $checkoutEnabled,
            'checkout_disabled_message' => trim((string) $data['checkout_disabled_message']),
            'popup_enabled' => $popupEnabled,
            'popup_title' => $newTitle !== '' ? $newTitle : null,
            'popup_message' => $newMessage !== '' ? $newMessage : null,
            'popup_version' => $popupVersion,
            'popup_starts_at' => $data['popup_starts_at'] ?? null,
            'popup_ends_at' => $data['popup_ends_at'] ?? null,
            'full_maintenance_enabled' => $fullMaintenanceEnabled,
            'full_maintenance_title' => trim((string) $data['full_maintenance_title']),
            'full_maintenance_message' => isset($data['full_maintenance_message']) && trim((string) $data['full_maintenance_message']) !== ''
                ? trim((string) $data['full_maintenance_message'])
                : null,
            'full_maintenance_image_path' => $imagePath,
            'updated_by' => auth()->id(),
        ])->save();

        if ($imageChanged && filled($oldImagePath) && $oldImagePath !== $imagePath) {
            try {
                Storage::disk($mediaDisk)->delete($oldImagePath);
            } catch (\Throwable) {
                // Jangan menggagalkan penyimpanan jika file lama sudah tidak ada.
            }
        }

        $summary = $changes !== [] ? implode(', ', $changes) : 'Memperbarui konfigurasi maintenance website';
        LogHelper::storeLog('Update Maintenance Settings', $summary . '.');

        return redirect()->route('maintenance-settings.edit')
            ->with('status', 'Pengaturan Website & Maintenance berhasil disimpan.');
    }
}
