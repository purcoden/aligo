<?php

namespace App\Services\Vipayment;

use App\Models\VipTransaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya tempat status transaksi berubah.
 *
 * Callback dan polling bisa tiba bersamaan untuk transaksi yang sama, dan
 * callback yang sama bisa dikirim ulang berkali-kali. Semua penerapan status
 * karena itu dikunci baris dan menolak mundur dari status final.
 */
class TransactionUpdater
{
    /**
     * @param  array<string, mixed> $payload Baris status dari provider.
     */
    public function apply(VipTransaction $transaction, array $payload): VipTransaction
    {
        $status = VipTransaction::normalizeStatus(data_get($payload, 'status'));

        DB::transaction(function () use ($transaction, $payload, $status) {
            /** @var VipTransaction $fresh */
            $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();

            if ($fresh === null) {
                return;
            }

            // Transaksi yang sudah success/error tidak boleh dibuka lagi;
            // provider kadang mengirim ulang callback lama.
            if ($fresh->is_final) {
                $fresh->last_status_at = Carbon::now();
                $fresh->save();

                $transaction->setRawAttributes($fresh->getAttributes(), true);

                return;
            }

            $meta = array_merge($fresh->meta ?? [], array_filter([
                'remain' => data_get($payload, 'remain'),
                'count'  => data_get($payload, 'count'),
                'zone'   => data_get($payload, 'zone'),
            ], fn($v) => $v !== null));

            $fresh->fill([
                'status'         => $status ?? $fresh->status,
                'note'           => $this->blankToNull(data_get($payload, 'note')) ?? $fresh->note,
                'meta'           => $meta,
                'last_status_at' => Carbon::now(),
            ]);

            if ($fresh->trx_id === null) {
                $fresh->trx_id = $this->blankToNull(data_get($payload, 'trxid'));
            }

            if ((int) data_get($payload, 'price', 0) > 0) {
                $fresh->cost_price = (int) data_get($payload, 'price');
            }

            $fresh->save();

            $transaction->setRawAttributes($fresh->getAttributes(), true);
        });

        return $transaction;
    }

    public function markError(VipTransaction $transaction, string $note): VipTransaction
    {
        return $this->apply($transaction, [
            'status' => VipTransaction::STATUS_ERROR,
            'note'   => $note,
        ]);
    }

    private function blankToNull(mixed $value): ?string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value === '' ? null : $value;
    }
}
