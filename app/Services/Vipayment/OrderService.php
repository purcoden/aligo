<?php

namespace App\Services\Vipayment;

use App\Mail\OrderFulfilledMail;
use App\Mail\PaymentRejectedByProviderMail;
use App\Mail\PaymentSettledAdminMail;
use App\Mail\ProviderBalanceShortageMail;
use App\Models\VipService;
use App\Services\Fulfillment\FulfillmentOutcome;
use App\Services\Payment\OrderAttention;
use App\Models\VipTransaction;
use App\Support\SafeMailLog;
use App\Support\TransactionalMailIdempotency;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

class OrderService
{
    /**
     * Batas waktu (detik) cek stok langsung di draft(). Jauh di bawah
     * VIPAYMENT_TIMEOUT: draft() berjalan di dalam lock anti-klik-ganda
     * CheckoutController (45 dtk) bersama panggilan Tripay (30 dtk), jadi
     * cek sampingan ini tidak boleh memakan jatah lock. Kalau lewat, gagal
     * terbuka (lihat assertStock()).
     */
    public const STOCK_CHECK_TIMEOUT = 8;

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
     * @param  bool                 $guardPrice Hanya jalur checkout storefront yang true:
     *                              input klien `expected_price` hanyalah pagar; bila tidak sama
     *                              dengan harga hasil perhitungan server, pesanan ditolak.
     *                              Harga selalu diputuskan server (sellPriceFor), bukan klien.
     */
    public function draft(VipService $service, array $input, array $attributes = [], bool $guardPrice = false, ?array $voucher = null): VipTransaction
    {
        $this->assertOrderable($service);

        $quantity = $this->resolveQuantity($service, $input);

        $this->assertMinimumOrder($service, $quantity);
        $this->assertStock($service, $quantity);

        $costPrice = $service->costPriceFor($quantity);
        $sellPrice = $service->sellPriceFor($quantity);
        $affiliateSnap = app(\App\Services\Affiliate\AffiliateService::class)
            ->snapshotForCustomer(isset($attributes['customer_id']) ? (int) $attributes['customer_id'] : null);

        $row = array_merge([
            'reference'              => VipTransaction::newReference(),
            'kind'                   => $service->kind,
            'provider'               => $service->provider ?: VipService::PROVIDER_VIPAYMENT,   // snapshot provider: menentukan adapter fulfillment
            'vip_service_id'         => $service->id,
            'service_code'           => $service->code,
            'service_name'           => $service->name,
            'target'                 => $this->resolveTarget($service, $input, $attributes),
            'zone'                   => $this->blankToNull($input['zone'] ?? null),
            'additional_data'        => $this->blankToNull($input['additional_data'] ?? null),
            'quantity'               => $quantity,
            'cost_price'             => $costPrice,
            'sell_price'             => $sellPrice,
            'margin_snapshot'        => $sellPrice - $costPrice,
            'affiliate_id'           => $affiliateSnap['affiliate_id'],
            'referral_code_snapshot' => $affiliateSnap['referral_code_snapshot'],
            'status'                 => VipTransaction::STATUS_PENDING,
            'payment_status'         => VipTransaction::PAY_MANUAL,
            'channel'                => VipTransaction::CHANNEL_ADMIN,
        ], $attributes);

        if (!$guardPrice) {
            if ($voucher === null) {
                return VipTransaction::create($row);
            }

            // Pesanan + voucher dalam satu transaksi: voucher ditolak = pesanan tidak terbentuk.
            return DB::transaction(function () use ($row, $voucher) {
                $transaction = VipTransaction::create($row);
                app(\App\Services\Voucher\VoucherService::class)->redeem($voucher, $transaction);

                return $transaction;
            });
        }

        // Cek stok provider di atas sengaja SEBELUM transaksi ini: panggilan HTTP tidak boleh
        // berada di dalam transaksi DB.
        return DB::transaction(function () use ($row, $input, $voucher) {
            $expected = $input['expected_price'] ?? null;

            if ($expected !== null && (int) $expected !== (int) $row['sell_price']) {
                throw new RuntimeException('Harga produk telah berubah dan pesanan tidak dibuat. Muat ulang halaman lalu coba lagi.');
            }

            $transaction = VipTransaction::create($row);

            // Voucher diterapkan SESUDAH pemeriksaan harga (expected_price) di atas,
            // di transaksi yang sama: gagal = seluruh pesanan dibatalkan.
            if ($voucher !== null) {
                app(\App\Services\Voucher\VoucherService::class)->redeem($voucher, $transaction);
            }

            return $transaction;
        }, 3);
    }

