<?php

namespace App\Services\Vipayment;

use App\Mail\OrderFulfilledMail;
use App\Mail\PaymentRejectedByProviderMail;
use App\Mail\PaymentSettledAdminMail;
use App\Mail\ProviderBalanceShortageMail;
use App\Models\VipService;
use App\Models\VipTransaction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

class OrderService
{
    public function __construct(
        private readonly VipaymentClient $client,
        private readonly TransactionUpdater $updater,
    ) {}

    /**
     * Buat baris transaksi tanpa menyentuh provider.
     *
     * Dipakai jalur checkout storefront: saldo VIP Reseller baru boleh
     * terpotong setelah pembayaran benar-benar masuk, jadi pembuatan pesanan
     * dan pengirimannya ke provider dipisah tegas.
     *
     * @param  array<string, mixed> $input
     * @param  array<string, mixed> $attributes Kolom tambahan (pelanggan, pembayaran, kanal).
     */
    public function draft(VipService $service, array $input, array $attributes = []): VipTransaction
    {
        $this->assertOrderable($service);

        $quantity = $this->resolveQuantity($service, $input);

        return VipTransaction::create(array_merge([
            'reference'       => VipTransaction::newReference(),
            'kind'            => $service->kind,
            'vip_service_id'  => $service->id,
            'service_code'    => $service->code,
            'service_name'    => $service->name,
            'target'          => $this->resolveTarget($service, $input, $attributes),
            'zone'            => $this->blankToNull($input['zone'] ?? null),
            'additional_data' => $this->blankToNull($input['additional_data'] ?? null),
            'quantity'        => $quantity,
            'cost_price'      => $service->base_price * $quantity,
            'sell_price'      => $service->sell_price * $quantity,
            'status'          => VipTransaction::STATUS_PENDING,
            'payment_status'  => VipTransaction::PAY_MANUAL,
            'channel'         => VipTransaction::CHANNEL_ADMIN,
        ], $attributes));
    }

    /**
     * Kirim pesanan yang sudah dibuat ke provider.
     *
     * Tahan terhadap dua kegagalan yang nyata:
     *
     *  1. Callback bisa tiba sebelum response order selesai diproses. Karena
     *     itu baris lokal sudah ada dan ter-commit sebelum provider dipanggil.
     *  2. Timeout jaringan tidak berarti order gagal. Pada kasus itu baris
     *     tetap pending — bukan error — supaya vipayment:reconcile bisa
     *     mencocokkannya lewat callback atau polling.
     */
    public function fulfill(VipTransaction $transaction): VipTransaction
    {
        if ($transaction->trx_id !== null) {
            return $transaction;
        }

        // Kunci per transaksi: webhook Midtrans, approve admin, dan tombol
        // "Kirim Ulang" bisa tiba bersamaan, sementara pemanggilan provider
        // baru menyimpan trx_id setelah balasannya diterima. Tanpa kunci ini
        // keduanya lolos pengecekan trx_id dan memesan dua kali (dobel potong
        // saldo reseller). Yang kalah kunci tidak mengirim apa pun — proses
        // yang sedang berjalan yang bertanggung jawab atas hasilnya.
        $lock = Cache::lock('vip-fulfill:' . $transaction->getKey(), 120);

        if (!$lock->get()) {
            return $transaction;
        }

        try {
            $transaction->refresh();

            return $this->sendToProvider($transaction);
        } finally {
            $lock->release();
        }
    }

