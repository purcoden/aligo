<?php

namespace App\Services\Fulfillment;

use App\Enums\FulfillmentResultType;

/** Hasil resolusi mapping untuk satu SKU (tidak berubah setelah dibuat). */
final class MappingDecision
{
    /**
     * @param  array<int, string> $hostAllow
     * @param  array<int, string> $extract
     */
    public function __construct(
        public readonly FulfillmentResultType $type,
        public readonly string $rule,
        public readonly ?string $guide = null,
        public readonly array $hostAllow = [],
        public readonly array $extract = [],
    ) {}

    /** @return array<int, string> langkah cara pakai milik ALIGO */
    public function steps(): array
    {
        $key = $this->guide ?? config('fulfillment_results.default_guides.' . $this->type->value);

        return $key === null ? [] : array_values((array) config("fulfillment_results.guides.{$key}", []));
    }
}