    /**
     * Jendela (detik) sebuah pengiriman berstatus `sending` dianggap masih
     * berjalan. Lebih lama dari timeout HTTP + margin kunci: proses yang mati
     * di tengah jalan meninggalkan `sending` yang kemudian dianggap AMBIGU.
     */
    public const SENDING_WINDOW_SECONDS = 300;

    /**
     * Kirim pesanan yang sudah dibuat ke provider.
     *
     * Jaminan utama: SATU transaksi lokal tidak pernah menghasilkan dua order
     * di provider. API VIP Reseller tidak menerima referensi klien
     * (idempotency key) dan status hanya bisa ditanya lewat trxid milik
     * provider — yang belum kita miliki sebelum balasan order diterima. Jadi
     * pencegahannya ada di sisi kita:
     *
     *  1. Sebelum request keluar, penanda `sending` disimpan di bawah kunci
     *     baris. Hanya satu proses yang bisa memegangnya.
     *  2. Bila request berujung ambigu (timeout, koneksi putus, HTTP error,
     *     balasan tak terbaca, atau proses mati), penanda menjadi `ambiguous`
     *     dan pengiriman berikutnya DITOLAK — tidak ada retry otomatis, tidak
     *     ada tombol "Kirim Ulang" — sampai operator memeriksa dashboard
     *     provider lalu memutuskannya (resolveDispatch()).
     *  3. Hanya penolakan eksplisit provider dan saldo kurang (keduanya pasti
     *     tanpa order) yang boleh dicoba lagi.
     *
     * Callback bisa tiba sebelum response order diproses; baris lokal sudah
     * ada dan ter-commit sebelum provider dipanggil.
     *
     * @throws VipaymentDispatchBlockedException bila pengiriman ditolak demi keamanan
     */
    public function fulfill(VipTransaction $transaction): VipTransaction
    {
        if ($transaction->trx_id !== null) {
            return $transaction;
        }

        // Routing berdasarkan provider yang dicatat saat pesanan dibuat. Tidak ada
        // fallback: provider tidak dikenal / dinonaktifkan = berhenti dengan error aman.
        $provider = (string) ($transaction->provider ?: VipService::PROVIDER_VIPAYMENT);

        if ($provider === VipService::PROVIDER_DIGIFLAZZ) {
            return app(\App\Services\Digiflazz\DigiflazzFulfillmentService::class)->fulfill($transaction);
        }

        if ($provider !== VipService::PROVIDER_VIPAYMENT || !config('vipayment.enabled')) {
            Log::warning("Pesanan {$transaction->reference} tidak diteruskan: provider '{$provider}' tidak aktif.");

            throw new \App\Services\ProviderUnavailableException(
                'Provider untuk produk ini sudah tidak digunakan, jadi pesanan tidak dapat diproses. Hubungi admin.'
            );
        }

        return $this->fulfillViaVipayment($transaction);
    }

    /** Jalur lama VIP Reseller; hanya terjangkau bila vipayment.enabled=true (default false). */
    private function fulfillViaVipayment(VipTransaction $transaction): VipTransaction
    {

        // Kunci per transaksi: callback Tripay, approve admin, rekonsiliasi, dan
        // tombol "Kirim Ulang" bisa tiba bersamaan. Yang kalah kunci tidak
        // mengirim apa pun — proses yang sedang berjalan yang bertanggung jawab.
        // Ini lapis pertama; lapis penentunya adalah claimDispatch() di bawah.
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
            // Sudah pernah diteruskan. Callback Tripay bisa tiba lebih dari
            // sekali; mengirim ulang order berarti dobel potong saldo.
            return $transaction;
        }

        $wasFinal = $transaction->is_final;
        $service  = $transaction->service;

        if ($service === null) {
            return $this->holdUnavailable(
                $transaction,
                new RuntimeException("Layanan untuk transaksi {$transaction->reference} sudah tidak ada.")
            );
        }

        try {
            $this->assertOrderable($service);
        } catch (RuntimeException $e) {
            return $this->holdUnavailable($transaction, $e);
        }

        // Kredensial kosong berarti request TIDAK pernah keluar — gagal di sini,
        // sebelum penanda `sending` dipasang, supaya tidak ditandai ambigu.
        if (!$this->client->isConfigured() && !$this->client->isSimulated()) {
            throw new RuntimeException('Kredensial VIP Reseller belum diisi. Lengkapi VIPAYMENT_API_ID dan VIPAYMENT_API_KEY pada file .env.');
        }

