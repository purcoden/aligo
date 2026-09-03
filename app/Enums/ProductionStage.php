<?php

namespace App\Enums;

enum ProductionStage: string
{
    case DESIGN_PREP = 'DESIGN_PREP';
    case SPK_PREP    = 'SPK_PREP';
    case FABRIC_PREP = 'FABRIC_PREP';
    case PRINTING    = 'PRINTING';
    case PRESS       = 'PRESS';
    case QC_PACKING  = 'QC_PACKING';
    case DELIVERY    = 'DELIVERY';

    public function label(): string
    {
        return match ($this) {
            self::DESIGN_PREP => 'Design Prep',
            self::SPK_PREP    => 'SPK Prep',
            self::FABRIC_PREP => 'Fabric Prep',
            self::PRINTING    => 'Printing',
            self::PRESS       => 'Press',
            self::QC_PACKING  => 'QC & Packing',
            self::DELIVERY    => 'Delivery',
        };
    }

    /** Status tugas yang WAJIB dimiliki agar tahap ini boleh dimulai */
    public function requiredStatus(): ProductionStatus
    {
        return ProductionStatus::from($this->value);
    }

    /** Status tugas setelah tahap ini diselesaikan */
    public function nextStatus(): ProductionStatus
    {
        return $this->requiredStatus()->next() ?? ProductionStatus::SELESAI;
    }

    /** Slug modul untuk middleware checkAccess */
    public function moduleSlug(): string
    {
        return 'produksi-' . str_replace('_', '-', strtolower($this->value));
    }

    /**
     * Definisi checklist per tahap.
     *
     * key            : identitas stabil, JANGAN diubah setelah dipakai di produksi
     *                  (tersimpan di kolom production_stage_checks.check_key)
     * requires_value : true -> user wajib mengisi nilai (mis. URL Google Drive)
     * help           : BARU, teks bantu kecil di bawah label pada modal checklist.
     *                  Boleh dikosongkan; view aman kalau key ini tidak ada.
     */
    public function checklist(): array
    {
        return match ($this) {
            self::DESIGN_PREP => [
                [
                    'key' => 'kirim_file_server',
                    'label' => 'Ya, sudah kirim file ke server',
                    'requires_value' => false,
                    'help' => 'File RTP sudah ditempatkan di folder server produksi.',
                ],
                [
                    'key' => 'upload_preview',
                    'label' => 'Ya, sudah kirim file Preview Gambar ke Google Drive',
                    'requires_value' => true,
                    'help' => 'Tempel link Google Drive folder/berkas preview gambar.',
                ],
            ],
            self::SPK_PREP => [
                [
                    'key' => 'cetak_spk',
                    'label' => 'Ya, sudah cetak SPK',
                    'requires_value' => false,
                    'help' => null,
                ],
                [
                    'key' => 'cetak_preview',
                    'label' => 'Ya, sudah cetak Preview Gambar',
                    'requires_value' => false,
                    'help' => null,
                ],
                [
                    'key' => 'cetak_rekapan',
                    'label' => 'Ya, sudah cetak Rekapan Bahan',
                    'requires_value' => false,
                    'help' => null,
                ],
            ],
            self::FABRIC_PREP => [
                [
                    'key' => 'stock_out_kain',
                    'label' => 'Ya, sudah Stock Out Roll Kain Customer dan kirim ke Tim Press',
                    'requires_value' => false,
                    'help' => null,
                ],
                [
                    'key' => 'serah_spk',
                    'label' => 'Ya, sudah serahkan SPK ke tim Printing',
                    'requires_value' => false,
                    'help' => null,
                ],
            ],
            self::DELIVERY => [
                [
                    'key' => 'upload_bukti',
                    'label' => 'Sudah foto dan upload bukti kirim ke Google Drive',
                    'requires_value' => true,
                    'help' => 'Tempel link Google Drive foto bukti serah terima.',
                ],
            ],
            default => [],
        };
    }

    /** Tahap berbasis checklist murni (Design/SPK/Fabric Prep) */
    public function isChecklistStage(): bool
    {
        return in_array($this, [self::DESIGN_PREP, self::SPK_PREP, self::FABRIC_PREP], true);
    }
}