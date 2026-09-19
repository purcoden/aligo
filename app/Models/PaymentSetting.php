<?php

namespace App\Models;

use App\Support\Media;
use Illuminate\Database\Eloquent\Model;

/**
 * Baris tunggal pengaturan biaya layanan pembayaran, diedit dari satu
 * halaman admin (App\Http\Controllers\PaymentSettingController) — bukan
 * CRUD banyak baris seperti Banner/ManualTransferAccount.
 *
 * current() TIDAK melempar bila baris belum pernah disimpan: instalasi
 * baru (migration baru jalan, admin belum sempat buka halaman
 * pengaturan) tetap harus bisa checkout dengan nilai default yang masuk
 * akal, bukan error 500 di storefront publik.
 */
class PaymentSetting extends Model
{
    protected $table = 'payment_settings';

    protected $fillable = [
        'va_cstore_min_amount',
        'va_cstore_fee',
        'va_cstore_active',
        'qris_fee_type',
        'qris_fee_value',
        'qris_min_amount',
        'qris_active',
        'ewallet_fee_type',
        'ewallet_fee_value',
        'ewallet_min_amount',
        'ewallet_active',
        'cc_fee_type',
        'cc_fee_value',
        'cc_min_amount',
        'cc_active',
        'qris_manual_fee_type',
        'qris_manual_fee_value',
        'qris_manual_min_amount',
        'qris_manual_active',
        'qris_manual_image_path',
        'qris_manual_merchant_name',
        'qris_manual_nmid',
        'qris_manual_note',
        'updated_by',
    ];

    protected $casts = [
        'va_cstore_min_amount' => 'integer',
        'va_cstore_fee'        => 'integer',
        'va_cstore_active'     => 'boolean',
        'qris_fee_value'       => 'float',
        'qris_min_amount'      => 'integer',
        'qris_active'          => 'boolean',
        'ewallet_fee_value'    => 'float',
        'ewallet_min_amount'   => 'integer',
        'ewallet_active'       => 'boolean',
        'cc_fee_value'         => 'float',
        'cc_min_amount'        => 'integer',
        'cc_active'            => 'boolean',
        'qris_manual_fee_value'  => 'float',
        'qris_manual_min_amount' => 'integer',
        'qris_manual_active'     => 'boolean',
    ];

    private const DEFAULTS = [
        'va_cstore_min_amount' => 200000,
        'va_cstore_fee'        => 2000,
        'va_cstore_active'     => true,
        'qris_fee_type'        => 'percent',
        'qris_fee_value'       => 0.7,
        'qris_min_amount'      => 0,
        'qris_active'          => true,
        'ewallet_fee_type'     => 'percent',
        'ewallet_fee_value'    => 2,
        'ewallet_min_amount'   => 0,
        'ewallet_active'       => true,
        'cc_fee_type'          => 'percent',
        'cc_fee_value'         => 3,
        'cc_min_amount'        => 0,
        'cc_active'            => true,
        'qris_manual_fee_type'   => 'flat',
        'qris_manual_fee_value'  => 0,
        'qris_manual_min_amount' => 0,
        'qris_manual_active'     => false,
    ];

    /** Baris pertama (satu-satunya yang seharusnya ada), atau instance
     *  default TAK TERSIMPAN bila belum pernah diisi admin. */
    public static function current(): self
    {
        return static::query()->first() ?? new self(self::DEFAULTS);
    }

    /**
     * Hitung biaya layanan untuk grup kanal pada jumlah tertentu.
     * Pembulatan KE ATAS (ceil) untuk fee persentase — merchant tidak
     * boleh menombok selisih pembulatan biaya yang dipotong gateway.
     */
    public function feeFor(string $settingsKey, int $amount): int
    {
        return match ($settingsKey) {
            'va_cstore' => (int) $this->va_cstore_fee,
            'qris'      => $this->qris_fee_type === 'percent'
                ? (int) ceil($amount * ((float) $this->qris_fee_value / 100))
                : (int) $this->qris_fee_value,
            'ewallet' => $this->ewallet_fee_type === 'percent'
                ? (int) ceil($amount * ((float) $this->ewallet_fee_value / 100))
                : (int) $this->ewallet_fee_value,
            'credit_card' => $this->cc_fee_type === 'percent'
                ? (int) ceil($amount * ((float) $this->cc_fee_value / 100))
                : (int) $this->cc_fee_value,
            'qris_manual' => $this->qris_manual_fee_type === 'percent'
                ? (int) ceil($amount * ((float) $this->qris_manual_fee_value / 100))
                : (int) $this->qris_manual_fee_value,
            default => 0,
        };
    }

    /** Status aktif/nonaktif satu grup kanal. Grup tanpa settings_key
     *  (mis. Transfer Manual) tidak melewati sini — lihat
     *  PaymentChannelCatalog untuk aturan ketersediaannya sendiri. */
    public function isActive(string $settingsKey): bool
    {
        return (bool) match ($settingsKey) {
            'va_cstore'   => $this->va_cstore_active,
            'qris'        => $this->qris_active,
            'ewallet'     => $this->ewallet_active,
            'credit_card' => $this->cc_active,
            // Kanal ini butuh berkas QR-nya sendiri, bukan cuma flag: aktif
            // tanpa QR terunggah berarti pelanggan mendarat di halaman
            // pembayaran tanpa apa pun untuk dipindai.
            'qris_manual' => $this->qris_manual_active && $this->hasQrisManualImage(),
            default       => true,
        };
    }

    public function minAmountFor(string $settingsKey): int
    {
        return match ($settingsKey) {
            'va_cstore' => (int) $this->va_cstore_min_amount,
            'qris'      => (int) $this->qris_min_amount,
            'ewallet'   => (int) $this->ewallet_min_amount,
            'credit_card' => (int) $this->cc_min_amount,
            'qris_manual' => (int) $this->qris_manual_min_amount,
            default     => 0,
        };
    }

    public function hasQrisManualImage(): bool
    {
        return filled($this->qris_manual_image_path);
    }

    /** URL QR statis merchant. Disimpan di disk publik (r2_public) — ini
     *  memang kode yang justru harus bisa diakses siapa pun yang membuka
     *  halaman pembayaran, beda dari bukti transfer yang privat. */
    public function getQrisManualImageUrlAttribute(): ?string
    {
        return Media::publicUrl($this->qris_manual_image_path);
    }
}
