<?php

namespace App\Services\Digiflazz;

use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Payment\OrderAttention;
use App\Services\ProviderUnavailableException;
use App\Services\Vipayment\TransactionUpdater;
use App\Services\Vipayment\VipaymentDispatchBlockedException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Adapter fulfillment Digiflazz (prepaid) untuk pesanan FAVOR.
 *
 * Jaminan utama (tidak ada transaksi ganda):
 *  1. Pengiriman hanya untuk pesanan LUNAS (is_settled: dibayar / input admin).
 *     Pembayaran manual yang belum diverifikasi admin tidak pernah lewat sini.
 *  2. `ref_id` deterministik per transaksi (provider_ref_id), disimpan SEBELUM
 *     request keluar. Digiflazz mengidempotenkan transaksi berdasarkan ref_id.
 *  3. Parameter order (sku, customer_no, max_price) dibekukan di meta saat klaim
 *     dan dipakai ulang persis sama untuk semua pengiriman ulang / cek status.
 *  4. Kunci cache + kunci baris DB (lockForUpdate) pada klaim pengiriman.
 *  5. Timeout/respons tak terbaca = AMBIGU. Tidak dibuat ref_id baru; pemulihan
 *     hanya dengan mengirim ulang ref_id yang SAMA (cek status resmi Digiflazz),
 *     minimal 60 detik antar panggilan dan tidak pernah untuk transaksi > 80 hari
 *     (di atas 90 hari Digiflazz membuat transaksi BARU).
 *  6. Status pembayaran dan status fulfillment dipisah; modul ini tidak
 *     mengubah payment_status.
 */
class DigiflazzFulfillmentService
{
    public const SENDING_WINDOW_SECONDS = 300;
    public const STATUS_CHECK_MIN_INTERVAL = 60;
    public const STATUS_CHECK_MAX_AGE_DAYS = 80;

    /** RC masih diproses di Digiflazz/operator (03 = Pending, 39 = Process, 99 = DF Router Issue). */
    private const PENDING_RC = ['03', '39', '99'];

    /** RC "Gagal" yang BELUM membentuk transaksi dan pasti tanpa pemotongan saldo. */
    private const REJECTED_NOT_FORMED = ['40', '41', '42', '43', '45', '47', '63', '64', '65', '67', '68', '69', '80', '81', '82', '87', '88'];

    /** Saldo/deposit kurang: pesanan tetap pending, boleh dicoba lagi setelah deposit. */
    private const BALANCE_RC = ['44', '61'];

    /** Gangguan sementara di sisi Digiflazz/seller, transaksi belum terbentuk: boleh dicoba lagi. */
    private const TRANSIENT_NOT_FORMED = ['56', '62', '66'];

    public function __construct(
        private readonly DigiflazzClient $client,
        private readonly TransactionUpdater $updater,
    ) {}

    // ------------------------------------------------------------------
    // Pengiriman pertama
    // ------------------------------------------------------------------

    public function fulfill(VipTransaction $transaction): VipTransaction
    {
        if ($transaction->trx_id !== null) {
            return $transaction;   // sudah diterima Digiflazz
        }

        $lock = Cache::lock('digi-fulfill:' . $transaction->getKey(), 120);

        if (!$lock->get()) {
            return $transaction;   // proses lain yang bertanggung jawab
        }

        try {
            $transaction->refresh();

            if ($transaction->trx_id !== null) {
                return $transaction;
            }

            $this->assertAvailable($transaction);

            // Sudah pernah dikirim (ambigu / sending basi): cek status dengan ref_id YANG SAMA.
            if (filled($transaction->provider_ref_id) && $transaction->dispatch_state !== null
                && !in_array($transaction->dispatch_state, VipTransaction::DISPATCH_ALLOWED_TO_SEND, true)) {
                return $this->checkStatusLocked($transaction);
            }

            $this->claim($transaction);

            // claim() menyalin baris terbaru bila proses lain sudah mengisi trx_id:
            // jangan kirim ulang ke provider.
            if ($transaction->trx_id !== null) {
                return $transaction;
            }

            return $this->send($transaction);
        } finally {
            $lock->release();
        }
    }

