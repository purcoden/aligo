<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

/**
 * Email peringatan internal untuk admin (pesanan butuh penanganan, denyut
 * reconcile mati). Teks polos apa adanya — bukan email untuk pelanggan.
 */
class OpsAlertMail extends Mailable
{
    public function __construct(
        public readonly string $alertSubject,
        public readonly string $alertBody,
        public readonly ?string $reference = null,
    ) {}

    public function build(): static
    {
        return $this->subject($this->alertSubject)
            ->html('<pre style="font-family:inherit;white-space:pre-wrap">' . e($this->alertBody) . '</pre>');
    }
}