        if (!$this->claimDispatch($transaction)) {
            return $transaction;
        }

        try {
            $response = $this->dispatch($service, $transaction);
        } catch (VipaymentRejectedException $e) {
            // Saldo reseller habis bukan kesalahan pesanan. Pelanggan sudah
            // membayar lewat Tripay, jadi pesanannya dibiarkan `pending`
            // supaya bisa diteruskan ulang begitu saldo diisi — bukan ditandai
            // `error`, yang berarti gagal permanen.
            if ($this->isBalanceShortage($e->getMessage())) {
                $this->setDispatch($transaction, VipTransaction::DISPATCH_BALANCE, ['reason' => mb_substr($e->getMessage(), 0, 200)]);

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

            // Ditolak eksplisit oleh provider: dipastikan tidak memotong saldo,
            // jadi aman ditandai error dan boleh dicoba lagi oleh operator.
            $this->setDispatch($transaction, VipTransaction::DISPATCH_REJECTED, ['reason' => mb_substr($e->getMessage(), 0, 200)]);
            $this->updater->markError($transaction, $e->getMessage());

            // Kasus paling penting untuk diberi tahu: uang pelanggan sudah
            // masuk (channel web) tapi pesanannya ditolak provider.
            if ($transaction->channel === VipTransaction::CHANNEL_WEB) {
                $this->notifyRejected($transaction, $e->getMessage());

                // Email di atas sudah memberi tahu admin; penanda ini hanya
                // membuatnya terlihat di panel dan pada status pelanggan.
                app(OrderAttention::class)->flag($transaction, OrderAttention::PROVIDER_REJECTED, $e->getMessage(), alert: false);
            }

            throw $e;
        } catch (Throwable $e) {
            // Jaringan putus, timeout, HTTP error, atau balasan tak terbaca:
            // order MUNGKIN sudah diterima provider. Ditandai ambigu dan TIDAK
            // boleh dikirim ulang — tidak ada trxid yang bisa ditanyakan
            // statusnya, jadi hanya operator yang bisa memastikannya.
            report($e);

            $this->setDispatch($transaction, VipTransaction::DISPATCH_AMBIGUOUS, ['reason' => mb_substr(class_basename($e) . ': ' . $e->getMessage(), 0, 200)]);

            Log::critical("Pengiriman order {$transaction->reference} ke provider hasilnya tidak diketahui (ambigu). Tidak akan dikirim ulang otomatis.");

            throw new VipaymentDispatchBlockedException(
                "Pesanan {$transaction->reference} sudah dikirim ke provider tetapi jawabannya tidak diterima, "
                . 'jadi hasilnya belum pasti. Sistem tidak akan mengirim ulang otomatis supaya tidak terjadi order ganda. '
                . 'Cek riwayat transaksi di dashboard VIP Reseller, lalu tandai hasilnya di detail transaksi.',
                true,
                $e
            );
        }

        $fulfilled = $this->applyOrderResponse($transaction, $response);

        // Provider bisa langsung menjawab `success` pada response order (produk
        // instan). Hasil sudah ditulis di applyOrderResponse; email hasil tidak
        // boleh menunggu callback/polling yang tidak akan datang (status final
        // tidak dipoll lagi) — lihat notifyFulfilled().
        $justSucceeded = !$wasFinal && $fulfilled->status === VipTransaction::STATUS_SUCCESS;

        if ($fulfilled->trx_id === null) {
            // Provider menjawab sukses tetapi tanpa trxid: order ada di sana,
            // tapi kita tidak bisa melacaknya. Sama berbahayanya dengan ambigu.
            $this->setDispatch($fulfilled, VipTransaction::DISPATCH_AMBIGUOUS, ['reason' => 'Balasan sukses tanpa trxid.']);

            Log::critical("Provider menerima order {$fulfilled->reference} tanpa mengembalikan trxid. Perlu dicek manual.");

            return $fulfilled;
        }

        // Callback provider yang mendahului response ini tercatat yatim karena
        // trx_id belum ada saat itu. Putar sekarang (terverifikasi ke provider,
        // lewat TransactionUpdater) alih-alih menunggu cron orphans. Bila ini
        // membuat pesanan final, apply() sudah mengirim email hasilnya.
        $settledByReplay = !$fulfilled->is_final && $this->replayEarlyCallbacks($fulfilled);

        if ($justSucceeded) {
            $this->updater->notifyFinalStatus($fulfilled);
        }

        // Notifikasi "lunas & diproses" hanya untuk pesanan storefront yang
        // benar-benar melewati pembayaran Tripay. Order manual admin (channel
        // admin, payment_status manual) tidak lewat gateway sama sekali, jadi
        // frasa "pembayaran lunas" tidak relevan untuknya — lihat notifyFulfilled().
        if ($fulfilled->channel === VipTransaction::CHANNEL_WEB) {
            // Sudah final (dari response atau callback yatim): email hasil
            // sudah/akan terkirim, "sedang diproses" tidak boleh menyusul.
            $this->notifyFulfilled($fulfilled, $justSucceeded || $settledByReplay);
        }

        return $fulfilled;
    }