    /**
     * Cek status = kirim ulang order yang SAMA (ref_id + parameter beku). Aman terhadap
     * transaksi ganda karena Digiflazz mengidempotenkan ref_id.
     */
    public function checkStatus(VipTransaction $transaction): VipTransaction
    {
        $lock = Cache::lock('digi-fulfill:' . $transaction->getKey(), 120);

        if (!$lock->get()) {
            return $transaction;
        }

        try {
            return $this->checkStatusLocked($transaction->refresh());
        } finally {
            $lock->release();
        }
    }

    private function checkStatusLocked(VipTransaction $transaction): VipTransaction
    {
        if ($transaction->is_final) {
            return $transaction;
        }

        $request = (array) data_get($transaction->meta, 'provider_request', []);

        if (blank($transaction->provider_ref_id) || empty($request['buyer_sku_code'])) {
            throw new VipaymentDispatchBlockedException("Pesanan {$transaction->reference} belum pernah dikirim ke Digiflazz.");
        }

        $this->assertAvailable($transaction);

        $age = $transaction->created_at ? $transaction->created_at->diffInDays(Carbon::now()) : 0;
        if ($age >= self::STATUS_CHECK_MAX_AGE_DAYS) {
            throw new VipaymentDispatchBlockedException(
                "Pesanan {$transaction->reference} berumur {$age} hari; cek status ditolak karena Digiflazz akan membuat transaksi BARU di atas 90 hari. Periksa manual di dashboard Digiflazz."
            );
        }

        $last = data_get($transaction->meta, 'provider_dispatch.at');
        if ($last && Carbon::parse($last)->gt(Carbon::now()->subSeconds(self::STATUS_CHECK_MIN_INTERVAL))) {
            return $transaction;   // < 1 menit sejak panggilan terakhir: jangan ulangi (race condition)
        }

        $this->setDispatch($transaction, VipTransaction::DISPATCH_SENDING, ['attempts' => (int) data_get($transaction->meta, 'provider_dispatch.attempts', 0) + 1, 'checking' => true]);

        return $this->send($transaction);
    }

    // ------------------------------------------------------------------
    // Hasil dari webhook (dipanggil controller setelah signature valid)
    // ------------------------------------------------------------------

    /**
     * @param  array<string, mixed>  $data  isi `data` callback Digiflazz
     * @return string applied|duplicate|ignored
     */
    public function applyCallback(VipTransaction $transaction, array $data): string
    {
        // Pembacaan terbaru sebelum validasi; proteksi final dan penguncian baris
        // atomik (lockForUpdate) ditegakkan di dalam TransactionUpdater::apply().
        $fresh = VipTransaction::find($transaction->getKey());

        if ($fresh === null) {
            return 'ignored';
        }

        $transaction->setRawAttributes($fresh->getAttributes(), true);

        if ($transaction->is_final) {
            return 'duplicate';
        }

        // Callback hanya sah untuk SKU & nomor yang sama dengan order kita.
        $request = (array) data_get($transaction->meta, 'provider_request', []);
        $expectedSku = isset($request['buyer_sku_code']) ? trim((string) $request['buyer_sku_code']) : '';
        if ($expectedSku !== '' && trim((string) ($data['buyer_sku_code'] ?? '')) !== $expectedSku) {
            return 'ignored';
        }

        $expectedCustomerNo = isset($request['customer_no']) ? trim((string) $request['customer_no']) : '';
        if ($expectedCustomerNo !== '' && trim((string) ($data['customer_no'] ?? '')) !== $expectedCustomerNo) {
            return 'ignored';
        }

        $snapshot = fn (VipTransaction $t) => implode('|', [$t->status, $t->provider_rc, $t->provider_sn, $t->trx_id]);
        $before = $snapshot($transaction);
        $applied = false;

        try {
            $this->applyResult($transaction, $data, 'webhook', $applied);
        } catch (VipaymentDispatchBlockedException) {
            return 'ignored';   // bentuk callback tidak dikenal / ref tidak cocok: dicatat, tidak mengubah status
        }

        if (!$applied) {
            return 'duplicate';
        }

        return $snapshot($transaction->refresh()) === $before ? 'duplicate' : 'applied';
    }

