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
        'alfamart_fee',
        'indomaret_fee',
        'qris_fee_flat',
        'qris_fee_percent',
        'qris_min_amount',
        'qris_active',
        'ewallet_fee_type',
        'ewallet_fee_value',
        'ewallet_min_amount',
        'ewallet_active',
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
        'alfamart_fee'         => 'integer',
        'indomaret_fee'        => 'integer',
        'qris_fee_flat'        => 'integer',
        'qris_fee_percent'     => 'float',
        'qris_min_amount'      => 'integer',
        'qris_active'          => 'boolean',
        'ewallet_fee_value'    => 'float',
        'ewallet_min_amount'   => 'integer',
        'ewallet_active'       => 'boolean',
        'qris_manual_fee_value'  => 'float',
        'qris_manual_min_amount' => 'integer',
        'qris_manual_active'     => 'boolean',
    ];

    private const DEFAULTS = [
        'va_cstore_min_amount' => 200000,
        'va_cstore_fee'        => 2000,
        'va_cstore_active'     => true,
        'alfamart_fee'         => 6000,
        'indomaret_fee'        => 3500,
        'qris_fee_flat'        => 750,
        'qris_fee_percent'     => 0.7,
        'qris_min_amount'      => 0,
        'qris_active'          => true,
        'ewallet_fee_type'     => 'percent',
        'ewallet_fee_value'    => 2,
        'ewallet_min_amount'   => 0,
        'ewallet_active'       => true,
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
     * Aturan biaya (flat Rp + persen) untuk grup kanal, opsional per metode.
     * Alfamart & Indomaret punya biaya flat sendiri walau minimal
     * transaksi & toggle-nya ikut grup VA & Gerai Retail.
     *
     * @return array{flat: int, percent: float}
     */
    public function feeRuleFor(string $settingsKey, ?string $methodCode = null): array
    {
        $typed = fn(?string $type, $value) => $type === 'percent'
            ? ['flat' => 0, 'percent' => (float) $value]
            : ['flat' => (int) $value, 'percent' => 0.0];

        return match ($settingsKey) {
            'va_cstore' => ['flat' => (int) match ($methodCode) {
                'alfamart'  => $this->alfamart_fee,
                'indomaret' => $this->indomaret_fee,
                default     => $this->va_cstore_fee,
            }, 'percent' => 0.0],
            'qris'        => ['flat' => (int) $this->qris_fee_flat, 'percent' => (float) $this->qris_fee_percent],
            'ewallet'     => $typed($this->ewallet_fee_type, $this->ewallet_fee_value),
            'qris_manual' => $typed($this->qris_manual_fee_type, $this->qris_manual_fee_value),
            default       => ['flat' => 0, 'percent' => 0.0],
        };
    }

    /**
     * Hitung biaya layanan. Pembulatan KE ATAS (ceil) untuk bagian persen —
     * merchant tidak boleh menombok selisih pembulatan biaya gateway.
     */
    public function feeFor(string $settingsKey, int $amount, ?string $methodCode = null): int
    {
        $rule = $this->feeRuleFor($settingsKey, $methodCode);

        return $rule['flat'] + (int) ceil($amount * ($rule['percent'] / 100));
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
