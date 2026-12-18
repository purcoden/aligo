<?php

namespace App\Services\Fulfillment;

use App\Enums\FulfillmentResultType;
use App\Services\Fulfillment\Parsers\AccessParser;
use App\Services\Fulfillment\Parsers\AssistedParser;
use App\Services\Fulfillment\Parsers\CodeParser;
use App\Services\Fulfillment\Parsers\LinkParser;
use App\Services\Fulfillment\Parsers\TokenParser;

/**
 * Note provider -> payload hasil yang aman untuk pelanggan.
 *
 * DEFAULT-DENY: tipe delivery yang note-nya tidak dikenali parser mengembalikan
 * state `unparsed` tanpa payload. Tidak ada jalur yang meneruskan note mentah.
 */
class CustomerFulfillmentExtractor
{
    public const STATE_READY    = 'ready';
    public const STATE_UNPARSED = 'unparsed';
    public const STATE_NONE     = 'none';

    public function __construct(
        private readonly TokenParser $token = new TokenParser(),
        private readonly CodeParser $code = new CodeParser(),
        private readonly AccessParser $access = new AccessParser(),
        private readonly LinkParser $link = new LinkParser(),
        private readonly AssistedParser $assisted = new AssistedParser(),
    ) {}

    /** @return array{state: string, payload: ?array<string, mixed>} */
    public function extract(MappingDecision $decision, ?string $note): array
    {
        switch ($decision->type) {
            case FulfillmentResultType::STATUS_ONLY:
                return ['state' => self::STATE_NONE, 'payload' => null];

            case FulfillmentResultType::ASSISTED:
                // Langkah berikutnya selalu ada (guide ALIGO); note hanya
                // menyumbang field yang diminta profil dan lolos validasi.
                return ['state' => self::STATE_READY, 'payload' => $this->assisted->parse($note, $decision->extract, $decision->hostAllow)];

            case FulfillmentResultType::TOKEN:
                $payload = $this->token->parse($note);
                break;

            case FulfillmentResultType::CODE:
                $payload = $this->code->parse($note);
                break;

            case FulfillmentResultType::ACCESS:
                $payload = $this->access->parse($note, $decision->hostAllow);
                break;

            case FulfillmentResultType::LINK:
                $payload = $this->link->parse($note, $decision->hostAllow);
                break;

            default:
                $payload = null;
        }

        return $payload === null
            ? ['state' => self::STATE_UNPARSED, 'payload' => null]
            : ['state' => self::STATE_READY, 'payload' => $payload];
    }
}