    // ------------------------------------------------------------------
    // Internal
    // ------------------------------------------------------------------

    private function assertAvailable(VipTransaction $transaction): void
    {
        $service = $transaction->service;

        if (!config('digiflazz.fulfillment_enabled')) {
            throw new ProviderUnavailableException('Pengiriman ke Digiflazz belum dibuka (fulfillment dinonaktifkan).');
        }

        if ($service === null || $service->provider !== VipService::PROVIDER_DIGIFLAZZ) {
            throw new ProviderUnavailableException('Produk untuk pesanan ini sudah tidak tersedia di Digiflazz.');
        }
    }

    /** Klaim pengiriman di bawah kunci baris: lunas, ref_id & parameter beku, state `sending`. */
    private function claim(VipTransaction $transaction): void
    {
        $blocked = null;

        DB::transaction(function () use ($transaction, &$blocked) {
            /** @var VipTransaction|null $fresh */
            $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();

            if ($fresh === null) {
                $blocked = new VipaymentDispatchBlockedException('Transaksi tidak ditemukan.');

                return;
            }

            if ($fresh->trx_id !== null) {
                $transaction->setRawAttributes($fresh->getAttributes(), true);

                return;
            }

            // Pembayaran WAJIB sudah terverifikasi. awaiting_verification / unpaid / failed tidak lolos.
            if (!$fresh->is_settled) {
                $blocked = new VipaymentDispatchBlockedException("Pesanan {$fresh->reference} belum lunas/terverifikasi, tidak boleh diteruskan ke provider.");

                return;
            }

            $state = $fresh->dispatch_state;
            $dispatch = (array) data_get($fresh->meta, 'provider_dispatch', []);

            if ($state === VipTransaction::DISPATCH_SENDING) {
                $at = isset($dispatch['at']) ? Carbon::parse($dispatch['at']) : null;
                if ($at !== null && $at->gt(Carbon::now()->subSeconds(self::SENDING_WINDOW_SECONDS))) {
                    $blocked = new VipaymentDispatchBlockedException("Pesanan {$fresh->reference} sedang dikirim oleh proses lain.");

                    return;
                }
            }

            if ($state !== null && !in_array($state, VipTransaction::DISPATCH_ALLOWED_TO_SEND, true)) {
                $blocked = new VipaymentDispatchBlockedException("Pesanan {$fresh->reference} sudah pernah dikirim; gunakan cek status.", true);

                return;
            }

            $plnPostpaid = is_array(data_get($fresh->meta, 'pln_postpaid')) ? (array) data_get($fresh->meta, 'pln_postpaid') : null;
            if ($plnPostpaid !== null && !empty($plnPostpaid['ref_id'])) {
                $refId = (string) $plnPostpaid['ref_id'];
                if ($fresh->provider_ref_id !== $refId) {
                    $fresh->provider_ref_id = $refId;
                }
            } else {
                $refId = $fresh->ensureProviderRefId();
            }

            // Parameter order dibekukan SEKALI (juga saat percobaan ulang setelah ditolak
            // pasti tanpa transaksi, ref_id dan parameternya tetap sama).
            // max_price dibatasi min(cost_price, sell_price) agar kenaikan harga provider
            // tidak pernah membuat FAVOR rugi.
            $costCap = (int) $fresh->cost_price;
            $sellCap = (int) $fresh->sell_price;
            $maxPrice = ($costCap > 0 && $sellCap > 0)
                ? min($costCap, $sellCap)
                : ($costCap > 0 ? $costCap : null);

            $meta = (array) ($fresh->meta ?? []);
            if ($plnPostpaid !== null) {
                $meta['provider_request'] = $meta['provider_request'] ?? [
                    'commands' => 'pay-pasca',
                    'ref_id' => $refId,
                    'buyer_sku_code' => (string) ($plnPostpaid['buyer_sku_code'] ?? $fresh->service_code),
                    'customer_no' => $this->customerNo($fresh),
                ];
            } else {
                $meta['provider_request'] = $meta['provider_request'] ?? [
                    'ref_id' => $refId,
                    'buyer_sku_code' => (string) $fresh->service_code,
                    'customer_no' => $this->customerNo($fresh),
                    'max_price' => $maxPrice,
                ];
            }
            $fresh->meta = $meta;

            if (in_array($fresh->status, [VipTransaction::STATUS_UNPAID, VipTransaction::STATUS_ERROR, VipTransaction::STATUS_CANCELED], true)) {
                $fresh->status = VipTransaction::STATUS_PENDING;
            }

            $this->writeDispatchRow($fresh, VipTransaction::DISPATCH_SENDING, ['attempts' => (int) ($dispatch['attempts'] ?? 0) + 1, 'reason' => null]);
            $fresh->save();
            $transaction->setRawAttributes($fresh->getAttributes(), true);
        });

        if ($blocked !== null) {
            throw $blocked;
        }
    }