    /**
     * Terapkan callback yatim milik transaksi yang baru mendapat trx_id.
     * Best effort: trx_id dan status response sudah tersimpan, jadi kegagalan
     * di sini (provider tidak terjangkau, dsb.) tidak boleh menggagalkan
     * fulfill(); cron orphans/status tetap jaring pengamannya. Tidak pernah
     * mengirim order.
     *
     * @return bool true bila replay membuat transaksi menjadi final
     */
    private function replayEarlyCallbacks(VipTransaction $transaction): bool
    {
        try {
            // Reconciler bergantung pada OrderService, jadi diambil di sini
            // (bukan lewat konstruktor) supaya tidak melingkar.
            app(Reconciler::class)->replayOrphansFor($transaction);
        } catch (Throwable $e) {
            report($e);
            Log::warning("Replay callback awal untuk {$transaction->reference} gagal: {$e->getMessage()}");

            // Gagal setelah status final tersimpan (mis. pasca-commit) tetap
            // dihitung final supaya email "sedang diproses" tidak menyusul.
            return $transaction->is_final;
        }

        return $transaction->is_final;
    }

    /**
     * Pesanan LUNAS yang layanannya tidak bisa dikirim (nonaktif, kosong,
     * atau sudah dihapus).
     *
     * Order manual admin tetap melempar supaya operator melihat kegagalannya
     * langsung. Pesanan storefront tidak dilempar dan tidak dianggap gagal:
     * uangnya sudah masuk dan layanan bisa saja hanya kosong sesaat (sync
     * katalog per jam), jadi dibiarkan menunggu — tetapi tidak tanpa batas.
     * Kapan pertama kali terhambat dicatat di meta.fulfillment_block; setelah
     * config vipayment.unavailable_grace_minutes pesanan ditandai butuh
     * penanganan dan admin diberi tahu (dibatasi per OrderAttention).
     * Reconcile tetap mencoba lagi (pengecekan ini lokal, tanpa request ke
     * provider), dan begitu layanan tersedia pesanan berjalan seperti biasa.
     * Tidak ada refund maupun status gagal otomatis.
     */
    private function holdUnavailable(VipTransaction $transaction, RuntimeException $e): VipTransaction
    {
        // Hanya pesanan yang uangnya sudah masuk yang boleh ditahan. Yang belum
        // lunas (atau sudah dibatalkan/direfund) gagal seperti sebelumnya, tanpa
        // penanda maupun eskalasi.
        if ($transaction->channel !== VipTransaction::CHANNEL_WEB || !$transaction->is_settled) {
            throw $e;
        }

        $since = null;

        DB::transaction(function () use ($transaction, $e, &$since) {
            $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();

            if ($fresh === null || $fresh->trx_id !== null) {
                return;
            }

            $meta  = (array) ($fresh->meta ?? []);
            $block = (array) ($meta['fulfillment_block'] ?? []);
            $now   = Carbon::now();

            $block = [
                'reason'   => 'service_unavailable',
                'detail'   => mb_substr($e->getMessage(), 0, 200),
                'since'    => $block['since'] ?? $now->toIso8601String(),
                'last_at'  => $now->toIso8601String(),
                'attempts' => (int) ($block['attempts'] ?? 0) + 1,
            ];

            $meta['fulfillment_block'] = $block;
            $fresh->meta = $meta;
            $fresh->save();

            $since = Carbon::parse($block['since']);

            $transaction->setRawAttributes($fresh->getAttributes(), true);
        });

        Log::warning("Pesanan lunas {$transaction->reference} tertahan: layanan tidak tersedia ({$e->getMessage()}).");

        $grace = max(1, (int) config('vipayment.unavailable_grace_minutes', 30));

        if ($since !== null && $since->lte(Carbon::now()->subMinutes($grace))) {
            app(OrderAttention::class)->flag(
                $transaction,
                OrderAttention::SERVICE_UNAVAILABLE,
                "Layanan tidak tersedia sejak {$since->format('d/m/Y H:i')}: {$e->getMessage()}"
            );
        }

        return $transaction;
    }