    private function sendToProvider(VipTransaction $transaction): VipTransaction
    {
        if ($transaction->trx_id !== null) {
            // Sudah pernah diteruskan. Notifikasi Midtrans bisa tiba lebih dari
            // sekali; mengirim ulang order berarti dobel potong saldo.
            return $transaction;
        }

        $service = $transaction->service;

        if ($service === null) {
            throw new RuntimeException("Layanan untuk transaksi {$transaction->reference} sudah tidak ada.");
        }

        $this->assertOrderable($service);

        if ($transaction->status === VipTransaction::STATUS_UNPAID) {
            $transaction->update(['status' => VipTransaction::STATUS_PENDING]);
        }

        try {
            $response = $this->dispatch($service, $transaction);
        } catch (VipaymentRejectedException $e) {
            // Saldo reseller habis bukan kesalahan pesanan. Pelanggan sudah
            // membayar lewat Midtrans, jadi pesanannya dibiarkan `pending`
            // supaya bisa diteruskan ulang begitu saldo diisi — bukan ditandai
            // `error`, yang berarti gagal permanen dan menutup jalan retry.
            if ($this->isBalanceShortage($e->getMessage())) {
                $transaction->update([
                    'status' => VipTransaction::STATUS_PENDING,
                    'note'   => $e->getMessage(),
                ]);

                $this->notifyBalanceShortage($transaction, $e->getMessage());

                // Order manual admin tetap dilempar: operator yang menekan
                // tombol harus melihat kegagalannya saat itu juga. Pesanan
                // storefront tidak — pelanggannya tidak bisa berbuat apa-apa
                // soal saldo kami, dan uangnya sudah masuk.
                if ($transaction->channel === VipTransaction::CHANNEL_WEB) {
                    return $transaction;
                }

                throw $e;
            }

            // Ditolak eksplisit oleh provider: dipastikan tidak memotong saldo.
            $this->updater->markError($transaction, $e->getMessage());

            // Kasus paling penting untuk diberi tahu: uang pelanggan sudah
            // masuk (channel web) tapi pesanannya ditolak provider. Dikirim
            // di sini, bukan lewat notifyFulfilled(), karena jalur ini tidak
            // pernah sampai ke applyOrderResponse().
            if ($transaction->channel === VipTransaction::CHANNEL_WEB) {
                $this->notifyRejected($transaction, $e->getMessage());
            }

            throw $e;
        } catch (Throwable $e) {
            // Jaringan putus atau timeout: status order di sisi provider tidak
            // diketahui. Biarkan pending agar direkonsiliasi, jangan tandai error.
            report($e);

            throw new RuntimeException(
                "Pesanan {$transaction->reference} terkirim tetapi jawabannya tidak diterima. " .
                'Status akan diperbarui otomatis lewat callback atau sinkronisasi status.',
                0,
                $e
            );
        }

        $fulfilled = $this->applyOrderResponse($transaction, $response);

        // Notifikasi "lunas & diproses" hanya untuk pesanan storefront yang
        // benar-benar melewati pembayaran Midtrans. Order manual admin (channel
        // admin, payment_status manual) tidak lewat gateway sama sekali, jadi
        // frasa "pembayaran lunas" tidak relevan untuknya — lihat notifyFulfilled().
        if ($fulfilled->channel === VipTransaction::CHANNEL_WEB) {
            $this->notifyFulfilled($fulfilled);
        }

        return $fulfilled;
    }

    /**
     * Kirim konfirmasi ke pelanggan dan notifikasi ke admin setelah pesanan
     * storefront berhasil diteruskan ke provider. Kegagalan kirim email
     * dicatat ke log tapi tidak melempar — order sudah sah terkirim ke
     * provider di titik ini, gagal notifikasi bukan alasan untuk menganggap
     * fulfill() gagal.
     */
    private function notifyFulfilled(VipTransaction $transaction): void
    {
        try {
            if ($transaction->customer_email) {
                Mail::to($transaction->customer_email)->send(new OrderFulfilledMail($transaction));
            }
        } catch (Throwable $e) {
            Log::error("Gagal mengirim konfirmasi proses ke pelanggan untuk {$transaction->reference}: {$e->getMessage()}");
        }

        try {
            Mail::to(config('mail-notifications.admin_email'), config('mail-notifications.admin_name'))
                ->send(new PaymentSettledAdminMail($transaction));
        } catch (Throwable $e) {
            Log::error("Gagal mengirim notifikasi admin (lunas) untuk {$transaction->reference}: {$e->getMessage()}");
        }
    }

