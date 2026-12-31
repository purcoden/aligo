<?php

namespace App\Jobs;

use App\Mail\OrderFulfilledMail;
use App\Mail\OrderInvoiceMail;
use App\Mail\OrderStatusUpdatedMail;
use App\Models\VipTransaction;
use App\Support\SafeMailLog;
use App\Support\TransactionalMailIdempotency;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Mengirim email transaksional pelanggan di background queue worker agar latensi
 * SMTP/API (Resend/Brevo) tidak menahan worker PHP-FPM saat checkout atau callback.
 *
 * Tetap memanggil TransactionalMailIdempotency::sendOnce() di dalam handle() sehingga
 * retry worker tetap 100% idempoten dan tidak pernah mengirim email ganda.
 */
class SendTransactionalOrderMailJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $maxExceptions = 2;

    public int $timeout = 30;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    public function __construct(
        public readonly int $transactionId,
        public readonly string $event,
    ) {}

    public function handle(): void
    {
        $transaction = VipTransaction::find($this->transactionId);

        if ($transaction === null) {
            return;
        }

        $targetTransaction = $transaction;
        $replacementSource = null;

        if ($transaction->isOwnerReplacement()) {
            if (
                $this->event !== TransactionalMailIdempotency::EVENT_TOPUP_SUCCESS
                || $transaction->status !== VipTransaction::STATUS_SUCCESS
            ) {
                return;
            }

            $original = $transaction->replacesOriginalTransaction();
            if ($original === null) {
                return;
            }

            $targetTransaction = $original;
            $replacementSource = $transaction;
        }

        if (blank($targetTransaction->customer_email)) {
            return;
        }

        // Guard keras: status operasional internal (DISPATCH_PRICE_HOLD / DISPATCH_BALANCE)
        // tidak pernah boleh mengirim email gagal atau pesan internal kepada pelanggan.
        if (
            $this->event === TransactionalMailIdempotency::EVENT_TOPUP_FAILED
            && (
                $targetTransaction->isAwaitingPriceDecision()
                || in_array($targetTransaction->dispatch_state, [
                    VipTransaction::DISPATCH_PRICE_HOLD,
                    VipTransaction::DISPATCH_BALANCE,
                ], true)
            )
        ) {
            return;
        }

        $mailable = match ($this->event) {
            TransactionalMailIdempotency::EVENT_ORDER_CREATED => new OrderInvoiceMail($targetTransaction),
            TransactionalMailIdempotency::EVENT_PAYMENT_PAID => new OrderFulfilledMail($targetTransaction),
            TransactionalMailIdempotency::EVENT_TOPUP_SUCCESS,
            TransactionalMailIdempotency::EVENT_TOPUP_FAILED => new OrderStatusUpdatedMail($targetTransaction, $replacementSource),
            default => null,
        };

        if ($mailable === null) {
            return;
        }

        try {
            TransactionalMailIdempotency::sendOnce(
                $this->event,
                $targetTransaction,
                fn () => Mail::to($targetTransaction->customer_email, $targetTransaction->buyer_name)->send($mailable),
            );
        } catch (Throwable $e) {
            SafeMailLog::error('mail.job.'.$this->event.'_failed', $e, [
                'reference' => $targetTransaction->reference,
            ]);

            // Biarkan queue worker mencoba ulang pada koneksi non-sync; pada sync
            // (dev/test) jangan menggagalkan transaksi yang sudah sah terbuat.
            if (config('queue.default') !== 'sync') {
                throw $e;
            }
        }
    }
}