    /**
     * Pasang penanda `sending` di bawah kunci baris — satu-satunya pintu masuk
     * ke request order. Mengembalikan false bila transaksi ternyata sudah punya
     * trx_id (proses lain menang lebih dulu).
     *
     * @throws VipaymentDispatchBlockedException
     */
    private function claimDispatch(VipTransaction $transaction): bool
    {
        $claimed = false;
        $blocked = null;

        DB::transaction(function () use ($transaction, &$claimed, &$blocked) {
            /** @var VipTransaction|null $fresh */
            $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();

            if ($fresh === null) {
                throw new VipaymentDispatchBlockedException('Transaksi tidak ditemukan.');
            }

            if ($fresh->trx_id !== null) {
                $transaction->setRawAttributes($fresh->getAttributes(), true);

                return;
            }

            // Uang harus sudah masuk (atau memang input admin). Pengaman ini
            // juga menahan pesanan yang dibatalkan/direfund agar tidak dikirim.
            if (!$fresh->is_settled) {
                throw new VipaymentDispatchBlockedException("Pesanan {$fresh->reference} belum lunas, tidak boleh diteruskan ke provider.");
            }

            $dispatch = (array) data_get($fresh->meta, 'provider_dispatch', []);
            $state    = $fresh->dispatch_state;

            if ($state === VipTransaction::DISPATCH_SENDING) {
                $at      = isset($dispatch['at']) ? Carbon::parse($dispatch['at']) : null;
                $running = $at !== null && $at->gt(Carbon::now()->subSeconds(self::SENDING_WINDOW_SECONDS));

                if ($running) {
                    throw new VipaymentDispatchBlockedException("Pesanan {$fresh->reference} sedang dikirim ke provider oleh proses lain. Tunggu sebentar.");
                }

                // Proses sebelumnya mati di tengah request: hasilnya tidak
                // diketahui, sama dengan ambigu. Disimpan di luar rollback
                // (lihat throw di bawah) supaya penandanya tidak hilang.
                $this->writeDispatch($fresh, VipTransaction::DISPATCH_AMBIGUOUS, ['reason' => 'Pengiriman sebelumnya terputus di tengah jalan.']);
                $fresh->save();
                $state = VipTransaction::DISPATCH_AMBIGUOUS;
            }

            if ($state !== null && !in_array($state, VipTransaction::DISPATCH_ALLOWED_TO_SEND, true)) {
                $transaction->setRawAttributes($fresh->getAttributes(), true);

                // Ditulis lewat variabel, bukan dilempar dari dalam transaksi:
                // melempar akan me-rollback penanda ambigu yang baru ditulis.
                $blocked = new VipaymentDispatchBlockedException(
                    "Pesanan {$fresh->reference} pernah dikirim ke provider dan hasilnya belum pasti — tidak dikirim ulang demi mencegah order ganda. "
                    . 'Cek dashboard VIP Reseller, lalu tandai hasilnya di detail transaksi.',
                    true
                );

                return;
            }

            // Percobaan ulang atas order yang dipastikan gagal/ditolak: buka
            // kembali status lokalnya. Hanya sampai di sini bila lunas, tanpa
            // trx_id, dan state pengiriman mengizinkan.
            if (in_array($fresh->status, [VipTransaction::STATUS_UNPAID, VipTransaction::STATUS_ERROR, VipTransaction::STATUS_CANCELED], true)) {
                $fresh->status = VipTransaction::STATUS_PENDING;
            }

            $attempts = (int) ($dispatch['attempts'] ?? 0) + 1;
            $this->writeDispatch($fresh, VipTransaction::DISPATCH_SENDING, ['attempts' => $attempts, 'reason' => null]);
            $fresh->save();

            $transaction->setRawAttributes($fresh->getAttributes(), true);
            $claimed = true;
        });

        if ($blocked !== null) {
            throw $blocked;
        }

        return $claimed;
    }

    /** Ubah penanda pengiriman di objek (tanpa menyimpan). */
    private function writeDispatch(VipTransaction $transaction, string $state, array $extra = []): void
    {
        $meta = (array) ($transaction->meta ?? []);
        $prev = (array) ($meta['provider_dispatch'] ?? []);

        $meta['provider_dispatch'] = array_filter(
            array_merge($prev, ['state' => $state, 'at' => Carbon::now()->toIso8601String()], $extra),
            fn($v) => $v !== null
        );

        $transaction->meta = $meta;
    }

