<?php

namespace App\Services\Midtrans;

use App\Models\MidtransNotification;
use App\Models\VipTransaction;
use App\Services\Vipayment\OrderService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class PaymentService
{
    public function __construct(
        private readonly MidtransClient $midtrans,
        private readonly OrderService $orders,
    ) {}

    /**
     * Terbitkan tagihan Snap untuk satu transaksi.
     *
     * @return array{token: string, redirect_url: string, expired_at: string}
     */
    public function issue(VipTransaction $transaction): array
    {
        if ($transaction->is_settled) {
            throw new RuntimeException("Transaksi {$transaction->reference} sudah lunas.");
        }

        $minutes = max(5, (int) config('midtrans.expiry_minutes', 60));
        $expires = Carbon::now()->addMinutes($minutes);

        // Midtrans menolak order_id yang pernah dipakai, jadi tagihan ulang
        // setelah kedaluwarsa harus memakai nomor baru. Reference transaksi
        // tetap utuh sebagai identitas pesanan.
        $attempt   = (int) $transaction->payment_attempt + 1;
        $orderId   = $transaction->reference . '-' . $attempt;

        $payload = [
            'transaction_details' => [
                'order_id'     => $orderId,
                'gross_amount' => $transaction->sell_price,
            ],
            'item_details' => [[
                'id'       => $transaction->service_code,
                'name'     => mb_substr($transaction->service_name, 0, 50),
                'price'    => $transaction->sell_price,
                'quantity' => 1,
            ]],
            'customer_details' => array_filter([
                'first_name' => $transaction->customer_name,
                'email'      => $transaction->customer_email,
                'phone'      => $transaction->customer_phone,
            ]),
            'expiry' => [
                'unit'     => 'minute',
                'duration' => $minutes,
            ],
        ];

        if ($finish = config('midtrans.finish_url')) {
            $payload['callbacks'] = ['finish' => $finish];
        }

        if ($enabled = config('midtrans.enabled_payments')) {
            $payload['enabled_payments'] = $enabled;
        }

        $snap = $this->midtrans->createSnapTransaction($payload);

        $transaction->update([
            'payment_status'     => VipTransaction::PAY_UNPAID,
            'payment_gateway'    => 'midtrans',
            'payment_reference'  => $orderId,
            'payment_attempt'    => $attempt,
            'payment_amount'     => $transaction->sell_price,
            'snap_token'         => $snap['token'],
            'snap_redirect_url'  => $snap['redirect_url'],
            'payment_expired_at' => $expires,
            'status'             => VipTransaction::STATUS_UNPAID,
        ]);

        return $snap + ['expired_at' => $expires->toIso8601String()];
    }

    /**
     * Proses notifikasi Midtrans.
     *
     * Notifikasi disimpan mentah lebih dulu, lalu diverifikasi tanda tangannya,
     * lalu — untuk status lunas — diverifikasi ulang langsung ke API Midtrans.
     * Dokumentasi Midtrans sendiri menyebut notifikasi bisa dikirim berkali-kali
     * dan tidak berurutan, jadi penerapannya dibuat idempoten lewat kunci baris.
     *
     * @param  array<string, mixed> $payload
     */
    public function handleNotification(array $payload, ?string $ip = null): MidtransNotification
    {
        $orderId = (string) data_get($payload, 'order_id');

        $log = MidtransNotification::create([
            'order_id'           => $orderId,
            'transaction_status' => data_get($payload, 'transaction_status'),
            'fraud_status'       => data_get($payload, 'fraud_status'),
            'payment_type'       => data_get($payload, 'payment_type'),
            'gross_amount'       => data_get($payload, 'gross_amount'),
            'payload'            => $payload,
            'ip'                 => $ip,
            'signature_valid'    => $this->midtrans->signatureValid($payload),
        ]);

        if (!$log->signature_valid) {
            $log->update(['note' => 'Tanda tangan tidak cocok.']);

            return $log;
        }

        $transaction = VipTransaction::where('payment_reference', $orderId)->first();

        if ($transaction === null) {
            $log->update(['note' => 'Transaksi tidak ditemukan.']);

            return $log;
        }

        $status = $this->resolve($payload);

        if ($status === null) {
            $log->update(['applied' => true, 'note' => 'Status diabaikan (belum final).']);

            return $log;
        }

        if ($status === VipTransaction::PAY_PAID) {
            // Notifikasi bisa dipalsukan isinya walau tanda tangan cocok bila
            // server key pernah bocor. Untuk status lunas, jawaban langsung
            // dari API Midtrans yang dipakai sebagai kebenaran.
            try {
                $verified = $this->midtrans->status($orderId);

                if ($this->resolve($verified) !== VipTransaction::PAY_PAID) {
                    $log->update(['note' => 'API Midtrans tidak mengonfirmasi status lunas.']);

                    return $log;
                }

                $payload = $verified + $payload;
            } catch (Throwable $e) {
                report($e);

                $log->update(['note' => 'Verifikasi ulang ke Midtrans gagal: ' . $e->getMessage()]);

                return $log;
            }
        }

        $this->apply($transaction, $status, $payload);

        $log->update(['applied' => true, 'note' => 'Diterapkan sebagai ' . $status . '.']);

        return $log;
    }

    /**
     * Terjemahkan transaction_status Midtrans ke status pembayaran lokal.
     * Null berarti belum final dan tidak boleh mengubah apa pun.
     *
     * @param  array<string, mixed> $payload
     */
    private function resolve(array $payload): ?string
    {
        $status = (string) data_get($payload, 'transaction_status');
        $fraud  = (string) data_get($payload, 'fraud_status');

        return match ($status) {
            'settlement'                    => VipTransaction::PAY_PAID,
            'capture'                       => $fraud === 'accept' ? VipTransaction::PAY_PAID : null,
            'deny', 'cancel', 'failure'     => VipTransaction::PAY_FAILED,
            'expire'                        => VipTransaction::PAY_EXPIRED,
            'refund', 'partial_refund'      => VipTransaction::PAY_REFUND,
            default                         => null,
        };
    }

    /** @param array<string, mixed> $payload */
    private function apply(VipTransaction $transaction, string $status, array $payload): void
    {
        $shouldFulfill = false;

        DB::transaction(function () use ($transaction, $status, $payload, &$shouldFulfill) {
            /** @var VipTransaction $fresh */
            $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();

            if ($fresh === null || $fresh->payment_status === $status) {
                return;
            }

            // Transaksi yang sudah lunas tidak boleh dimundurkan oleh notifikasi
            // lama yang tiba belakangan.
            if ($fresh->payment_status === VipTransaction::PAY_PAID && $status !== VipTransaction::PAY_REFUND) {
                return;
            }

            $fresh->fill([
                'payment_status' => $status,
                'payment_method' => data_get($payload, 'payment_type') ?: $fresh->payment_method,
                'meta'           => array_merge($fresh->meta ?? [], array_filter([
                    'midtrans_transaction_id' => data_get($payload, 'transaction_id'),
                    'midtrans_va'             => data_get($payload, 'va_numbers.0.va_number'),
                ], fn($v) => $v !== null)),
            ]);

            if ($status === VipTransaction::PAY_PAID) {
                $fresh->paid_at = Carbon::now();
                $shouldFulfill  = $fresh->trx_id === null;
            }

            if (in_array($status, [VipTransaction::PAY_FAILED, VipTransaction::PAY_EXPIRED], true)
                && $fresh->trx_id === null) {
                $fresh->status = VipTransaction::STATUS_CANCELED;
                $fresh->note   = 'Pembayaran ' . $status . '.';
            }

            $fresh->save();

            $transaction->setRawAttributes($fresh->getAttributes(), true);
        });

        if (!$shouldFulfill) {
            return;
        }

        // Pengiriman ke provider dijalankan di luar transaksi database supaya
        // panggilan HTTP tidak menahan kunci baris. Kegagalannya tidak boleh
        // membatalkan status lunas — uangnya sudah masuk.
        try {
            $this->orders->fulfill($transaction->refresh());
        } catch (Throwable $e) {
            report($e);
        }
    }
}
