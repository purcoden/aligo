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
        'alfamidi_fee',
        'bca_fee',
        'bni_fee',
        'bri_fee',
        'mandiri_fee',
        'permata_fee',
        'cimb_fee',
        'maybank_fee',
        'muamalat_fee',
        'bsi_fee',
        'ocbc_fee',
        'danamon_fee',
        'otherbank_fee',
        'artha_graha_fee',
        'sampoerna_fee',
        'bnc_fee',
        'atm_bersama_fee',
        // Toggle tampil/sembunyi PER CHANNEL (beda dari *_active yang
        // levelnya grup) — lihat channelEnabled().
        'alfamart_enabled',
        'indomaret_enabled',
        'alfamidi_enabled',
        'bca_enabled',
        'bni_enabled',
        'bri_enabled',
        'mandiri_enabled',
        'permata_enabled',
        'cimb_enabled',
        'maybank_enabled',
        'muamalat_enabled',
        'bsi_enabled',
        'ocbc_enabled',
        'danamon_enabled',
        'otherbank_enabled',
        'artha_graha_enabled',
        'sampoerna_enabled',
        'bnc_enabled',
        'atm_bersama_enabled',
        'qris_fee_flat',
        'qris_fee_percent',
        'qris_min_amount',
        'qris_active',
        'ewallet_fee_type',
        'ewallet_fee_value',
        'ewallet_min_amount',
        'ewallet_active',
        'ovo_fee_type',
        'ovo_fee_value',
        'ovo_enabled',
        'dana_fee_type',
        'dana_fee_value',
        'dana_enabled',
        'shopeepay_fee_type',
        'shopeepay_fee_value',
        'shopeepay_enabled',
        'linkaja_fee_type',
        'linkaja_fee_value',
        'linkaja_fee_flat',
        'linkaja_enabled',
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
        'alfamidi_fee'         => 'integer',
        'bca_fee'              => 'integer',
        'bni_fee'              => 'integer',
        'bri_fee'              => 'integer',
        'mandiri_fee'          => 'integer',
        'permata_fee'          => 'integer',
        'cimb_fee'             => 'integer',
        'maybank_fee'          => 'integer',
        'muamalat_fee'         => 'integer',
        'bsi_fee'              => 'integer',
        'ocbc_fee'             => 'integer',
        'danamon_fee'          => 'integer',
        'otherbank_fee'        => 'integer',
        'artha_graha_fee'      => 'integer',
        'sampoerna_fee'        => 'integer',
        'bnc_fee'              => 'integer',
        'atm_bersama_fee'      => 'integer',
        'alfamart_enabled'  => 'boolean',
        'indomaret_enabled' => 'boolean',
        'alfamidi_enabled'  => 'boolean',
        'bca_enabled'       => 'boolean',
        'bni_enabled'       => 'boolean',
        'bri_enabled'       => 'boolean',
        'mandiri_enabled'   => 'boolean',
        'permata_enabled'   => 'boolean',
        'cimb_enabled'      => 'boolean',
        'maybank_enabled'   => 'boolean',
        'muamalat_enabled'  => 'boolean',
        'bsi_enabled'       => 'boolean',
        'ocbc_enabled'      => 'boolean',
        'danamon_enabled'   => 'boolean',
        'otherbank_enabled'   => 'boolean',
        'artha_graha_enabled' => 'boolean',
        'sampoerna_enabled'   => 'boolean',
        'bnc_enabled'         => 'boolean',
        'atm_bersama_enabled' => 'boolean',
        'qris_fee_flat'        => 'integer',
        'qris_fee_percent'     => 'float',
        'qris_min_amount'      => 'integer',
        'qris_active'          => 'boolean',
        'ewallet_fee_value'    => 'float',
        'ewallet_min_amount'   => 'integer',
        'ewallet_active'       => 'boolean',
        'ovo_fee_value'        => 'float',
        'ovo_enabled'          => 'boolean',
        'dana_fee_value'       => 'float',
        'dana_enabled'         => 'boolean',
        'shopeepay_fee_value'  => 'float',
        'shopeepay_enabled'    => 'boolean',
        'linkaja_fee_value'    => 'float',
        'linkaja_fee_flat'     => 'integer',
        'linkaja_enabled'      => 'boolean',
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
        'alfamidi_fee'         => 3500,
        // Belum pernah disimpan admin -> semua bank VA mulai dari angka yang
        // sama (va_cstore_fee lama), persis seperti nilai yang di-backfill
        // migration untuk instalasi yang SUDAH pernah menyimpan baris ini.
        'bca_fee'              => 2000,
        'bni_fee'              => 2000,
        'bri_fee'              => 2000,
        'mandiri_fee'          => 2000,
        'permata_fee'          => 2000,
        'cimb_fee'             => 2000,
        'maybank_fee'          => 3000,
        'muamalat_fee'         => 2000,
        'bsi_fee'              => 2000,
        'ocbc_fee'             => 2000,
        'danamon_fee'          => 2000,
        'otherbank_fee'        => 2000,
        'artha_graha_fee'      => 1500,
        'sampoerna_fee'        => 1500,
        'bnc_fee'              => 3000,
        'atm_bersama_fee'      => 3000,
        // Belum pernah disimpan -> semua channel default TAMPIL (sama dengan
        // perilaku sebelum fitur toggle per-channel ini ada).
        'alfamart_enabled'  => true,
        'indomaret_enabled' => true,
        'alfamidi_enabled'  => true,
        'bca_enabled'       => true,
        'bni_enabled'       => true,
        'bri_enabled'       => true,
        'mandiri_enabled'   => true,
        'permata_enabled'   => true,
        'cimb_enabled'      => true,
        'maybank_enabled'   => true,
        'muamalat_enabled'  => true,
        'bsi_enabled'       => true,
        'ocbc_enabled'      => true,
        'danamon_enabled'   => true,
        'otherbank_enabled'   => true,
        'artha_graha_enabled' => true,
        'sampoerna_enabled'   => true,
        'bnc_enabled'         => true,
        'atm_bersama_enabled' => true,
        'qris_fee_flat'        => 750,
        'qris_fee_percent'     => 0.7,
        'qris_min_amount'      => 0,
        'qris_active'          => true,
        'ewallet_fee_type'     => 'percent',
        'ewallet_fee_value'    => 2,
        'ewallet_min_amount'   => 0,
        'ewallet_active'       => true,
        'ovo_fee_type'         => 'percent',
        'ovo_fee_value'        => 2,
        'ovo_enabled'          => true,
        'dana_fee_type'        => 'percent',
        'dana_fee_value'       => 2,
        'dana_enabled'         => true,
        'shopeepay_fee_type'   => 'percent',
        'shopeepay_fee_value'  => 2,
        'shopeepay_enabled'    => true,
        'linkaja_fee_type'     => 'percent',
        'linkaja_fee_value'    => 1.67,
        'linkaja_fee_flat'     => 1,
        'linkaja_enabled'      => true,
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
     * Setiap bank VA, Alfamart/Indomaret/Alfamidi, dan setiap channel
     * e-wallet (OVO/DANA/ShopeePay) punya kolom biaya sendiri — minimal
     * transaksi & toggle tetap ikut level grup (va_cstore / ewallet), cuma
     * ANGKA biaya yang dipecah per channel (audit 2026-09-30: Tripay sendiri
     * membebankan fee merchant berbeda per bank VA, mis. BCA vs bank lain).
     * va_cstore_fee / ewallet_fee_type+value tetap ada sebagai fallback
     * default untuk method code yang belum dikenal di sini.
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
                'alfamidi'  => $this->alfamidi_fee,
                'bca'       => $this->bca_fee,
                'bni'       => $this->bni_fee,
                'bri'       => $this->bri_fee,
                'mandiri'   => $this->mandiri_fee,
                'permata'   => $this->permata_fee,
                'cimb'        => $this->cimb_fee,
                'maybank'     => $this->maybank_fee,
                'muamalat'    => $this->muamalat_fee,
                'bsi'         => $this->bsi_fee,
                'ocbc'        => $this->ocbc_fee,
                'danamon'     => $this->danamon_fee,
                'otherbank'   => $this->otherbank_fee,
                'artha_graha' => $this->artha_graha_fee,
                'sampoerna'   => $this->sampoerna_fee,
                'bnc'         => $this->bnc_fee,
                'atm_bersama' => $this->atm_bersama_fee,
                default       => $this->va_cstore_fee,
            }, 'percent' => 0.0],
            'qris' => ['flat' => (int) $this->qris_fee_flat, 'percent' => (float) $this->qris_fee_percent],
            'ewallet' => match ($methodCode) {
                'ovo'       => $typed($this->ovo_fee_type, $this->ovo_fee_value),
                'dana'      => $typed($this->dana_fee_type, $this->dana_fee_value),
                'shopeepay' => $typed($this->shopeepay_fee_type, $this->shopeepay_fee_value),
                'linkaja'   => $this->linkaja_fee_type === 'percent'
                    ? ['flat' => (int) ($this->linkaja_fee_flat ?? 0), 'percent' => (float) $this->linkaja_fee_value]
                    : ['flat' => (int) $this->linkaja_fee_value, 'percent' => 0.0],
                default     => $typed($this->ewallet_fee_type, $this->ewallet_fee_value),
            },
            'qris_manual' => $typed($this->qris_manual_fee_type, $this->qris_manual_fee_value),
            default       => ['flat' => 0, 'percent' => 0.0],
        };
    }

    /**
     * Toggle tampil/sembunyi PER CHANNEL — terpisah dari isActive() yang
     * levelnya grup (va_cstore_active, ewallet_active, dst). Dipakai
     * App\Support\PaymentChannelCatalog sebagai gerbang TAMBAHAN (AND, bukan
     * pengganti isActive()): storefront & checkout menolak channel yang
     * salah SATU gerbangnya mati, grup ATAU channel.
     *
     * true untuk $methodCode yang belum dikenal di sini (channel baru yang
     * belum sempat diberi kolom sendiri) — default AMAN adalah tampil, sama
     * seperti perilaku sebelum toggle per-channel ini ada, bukan diam-diam
     * disembunyikan.
     */
    public function channelEnabled(string $settingsKey, ?string $methodCode = null): bool
    {
        if ($methodCode === null) {
            return true;
        }

        return (bool) match ($settingsKey) {
            'va_cstore' => match ($methodCode) {
                'alfamart'  => $this->alfamart_enabled,
                'indomaret' => $this->indomaret_enabled,
                'alfamidi'  => $this->alfamidi_enabled,
                'bca'       => $this->bca_enabled,
                'bni'       => $this->bni_enabled,
                'bri'       => $this->bri_enabled,
                'mandiri'   => $this->mandiri_enabled,
                'permata'   => $this->permata_enabled,
                'cimb'        => $this->cimb_enabled,
                'maybank'     => $this->maybank_enabled,
                'muamalat'    => $this->muamalat_enabled,
                'bsi'         => $this->bsi_enabled,
                'ocbc'        => $this->ocbc_enabled,
                'danamon'     => $this->danamon_enabled,
                'otherbank'   => $this->otherbank_enabled,
                'artha_graha' => $this->artha_graha_enabled,
                'sampoerna'   => $this->sampoerna_enabled,
                'bnc'         => $this->bnc_enabled,
                'atm_bersama' => $this->atm_bersama_enabled,
                default       => true,
            },
            'ewallet' => match ($methodCode) {
                'ovo'       => $this->ovo_enabled,
                'dana'      => $this->dana_enabled,
                'shopeepay' => $this->shopeepay_enabled,
                'linkaja'   => $this->linkaja_enabled,
                default     => true,
            },
            default => true,
        };
    }

    /**
     * Hitung biaya layanan yang ditanggung pelanggan.
     *
     * Untuk kanal berbasis persentase (QRIS/E-Wallet), Duitku Project 25083
     * membebankan biaya ke Merchant (dipotong dari total `paymentAmount`).
     * Rumus gross-up `ceil((amount + flat) / (1 - rate)) - amount` memastikan
     * dana bersih yang diterima ALIGO setelah potongan Duitku tetap >= harga produk.
     * Untuk kanal biaya tetap (VA/Retail, percent == 0), hasilnya persis `flat`.
     */
    public function feeFor(string $settingsKey, int $amount, ?string $methodCode = null): int
    {
        $rule = $this->feeRuleFor($settingsKey, $methodCode);
        $flat = (int) $rule['flat'];
        $percent = (float) $rule['percent'];

        if ($percent <= 0.0 || $amount <= 0) {
            return $flat;
        }

        $rate = $percent / 100.0;
        if ($rate >= 1.0) {
            return $flat;
        }

        $gross = (int) ceil(($amount + $flat) / (1.0 - $rate));

        return max(0, $gross - $amount);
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