    /**
     * customer_no untuk Digiflazz, dinormalisasi per input_type produk
     * (Pulsa/E-Money 08..., PLN digit, MLBB UserID+ZoneID, dll).
     */
    private function customerNo(VipTransaction $t): string
    {
        return CustomerNoFormatter::format($t);
    }

    private function send(VipTransaction $transaction): VipTransaction
    {
        $order = (array) data_get($transaction->meta, 'provider_request');
        $isPostpaid = ($order['commands'] ?? null) === 'pay-pasca';
        $isChecking = (bool) data_get($transaction->meta, 'provider_dispatch.checking', false);

        try {
            if ($isPostpaid) {
                $data = $isChecking
                    ? $this->client->checkPostpaidStatus($order)
                    : $this->client->payPostpaid($order);
            } else {
                $data = $this->client->transaction($order);
            }
        } catch (DigiflazzException $e) {
            if ($e->rc === null) {
                // Timeout / jaringan / respons tak terbaca: AMBIGU. Tidak ada ref_id baru,
                // tidak ada status error palsu; pemulihan = cek status dengan ref_id yang sama.
                $this->setDispatch($transaction, VipTransaction::DISPATCH_AMBIGUOUS, ['reason' => mb_substr(class_basename($e) . ': ' . $e->getMessage(), 0, 200)]);
                Log::warning("Pengiriman Digiflazz {$transaction->reference} ambigu; akan dicek ulang dengan ref_id yang sama.");

                throw new VipaymentDispatchBlockedException(
                    "Hasil pengiriman pesanan {$transaction->reference} ke Digiflazz belum pasti (timeout/jaringan). Sistem tidak membuat transaksi baru; cek status akan memakai ref_id yang sama.",
                    true,
                    $e
                );
            }

            // Guard internal (kredensial kosong, mode terkunci): request tidak keluar.
            $this->setDispatch($transaction, VipTransaction::DISPATCH_NOT_RECEIVED, ['reason' => mb_substr($e->getMessage(), 0, 200)]);

            throw new ProviderUnavailableException('Pengiriman ke Digiflazz belum bisa dilakukan saat ini.');
        }

        return $this->applyResult($transaction, $data, 'transaction');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function applyResult(VipTransaction $transaction, array $data, string $source, ?bool &$applied = null): VipTransaction
    {
        $rc = (string) ($data['rc'] ?? '');
        $status = strtolower((string) ($data['status'] ?? ''));
        $sn = trim((string) ($data['sn'] ?? ''));
        $message = trim((string) ($data['message'] ?? ''));
        $refId = (string) ($data['ref_id'] ?? '');

        // Respons harus milik ref_id kita; selain itu jangan dipercaya.
        if ($refId !== '' && $refId !== (string) $transaction->provider_ref_id) {
            $this->setDispatch($transaction, VipTransaction::DISPATCH_AMBIGUOUS, ['reason' => 'ref_id respons tidak cocok']);
            throw new VipaymentDispatchBlockedException('Respons Digiflazz tidak cocok dengan ref_id pesanan; ditahan untuk diperiksa admin.', true);
        }

        $price = isset($data['price']) ? (int) $data['price'] : 0;

        if ($status === 'sukses' || $rc === '00') {
            return $this->accept($transaction, $data, VipTransaction::STATUS_SUCCESS, $sn !== '' ? $sn : $message, $price, $applied);
        }

        if ($status === 'pending' || in_array($rc, self::PENDING_RC, true)) {
            return $this->accept($transaction, $data, VipTransaction::STATUS_PROCESSING, $message ?: null, $price, $applied);
        }

        // Callback "Gagal" selalu berarti transaksi sudah terbentuk (sebelumnya pending): final.
        if ($source === 'webhook' && $status === 'gagal') {
            return $this->accept($transaction, $data, VipTransaction::STATUS_ERROR, $this->safeNote($rc, $message), $price, $applied);
        }

        if ($status === 'gagal') {
            if ($rc === '49') {
                $this->setDispatch($transaction, VipTransaction::DISPATCH_AMBIGUOUS, ['reason' => 'RC 49: ref_id sudah dipakai dengan parameter lain', 'rc' => $rc]);
                throw new VipaymentDispatchBlockedException("Pesanan {$transaction->reference}: Digiflazz melaporkan ref_id tidak unik (RC 49). Periksa dashboard Digiflazz.", true);
            }

            if (in_array($rc, self::BALANCE_RC, true)) {
                $this->setDispatch($transaction, VipTransaction::DISPATCH_BALANCE, ['reason' => 'RC ' . $rc, 'rc' => $rc]);
                $this->saveProviderFields($transaction, $data);
                $this->flag($transaction, OrderAttention::PROVIDER_REJECTED, "Saldo/deposit Digiflazz kurang (RC {$rc}).");

                return $transaction->refresh();
            }

            if (in_array($rc, self::TRANSIENT_NOT_FORMED, true)) {
                $this->setDispatch($transaction, VipTransaction::DISPATCH_NOT_RECEIVED, ['reason' => 'RC ' . $rc, 'rc' => $rc]);
                $this->saveProviderFields($transaction, $data);

                return $transaction->refresh();
            }

            if (in_array($rc, self::REJECTED_NOT_FORMED, true)) {
                // Ditolak eksplisit, pasti tanpa transaksi: aman ditandai error & antrekan pending refund.
                $this->setDispatch($transaction, VipTransaction::DISPATCH_REJECTED, ['reason' => 'RC ' . $rc, 'rc' => $rc]);
                $this->saveProviderFields($transaction, $data);
                $note = $this->safeNote($rc, $message);
                $this->updater->markError($transaction, $note);
                $this->flag($transaction, OrderAttention::PROVIDER_REJECTED, "Digiflazz menolak pesanan (RC {$rc}).", false);
                app(\App\Services\Payment\TransactionRefundService::class)->queuePendingRefund(
                    $transaction->refresh(),
                    "Fulfillment Digiflazz ditolak final ({$note}).",
                    'digiflazz_rejected_not_formed'
                );

                return $transaction->refresh();
            }

            // Gagal dan transaksi terbentuk di Digiflazz (RC 01/02/5x/7x/84-86/...): final.
            return $this->accept($transaction, $data, VipTransaction::STATUS_ERROR, $this->safeNote($rc, $message), $price, $applied);
        }

        // Bentuk respons tak dikenal: jangan menebak.
        $this->setDispatch($transaction, VipTransaction::DISPATCH_AMBIGUOUS, ['reason' => 'respons tidak dikenal (RC ' . $rc . ')', 'rc' => $rc]);
        throw new VipaymentDispatchBlockedException("Respons Digiflazz untuk {$transaction->reference} tidak dikenali; ditahan untuk diperiksa admin.", true);
    }

    /** Transaksi terbentuk di Digiflazz: simpan provider_*, tandai accepted, terapkan status lewat TransactionUpdater. */
    private function accept(VipTransaction $transaction, array $data, string $status, ?string $note, int $price, ?bool &$applied = null): VipTransaction
    {
        $applied = false;

        // Satu-satunya tempat status berubah (kunci baris, cek ulang status final
        // di dalam transaksi yang sama sehingga callback/polling bersamaan tidak
        // dapat menimpa field provider maupun metadata transaksi final).
        $payload = ['status' => $status, 'note' => $note];
        if ($price > 0) {
            $payload['price'] = $price;
        }

        $this->updater->apply($transaction, $payload, function (VipTransaction $fresh) use ($data, &$applied) {
            $applied = true;
            $fresh->trx_id = $fresh->trx_id ?? $fresh->provider_ref_id;   // penanda "diterima provider" yang dipakai seluruh alur lama
            $this->fillProviderFields($fresh, $data);
            $this->writeDispatchRow($fresh, VipTransaction::DISPATCH_ACCEPTED, ['rc' => (string) ($data['rc'] ?? '')]);
            $fresh->meta = OrderAttention::resolveInMeta((array) $fresh->meta);
        });

        return $transaction->refresh();
    }

    private function saveProviderFields(VipTransaction $transaction, array $data): void
    {
        DB::transaction(function () use ($transaction, $data) {
            $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();
            if ($fresh) {
                $this->fillProviderFields($fresh, $data);
                $fresh->save();
                $transaction->setRawAttributes($fresh->getAttributes(), true);
            }
        });
    }

    /** Hanya field relevan; tidak pernah menyimpan username/sign/key. */
    private function fillProviderFields(VipTransaction $t, array $data): void
    {
        $t->provider_rc = $this->nullable($data['rc'] ?? null);
        $t->provider_message = $this->nullable($data['message'] ?? null) !== null ? mb_substr((string) $data['message'], 0, 500) : null;

        if (($sn = $this->nullable($data['sn'] ?? null)) !== null) {
            $t->provider_sn = $sn;
        }

        if (isset($data['buyer_last_saldo']) && is_numeric($data['buyer_last_saldo'])) {
            $t->buyer_last_saldo = max(0, (int) $data['buyer_last_saldo']);
        }

        $t->last_status_at = Carbon::now();
    }

    private function flag(VipTransaction $t, string $reason, string $detail, bool $alert = true): void
    {
        if ($t->channel === VipTransaction::CHANNEL_WEB) {
            app(OrderAttention::class)->flag($t, $reason, $detail, alert: $alert);
        }
    }

    private function safeNote(string $rc, string $message): string
    {
        return mb_substr(trim("RC {$rc}" . ($message !== '' ? ": {$message}" : '')), 0, 250);
    }

    private function nullable(mixed $v): ?string
    {
        $v = is_scalar($v) ? trim((string) $v) : '';

        return $v === '' ? null : $v;
    }

    /** @param array<string, mixed> $extra */
    private function writeDispatchRow(VipTransaction $t, string $state, array $extra = []): void
    {
        $meta = (array) ($t->meta ?? []);
        $prev = (array) ($meta['provider_dispatch'] ?? []);
        $meta['provider_dispatch'] = array_filter(
            array_merge($prev, ['state' => $state, 'at' => Carbon::now()->toIso8601String()], $extra),
            fn ($v) => $v !== null
        );
        $t->meta = $meta;
    }

    /** @param array<string, mixed> $extra */
    private function setDispatch(VipTransaction $t, string $state, array $extra = []): void
    {
        DB::transaction(function () use ($t, $state, $extra) {
            $fresh = VipTransaction::whereKey($t->getKey())->lockForUpdate()->first();
            if ($fresh && !$fresh->is_final) {
                $this->writeDispatchRow($fresh, $state, $extra);
                $fresh->save();
                $t->setRawAttributes($fresh->getAttributes(), true);
            }
        });
    }
}