    /** Simpan penanda pengiriman di bawah kunci baris (aman terhadap salinan usang). */
    private function setDispatch(VipTransaction $transaction, string $state, array $extra = []): void
    {
        DB::transaction(function () use ($transaction, $state, $extra) {
            $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();

            if ($fresh === null) {
                return;
            }

            $this->writeDispatch($fresh, $state, $extra);
            $fresh->save();

            $transaction->setRawAttributes($fresh->getAttributes(), true);
        });
    }

    /**
     * Keputusan operator atas pengiriman yang hasilnya ambigu, setelah memeriksa
     * dashboard provider:
     *
     *  - `received`     : provider MENERIMA order; wajib menyertakan trxid-nya.
     *                     Transaksi terhubung, statusnya ditarik lewat polling.
     *  - `not_received` : provider TIDAK menerima; pengiriman boleh dicoba lagi.
     *
     * @throws VipaymentDispatchBlockedException
     */
    public function resolveDispatch(VipTransaction $transaction, string $outcome, ?string $trxId = null, ?int $adminId = null): VipTransaction
    {
        DB::transaction(function () use ($transaction, $outcome, $trxId, $adminId) {
            $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();

            if ($fresh === null) {
                throw new VipaymentDispatchBlockedException('Transaksi tidak ditemukan.');
            }

            if ($fresh->trx_id !== null) {
                throw new VipaymentDispatchBlockedException('Transaksi ini sudah punya ID provider.');
            }

            if (!in_array($fresh->dispatch_state, [
                VipTransaction::DISPATCH_AMBIGUOUS,
                VipTransaction::DISPATCH_SENDING,
                VipTransaction::DISPATCH_ACCEPTED,
            ], true)) {
                throw new VipaymentDispatchBlockedException('Transaksi ini tidak sedang menunggu keputusan pengiriman.');
            }

            if ($outcome === 'received') {
                $trxId = trim((string) $trxId);

                if ($trxId === '') {
                    throw new VipaymentDispatchBlockedException('ID transaksi provider wajib diisi.');
                }

                if (VipTransaction::where('trx_id', $trxId)->whereKeyNot($fresh->getKey())->exists()) {
                    throw new VipaymentDispatchBlockedException('ID transaksi provider itu sudah dipakai transaksi lain.');
                }

                $fresh->trx_id = $trxId;

                if (!$fresh->is_final) {
                    $fresh->status = VipTransaction::STATUS_WAITING;
                }

                $this->writeDispatch($fresh, VipTransaction::DISPATCH_ACCEPTED, ['resolved_by' => $adminId, 'resolved' => 'received']);
            } elseif ($outcome === 'not_received') {
                if ($fresh->dispatch_state === VipTransaction::DISPATCH_ACCEPTED) {
                    // Provider menjawab sukses tanpa trxid — jangan dilepas.
                    throw new VipaymentDispatchBlockedException('Provider sudah menjawab sukses untuk pesanan ini; isi ID transaksi provider-nya.');
                }

                $this->writeDispatch($fresh, VipTransaction::DISPATCH_NOT_RECEIVED, ['resolved_by' => $adminId, 'resolved' => 'not_received']);
            } else {
                throw new VipaymentDispatchBlockedException('Keputusan tidak dikenal.');
            }

            $fresh->last_status_at = Carbon::now();
            $fresh->save();

            $transaction->setRawAttributes($fresh->getAttributes(), true);
        });

        return $transaction;
    }

