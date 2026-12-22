<?php

namespace App\Http\Controllers;

use App\Helpers\LogHelper;
use App\Models\PaymentSetting;
use App\Rules\SafeRasterImage;
use App\Services\Duitku\DuitkuClient;
use App\Services\ImageUploadService;
use Illuminate\Support\Facades\Cache;
use Throwable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Satu halaman edit (bukan CRUD banyak baris) untuk biaya layanan tiap
 * grup kanal pembayaran — lihat App\Models\PaymentSetting untuk kenapa
 * VA & cstore (Alfamart/Indomaret) berbagi satu pasang kolom.
 */
class PaymentSettingController extends Controller
{
    public function __construct(private readonly ImageUploadService $images) {}

    /** Kolom nominal di form ditampilkan dengan pemisah ribuan gaya Indonesia
     *  ("200.000", "0,7"). JS sudah mengembalikannya ke angka mentah sebelum
     *  submit; ini jaring pengaman untuk submit tanpa JS — tanpa ini form yang
     *  tampil benar justru ditolak validasi integer/numeric. */
    private function normalizeNumericInput(Request $request): void
    {
        $amounts = [
            'va_cstore_min_amount', 'va_cstore_fee', 'alfamart_fee', 'indomaret_fee', 'alfamidi_fee',
            'bca_fee', 'bni_fee', 'bri_fee', 'mandiri_fee', 'permata_fee', 'cimb_fee', 'maybank_fee',
            'muamalat_fee', 'bsi_fee', 'ocbc_fee', 'danamon_fee', 'otherbank_fee',
            'artha_graha_fee', 'sampoerna_fee', 'bnc_fee', 'atm_bersama_fee', 'linkaja_fee_flat',
            'qris_fee_flat', 'qris_min_amount', 'ewallet_min_amount', 'qris_manual_min_amount',
        ];

        $decimals = [
            'qris_fee_percent', 'ewallet_fee_value', 'ovo_fee_value', 'dana_fee_value',
            'shopeepay_fee_value', 'linkaja_fee_value', 'qris_manual_fee_value',
        ];

        $clean = [];

        foreach ($amounts as $field) {
            if ($request->filled($field)) {
                $clean[$field] = preg_replace('/\D/', '', (string) $request->input($field));
            }
        }

        foreach ($decimals as $field) {
            if (!$request->filled($field)) {
                continue;
            }

            $value = trim((string) $request->input($field));

            // Koma = pemisah desimal gaya Indonesia, titik = pemisah ribuan.
            // Tanpa koma, titik hanya dianggap ribuan bila polanya memang
            // berkelompok tiga ("2.000") — "0.7" yang diketik gaya Inggris
            // tetap dibaca sebagai desimal, bukan jadi 7.
            if (str_contains($value, ',')) {
                $value = str_replace(',', '.', str_replace('.', '', $value));
            } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $value)) {
                $value = str_replace('.', '', $value);
            }

