<?php

namespace App\Models;

use App\Enums\FulfillmentResultType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hasil pesanan untuk pelanggan (satu baris per transaksi, ditulis sekali).
 *
 * `result_payload` dienkripsi di database dan disembunyikan dari serialisasi
 * ($hidden), sehingga toArray()/toJson() tidak pernah membocorkannya.
 */
class CustomerFulfillmentResult extends Model
{
    protected $table = 'customer_fulfillment_results';

    protected $fillable = [
        'vip_transaction_id',
        'result_type',
        'state',
        'result_payload',
        'rule',
        'notified_at',
    ];

    protected $hidden = ['result_payload'];

    protected $casts = [
        'result_payload' => 'encrypted:array',
        'notified_at'    => 'datetime',
    ];

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(VipTransaction::class, 'vip_transaction_id');
    }

    public function type(): FulfillmentResultType
    {
        return FulfillmentResultType::tryFrom($this->result_type) ?? FulfillmentResultType::STATUS_ONLY;
    }

    public function isReady(): bool
    {
        return $this->state === 'ready';
    }
}