    /**
     * Kirim konfirmasi ke pelanggan dan notifikasi ke admin setelah pesanan
     * storefront berhasil diteruskan ke provider. Kegagalan kirim email
     * dicatat ke log tapi tidak melempar — order sudah sah terkirim ke
     * provider di titik ini, gagal notifikasi bukan alasan untuk menganggap
     * fulfill() gagal.
     */
    private function notifyFulfilled(VipTransaction $transaction, bool $alreadySucceeded = false): void
    {
        try {
            // Pesanan yang sudah `success` mendapat email hasil (OrderStatusUpdatedMail);
            // "sedang diproses" di atasnya hanya menambah noise.
            if ($transaction->customer_email && !$alreadySucceeded) {
                TransactionalMailIdempotency::sendOnce(
                    TransactionalMailIdempotency::EVENT_PAYMENT_PAID,
                    $transaction,
                    fn () => Mail::to($transaction->customer_email)->send(new OrderFulfilledMail($transaction)),
                );
            }
        } catch (Throwable $e) {
            SafeMailLog::error('mail.order.fulfilled_customer_failed', $e, ['reference' => $transaction->reference]);
        }

        $adminEmail = config('mail-notifications.admin_email');

        if (! config('mail-notifications.admin_emails_enabled') || blank($adminEmail)) {
            return;
        }

        try {
            Mail::to($adminEmail, config('mail-notifications.admin_name'))
                ->send(new PaymentSettledAdminMail($transaction));
        } catch (Throwable $e) {
            SafeMailLog::error('mail.order.fulfilled_admin_failed', $e, ['reference' => $transaction->reference]);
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
        $adminEmail = config('mail-notifications.admin_email');

        if (! config('mail-notifications.admin_emails_enabled') || blank($adminEmail)) {
            return;
        }

        try {
            Mail::to($adminEmail, config('mail-notifications.admin_name'))
                ->send(new ProviderBalanceShortageMail($transaction, $reason));
        } catch (Throwable $e) {
            SafeMailLog::error('mail.order.balance_shortage_failed', $e, ['reference' => $transaction->reference]);
        }
    }

    private function notifyRejected(VipTransaction $transaction, string $reason): void
    {
        $adminEmail = config('mail-notifications.admin_email');

        if (! config('mail-notifications.admin_emails_enabled') || blank($adminEmail)) {
            return;
        }

        try {
            Mail::to($adminEmail, config('mail-notifications.admin_name'))
                ->send(new PaymentRejectedByProviderMail($transaction, $reason));
        } catch (Throwable $e) {
            SafeMailLog::error('mail.order.rejected_admin_failed', $e, ['reference' => $transaction->reference]);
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
            // Dikunci: callback/polling tidak boleh menimpa (atau tertimpa) tulisan ini.
            $fresh    = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first() ?? $transaction;
            $wasFinal = $fresh->is_final;

            $fresh->fill([
                'trx_id'         => $trxId ?? $fresh->trx_id,
                'note'           => $this->blankToNull(data_get($response, 'note')) ?? $fresh->note,
                'meta'           => array_merge($fresh->meta ?? [], $meta),
                'last_status_at' => Carbon::now(),
            ]);

            if ((int) data_get($response, 'price', 0) > 0) {
                $fresh->cost_price = (int) data_get($response, 'price');
            }

            // Callback bisa sudah mendahului dan menetapkan status final.
            // Response order tidak boleh memundurkannya kembali ke waiting.
            if (!$fresh->is_final) {
                $fresh->status = $status;
            }

            if ($trxId !== null) {
                $this->writeDispatch($fresh, VipTransaction::DISPATCH_ACCEPTED);

                // Order sudah di tangan provider: hambatan sebelumnya (layanan
                // kosong, ditolak, tertahan) sudah tidak berlaku.
                $fresh->meta = OrderAttention::resolveInMeta((array) $fresh->meta);
            }

            $fresh->save();

            // Sukses langsung dari response order: tulis hasil untuk pelanggan
            // dari note response ini (bukan note lama). Lihat FulfillmentOutcome.
            if (!$wasFinal && $fresh->status === VipTransaction::STATUS_SUCCESS) {
                app(FulfillmentOutcome::class)->recordSuccess($fresh, $this->blankToNull(data_get($response, 'note')));
            }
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

        if ($service->is_out_of_stock) {
            // Pesan ini sampai ke PELANGGAN: kode layanan cukup di log.
            Log::info("Pesanan ditolak, stok layanan tidak tersedia (layanan {$service->code}).");

            throw new RuntimeException('Produk ini sedang kosong. Silakan pilih nominal lain atau coba lagi nanti.');
        }

        // Produk tersedia di provider tetapi provider-nya belum boleh menerima pesanan
        // (Digiflazz sebelum fulfillment dibuka, VIPayment nonaktif): ditolak di backend
        // sehingga request langsung / manipulasi frontend tidak bisa melewatinya.
        if ($service->is_order_locked) {
            Log::info("Pesanan ditolak, pemesanan provider belum dibuka (layanan {$service->code}, provider {$service->provider}).");

            throw new RuntimeException('Pemesanan produk ini belum dibuka. Silakan coba lagi nanti.');
        }
    }

    /**
     * Cek stok LANGSUNG ke provider sebelum transaksi dibuat.
     *
     * Kolom `stock` hanya sebaik putaran rotasi terakhir (StockSync, hitungan
     * menit) — cukup untuk label di storefront, tidak cukup untuk menahan uang.
     * Layanan berstok itu jumlahnya sedikit (akun premium, voucher), jadi satu
     * request tambahan di sini murah dan hanya mengenai layanan yang memang
     * melacak stok; `stock_supported` null/false tidak menambah request sama
     * sekali.
     *
     * Dipanggil dari draft(), yaitu SEBELUM pembayaran — bukan di fulfill().
     * Menolak pesanan yang sudah dibayar karena stok habis meninggalkan
     * kewajiban refund; menolaknya sebelum bayar tidak.
     *
     * GAGAL TERBUKA: kalau providernya sendiri yang tidak bisa dihubungi,
     * pesanan tetap dilanjutkan. Penjualan tidak boleh berhenti gara-gara
     * pemeriksaan sampingan yang timeout, dan jalur fulfill() masih memeriksa
     * status layanan sekali lagi sebelum order benar-benar dikirim.
     */
    private function assertStock(VipService $service, int $quantity): void
    {
        if ($service->provider !== VipService::PROVIDER_VIPAYMENT || $service->kind !== VipService::KIND_GAME || $service->stock_supported !== true) {
            return;   // cek stok langsung hanya untuk VIP Reseller (nonaktif); stok Digiflazz dari sinkronisasi katalog
        }

        try {
            $row = $this->client->gameStock($service->code, self::STOCK_CHECK_TIMEOUT);
        } catch (VipaymentRejectedException $e) {
            // Provider menjawab bahwa layanan ini tidak punya stok terlacak —
            // kebalikan dari kondisi habis. Catat supaya rotasi tidak terus
            // menanyakannya, lalu lanjutkan.
            $service->forceFill(['stock' => null, 'stock_supported' => false, 'stock_checked_at' => now()])->saveQuietly();

            return;
        } catch (Throwable $e) {
            report($e);

            return;
        }

        $value     = data_get($row, 'stock');
        $remaining = is_numeric($value) ? (int) $value : null;

        if ($remaining === null) {
            return;
        }

        // Angka segar ini langsung disimpan: pelanggan berikutnya melihat sisa
        // yang benar tanpa menunggu giliran rotasi.
        $service->forceFill([
            'stock'            => $remaining,
            'stock_supported'  => true,
            'stock_checked_at' => now(),
            'status'           => $remaining > 0 ? $service->status : 'empty',
        ])->saveQuietly();

        // Pesan ini sampai ke PELANGGAN: tanpa kode layanan dan tanpa angka
        // stok. Detail internalnya cukup di log.
        if ($remaining <= 0) {
            Log::info("Pesanan ditolak, stok habis (layanan {$service->code}).");

            throw new RuntimeException('Produk ini sedang kosong. Silakan pilih nominal lain atau coba lagi nanti.');
        }

        if ($remaining < $quantity) {
            Log::info("Pesanan ditolak, stok tidak cukup (layanan {$service->code}): sisa {$remaining}, diminta {$quantity}.");

            throw new RuntimeException('Jumlah pesanan melebihi stok yang tersedia. Silakan kurangi jumlah pesanan.');
        }
    }

    private function assertMinimumOrder(VipService $service, int $quantity): void
    {
        $minValue = $service->minOrderValue();

        if ($minValue <= 0 || $service->sellPriceFor($quantity) >= $minValue) {
            return;
        }

        $minQty = number_format($service->minQuantityForMinOrder(), 0, ',', '.');

        throw new RuntimeException(
            'Total pesanan minimal Rp' . number_format($minValue, 0, ',', '.')
            . ". Jumlah minimal untuk layanan ini adalah {$minQty}."
        );
    }

    /** @param array<string, mixed> $input */
    private function resolveQuantity(VipService $service, array $input): int
    {
        if ($service->kind === VipService::KIND_PREPAID) {
            return 1;
        }

        $quantity = max(1, (int) ($input['quantity'] ?? 1));

        // Order game reguler mengirim SATU unit ke provider (hanya joki dan
        // sosial media yang membawa quantity). Harga dikali quantity tanpa
        // fulfillment yang sepadan berarti pelanggan bayar N kali, terima sekali.
        if ($service->kind === VipService::KIND_GAME && !data_get($service->meta, 'joki') && $quantity > 1) {
            throw new RuntimeException('Layanan ini hanya bisa dipesan 1 unit per transaksi. Buat pesanan terpisah untuk jumlah lebih.');
        }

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