            $clean[$field] = $value;
        }

        $request->merge($clean);
    }

    public function edit(Request $request, DuitkuClient $duitku): View
    {
        // Kode channel Duitku yang dipakai storefront (config/payment_channels.php),
        // untuk menandai channel Duitku yang aktif tapi belum dipetakan.
        $mapped = collect(config('payment_channels.groups'))
            ->flatMap(fn(array $group) => collect($group['methods'])->pluck('duitku'))
            ->flatten()
            ->filter()
            ->map(fn($code) => strtoupper((string) $code))
            ->values()
            ->all();

        $channels = null;
        if ($duitku->isConfigured()) {
            $cacheKey = 'duitku.admin_payment_methods.v1:' . md5($duitku->merchantCode() . '|' . $duitku->baseUrl());
            if ($request->boolean('refresh_channels')) {
                Cache::forget($cacheKey);
            }

            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                $channels = $cached;
            } else {
                try {
                    $channels = $duitku->getPaymentMethods(10000);
                    Cache::put($cacheKey, $channels, now()->addMinutes((int) config('duitku.channel_cache_minutes', 60)));
                } catch (Throwable) {
                    $channels = null;
                }
            }
        }

        return view('payment-settings.edit', [
            'setting' => PaymentSetting::current(),
            'duitku'  => [
                'configured'        => $duitku->isConfigured(),
                'is_production'     => $duitku->isProduction(),
                'merchant_code'     => $duitku->merchantCode(),
                'signature_version' => $duitku->signatureVersion(),
                'channels'          => $channels,
                'mapped'            => $mapped,
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->normalizeNumericInput($request);

        $data = $request->validate([
            'va_cstore_min_amount' => 'required|integer|min:0|max:100000000',
            // Tidak lagi punya input di form (2026-09-30) — semua bank VA
            // aktif sudah dipetakan ke kolom fee sendiri, jadi kolom ini
            // sudah tidak pernah dipakai untuk bank manapun yang benar-benar
            // tersedia (lihat PaymentSetting::feeRuleFor()). 'sometimes'
            // (bukan 'required' lagi) supaya form tetap valid tanpa
            // mengirimnya, dan TIDAK ditimpa (fill() tidak menyentuh key yang
            // tidak ada di $data) -- nilai lama di DB tetap utuh.
            'va_cstore_fee'        => 'sometimes|integer|min:0|max:1000000',
            'va_cstore_active'     => 'sometimes|boolean',
            'alfamart_fee'         => 'required|integer|min:0|max:1000000',
            'indomaret_fee'        => 'required|integer|min:0|max:1000000',
            'alfamidi_fee'         => 'required|integer|min:0|max:1000000',

            // Fee per bank VA (audit 2026-09-30: Tripay membebankan fee
            // merchant berbeda per bank, va_cstore_fee tunggal tidak lagi
            // representatif — lihat App\Models\PaymentSetting::feeRuleFor).
            'bca_fee'      => 'required|integer|min:0|max:1000000',
            'bni_fee'      => 'required|integer|min:0|max:1000000',
            'bri_fee'      => 'required|integer|min:0|max:1000000',
            'mandiri_fee'  => 'required|integer|min:0|max:1000000',
            'permata_fee'  => 'required|integer|min:0|max:1000000',
            'cimb_fee'        => 'required|integer|min:0|max:1000000',
            'maybank_fee'     => 'required|integer|min:0|max:1000000',
            'muamalat_fee'    => 'required|integer|min:0|max:1000000',
            'bsi_fee'         => 'required|integer|min:0|max:1000000',
            'ocbc_fee'        => 'required|integer|min:0|max:1000000',
            'danamon_fee'     => 'required|integer|min:0|max:1000000',
            'otherbank_fee'   => 'required|integer|min:0|max:1000000',
            'artha_graha_fee' => 'required|integer|min:0|max:1000000',
            'sampoerna_fee'   => 'required|integer|min:0|max:1000000',
            'bnc_fee'         => 'required|integer|min:0|max:1000000',
            'atm_bersama_fee' => 'required|integer|min:0|max:1000000',

            // Tampil/sembunyi PER CHANNEL (beda dari va_cstore_active yang
            // levelnya grup) — lihat PaymentSetting::channelEnabled().
            'alfamart_enabled'    => 'sometimes|boolean',
            'indomaret_enabled'   => 'sometimes|boolean',
            'alfamidi_enabled'    => 'sometimes|boolean',
            'bca_enabled'         => 'sometimes|boolean',
            'bni_enabled'         => 'sometimes|boolean',
            'bri_enabled'         => 'sometimes|boolean',
            'mandiri_enabled'     => 'sometimes|boolean',
            'permata_enabled'     => 'sometimes|boolean',
            'cimb_enabled'        => 'sometimes|boolean',
            'maybank_enabled'     => 'sometimes|boolean',
            'muamalat_enabled'    => 'sometimes|boolean',
            'bsi_enabled'         => 'sometimes|boolean',
            'ocbc_enabled'        => 'sometimes|boolean',
            'danamon_enabled'     => 'sometimes|boolean',
            'otherbank_enabled'   => 'sometimes|boolean',
            'artha_graha_enabled' => 'sometimes|boolean',
            'sampoerna_enabled'   => 'sometimes|boolean',
            'bnc_enabled'         => 'sometimes|boolean',
            'atm_bersama_enabled' => 'sometimes|boolean',

            'qris_fee_flat'    => 'required|integer|min:0|max:1000000',
            'qris_fee_percent' => 'required|numeric|min:0|max:50',
            'qris_min_amount' => 'required|integer|min:0|max:100000000',
            'qris_active'     => 'sometimes|boolean',

            // Fallback tidak lagi punya input di form (hanya dipakai bila ada
            // channel e-wallet baru yang belum dipetakan). 'sometimes' supaya
            // submit tanpa field ini valid dan nilai lama di DB tidak tertimpa.
            'ewallet_fee_type'   => ['sometimes', Rule::in(['flat', 'percent'])],
            'ewallet_fee_value'  => 'sometimes|numeric|min:0|max:100000',
            'ewallet_min_amount' => 'required|integer|min:0|max:100000000',
            'ewallet_active'     => 'sometimes|boolean',

            // Fee per channel e-wallet (audit 2026-09-30, sama alasannya
            // dengan VA di atas — OVO/DANA/ShopeePay tidak lagi satu tarif).
            'ovo_fee_type'         => ['required', Rule::in(['flat', 'percent'])],
            'ovo_fee_value'        => 'required|numeric|min:0|max:100000',
            'ovo_enabled'          => 'sometimes|boolean',
            'dana_fee_type'        => ['required', Rule::in(['flat', 'percent'])],
            'dana_fee_value'       => 'required|numeric|min:0|max:100000',
            'dana_enabled'         => 'sometimes|boolean',
            'shopeepay_fee_type'   => ['required', Rule::in(['flat', 'percent'])],
            'shopeepay_fee_value'  => 'required|numeric|min:0|max:100000',
            'shopeepay_enabled'    => 'sometimes|boolean',
            'linkaja_fee_type'     => ['required', Rule::in(['flat', 'percent'])],
            'linkaja_fee_value'    => 'required|numeric|min:0|max:100000',
            'linkaja_fee_flat'     => 'sometimes|integer|min:0|max:1000000',
            'linkaja_enabled'      => 'sometimes|boolean',

            'qris_manual_fee_type'      => ['sometimes', Rule::in(['flat', 'percent'])],
            'qris_manual_fee_value'     => 'sometimes|numeric|min:0|max:100000',
            'qris_manual_min_amount'    => 'sometimes|integer|min:0|max:100000000',
            'qris_manual_active'        => 'sometimes|boolean',
            'qris_manual_merchant_name' => 'sometimes|nullable|string|max:120',
            'qris_manual_nmid'          => 'sometimes|nullable|string|max:40',
            'qris_manual_note'          => 'sometimes|nullable|string|max:190',
            'qris_manual_image'         => [
                'sometimes',
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:4096',
                new SafeRasterImage('Berkas QRIS harus berupa gambar (JPG/PNG/WebP).'),
            ],
            'qris_manual_image_remove'  => 'sometimes|boolean',
        ], [
            '*.required' => 'Kolom ini wajib diisi.',
            '*_fee_value.max' => 'Nilai biaya terlalu besar — periksa kembali apakah ini flat (Rp) atau persentase (%).',
            'qris_fee_percent.max' => 'Biaya persentase di atas 50% sepertinya keliru. Periksa kembali nilainya.',
            'qris_manual_image.image' => 'Berkas QRIS harus berupa gambar (JPG/PNG/WebP).',
            'qris_manual_image.mimes' => 'Berkas QRIS harus berupa gambar (JPG/PNG/WebP).',
            'qris_manual_image.max'   => 'Ukuran gambar QRIS maksimal 4 MB.',
        ]);

        // Persentase di atas 50% hampir pasti salah input (tertukar dengan
        // nominal rupiah) — ditolak di sini alih-alih diam-diam disimpan dan
        // membebani pelanggan secara keliru.
        foreach (['ewallet', 'ovo', 'dana', 'shopeepay', 'linkaja', 'qris_manual'] as $group) {
            if (($data["{$group}_fee_type"] ?? null) === 'percent' && ($data["{$group}_fee_value"] ?? 0) > 50) {
                return back()->withInput()->withErrors([
                    "{$group}_fee_value" => 'Biaya persentase di atas 50% sepertinya keliru. Periksa kembali nilainya.',
                ]);
            }
        }

        // Checkbox yang di-uncheck tidak dikirim browser sama sekali —
        // tanpa ini, matikan satu toggle lalu simpan akan diam-diam
        // menyalakannya lagi karena kolomnya tidak ikut ter-fill dari $data.
        $channelToggles = [
            'alfamart_enabled', 'indomaret_enabled', 'alfamidi_enabled',
            'bca_enabled', 'bni_enabled', 'bri_enabled', 'mandiri_enabled', 'permata_enabled',
            'cimb_enabled', 'maybank_enabled', 'muamalat_enabled', 'bsi_enabled', 'ocbc_enabled',
            'danamon_enabled', 'otherbank_enabled', 'artha_graha_enabled', 'sampoerna_enabled',
            'bnc_enabled', 'atm_bersama_enabled',
            'ovo_enabled', 'dana_enabled', 'shopeepay_enabled', 'linkaja_enabled',
        ];

        foreach ([...['va_cstore_active', 'qris_active', 'ewallet_active'], ...$channelToggles] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }

        // QRIS Manual kini dikelola di halaman Transfer Manual; hanya disentuh
        // di sini bila request memang menyertakan field qris_manual_*.
        $hasQrisManualPayload = $request->hasAny([
            'qris_manual_active',
            'qris_manual_fee_type',
            'qris_manual_fee_value',
            'qris_manual_min_amount',
            'qris_manual_merchant_name',
            'qris_manual_nmid',
            'qris_manual_note',
            'qris_manual_image',
            'qris_manual_image_remove',
        ]);

        if ($hasQrisManualPayload) {
            $data['qris_manual_active'] = $request->boolean('qris_manual_active');
        }

        $setting = PaymentSetting::current();

        // Berkas QR ditangani terpisah dari $data: kolomnya menyimpan PATH,
        // sementara input form berisi berkas unggahan.
        $previousQris = $setting->qris_manual_image_path;
        unset($data['qris_manual_image'], $data['qris_manual_image_remove']);

        $newQrisPath = null;

        if ($hasQrisManualPayload) {
            if ($request->hasFile('qris_manual_image')) {
                $newQrisPath = $this->images->store(
                    $request->file('qris_manual_image'),
                    'qris-manual'
                )['path'];
                $data['qris_manual_image_path'] = $newQrisPath;
            } elseif ($request->boolean('qris_manual_image_remove')) {
                $data['qris_manual_image_path'] = null;
                $data['qris_manual_active']     = false;
            }

            // Menyalakan kanal tanpa QR terpasang hanya akan membuat pelanggan
            // mendarat di halaman pembayaran yang kosong — ditolak di sini, bukan
            // dibiarkan lolos lalu diam-diam disembunyikan katalog storefront.
            if (($data['qris_manual_active'] ?? false) && !array_key_exists('qris_manual_image_path', $data) && $previousQris === null) {
                return back()->withInput()->withErrors([
                    'qris_manual_image' => 'Unggah gambar QRIS terlebih dahulu sebelum menampilkannya di frontend.',
                ]);
            }
        }

        $setting->fill($data + ['updated_by' => auth()->id()]);

        try {
            $setting->save();
        } catch (\Throwable $e) {
            if ($newQrisPath !== null) {
                $this->images->delete($newQrisPath);
            }

            throw $e;
        }

        // Berkas lama baru dihapus setelah baris tersimpan: gagal simpan di
        // atas tidak boleh menyisakan pengaturan yang menunjuk berkas hilang.
        if (array_key_exists('qris_manual_image_path', $data)
            && $previousQris
            && $previousQris !== $setting->qris_manual_image_path) {
            $this->images->delete($previousQris);
        }

        LogHelper::storeLog('Update Payment Settings', 'Mengubah pengaturan pembayaran.');

        return back()->with('status', 'Pengaturan pembayaran berhasil disimpan.');
    }

    /**
     * Simpan konfigurasi QRIS Manual dari halaman Transfer Manual.
     */
    public function updateQrisManual(Request $request): RedirectResponse
    {
        $this->normalizeNumericInput($request);

        $data = $request->validate([
            'qris_manual_fee_type'      => ['required', Rule::in(['flat', 'percent'])],
            'qris_manual_fee_value'     => 'required|numeric|min:0|max:100000',
            'qris_manual_min_amount'    => 'required|integer|min:0|max:100000000',
            'qris_manual_active'        => 'sometimes|boolean',
            'qris_manual_merchant_name' => 'nullable|string|max:120',
            'qris_manual_nmid'          => 'nullable|string|max:40',
            'qris_manual_note'          => 'nullable|string|max:190',
            'qris_manual_image'         => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:4096',
                new SafeRasterImage('Berkas QRIS harus berupa gambar (JPG/PNG/WebP).'),
            ],
            'qris_manual_image_remove'  => 'sometimes|boolean',
        ], [
            '*.required' => 'Kolom ini wajib diisi.',
            'qris_manual_fee_value.max' => 'Nilai biaya terlalu besar — periksa kembali apakah ini flat (Rp) atau persentase (%).',
            'qris_manual_image.image' => 'Berkas QRIS harus berupa gambar (JPG/PNG/WebP).',
            'qris_manual_image.mimes' => 'Berkas QRIS harus berupa gambar (JPG/PNG/WebP).',
            'qris_manual_image.max'   => 'Ukuran gambar QRIS maksimal 4 MB.',
        ]);

        if (($data['qris_manual_fee_type'] ?? null) === 'percent' && ($data['qris_manual_fee_value'] ?? 0) > 50) {
            return back()->withInput()->withErrors([
                'qris_manual_fee_value' => 'Biaya persentase di atas 50% sepertinya keliru. Periksa kembali nilainya.',
            ]);
        }

        $data['qris_manual_active'] = $request->boolean('qris_manual_active');

        $setting = PaymentSetting::current();
        $previousQris = $setting->qris_manual_image_path;
        unset($data['qris_manual_image'], $data['qris_manual_image_remove']);

        $newQrisPath = null;

        if ($request->hasFile('qris_manual_image')) {
            $newQrisPath = $this->images->store(
                $request->file('qris_manual_image'),
                'qris-manual'
            )['path'];
            $data['qris_manual_image_path'] = $newQrisPath;
        } elseif ($request->boolean('qris_manual_image_remove')) {
            $data['qris_manual_image_path'] = null;
            $data['qris_manual_active']     = false;
        }

        if ($data['qris_manual_active'] && !array_key_exists('qris_manual_image_path', $data) && $previousQris === null) {
            return back()->withInput()->withErrors([
                'qris_manual_image' => 'Unggah gambar QRIS terlebih dahulu sebelum menampilkannya di frontend.',
            ]);
        }

        $setting->fill($data + ['updated_by' => auth()->id()]);

        try {
            $setting->save();
        } catch (\Throwable $e) {
            if ($newQrisPath !== null) {
                $this->images->delete($newQrisPath);
            }

            throw $e;
        }

        if (array_key_exists('qris_manual_image_path', $data)
            && $previousQris
            && $previousQris !== $setting->qris_manual_image_path) {
            $this->images->delete($previousQris);
        }

        LogHelper::storeLog('Update QRIS Manual Settings', 'Mengubah pengaturan QRIS Manual pada halaman Transfer Manual.');

        return back()->with('status', 'Pengaturan QRIS Manual berhasil disimpan.');
    }
}