    private function isBalanceShortage(string $message): bool
    {
        $message = mb_strtolower($message);

        foreach (config('vipayment.balance_rejection', []) as $needle) {
            if (str_contains($message, mb_strtolower($needle))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Satu-satunya orang yang bisa menyelesaikan ini adalah admin: isi saldo
     * VIP Reseller lalu tekan Kirim Ulang di modul Transaksi. Pelanggan tidak
     * diberi tahu apa pun di sini — dari sisi mereka pesanan memang sedang
     * diproses, dan itu benar.
     */
    private function notifyBalanceShortage(VipTransaction $transaction, string $reason): void
    {
        try {
            Mail::to(config('mail-notifications.admin_email'), config('mail-notifications.admin_name'))
                ->send(new ProviderBalanceShortageMail($transaction, $reason));
        } catch (Throwable $e) {
            Log::error("Gagal mengirim notifikasi saldo provider untuk {$transaction->reference}: {$e->getMessage()}");
        }
    }

    private function notifyRejected(VipTransaction $transaction, string $reason): void
    {
        try {
            Mail::to(config('mail-notifications.admin_email'), config('mail-notifications.admin_name'))
                ->send(new PaymentRejectedByProviderMail($transaction, $reason));
        } catch (Throwable $e) {
            Log::error("Gagal mengirim notifikasi penolakan provider untuk {$transaction->reference}: {$e->getMessage()}");
        }
    }

    /**
     * Buat sekaligus kirim. Jalur input manual admin, yang tidak melewati
     * pembayaran karena penagihannya diurus di luar sistem.
     *
     * @param  array<string, mixed> $input
     * @param  array<string, mixed> $attributes
     */
    public function place(VipService $service, array $input, ?int $userId = null, array $attributes = []): VipTransaction
    {
        $transaction = $this->draft($service, $input, array_merge([
            'created_by'     => $userId,
            'payment_status' => VipTransaction::PAY_MANUAL,
            'channel'        => VipTransaction::CHANNEL_ADMIN,
        ], $attributes));

        return $this->fulfill($transaction);
    }

    /**
     * @param  array<string, mixed> $response
     */
    private function applyOrderResponse(VipTransaction $transaction, array $response): VipTransaction
    {
        $trxId  = $this->blankToNull(data_get($response, 'trxid'));
        $status = VipTransaction::normalizeStatus(data_get($response, 'status'))
            ?? VipTransaction::STATUS_WAITING;

        $meta = array_filter([
            'provider_balance' => data_get($response, 'balance'),
            'provider_service' => data_get($response, 'service'),
        ], fn($v) => $v !== null);

        DB::transaction(function () use ($transaction, $trxId, $status, $response, $meta) {
            $transaction->refresh();

            $transaction->fill([
                'trx_id'         => $trxId ?? $transaction->trx_id,
                'note'           => $this->blankToNull(data_get($response, 'note')) ?? $transaction->note,
                'meta'           => array_merge($transaction->meta ?? [], $meta),
                'last_status_at' => Carbon::now(),
            ]);

            if ((int) data_get($response, 'price', 0) > 0) {
                $transaction->cost_price = (int) data_get($response, 'price');
            }

            // Callback bisa sudah mendahului dan menetapkan status final.
            // Response order tidak boleh memundurkannya kembali ke waiting.
            if (!$transaction->is_final) {
                $transaction->status = $status;
            }

            $transaction->save();
        });

        return $transaction->refresh();
    }

    /** @return array<string, mixed> */
    private function dispatch(VipService $service, VipTransaction $t): array
    {
        return match ($service->kind) {
            VipService::KIND_GAME => data_get($service->meta, 'joki')
                ? $this->client->orderGameJoki(
                    $service->code,
                    $t->target,
                    (string) $t->zone,
                    (string) $t->additional_data,
                    $t->quantity
                )
                : $this->client->orderGame($service->code, $t->target, $t->zone, $t->additional_data),

            VipService::KIND_PREPAID => $this->client->orderPrepaid($service->code, $t->target),

            VipService::KIND_SOCIAL => $this->client->orderSocial($service->code, $t->target, $t->quantity),

            default => throw new RuntimeException("Katalog '{$service->kind}' tidak bisa dipesan."),
        };
    }

    private function assertOrderable(VipService $service): void
    {
        if (!$service->is_active) {
            throw new RuntimeException("Layanan {$service->code} sedang dinonaktifkan.");
        }

        if ($service->status !== 'available') {
            throw new RuntimeException("Layanan {$service->code} sedang kosong di sisi provider.");
        }
    }

    /** @param array<string, mixed> $input */
    private function resolveQuantity(VipService $service, array $input): int
    {
        if ($service->kind === VipService::KIND_PREPAID) {
            return 1;
        }

        $quantity = max(1, (int) ($input['quantity'] ?? 1));

        $min = data_get($service->meta, 'min');
        $max = data_get($service->meta, 'max');

        if ($min !== null && $quantity < (int) $min) {
            throw new RuntimeException('Jumlah pesanan minimal ' . number_format((int) $min, 0, ',', '.') . '.');
        }

        if ($max !== null && $quantity > (int) $max) {
            throw new RuntimeException('Jumlah pesanan maksimal ' . number_format((int) $max, 0, ',', '.') . '.');
        }

        return $quantity;
    }

    private function blankToNull(mixed $value): ?string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        return $value === '' ? null : $value;
    }

    /**
     * data_no yang dikirim ke provider. Untuk produk kode/voucher
     * (input_type = voucher_no_target) pelanggan tidak mengisi apa pun, tapi
     * provider tetap mewajibkan data_no — dipakai nomor HP pelanggan.
     *
     * @param  array<string, mixed> $input
     * @param  array<string, mixed> $attributes
     */
    private function resolveTarget(VipService $service, array $input, array $attributes): string
    {
        $target = trim((string) ($input['target'] ?? ''));

        if ($target === '' && $service->effectiveInputType() === 'voucher_no_target') {
            $target = trim((string) ($attributes['customer_phone'] ?? ''));
        }

        return $target;
    }
}
