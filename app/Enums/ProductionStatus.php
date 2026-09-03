<?php

namespace App\Enums;

enum ProductionStatus: string
{
    case BARU        = 'BARU';
    case DESIGN_PREP = 'DESIGN_PREP';
    case SPK_PREP    = 'SPK_PREP';
    case FABRIC_PREP = 'FABRIC_PREP';
    case PRINTING    = 'PRINTING';
    case PRESS       = 'PRESS';
    case QC_PACKING  = 'QC_PACKING';
    case DELIVERY    = 'DELIVERY';
    case SELESAI     = 'SELESAI';
    case BATAL       = 'BATAL';

    public function label(): string
    {
        return match ($this) {
            self::BARU        => 'Tugas Baru',
            self::DESIGN_PREP => 'Design Prep',
            self::SPK_PREP    => 'SPK Prep',
            self::FABRIC_PREP => 'Fabric Prep',
            self::PRINTING    => 'Printing',
            self::PRESS       => 'Press',
            self::QC_PACKING  => 'QC & Packing',
            self::DELIVERY    => 'Delivery',
            self::SELESAI     => 'Selesai',
            self::BATAL       => 'Batal',
        };
    }

    /** Warna badge / kolom kanban (Tailwind-friendly) */
    public function color(): string
    {
        return match ($this) {
            self::BARU        => 'secondary',
            self::DESIGN_PREP => 'info',
            self::SPK_PREP    => 'primary',
            self::FABRIC_PREP => 'warning',
            self::PRINTING    => 'purple',
            self::PRESS       => 'orange',
            self::QC_PACKING  => 'teal',
            self::DELIVERY    => 'indigo',
            self::SELESAI     => 'success',
            self::BATAL       => 'danger',
        };
    }

    /**
     * BARU: ikon Font Awesome untuk header kolom kanban.
     * Dipakai ProductionTaskController::kanban() dan dropdown filter.
     */
    public function icon(): string
    {
        return match ($this) {
            self::BARU        => 'fa-inbox',
            self::DESIGN_PREP => 'fa-pen-ruler',
            self::SPK_PREP    => 'fa-file-lines',
            self::FABRIC_PREP => 'fa-layer-group',
            self::PRINTING    => 'fa-print',
            self::PRESS       => 'fa-fire',
            self::QC_PACKING  => 'fa-box-open',
            self::DELIVERY    => 'fa-truck',
            self::SELESAI     => 'fa-circle-check',
            self::BATAL       => 'fa-ban',
        };
    }

    /** Urutan alur produksi (untuk kanban & validasi transisi) */
    public static function flow(): array
    {
        return [
            self::BARU, self::DESIGN_PREP, self::SPK_PREP, self::FABRIC_PREP,
            self::PRINTING, self::PRESS, self::QC_PACKING, self::DELIVERY, self::SELESAI,
        ];
    }

    public function sequence(): int
    {
        $i = array_search($this, self::flow(), true);
        return $i === false ? 99 : $i;
    }

    public function next(): ?self
    {
        $flow = self::flow();
        $i    = array_search($this, $flow, true);
        return ($i === false || !isset($flow[$i + 1])) ? null : $flow[$i + 1];
    }

    public function isFinal(): bool
    {
        return in_array($this, [self::SELESAI, self::BATAL], true);
    }

    /** Hanya boleh maju satu langkah (atau dibatalkan) */
    public function canMoveTo(self $target): bool
    {
        if ($target === self::BATAL) {
            return !$this->isFinal();
        }
        return $this->next() === $target;
    }

    public static function options(): array
    {
        return array_map(
            fn(self $s) => [
                'value' => $s->value,
                'label' => $s->label(),
                'color' => $s->color(),
                'icon'  => $s->icon(), // BARU
            ],
            self::cases()
        );
    }
}