<?php

namespace App\Services\Payment;

use App\Mail\ManualTransferProofReceivedMail;
use App\Mail\ManualTransferProofSubmittedMail;
use App\Mail\ManualTransferRejectedMail;
use App\Mail\OrderFulfilledMail;
use App\Models\DuitkuCallback;
use App\Models\ManualTransferAccount;
use App\Models\PaymentSetting;
use App\Models\TripayCallback;
use App\Models\User;
use App\Models\VipTransaction;
use App\Services\Duitku\DuitkuAmbiguousException;
use App\Services\Duitku\DuitkuCallbackRetryException;
use App\Services\Duitku\DuitkuClient;
use App\Services\Duitku\DuitkuException;
use App\Services\Tripay\TripayAmbiguousException;
use App\Services\Tripay\TripayClient;
use App\Services\Vipayment\OrderService;
use App\Support\SafeMailLog;
use App\Services\Vipayment\VipaymentDispatchBlockedException;
use App\Support\PaymentChannelCatalog;
use App\Support\TransactionalMailIdempotency;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Pembayaran multi-kanal lewat Tripay closed payment (VA, gerai retail,
 * QRIS, e-wallet) + pembayaran manual (transfer bank & QRIS statis) tanpa
 * gateway.
 *
 * Kanal dipilih pelanggan di halaman produk SEBELUM tagihan terbit karena
 * tiap grup kanal punya minimal transaksi & biaya layanan sendiri (lihat
 * PaymentSetting). Detail bayar (nomor VA / kode bayar / QR / link) dirender
 * di halaman /pembayaran/{reference} milik sendiri.
 */
class PaymentService
{
    /** `meta` pesanan yang tagihannya belum bisa dipastikan (create Tripay tak pasti). */
    public const CREATE_PENDING_KEY = 'gateway_create_pending';

    /** Kunci `meta` milik tagihan gateway — diganti tiap percobaan bayar. */
    private const GATEWAY_META_KEYS = [
        'tripay_reference', 'duitku_reference', 'va_number', 'va_bank', 'payment_code', 'store',
        'qr_string', 'qr_code_url', 'checkout_url', 'pay_url', 'instructions',
        self::CREATE_PENDING_KEY,
    ];

    /**
     * Bukti & verifikasi pembayaran manual dikosongkan setiap tagihan manual
     * diterbitkan, supaya tidak ada sisa data dari percobaan sebelumnya.
     */
    private const MANUAL_PROOF_RESET = [
        'payment_proof_path'        => null,
        'payment_proof_uploaded_at' => null,
        'transfer_sender_name'      => null,
        'transfer_sender_bank'      => null,
        'transfer_amount'           => null,
        'transferred_at'            => null,
        'transfer_note'             => null,
        'payment_verified_by'       => null,
        'payment_verified_at'       => null,
        'payment_reject_reason'     => null,
    ];

    /** Status pembayaran yang sudah ditutup (gagal/kedaluwarsa). */
    private const CLOSED_STATUSES = [VipTransaction::PAY_FAILED, VipTransaction::PAY_EXPIRED];

    private readonly DuitkuClient $duitku;

    public function __construct(
        private readonly TripayClient $tripay,
        private readonly OrderService $orders,
        ?DuitkuClient $duitku = null,
    ) {
        $this->duitku = $duitku ?? app(DuitkuClient::class);
    }

    /**
     * Hitung biaya layanan & kelayakan minimal transaksi untuk satu grup
     * kanal, TANPA menyentuh database. Dipanggil dua kali dengan input yang
     * sama: sekali oleh storefront untuk menampilkan biaya sebelum checkout,
     * sekali lagi oleh charge() sesaat sebelum charge sungguhan — supaya
     * pelanggan tidak bisa mengubah fee dari sisi klien.
     *
     * @return array{eligible: bool, fee: int, total: int, min_amount: int, message: ?string}
     */
    public function quote(string $group, int $baseAmount, ?string $methodCode = null): array
    {
        $groupConfig = config("payment_channels.groups.{$group}");

        if ($groupConfig === null) {
            throw new InvalidArgumentException("Grup kanal pembayaran tidak dikenal: {$group}");
        }

        if ($group === VipTransaction::GROUP_MANUAL_TRANSFER) {
            return ['eligible' => true, 'fee' => 0, 'total' => $baseAmount, 'min_amount' => 0, 'message' => null];
        }

        $settings    = PaymentSetting::current();
        $settingsKey = $groupConfig['settings_key'];
        $minAmount   = $settings->minAmountFor($settingsKey);
        $fee         = $settings->feeFor($settingsKey, $baseAmount, $methodCode);
        $eligible    = $baseAmount >= $minAmount;

        return [
            'eligible'   => $eligible,
            'fee'        => $fee,
            'total'      => $baseAmount + $fee,
            'min_amount' => $minAmount,
            'message'    => $eligible ? null : 'Minimal transaksi untuk metode ini Rp' . number_format($minAmount, 0, ',', '.') . '.',
        ];
    }

    /**
     * Terbitkan pembayaran untuk transaksi pada kanal yang sudah dipilih
     * pelanggan. Transfer/QRIS manual: tanpa panggilan gateway. Kanal lain:
     * transaction/create Tripay, detail bayarnya disimpan ke `meta`.
     *
     * @return array<string, mixed>
     */
    public function charge(
        VipTransaction $transaction,
        string $group,
        string $methodCode,
        ?ManualTransferAccount $manualAccount = null,
        ?int $preferredUniqueCode = null,
        ?string $reservationOwnerId = null
    ): array {
        if ($transaction->is_settled) {
            throw new RuntimeException("Transaksi {$transaction->reference} sudah lunas.");
        }

        $quote = $this->quote($group, (int) $transaction->sell_price, $methodCode);

        if (!$quote['eligible']) {
            throw new RuntimeException($quote['message']);
        }

        if ($group === VipTransaction::GROUP_MANUAL_TRANSFER) {
            return $this->beginManualTransfer($transaction, $manualAccount, $preferredUniqueCode, $reservationOwnerId);
        }

        if ($group === VipTransaction::GROUP_QRIS_MANUAL) {
            return $this->beginQrisManual($transaction, $quote, $preferredUniqueCode, $reservationOwnerId);
        }

        if (PaymentChannelCatalog::activeGateway() === VipTransaction::GATEWAY_DUITKU) {
            return $this->chargeWithDuitku($transaction, $group, $methodCode, $quote);
        }

        $method      = config("payment_channels.groups.{$group}.methods.{$methodCode}");
        $channelCode = is_array($method) ? PaymentChannelCatalog::resolveTripayCode($method) : null;

        if ($channelCode === null) {
            throw new InvalidArgumentException("Metode pembayaran tidak dikenal: {$group}.{$methodCode}");
        }

        // Batas nominal channel Tripay berlaku untuk total tagihan. Ditolak di
        // sini dengan pesan jelas, bukan dibiarkan ditolak Tripay dengan pesan
        // generik.
        $limits = PaymentChannelCatalog::tripayLimits($method);

        if ($limits['min'] !== null && $quote['total'] < $limits['min']) {
            throw new RuntimeException('Minimal pembayaran dengan ' . $method['label'] . ' Rp' . number_format($limits['min'], 0, ',', '.') . '. Pilih metode lain.');
        }

        if ($limits['max'] !== null && $quote['total'] > $limits['max']) {
            throw new RuntimeException('Maksimal pembayaran dengan ' . $method['label'] . ' Rp' . number_format($limits['max'], 0, ',', '.') . '. Pilih metode lain.');
        }

        $attempt     = (int) $transaction->payment_attempt + 1;
        $merchantRef = $transaction->reference . '-' . $attempt;
        $expiresAt   = Carbon::now()->addMinutes(max(5, (int) config('tripay.expiry_minutes', 60)));

        try {
            $data = $this->tripay->createTransaction([
                'method'         => $channelCode,
                'merchant_ref'   => $merchantRef,
                'amount'         => $quote['total'],
                'customer_name'  => $transaction->customer_name ?: 'Pelanggan ALIGO',
                'customer_email' => $transaction->customer_email ?: config('mail-notifications.admin_email'),
                'customer_phone' => $transaction->customer_phone,
                'order_items'    => $this->orderItems($transaction, $quote['total']),
                'callback_url'   => route('webhooks.tripay'),
                'return_url'     => route('storefront.payment.show', $transaction->reference),
                'expired_time'   => $expiresAt->timestamp,
            ]);
        } catch (TripayAmbiguousException $e) {
            // Timeout/koneksi putus/5xx: tagihan MUNGKIN sudah terbentuk. Jangan
            // dianggap gagal dan jangan buat tagihan kedua; periksa dulu.
            $data = $this->recoverAmbiguousCreate($transaction, $e, $merchantRef, $attempt, $group, $methodCode, $channelCode, $quote, $expiresAt);
        }

        $meta = $this->extractChannelMeta($data, $group, $methodCode);

        // Tripay adalah sumber kebenaran expired_time; jatuh ke nilai lokal
        // bila respons tidak menyertakannya. Zona waktu WAJIB eksplisit:
        // Carbon 3 membuat createFromTimestamp() dalam UTC, dan kolom datetime
        // disimpan tanpa zona — tanpa ini batas bayar mundur 7 jam (WIB).
        $expiredTime = (int) data_get($data, 'expired_time');

        $attributes = [
            'payment_status'        => VipTransaction::PAY_UNPAID,
            'payment_gateway'       => VipTransaction::GATEWAY_TRIPAY,
            'payment_group'         => $group,
            'payment_channel_code'  => $methodCode,
            'payment_method'        => $channelCode,
            'payment_reference'     => $merchantRef,
            'payment_attempt'       => $attempt,
            'payment_fee'           => $quote['fee'],
            'payment_amount'        => $quote['total'],
            'payment_expired_at'    => $expiredTime > 0 ? Carbon::createFromTimestamp($expiredTime, config('app.timezone')) : $expiresAt,
            'status'                => VipTransaction::STATUS_UNPAID,
            // Detail kanal percobaan sebelumnya dibuang supaya halaman bayar
            // tidak menampilkan nomor VA / QR yang sudah tidak berlaku.
            'meta'                  => array_merge(
                array_diff_key($transaction->meta ?? [], array_flip(self::GATEWAY_META_KEYS)),
                $meta
            ),
        ];

        // Tagihan Tripay SUDAH terbentuk di titik ini. Bila menyimpannya ke database
        // gagal (deadlock, koneksi putus), pesanan TIDAK boleh dibuang: callback lunas
        // hanya menemukan pesanan lewat payment_reference. Coba sekali lagi; kalau tetap
        // gagal, simpan versi minimal bertanda "create pending" supaya tripay:reconcile
        // bisa mengadopsi tagihannya, lalu hentikan checkout tanpa menghapus draft.
        try {
            $transaction->update($attributes);
        } catch (Throwable $first) {
            report($first);

            try {
                $transaction->update($attributes);
            } catch (Throwable $second) {
                report($second);

                try {
                    $transaction->update([
                        'payment_status'       => VipTransaction::PAY_UNPAID,
                        'payment_gateway'      => VipTransaction::GATEWAY_TRIPAY,
                        'payment_group'        => $group,
                        'payment_channel_code' => $methodCode,
                        'payment_method'       => $channelCode,
                        'payment_reference'    => $merchantRef,
                        'payment_attempt'      => $attempt,
                        'payment_fee'          => $quote['fee'],
                        'payment_amount'       => $quote['total'],
                        'payment_expired_at'   => $expiresAt,
                        'status'               => VipTransaction::STATUS_UNPAID,
                        'meta'                 => array_merge($transaction->meta ?? [], [self::CREATE_PENDING_KEY => Carbon::now()->toIso8601String()]),
                    ]);
                } catch (Throwable $third) {
                    report($third);
                }

                Log::critical("Tagihan Tripay {$merchantRef} (ref " . data_get($data, 'reference') . ") terbentuk tetapi gagal disimpan ke pesanan {$transaction->reference}. Pesanan ditahan; periksa dengan tripay:reconcile.");

                throw new PaymentPendingVerificationException($second);
            }
        }

        return $meta;
    }

    /**
     * transaction/create tidak pasti hasilnya. Tanya Tripay lewat merchant_ref:
     *
     *  - tagihan ada & cocok  -> dipakai (pesanan tetap bisa dibayar);
     *  - Tripay memastikan tidak ada -> gagal biasa (pemanggil menghapus draft);
     *  - tidak bisa dipastikan -> pesanan DITAHAN (bukan dihapus, bukan dianggap
     *    lunas) supaya callback/tripay:reconcile dapat menemukannya nanti.
     *
     * @param  array{eligible: bool, fee: int, total: int, min_amount: int, message: ?string} $quote
     * @return array<string, mixed> data tagihan Tripay (seperti respons create)
     */
    private function recoverAmbiguousCreate(
        VipTransaction $transaction,
        TripayAmbiguousException $cause,
        string $merchantRef,
        int $attempt,
        string $group,
        string $methodCode,
        string $channelCode,
        array $quote,
        Carbon $expiresAt,
    ): array {
        Log::warning("Pembuatan tagihan Tripay {$merchantRef} tidak pasti ({$cause->getMessage()}); memeriksa lewat merchant_ref.");

        try {
            $data = $this->lookupInvoice($merchantRef);
        } catch (Throwable $lookupFailure) {
            report($lookupFailure);

            $transaction->update([
                'payment_status'       => VipTransaction::PAY_UNPAID,
                'payment_gateway'      => VipTransaction::GATEWAY_TRIPAY,
                'payment_group'        => $group,
                'payment_channel_code' => $methodCode,
                'payment_method'       => $channelCode,
                'payment_reference'    => $merchantRef,
                'payment_attempt'      => $attempt,
                'payment_fee'          => $quote['fee'],
                'payment_amount'       => $quote['total'],
                'payment_expired_at'   => $expiresAt,
                'status'               => VipTransaction::STATUS_UNPAID,
                'meta'                 => array_merge($transaction->meta ?? [], [self::CREATE_PENDING_KEY => Carbon::now()->toIso8601String()]),
            ]);

            Log::critical("Tagihan Tripay {$merchantRef} belum bisa dipastikan; pesanan {$transaction->reference} ditahan menunggu tripay:reconcile.");

            throw new PaymentPendingVerificationException($cause);
        }

        if ($data === null) {
            throw new RuntimeException(PaymentPendingVerificationException::CUSTOMER_MESSAGE, 0, $cause);
        }

        // Ada tetapi tidak cocok dengan tagihan kita: jangan dipakai, jangan diabaikan.
        if ((int) data_get($data, 'amount') !== (int) $quote['total']) {
            Log::critical("Tagihan Tripay {$merchantRef} ditemukan dengan nominal berbeda; tidak dipakai.");

            throw new PaymentPendingVerificationException($cause);
        }

        return $data;
    }

    /**
     * Tagihan Tripay untuk merchant_ref ini yang masih bisa dipakai (UNPAID/PAID),
     * lengkap dengan detail bayar. Null = pasti tidak ada / sudah mati.
     * Exception = belum bisa dipastikan.
     *
     * @return array<string, mixed>|null
     */
    private function lookupInvoice(string $merchantRef): ?array
    {
        $row = $this->tripay->findByMerchantRef($merchantRef);

        if ($row === null) {
            return null;
        }

        $detail = $this->tripay->transactionDetail((string) data_get($row, 'reference'));

        if ((string) data_get($detail, 'merchant_ref') !== $merchantRef) {
            throw new RuntimeException('merchant_ref detail tidak cocok.');
        }

        return in_array(strtoupper((string) data_get($detail, 'status')), ['UNPAID', 'PAID'], true) ? $detail : null;
    }

    /**
     * Selesaikan pesanan yang ditahan karena create Tripay tak pasti
     * (`meta.gateway_create_pending`). Dipanggil oleh tripay:reconcile dan oleh
     * checkout yang diulang dengan kunci idempotency yang sama.
     *
     * Hasil: 'adopted' = tagihan ternyata ada dan kini terpasang di pesanan;
     * 'absent' = Tripay memastikan tidak ada, pesanan ditutup dan kunci dilepas;
     * 'unknown' = masih belum bisa dipastikan, tidak diubah.
     */
    public function recoverPendingCreate(VipTransaction $transaction): string
    {
        if ($transaction->payment_gateway === VipTransaction::GATEWAY_DUITKU) {
            return $this->recoverPendingDuitkuCreate($transaction);
        }

        $merchantRef = (string) $transaction->payment_reference;

        if ($merchantRef === '' || !data_get($transaction->meta, self::CREATE_PENDING_KEY)) {
            return 'unknown';
        }

        try {
            $data = $this->lookupInvoice($merchantRef);
        } catch (Throwable $e) {
            report($e);

            return 'unknown';
        }

        return DB::transaction(function () use ($transaction, $data) {
            $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();

            if ($fresh === null || !data_get($fresh->meta, self::CREATE_PENDING_KEY) || $fresh->trx_id !== null) {
                return 'unknown';
            }

            $meta = array_diff_key($fresh->meta ?? [], [self::CREATE_PENDING_KEY => true]);

            if ($data === null) {
                // Pasti tidak ada tagihan: tutup, dan lepaskan kunci supaya pelanggan bisa memesan lagi.
                $fresh->update([
                    'payment_status' => VipTransaction::PAY_EXPIRED,
                    'status'         => VipTransaction::STATUS_CANCELED,
                    'note'           => 'Tagihan pembayaran tidak terbentuk.',
                    'checkout_key'   => null,
                    'meta'           => $meta,
                ]);

                $transaction->setRawAttributes($fresh->getAttributes(), true);

                return 'absent';
            }

            $expiredTime = (int) data_get($data, 'expired_time');

            $fresh->update([
                'payment_expired_at' => $expiredTime > 0 ? Carbon::createFromTimestamp($expiredTime, config('app.timezone')) : $fresh->payment_expired_at,
                'meta'               => array_merge($meta, $this->extractChannelMeta($data, (string) $fresh->payment_group, (string) $fresh->payment_channel_code)),
            ]);

            $transaction->setRawAttributes($fresh->getAttributes(), true);

            return 'adopted';
        });
    }

    /**
     * Tripay mewajibkan total order_items sama dengan amount, jadi biaya
     * layanan (bila ada) ikut sebagai baris tersendiri.
     *
     * @return array<int, array<string, mixed>>
     */
    private function orderItems(VipTransaction $transaction, int $grossAmount): array
    {
        $items = [[
            'sku'      => mb_substr((string) $transaction->service_code, 0, 50),
            'name'     => mb_substr(\App\Support\ServiceLabel::clean($transaction->service_name), 0, 100),
            'price'    => (int) $transaction->sell_price,
            'quantity' => 1,
        ]];

        $fee = $grossAmount - (int) $transaction->sell_price;

        if ($fee > 0) {
            $items[] = [
                'sku'      => 'BIAYA-LAYANAN',
                'name'     => 'Biaya Layanan',
                'price'    => $fee,
                'quantity' => 1,
            ];
        }

        return $items;
    }

    /**
     * Detail bayar dari respons transaction/create untuk halaman
     * /pembayaran/{reference}.
     *
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function extractChannelMeta(array $data, string $group, string $methodCode): array
    {
        $payCode = data_get($data, 'pay_code');

        return array_filter([
            'tripay_reference' => data_get($data, 'reference'),
            'va_number'        => $group === VipTransaction::GROUP_VIRTUAL_ACCOUNT ? $payCode : null,
            'va_bank'          => $group === VipTransaction::GROUP_VIRTUAL_ACCOUNT ? $methodCode : null,
            'payment_code'     => $group === VipTransaction::GROUP_CSTORE ? $payCode : null,
            'store'            => $group === VipTransaction::GROUP_CSTORE ? $methodCode : null,
            'qr_string'        => data_get($data, 'qr_string'),
            'qr_code_url'      => data_get($data, 'qr_url'),
            'checkout_url'     => data_get($data, 'checkout_url'),
            'pay_url'          => data_get($data, 'pay_url'),
            'instructions'     => data_get($data, 'instructions') ?: null,
        ], fn($v) => $v !== null && $v !== '');
    }

    // ------------------------------------------------------------------
    // Pembayaran manual (transfer bank & QRIS statis) — tidak lewat gateway
    // ------------------------------------------------------------------

    /**
     * Terbitkan tagihan QRIS manual: QR statis milik merchant, tanpa charge
     * ke gateway. Berkas QR-nya DIPOTRET ke `meta` saat tagihan terbit —
     * bukan dibaca ulang dari PaymentSetting saat halaman pembayaran dibuka
     * — supaya pesanan yang sedang berjalan tetap menampilkan QR yang sama
     * dengan yang dilihat pelanggan saat checkout, walau admin menggantinya
     * di tengah jalan.
     *
     * @param array{eligible: bool, fee: int, total: int, min_amount: int, message: ?string} $quote
     * @return array<string, mixed>
     */
    private function beginQrisManual(VipTransaction $transaction, array $quote, ?int $preferredUniqueCode = null, ?string $reservationOwnerId = null): array
    {
        $settings = PaymentSetting::current();

        if (!$settings->isActive('qris_manual')) {
            throw new RuntimeException('Pembayaran QRIS manual sedang tidak tersedia. Pilih metode lain.');
        }

        $minutes = max(15, (int) config('payment.qris_manual_expiry_minutes', 180));

        $meta = array_filter([
            'qris_manual_image_url'     => $settings->qris_manual_image_url,
            'qris_manual_merchant_name' => $settings->qris_manual_merchant_name,
            'qris_manual_nmid'          => $settings->qris_manual_nmid,
            'qris_manual_note'          => $settings->qris_manual_note,
        ], fn($v) => $v !== null && $v !== '');

        $this->chargeManualWithUniqueCode(
            $transaction,
            VipTransaction::GROUP_QRIS_MANUAL,
            null,
            $quote['total'],
            self::MANUAL_PROOF_RESET + [
                'payment_status'            => VipTransaction::PAY_UNPAID,
                'payment_gateway'           => 'qris_manual',
                'payment_group'             => VipTransaction::GROUP_QRIS_MANUAL,
                'payment_channel_code'      => 'qris_manual',
                'payment_reference'         => $transaction->reference,
                'payment_fee'               => $quote['fee'],
                'payment_expired_at'        => Carbon::now()->addMinutes($minutes),
                'status'                    => VipTransaction::STATUS_UNPAID,
                'meta'                      => array_merge($transaction->meta ?? [], $meta),
            ],
            $preferredUniqueCode,
            $reservationOwnerId
        );

        return $meta;
    }

    /** @return array{} */
    private function beginManualTransfer(VipTransaction $transaction, ?ManualTransferAccount $account, ?int $preferredUniqueCode = null, ?string $reservationOwnerId = null): array
    {
        if ($account === null || !$account->is_active) {
            throw new RuntimeException('Rekening transfer manual tidak tersedia. Pilih metode lain.');
        }

        $minutes = max(60, (int) config('payment.manual_transfer_expiry_minutes', 1440));

        $this->chargeManualWithUniqueCode(
            $transaction,
            VipTransaction::GROUP_MANUAL_TRANSFER,
            $account->id,
            (int) $transaction->sell_price,
            self::MANUAL_PROOF_RESET + [
                'payment_status'             => VipTransaction::PAY_UNPAID,
                'payment_gateway'            => 'manual_transfer',
                'payment_group'              => VipTransaction::GROUP_MANUAL_TRANSFER,
                'payment_channel_code'       => 'manual',
                'payment_reference'          => $transaction->reference,
                'payment_fee'                => 0,
                'manual_transfer_account_id' => $account->id,
                'payment_expired_at'         => Carbon::now()->addMinutes($minutes),
                'status'                     => VipTransaction::STATUS_UNPAID,
            ],
            $preferredUniqueCode,
            $reservationOwnerId
        );

        return [];
    }

    /**
     * Tetapkan kode unik (1..manual_unique_code_max) ke payment_amount
     * supaya transaksi manual yang sedang aktif tidak pernah punya nominal
     * persis sama dengan transaksi manual aktif lain di scope yang sama —
     * memudahkan admin mencocokkan mutasi rekening/QRIS. Kode DITAMBAHKAN
     * ke $baseTotal (base harga + fee), bukan menggantikannya, dan
     * disimpan terpisah di payment_unique_code/payment_unique_scope
     * (bukan cuma dilipat ke payment_amount) supaya:
     *  - getTransferDifferenceAttribute() tetap benar tanpa perubahan
     *    (selisih dihitung dari payment_amount yang sudah termasuk kode);
     *  - kode bisa dicek/dilepas terpisah dari nominal historisnya.
     *
     * Scope pool-nya beda per grup: QRIS Manual global (satu QR statis
     * untuk semua orang, konstanta 0), Transfer Manual per rekening
     * tujuan (admin mencocokkan mutasi per rekening, jadi dua transaksi
     * ke rekening berbeda aman berbagi kode yang sama).
     *
     * Race condition (dua checkout bersamaan di scope sama): index unik
     * `vip_transactions_unique_code_scope_unique` adalah penjamin
     * sebenarnya — percobaan di sini cuma optimasi supaya jarang harus
     * retry. Kalau tetap kena duplicate-key (lawannya menang duluan),
     * coba lagi dengan kandidat baru hingga 5 kali.
     *
     * @param array<string, mixed> $fields Field lain yang ikut di-update dalam SATU query yang sama (atomik).
     */
    private function chargeManualWithUniqueCode(
        VipTransaction $transaction,
        string $group,
        ?int $manualAccountId,
        int $baseTotal,
        array $fields,
        ?int $preferredUniqueCode = null,
        ?string $reservationOwnerId = null
    ): void {
        $scope   = $group === VipTransaction::GROUP_QRIS_MANUAL ? 0 : $manualAccountId;
        $maxCode = max(1, (int) config('payment.manual_unique_code_max', 999));

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $code = $scope !== null
                ? $this->pickAvailableUniqueCode(
                    $group,
                    $scope,
                    $maxCode,
                    $transaction->id,
                    $attempt === 1 ? $preferredUniqueCode : null,
                    $reservationOwnerId
                )
                : null;

            $payload = $fields + [
                'payment_unique_code'  => $code,
                'payment_unique_scope' => $code !== null ? $scope : null,
                'payment_amount'       => $baseTotal + ($code ?? 0),
            ];

            if ($code === null) {
                // Pool habis (sangat tidak biasa — butuh ratusan transaksi
                // aktif bersamaan di satu QR/rekening) atau scope tidak
                // diketahui. Terbitkan tanpa kode unik daripada memaksakan
                // nilai yang berpotensi tetap bentrok — UI menyembunyikan
                // baris "Kode Unik" bila null, jatuh ke pencocokan manual
                // seperti sebelum fitur ini ada.
                if ($scope !== null) {
                    Log::warning('Pool kode unik pembayaran manual habis, transaksi diterbitkan tanpa kode unik.', [
                        'reference' => $transaction->reference,
                        'group'     => $group,
                        'scope'     => $scope,
                    ]);
                }

                $transaction->update($payload);

                return;
            }

            try {
                DB::transaction(function () use ($transaction, $payload) {
                    $transaction->update($payload);
                });

                return;
            } catch (QueryException $e) {
                if ($attempt < 5 && $this->isDuplicateUniqueCodeError($e)) {
                    continue;
                }

                throw $e;
            }
        }
    }

    /** Kode 1..$maxCode yang belum dipakai transaksi manual AKTIF lain di scope
     *  yang sama: menunggu bayar (belum kedaluwarsa) ATAU menunggu verifikasi
     *  admin — yang kedua masih memegang kodenya (dilepas saat disetujui/
     *  ditolak) dan justru yang paling penting tetap dibedakan saat admin
     *  mencocokkan mutasi. Null bila pool habis. */
    private function pickAvailableUniqueCode(string $group, int $scope, int $maxCode, int $excludeTransactionId, ?int $preferredCode = null, ?string $reservationOwnerId = null): ?int
    {
        $used = VipTransaction::query()
            ->where('payment_group', $group)
            ->where('payment_unique_scope', $scope)
            ->where('id', '!=', $excludeTransactionId)
            ->where(fn($q) => $q
                ->where('payment_status', VipTransaction::PAY_AWAITING_VERIFICATION)
                ->orWhere(fn($q) => $q
                    ->where('payment_status', VipTransaction::PAY_UNPAID)
                    ->where(fn($q) => $q->whereNull('payment_expired_at')->orWhere('payment_expired_at', '>', Carbon::now()))))
            ->whereNotNull('payment_unique_code')
            ->pluck('payment_unique_code')
            ->map(fn($v) => (int) $v)
            ->all();

        $reservations = app(CheckoutUniqueCodeReservation::class);

        if ($preferredCode !== null
            && $preferredCode >= 1
            && $preferredCode <= $maxCode
            && !in_array($preferredCode, $used, true)
            && !$reservations->isReservedByOther($group, $scope, $preferredCode, $reservationOwnerId)) {
            return $preferredCode;
        }

        $available = array_values(array_filter(
            array_diff(range(1, $maxCode), $used),
            fn(int $candidate) => !$reservations->isReservedByOther($group, $scope, $candidate, $reservationOwnerId)
        ));

        return $available === [] ? null : (int) $available[array_rand($available)];
    }

    /** True bila QueryException di atas berasal dari index unik kode
     *  pembayaran (race dengan checkout lain), bukan error DB lain yang
     *  tidak boleh diam-diam ditelan lewat retry. */
    private function isDuplicateUniqueCodeError(QueryException $e): bool
    {
        return $e->getCode() === '23000'
            && str_contains($e->getMessage(), 'vip_transactions_unique_code_scope_unique');
    }

    /**
     * Pelanggan mengonfirmasi pembayaran transfer manual: data pengirim +
     * bukti transfer. Ini BELUM berarti lunas — hanya memindahkan status ke
     * "menunggu verifikasi admin" (VipTransaction::PAY_AWAITING_VERIFICATION),
     * beda dari PAY_PAID yang baru boleh disetel lewat approveManualTransfer().
     *
     * Boleh dipanggil ulang: pelanggan yang salah unggah tinggal mengirim
     * ulang selama admin belum memutuskan. Bukti lama dihapus supaya disk
     * tidak menumpuk berkas yatim.
     *
     * @param array{sender_name: string, sender_bank: string, amount: int, transferred_at: string, note: ?string} $details
     */
    public function submitManualTransferProof(VipTransaction $transaction, UploadedFile $file, array $details): void
    {
        $this->assertProofSubmittable($transaction);

        // Disk PRIVAT VPS (config payment.proof_disk) — bukti transfer TIDAK PERNAH
        // ditulis ke disk publik. Dibaca admin lewat endpoint terotorisasi
        // (VipTransaction::getPaymentProofUrlAttribute()), bukan URL statis.
        $path     = $file->store('payment-proofs', self::proofDisk());
        $previous = null;

        // Kunci baris + cek ulang: $transaction dimuat di awal request, sementara
        // admin (setujui/tolak) atau payments:expire-unpaid bisa mengubah status
        // di antaranya. Tanpa ini unggahan yang terlambat menghidupkan kembali
        // pesanan yang baru saja ditutup (status kembali "menunggu verifikasi"
        // padahal kode uniknya sudah dilepas).
        try {
            DB::transaction(function () use ($transaction, $path, $details, &$previous) {
                /** @var VipTransaction|null $fresh */
                $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();

                if ($fresh === null) {
                    throw new RuntimeException('Pesanan tidak ditemukan.');
                }

                $this->assertProofSubmittable($fresh);

                $previous = $fresh->payment_proof_path;

                // Pengganti bukti dibatasi: nomor referensi bersifat semi-publik
                // (email, halaman pembayaran), jadi tanpa batas siapa pun yang
                // memegangnya bisa menukar bukti yang sedang diperiksa admin.
                // Penggantian hanya untuk salah unggah sesaat setelah kirim,
                // dengan jumlah kiriman terbatas; sesudahnya lewat admin.
                $submissions = (int) data_get($fresh->meta, 'proof_submissions', $previous ? 1 : 0);

                if ($previous !== null && $fresh->payment_status === VipTransaction::PAY_AWAITING_VERIFICATION) {
                    $window    = max(1, (int) config('payment.proof_replace_window_minutes', 30));
                    $maxSubmit = max(1, (int) config('payment.proof_max_submissions', 3));
                    $uploaded  = $fresh->payment_proof_uploaded_at;

                    if ($submissions >= $maxSubmit
                        || ($uploaded !== null && $uploaded->lt(Carbon::now()->subMinutes($window)))) {
                        throw new RuntimeException('Bukti pembayaran untuk pesanan ini sudah dikirim dan sedang diperiksa admin, jadi tidak bisa diganti lagi. Jika ada yang perlu dikoreksi, hubungi kami lewat WhatsApp dengan menyebutkan nomor referensi pesanan.');
                    }
                }

                $payload = [
                    'payment_status'            => VipTransaction::PAY_AWAITING_VERIFICATION,
                    'payment_proof_path'        => $path,
                    'payment_proof_uploaded_at' => Carbon::now(),
                    'transfer_sender_name'      => $details['sender_name'],
                    'transfer_sender_bank'      => $details['sender_bank'],
                    'transfer_amount'           => $details['amount'],
                    'transferred_at'            => $details['transferred_at'],
                    'transfer_note'             => $details['note'] ?? null,
                    'payment_reject_reason'     => null,
                ];

                // Bukti terlambat (setelah payment_expired_at, dalam masa tenggang):
                // pesanan dibuka kembali HANYA untuk diperiksa admin — tidak pernah
                // otomatis lunas. Kode unik sengaja tidak dipasang ulang (mungkin
                // sudah dipakai pesanan lain); payment_amount lama tetap jadi
                // pembanding, dan penandanya disimpan di meta supaya admin melihatnya.
                $payload['meta'] = array_merge($fresh->meta ?? [], array_filter([
                    'proof_submissions' => $submissions + 1,
                    'proof_replaced_at' => $previous !== null ? Carbon::now()->toIso8601String() : null,
                ]));

                if ($fresh->payment_expired_at !== null && $fresh->payment_expired_at->isPast()) {
                    // Voucher sudah dilepas saat pesanan kedaluwarsa dan bisa dipakai pesanan
                    // lain; membuka ulang pesanan berdiskon akan melewati kuota voucher.
                    if (\App\Models\VoucherRedemption::where('vip_transaction_id', $fresh->id)->whereNotNull('released_at')->exists()) {
                        throw new RuntimeException('Pesanan ini memakai voucher yang sudah dilepas karena batas waktu pembayaran terlewat. Silakan buat pesanan baru.');
                    }

                    $payload['status'] = VipTransaction::STATUS_UNPAID;
                    $payload['note']   = 'Pembayaran terlambat: bukti diterima setelah batas waktu, menunggu pengecekan manual oleh admin.';
                    $payload['meta']   = array_merge($payload['meta'], [
                        'late_payment' => [
                            'submitted_at' => Carbon::now()->toIso8601String(),
                            'expired_at'   => $fresh->payment_expired_at->toIso8601String(),
                        ],
                    ]);
                }

                $fresh->update($payload);

                $transaction->setRawAttributes($fresh->getAttributes(), true);
            });
        } catch (Throwable $e) {
            // Berkas yang baru diunggah tidak terpakai — jangan jadi yatim.
            $this->deletePreviousProof($path);

            throw $e;
        }

        if ($previous && $previous !== $path) {
            $this->deletePreviousProof($previous);
        }

        $this->notifyProofSubmitted($transaction->refresh());
    }

    /** Syarat transaksi boleh menerima (ulang) bukti pembayaran. Dipanggil dua
     *  kali: cepat sebelum berkas diunggah, lalu lagi di bawah kunci baris. */
    private function assertProofSubmittable(VipTransaction $transaction): void
    {
        if (!in_array($transaction->payment_group, VipTransaction::MANUAL_GROUPS, true)) {
            throw new RuntimeException('Pesanan ini tidak memerlukan konfirmasi pembayaran manual.');
        }

        if ($transaction->is_settled) {
            throw new RuntimeException('Pesanan ini sudah lunas.');
        }

        if ($transaction->payment_status === VipTransaction::PAY_FAILED) {
            throw new RuntimeException('Pesanan ini sudah dibatalkan. Silakan buat pesanan baru.');
        }

        // Lewat batas waktu (atau sudah ditutup otomatis): hanya boleh dalam masa
        // tenggang, dan hanya bila belum pernah diteruskan ke provider.
        $pastDeadline = $transaction->payment_expired_at !== null && $transaction->payment_expired_at->isPast();

        if (($pastDeadline || $transaction->payment_status === VipTransaction::PAY_EXPIRED)
            && !$transaction->is_late_proof_window_open) {
            throw new RuntimeException('Batas waktu pengiriman bukti pembayaran untuk pesanan ini sudah berakhir. Jika Anda sudah terlanjur membayar, hubungi kami lewat WhatsApp dengan menyebutkan nomor referensi pesanan.');
        }
    }

    /**
     * Bukti lama bisa ada di disk bukti privat (config payment.proof_disk; diunggah
     * sejak Tahap 10) ATAU masih di disk 'public' VPS (transaksi lama
     * yang belum dimigrasikan lewat payments:migrate-proofs) — dicek dua-duanya supaya
     * tidak meninggalkan berkas yatim di salah satu tempat selama masa
     * transisi.
     */
    /** Nama disk bukti transfer (privat). */
    public static function proofDisk(): string
    {
        return (string) config('payment.proof_disk', 'payment_proofs');
    }

    private function deletePreviousProof(string $path): void
    {
        if (Storage::disk(self::proofDisk())->exists($path)) {
            Storage::disk(self::proofDisk())->delete($path);

            return;
        }

        if (Storage::disk('public')->exists($path)) {
            Storage::disk('public')->delete($path);
        }
    }

    /** Dua email, satu peristiwa: tanda terima ke pelanggan/tamu, perintah
     *  kerja ke admin. Keduanya efek samping — konfirmasi sudah sah tersimpan
     *  di titik ini, jadi kegagalan kirim hanya dicatat. */
    private function notifyProofSubmitted(VipTransaction $transaction): void
    {
        try {
            if ($transaction->customer_email) {
                Mail::to($transaction->customer_email, $transaction->buyer_name)
                    ->send(new ManualTransferProofReceivedMail($transaction));
            }
        } catch (Throwable $e) {
            SafeMailLog::error('mail.payment.proof_customer_failed', $e, ['reference' => $transaction->reference]);
        }

        $adminEmail = config('mail-notifications.admin_email');

        if (! config('mail-notifications.admin_emails_enabled') || blank($adminEmail)) {
            return;
        }

        try {
            Mail::to($adminEmail, config('mail-notifications.admin_name'))
                ->send(new ManualTransferProofSubmittedMail($transaction));
        } catch (Throwable $e) {
            SafeMailLog::error('mail.payment.proof_admin_failed', $e, ['reference' => $transaction->reference]);
        }
    }

    /** Admin menyetujui bukti bayar (transfer manual maupun QRIS manual) —
     *  lunas, lalu diteruskan ke provider persis seperti transaksi gateway
     *  yang baru lunas (lihat apply()). */
    public function approveManualTransfer(VipTransaction $transaction, User $admin): void
    {
        $shouldFulfill = false;
        $justPaid = false;

        DB::transaction(function () use ($transaction, $admin, &$shouldFulfill, &$justPaid) {
            /** @var VipTransaction $fresh */
            $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();

            if ($fresh === null || $fresh->is_settled) {
                return;
            }

            // Sama seperti rejectManualTransfer(): keputusan admin lain (tolak)
            // atau penutupan otomatis bisa mendahului klik ini. Tanpa cek ulang,
            // transaksi yang sudah dibatalkan dan diberitahukan ke pelanggan
            // malah dilunasi dan diteruskan ke provider.
            if (in_array($fresh->payment_status, self::CLOSED_STATUSES, true)) {
                throw new RuntimeException('Transaksi ini sudah ditolak atau ditutup, tidak bisa disetujui.');
            }

            // Lapis kedua di belakang VipTransactionController::verifyPayment(): lunas hanya
            // lewat keputusan atas bukti yang sudah dikirim pelanggan, bukan pesanan yang
            // belum dibayar atau tanpa bukti (pemanggil lain tidak boleh melewati syarat ini).
            if ($fresh->payment_status !== VipTransaction::PAY_AWAITING_VERIFICATION) {
                throw new RuntimeException('Pesanan ini belum memiliki bukti transfer yang menunggu verifikasi, tidak bisa disetujui.');
            }

            $fresh->fill([
                'payment_status'       => VipTransaction::PAY_PAID,
                'paid_at'              => Carbon::now(),
                'payment_verified_by'  => $admin->id,
                'payment_verified_at'  => Carbon::now(),
                'payment_reject_reason' => null,
                // Lepas slot kode unik — sudah lunas, tidak perlu lagi
                // dibedakan dari transaksi manual aktif lain. payment_amount
                // (yang sudah termasuk kode) TIDAK disentuh, tetap jejak
                // historis nominal yang benar-benar ditagih.
                'payment_unique_code'  => null,
                'payment_unique_scope' => null,
            ]);

            $shouldFulfill = $fresh->trx_id === null;
            $justPaid = true;
            $fresh->save();

            $transaction->setRawAttributes($fresh->getAttributes(), true);
        });

        if ($justPaid && !$transaction->is_final) {
            $this->notifyPaymentPaid($transaction);
        }

        if (!$shouldFulfill) {
            return;
        }

        $this->fulfillSafely($transaction);
    }

    /** Admin menolak bukti transfer — pesanan dibatalkan, pelanggan
     *  diberitahu lewat email berikut alasannya. */
    public function rejectManualTransfer(VipTransaction $transaction, User $admin, string $reason): void
    {
        // Kunci baris + cek ulang status: tanpa ini, tolak dan setujui yang
        // berjalan bersamaan bisa membatalkan pesanan yang baru saja lunas.
        DB::transaction(function () use ($transaction, $admin, $reason) {
            /** @var VipTransaction|null $fresh */
            $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();

            if ($fresh === null
                || $fresh->is_settled
                || in_array($fresh->payment_status, self::CLOSED_STATUSES, true)) {
                throw new RuntimeException('Transaksi ini sudah lunas atau sudah ditutup, tidak bisa ditolak.');
            }

            $fresh->update([
                'payment_status'        => VipTransaction::PAY_FAILED,
                'status'                => VipTransaction::STATUS_CANCELED,
                'payment_verified_by'   => $admin->id,
                'payment_verified_at'   => Carbon::now(),
                'payment_reject_reason' => $reason,
                'note'                  => 'Bukti transfer ditolak: ' . $reason,
                // Lepas slot kode unik — lihat catatan yang sama di approveManualTransfer().
                'payment_unique_code'   => null,
                'payment_unique_scope'  => null,
            ]);

            $transaction->setRawAttributes($fresh->getAttributes(), true);
        });

        try {
            if ($transaction->customer_email) {
                Mail::to($transaction->customer_email)
                    ->send(new ManualTransferRejectedMail($transaction, $reason));
            }
        } catch (Throwable $e) {
            SafeMailLog::error('mail.payment.rejected_failed', $e, ['reference' => $transaction->reference]);
        }
    }

    // ------------------------------------------------------------------
    // Callback & sinkronisasi status Tripay
    // ------------------------------------------------------------------

    /**
     * Proses callback Tripay. Callback dicatat mentah lebih dulu, lalu
     * diverifikasi signature-nya (HMAC body mentah), lalu — untuk status
     * lunas — dikonfirmasi ulang ke transaction/detail. Tripay mengirim ulang
     * callback bila balasan tidak sesuai, jadi penerapannya idempoten lewat
     * kunci baris di apply().
     */
    public function handleCallback(string $rawBody, ?string $signature, ?string $event, ?string $ip = null): TripayCallback
    {
        // Signature diperiksa SEBELUM apa pun disimpan: endpoint ini publik,
        // jadi menyimpan payload sembarang pengirim membuka jalan untuk
        // memenuhi tabel tripay_callbacks. Callback tak valid cukup jadi satu
        // baris log aplikasi (tanpa payload) dan model yang tidak disimpan
        // supaya pemanggil tetap bisa membaca signature_valid = false.
        if (!$this->tripay->callbackSignatureValid($rawBody, $signature)) {
            Log::warning('Callback Tripay ditolak: signature tidak valid.', ['ip' => $ip, 'event' => $event]);

            return (new TripayCallback())->forceFill([
                'event'           => $event,
                'ip'              => $ip,
                'signature_valid' => false,
                'note'            => 'Signature tidak cocok.',
            ]);
        }

        $payload = json_decode($rawBody, true);
        $payload = is_array($payload) ? $payload : [];

        $log = $this->logCallback($payload, [
            'event'           => $event,
            'ip'              => $ip,
            'signature_valid' => true,
        ]);

        if ($event !== 'payment_status') {
            $log->update(['note' => 'Event diabaikan: ' . ($event ?: '-')]);

            return $log;
        }

        // Balasan ke Tripay tidak boleh menunggu order ke VIP Reseller (timeout
        // sampai 70 dtk) dan email — fulfillment dijalankan SESUDAH respons
        // terkirim. Kodenya sama persis (fulfillSafely -> OrderService::fulfill,
        // dijaga Cache::lock + claimDispatch); bila proses mati sebelum selesai,
        // vipayment:reconcile --only=paid yang memulihkan.
        return $this->process($log, $payload, false, true);
    }

    /**
     * Tarik status resmi satu transaksi langsung dari gateway (Duitku / Tripay) —
     * jaring pengaman bila callback tidak pernah sampai.
     */
    public function syncFromGateway(VipTransaction $transaction): TripayCallback|DuitkuCallback|null
    {
        if ($transaction->payment_gateway === VipTransaction::GATEWAY_DUITKU) {
            return $this->syncFromDuitku($transaction);
        }

        $tripayReference = (string) data_get($transaction->meta, 'tripay_reference');

        if ($tripayReference === '') {
            return null;
        }

        $detail = $this->tripay->transactionDetail($tripayReference);

        // Reconcile berjalan berkala untuk SETIAP tagihan yang menunggu bayar;
        // jawaban yang tidak mengubah apa pun tidak layak jadi baris log baru
        // (tabelnya tumbuh per transaksi per putaran). Log hanya ditulis bila
        // ada status baru yang akan diterapkan.
        $status = $this->resolve($detail);

        if ($status === null
            || ($status === $transaction->payment_status
                && !($status === VipTransaction::PAY_PAID && $transaction->trx_id === null))) {
            return null;
        }

        $log = $this->logCallback($detail, [
            'event'           => 'reconcile',
            'ip'              => 'console',
            'signature_valid' => true, // ditarik sendiri lewat koneksi kita ke Tripay
        ]);

        return $this->process($log, $detail, true);
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, mixed> $extra
     */
    private function logCallback(array $payload, array $extra): TripayCallback
    {
        return TripayCallback::create($extra + [
            'reference'    => data_get($payload, 'reference'),
            'merchant_ref' => data_get($payload, 'merchant_ref'),
            'status'       => data_get($payload, 'status'),
            'method_code'  => data_get($payload, 'payment_method_code') ?? data_get($payload, 'payment_method'),
            'total_amount' => data_get($payload, 'total_amount') ?? data_get($payload, 'amount'),
            'payload'      => $payload,
        ]);
    }

    /** @param array<string, mixed> $payload */
    private function process(TripayCallback $log, array $payload, bool $verified, bool $deferFulfill = false): TripayCallback
    {
        $merchantRef = (string) data_get($payload, 'merchant_ref');

        $transaction = $merchantRef === ''
            ? null
            : VipTransaction::where('payment_reference', $merchantRef)
                ->where('payment_gateway', VipTransaction::GATEWAY_TRIPAY)
                ->first();

        if ($transaction === null) {
            $log->update(['note' => 'Transaksi tidak ditemukan.']);

            return $log;
        }

        // merchant_ref menyertakan nomor percobaan, tapi reference Tripay tetap
        // dicocokkan: callback tagihan lama tidak boleh menyentuh tagihan baru.
        $expectedReference = (string) data_get($transaction->meta, 'tripay_reference');

        if ($expectedReference !== '' && $expectedReference !== (string) data_get($payload, 'reference')) {
            $log->update(['note' => 'Reference Tripay tidak cocok dengan tagihan aktif.']);

            return $log;
        }

        $status = $this->resolve($payload);

        if ($status === null) {
            $log->update(['applied' => true, 'note' => 'Status diabaikan (belum final).']);

            return $log;
        }

        if ($status === VipTransaction::PAY_PAID) {
            // Signature cocok belum tentu cukup bila private key pernah bocor —
            // untuk status lunas, jawaban transaction/detail yang dipakai.
            if (!$verified) {
                try {
                    $detail = $this->tripay->transactionDetail((string) data_get($payload, 'reference'));
                } catch (Throwable $e) {
                    report($e);
                    $log->update(['note' => 'Verifikasi ulang ke Tripay gagal: ' . $e->getMessage()]);

                    // Callback lunas yang belum bisa diverifikasi BELUM diproses:
                    // dilempar supaya webhook membalas gagal dan Tripay
                    // mengirim ulang (tripay:reconcile tetap jaring cadangan).
                    throw new TripayCallbackRetryException('Verifikasi ulang ke Tripay gagal.', 0, $e);
                }

                if ($this->resolve($detail) !== VipTransaction::PAY_PAID) {
                    $log->update(['note' => 'Tripay tidak mengonfirmasi status lunas.']);

                    return $log;
                }

                // Jawaban resmi harus milik tagihan yang sama, bukan sekadar
                // berstatus lunas.
                $detailRef = (string) data_get($detail, 'merchant_ref');

                if ($detailRef !== '' && $detailRef !== (string) $transaction->payment_reference) {
                    $log->update(['note' => 'merchant_ref pada transaction/detail tidak cocok dengan tagihan.']);

                    return $log;
                }

                $payload = $detail + $payload;
            }

            if ((int) data_get($payload, 'amount') !== (int) $transaction->payment_amount) {
                $log->update(['note' => 'Nominal Tripay (' . data_get($payload, 'amount') . ') tidak sama dengan tagihan (' . $transaction->payment_amount . ').']);

                return $log;
            }
        }

        $this->apply($transaction, $status, $payload, $deferFulfill);

        $log->update(['applied' => true, 'note' => 'Diterapkan sebagai ' . $status . '.']);

        return $log;
    }

    /**
     * Status Tripay → status pembayaran lokal. Null = belum final (UNPAID).
     *
     * @param array<string, mixed> $payload
     */
    private function resolve(array $payload): ?string
    {
        return match (strtoupper((string) data_get($payload, 'status'))) {
            'PAID'    => VipTransaction::PAY_PAID,
            'EXPIRED' => VipTransaction::PAY_EXPIRED,
            'FAILED'  => VipTransaction::PAY_FAILED,
            'REFUND'  => VipTransaction::PAY_REFUND,
            default   => null,
        };
    }

    /** @param array<string, mixed> $payload */
    private function apply(VipTransaction $transaction, string $status, array $payload, bool $deferFulfill = false): void
    {
        $shouldFulfill = false;
        $justPaid      = false;
        $refundReason  = null;

        DB::transaction(function () use ($transaction, $status, $payload, &$shouldFulfill, &$justPaid, &$refundReason) {
            /** @var VipTransaction $fresh */
            $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();

            if ($fresh === null) {
                return;
            }

            // Cegah race condition: callback/status dari percobaan pembayaran lama
            // tidak boleh menimpa transaksi yang sudah berpindah ke payment_reference baru.
            $expectedPaymentRef = (string) $transaction->payment_reference;
            if ($expectedPaymentRef !== '' && (string) $fresh->payment_reference !== $expectedPaymentRef) {
                return;
            }

            if ($fresh->payment_status === $status) {
                // Callback ulang / reconcile untuk status yang sudah tercatat.
                // Untuk PAID, jangan diam-diam membuang kesempatan fulfill:
                // bila pengiriman ke provider sebelumnya tidak selesai (proses
                // mati, error sesaat), callback ulang inilah pemicu pulih.
                // fulfill() sendiri yang menjamin tidak ada order ganda.
                if ($status === VipTransaction::PAY_PAID && $fresh->trx_id === null) {
                    $shouldFulfill = true;
                    $transaction->setRawAttributes($fresh->getAttributes(), true);
                }

                return;
            }

            // REFUND bersifat akhir: notifikasi lunas yang tiba belakangan tidak
            // boleh menghidupkan lagi pesanan yang uangnya sudah dikembalikan.
            if ($fresh->payment_status === VipTransaction::PAY_REFUND) {
                return;
            }

            // Transaksi yang sudah lunas tidak boleh dimundurkan oleh notifikasi
            // lama yang tiba belakangan.
            if ($fresh->payment_status === VipTransaction::PAY_PAID && $status !== VipTransaction::PAY_REFUND) {
                return;
            }

            $fresh->fill([
                'payment_status' => $status,
                'payment_method' => data_get($payload, 'payment_method_code')
                    ?: data_get($payload, 'payment_method')
                    ?: $fresh->payment_method,
            ]);

            if ($status === VipTransaction::PAY_PAID) {
                $paidAt         = (int) data_get($payload, 'paid_at');
                $fresh->paid_at = $paidAt > 0 ? Carbon::createFromTimestamp($paidAt, config('app.timezone')) : Carbon::now();
                $shouldFulfill  = $fresh->trx_id === null;
                $justPaid       = true;
            }

            if (in_array($status, self::CLOSED_STATUSES, true)
                && $fresh->trx_id === null) {
                $fresh->status = VipTransaction::STATUS_CANCELED;
                $fresh->note   = 'Pembayaran ' . $status . '.';
            }

            if ($status === VipTransaction::PAY_REFUND) {
                $refundedAfterSend = $fresh->trx_id !== null;
                $refundReason     = $refundedAfterSend ? OrderAttention::REFUND_AFTER_DISPATCH : OrderAttention::REFUND_BEFORE_DISPATCH;

                $fresh->meta = array_merge($fresh->meta ?? [], ['refund' => [
                    'at'                   => Carbon::now()->toIso8601String(),
                    'after_provider_order' => $refundedAfterSend,
                ]]);

                if ($refundedAfterSend) {
                    // Order sudah ada di provider: riwayat pemenuhannya (trx_id,
                    // status provider) dibiarkan apa adanya, hanya diberi catatan
                    // supaya tidak terbaca "tidak pernah dipenuhi" atau
                    // "dibatalkan". Tindak lanjut (uang sudah kembali, barang
                    // sudah terkirim) adalah keputusan admin.
                    Log::warning("Pembayaran {$fresh->reference} di-refund SETELAH order diteruskan ke provider (trx {$fresh->trx_id}). Perlu ditinjau admin.");
                } elseif (!$fresh->is_final) {
                    // Belum pernah dikirim ke provider: batalkan. fulfill() juga
                    // menolak karena pembayaran tidak lagi berstatus lunas.
                    $fresh->status = VipTransaction::STATUS_CANCELED;
                    $fresh->note   = 'Pembayaran di-refund sebelum pesanan diteruskan.';
                }
            }

            $fresh->save();

            $transaction->setRawAttributes($fresh->getAttributes(), true);
        });

        // REFUND selalu masuk penanganan admin. Tidak ada refund/pembatalan
        // tambahan di sini — hanya penanda + email (dibatasi per transaksi).
        // Callback REFUND ulang berhenti di cek "status sama" di atas, jadi
        // tidak memicu email berulang.
        if ($refundReason !== null) {
            try {
                app(\App\Services\Affiliate\AffiliateService::class)
                    ->reverseCommissionForTransaction($transaction, 'Pembayaran di-refund oleh payment gateway');
            } catch (Throwable $e) {
                Log::error("Gagal reversal komisi affiliate untuk {$transaction->reference}: " . class_basename($e));
            }

            app(OrderAttention::class)->flag(
                $transaction,
                $refundReason,
                $refundReason === OrderAttention::REFUND_AFTER_DISPATCH
                    ? 'Refund diterima setelah order diteruskan (ID provider ' . $transaction->trx_id . ').'
                    : null,
                override: true
            );
        }

        if ($justPaid && !$transaction->is_final) {
            $this->notifyPaymentPaid($transaction);
        }

        if (!$shouldFulfill) {
            return;
        }

        // Pengiriman ke provider dijalankan di luar transaksi database supaya
        // panggilan HTTP tidak menahan kunci baris. Kegagalannya tidak boleh
        // membatalkan status lunas — uangnya sudah masuk. Transaksi yang gagal
        // di sini ditemukan lagi oleh vipayment:reconcile (lunas + trx_id kosong).
        //
        // Jalur callback (webhook) menunda ini sampai respons terkirim
        // ($deferFulfill); jalur reconcile/CLI tetap sinkron. `always` karena
        // pembayaran sudah sah lunas apa pun kode respons callback-nya.
        if ($deferFulfill) {
            defer(fn() => $this->fulfillSafely($transaction), always: true);

            return;
        }

        $this->fulfillSafely($transaction);
    }

    /**
     * Kirim email konfirmasi pembayaran berhasil ke pelanggan tepat sekali
     * setelah pembayaran tervalidasi lunas (idempoten).
     */
    private function notifyPaymentPaid(VipTransaction $transaction): void
    {
        if (blank($transaction->customer_email)) {
            return;
        }

        try {
            TransactionalMailIdempotency::sendOnce(
                TransactionalMailIdempotency::EVENT_PAYMENT_PAID,
                $transaction,
                fn () => Mail::to($transaction->customer_email, $transaction->buyer_name)
                    ->send(new OrderFulfilledMail($transaction)),
            );
        } catch (Throwable $e) {
            SafeMailLog::error('mail.payment.paid_customer_failed', $e, ['reference' => $transaction->reference]);
        }
    }

    /**
     * Teruskan ke provider tanpa pernah melempar: pembayaran sudah sah lunas.
     * Kegagalan dicatat keras supaya tidak diam-diam menggantung.
     */
    private function fulfillSafely(VipTransaction $transaction): void
    {
        try {
            $this->orders->fulfill($transaction->refresh());
        } catch (VipaymentDispatchBlockedException $e) {
            Log::warning("Pembayaran lunas {$transaction->reference} belum diteruskan ke provider: {$e->getMessage()}");
        } catch (Throwable $e) {
            report($e);
            Log::critical("Pembayaran lunas {$transaction->reference} GAGAL diteruskan ke provider: {$e->getMessage()}. Akan dicoba lagi oleh rekonsiliasi provider (digiflazz:reconcile) bila aman.");
        }
    }

    // ------------------------------------------------------------------
    // Duitku Payment Gateway (API v2)
    // ------------------------------------------------------------------

    /**
     * Terbitkan tagihan pembayaran lewat Duitku `/v2/inquiry`.
     * Nominal selalu berasal dari $quote['total'] hasil perhitungan server.
     *
     * @param  array{eligible: bool, fee: int, total: int, min_amount: int, message: ?string} $quote
     * @return array<string, mixed>
     */
    private function chargeWithDuitku(VipTransaction $transaction, string $group, string $methodCode, array $quote): array
    {
        $method      = config("payment_channels.groups.{$group}.methods.{$methodCode}");
        $channelCode = is_array($method) ? PaymentChannelCatalog::resolveDuitkuCode($method) : null;

        if ($channelCode === null) {
            throw new InvalidArgumentException("Metode pembayaran Duitku tidak dikenal: {$group}.{$methodCode}");
        }

        $attempt         = (int) $transaction->payment_attempt + 1;
        $merchantOrderId = $transaction->reference . '-' . $attempt;
        $expiryMinutes   = max(15, (int) config('duitku.expiry_minutes', 60));
        $expiresAt       = Carbon::now()->addMinutes($expiryMinutes);

        $callbackUrl = trim((string) config('duitku.callback_url', '')) ?: route('webhooks.duitku');
        $returnUrl   = trim((string) config('duitku.return_url', '')) ?: route('storefront.payment.show', $transaction->reference);

        try {
            $data = $this->duitku->createTransaction([
                'merchantOrderId'  => $merchantOrderId,
                'paymentAmount'    => $quote['total'],
                'paymentMethod'    => $channelCode,
                'productDetails'   => \App\Support\ServiceLabel::clean($transaction->service_name) ?: 'Top Up ALIGO',
                'merchantUserInfo' => $transaction->customer_name ?: 'Pelanggan ALIGO',
                'customerVaName'   => $transaction->customer_name ?: 'Pelanggan ALIGO',
                'email'            => $transaction->customer_email ?: (string) config('mail-notifications.admin_email', 'noreply@aligo.local'),
                'phoneNumber'      => (string) ($transaction->customer_phone ?: ''),
                'itemDetails'      => $this->duitkuItemDetails($transaction, $quote['total']),
                'callbackUrl'      => $callbackUrl,
                'returnUrl'        => $returnUrl,
                'expiryPeriod'     => $expiryMinutes,
            ]);
        } catch (DuitkuAmbiguousException $e) {
            $data = $this->recoverAmbiguousDuitkuCreate(
                $transaction,
                $e,
                $merchantOrderId,
                $attempt,
                $group,
                $methodCode,
                $channelCode,
                $quote,
                $expiresAt
            );
        }

        $meta = $this->extractDuitkuChannelMeta($data, $group, $methodCode);

        $attributes = [
            'payment_status'       => VipTransaction::PAY_UNPAID,
            'payment_gateway'      => VipTransaction::GATEWAY_DUITKU,
            'payment_group'        => $group,
            'payment_channel_code' => $methodCode,
            'payment_method'       => $channelCode,
            'payment_reference'    => $merchantOrderId,
            'payment_attempt'      => $attempt,
            'payment_fee'          => $quote['fee'],
            'payment_amount'       => $quote['total'],
            'payment_expired_at'   => $expiresAt,
            'status'               => VipTransaction::STATUS_UNPAID,
            'meta'                 => array_merge(
                array_diff_key($transaction->meta ?? [], array_flip(self::GATEWAY_META_KEYS)),
                $meta
            ),
        ];

        try {
            $transaction->update($attributes);
        } catch (Throwable $first) {
            report($first);

            try {
                $transaction->update($attributes);
            } catch (Throwable $second) {
                report($second);

                try {
                    $transaction->update([
                        'payment_status'       => VipTransaction::PAY_UNPAID,
                        'payment_gateway'      => VipTransaction::GATEWAY_DUITKU,
                        'payment_group'        => $group,
                        'payment_channel_code' => $methodCode,
                        'payment_method'       => $channelCode,
                        'payment_reference'    => $merchantOrderId,
                        'payment_attempt'      => $attempt,
                        'payment_fee'          => $quote['fee'],
                        'payment_amount'       => $quote['total'],
                        'payment_expired_at'   => $expiresAt,
                        'status'               => VipTransaction::STATUS_UNPAID,
                        'meta'                 => array_merge($transaction->meta ?? [], [self::CREATE_PENDING_KEY => Carbon::now()->toIso8601String()]),
                    ]);
                } catch (Throwable $third) {
                    report($third);
                }

                Log::critical("Tagihan Duitku {$merchantOrderId} (ref " . data_get($data, 'reference') . ") terbentuk tetapi gagal disimpan ke pesanan {$transaction->reference}. Periksa dengan duitku:reconcile.");

                throw new PaymentPendingVerificationException($second);
            }
        }

        return $meta;
    }

    /**
     * Pemulihan saat `/v2/inquiry` Duitku timeout / 5xx (hasil ambigu).
     * Cek `transactionStatus` sebelum memutuskan gagal atau menahan pesanan.
     *
     * @param  array{eligible: bool, fee: int, total: int, min_amount: int, message: ?string} $quote
     * @return array<string, mixed>
     */
    private function recoverAmbiguousDuitkuCreate(
        VipTransaction $transaction,
        DuitkuAmbiguousException $cause,
        string $merchantOrderId,
        int $attempt,
        string $group,
        string $methodCode,
        string $channelCode,
        array $quote,
        Carbon $expiresAt
    ): array {
        try {
            $status = $this->duitku->transactionStatus($merchantOrderId);
            $code   = (string) ($status['statusCode'] ?? '');

            if (in_array($code, ['00', '01'], true) && (int) ($status['amount'] ?? 0) === $quote['total']) {
                return $status;
            }

            if ($code === '02') {
                throw $cause;
            }
        } catch (DuitkuException) {
            // Duitku eksplisit menyatakan order tidak ditemukan / ditolak: aman gagal biasa.
            throw $cause;
        } catch (Throwable $e) {
            report($e);
        }

        // Masih belum bisa dipastikan: tahan pesanan agar duitku:reconcile / callback dapat memulihkan.
        $transaction->update([
            'payment_status'       => VipTransaction::PAY_UNPAID,
            'payment_gateway'      => VipTransaction::GATEWAY_DUITKU,
            'payment_group'        => $group,
            'payment_channel_code' => $methodCode,
            'payment_method'       => $channelCode,
            'payment_reference'    => $merchantOrderId,
            'payment_attempt'      => $attempt,
            'payment_fee'          => $quote['fee'],
            'payment_amount'       => $quote['total'],
            'payment_expired_at'   => $expiresAt,
            'status'               => VipTransaction::STATUS_UNPAID,
            'meta'                 => array_merge(
                array_diff_key($transaction->meta ?? [], array_flip(self::GATEWAY_META_KEYS)),
                [self::CREATE_PENDING_KEY => Carbon::now()->toIso8601String()]
            ),
        ]);

        Log::warning("Pembuatan tagihan Duitku {$merchantOrderId} ambigu; pesanan {$transaction->reference} ditahan untuk rekonsiliasi.");

        throw new PaymentPendingVerificationException($cause);
    }

    /**
     * Selesaikan pesanan Duitku yang ditahan karena `gateway_create_pending`.
     */
    private function recoverPendingDuitkuCreate(VipTransaction $transaction): string
    {
        $merchantOrderId = (string) $transaction->payment_reference;

        if ($merchantOrderId === '' || !data_get($transaction->meta, self::CREATE_PENDING_KEY)) {
            return 'unknown';
        }

        try {
            $status = $this->duitku->transactionStatus($merchantOrderId);
        } catch (DuitkuException) {
            $status = null;
        } catch (Throwable $e) {
            report($e);

            return 'unknown';
        }

        return DB::transaction(function () use ($transaction, $status) {
            $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();

            if ($fresh === null || !data_get($fresh->meta, self::CREATE_PENDING_KEY) || $fresh->trx_id !== null) {
                return 'unknown';
            }

            $meta = array_diff_key($fresh->meta ?? [], [self::CREATE_PENDING_KEY => true]);
            $code = is_array($status) ? (string) ($status['statusCode'] ?? '') : '';

            if ($status === null || $code === '02') {
                $fresh->update([
                    'payment_status' => VipTransaction::PAY_EXPIRED,
                    'status'         => VipTransaction::STATUS_CANCELED,
                    'note'           => 'Tagihan pembayaran Duitku tidak terbentuk atau kedaluwarsa.',
                    'checkout_key'   => null,
                    'meta'           => $meta,
                ]);

                $transaction->setRawAttributes($fresh->getAttributes(), true);

                return 'absent';
            }

            $fresh->update([
                'meta' => array_merge($meta, $this->extractDuitkuChannelMeta(
                    $status,
                    (string) $fresh->payment_group,
                    (string) $fresh->payment_channel_code
                )),
            ]);

            $transaction->setRawAttributes($fresh->getAttributes(), true);

            return 'adopted';
        });
    }

    /**
     * @param  array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function extractDuitkuChannelMeta(array $data, string $group, string $methodCode): array
    {
        $vaNumber   = $data['vaNumber'] ?? null;
        $qrString   = $data['qrString'] ?? null;
        $paymentUrl = $data['paymentUrl'] ?? null;

        return array_filter([
            'duitku_reference' => $data['reference'] ?? null,
            'va_number'        => $group === VipTransaction::GROUP_VIRTUAL_ACCOUNT ? $vaNumber : null,
            'va_bank'          => $group === VipTransaction::GROUP_VIRTUAL_ACCOUNT ? $methodCode : null,
            'payment_code'     => $group === VipTransaction::GROUP_CSTORE ? $vaNumber : null,
            'store'            => $group === VipTransaction::GROUP_CSTORE ? $methodCode : null,
            'qr_string'        => $group === VipTransaction::GROUP_QRIS ? $qrString : null,
            'checkout_url'     => $paymentUrl,
            'pay_url'          => $group === VipTransaction::GROUP_EWALLET ? $paymentUrl : null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    /**
     * @return array<int, array{name: string, price: int, quantity: int}>
     */
    private function duitkuItemDetails(VipTransaction $transaction, int $grossAmount): array
    {
        $items = [[
            'name'     => mb_substr(\App\Support\ServiceLabel::clean($transaction->service_name) ?: 'Top Up ALIGO', 0, 100),
            'price'    => (int) $transaction->sell_price,
            'quantity' => 1,
        ]];

        $fee = $grossAmount - (int) $transaction->sell_price;

        if ($fee > 0) {
            $items[] = [
                'name'     => 'Biaya Layanan',
                'price'    => $fee,
                'quantity' => 1,
            ];
        }

        return $items;
    }

    /**
     * Proses callback Duitku (`POST /webhooks/duitku`).
     * Verifikasi signature dilakukan sebelum menyimpan log (anti-flood).
     *
     * @param  array<string, mixed> $payload
     */
    public function handleDuitkuCallback(array $payload, ?string $ip = null): DuitkuCallback
    {
        $merchantCode     = isset($payload['merchantCode']) ? (string) $payload['merchantCode'] : null;
        $amount           = $payload['amount'] ?? null;
        $merchantOrderId  = isset($payload['merchantOrderId']) ? (string) $payload['merchantOrderId'] : null;
        $signature        = isset($payload['signature']) ? (string) $payload['signature'] : null;
        $reference        = isset($payload['reference']) ? (string) $payload['reference'] : null;
        $paymentCode      = isset($payload['paymentCode']) ? (string) $payload['paymentCode'] : null;
        $resultCode       = isset($payload['resultCode']) ? (string) $payload['resultCode'] : null;
        $publisherOrderId = isset($payload['publisherOrderId']) ? (string) $payload['publisherOrderId'] : null;

        if (!$this->duitku->verifyCallbackSignature(
            $merchantCode,
            $amount,
            $merchantOrderId,
            $signature,
            $reference,
            $paymentCode,
            $resultCode,
            $publisherOrderId
        )) {
            Log::warning('Callback Duitku ditolak: signature atau merchantCode tidak valid.', [
                'ip'                => $ip,
                'merchant_order_id' => $merchantOrderId,
            ]);

            return (new DuitkuCallback())->forceFill([
                'merchant_order_id' => $merchantOrderId,
                'event'             => 'callback',
                'ip'                => $ip,
                'signature_valid'   => false,
                'note'              => 'Signature atau merchantCode tidak cocok.',
            ]);
        }

        $log = $this->logDuitkuCallback($payload, [
            'event'           => 'callback',
            'ip'              => $ip,
            'signature_valid' => true,
        ]);

        return $this->processDuitku($log, $payload, verified: false, deferFulfill: true);
    }

    /**
     * Tarik status resmi satu transaksi langsung dari Duitku (`POST /transactionStatus`).
     */
    public function syncFromDuitku(VipTransaction $transaction): ?DuitkuCallback
    {
        $merchantOrderId = (string) $transaction->payment_reference;

        if ($merchantOrderId === '') {
            return null;
        }

        $detail = $this->duitku->transactionStatus($merchantOrderId);
        $status = $this->resolveDuitkuStatus($detail, fromStatusApi: true);

        if ($status === null
            || ($status === $transaction->payment_status
                && !($status === VipTransaction::PAY_PAID && $transaction->trx_id === null))) {
            return null;
        }

        $log = $this->logDuitkuCallback($detail, [
            'event'           => 'reconcile',
            'ip'              => 'console',
            'signature_valid' => true,
        ]);

        return $this->processDuitku($log, $detail, verified: true, deferFulfill: false);
    }

    /**
     * @param  array<string, mixed> $payload
     * @param  array<string, mixed> $extra
     */
    private function logDuitkuCallback(array $payload, array $extra): DuitkuCallback
    {
        // Jangan pernah simpan field sensitif bila ada.
        $sanitized = $payload;
        unset($sanitized['apiKey'], $sanitized['api_key']);

        return DuitkuCallback::create($extra + [
            'reference'         => data_get($sanitized, 'reference'),
            'merchant_order_id' => data_get($sanitized, 'merchantOrderId'),
            'result_code'       => data_get($sanitized, 'resultCode') ?? data_get($sanitized, 'statusCode'),
            'payment_code'      => data_get($sanitized, 'paymentCode'),
            'amount'            => is_numeric(data_get($sanitized, 'amount')) ? (int) data_get($sanitized, 'amount') : null,
            'payload'           => $sanitized,
        ]);
    }

    /** @param array<string, mixed> $payload */
    private function processDuitku(DuitkuCallback $log, array $payload, bool $verified, bool $deferFulfill = false): DuitkuCallback
    {
        $merchantOrderId = trim((string) data_get($payload, 'merchantOrderId', ''));

        $transaction = $merchantOrderId === ''
            ? null
            : VipTransaction::where('payment_reference', $merchantOrderId)
                ->where('payment_gateway', VipTransaction::GATEWAY_DUITKU)
                ->first();

        if ($transaction === null) {
            $log->update(['note' => 'Transaksi Duitku tidak ditemukan.']);

            return $log;
        }

        $expectedRef = (string) data_get($transaction->meta, 'duitku_reference', '');
        $incomingRef = trim((string) data_get($payload, 'reference', ''));

        if ($expectedRef !== '' && ($incomingRef === '' || !hash_equals($expectedRef, $incomingRef))) {
            $log->update(['note' => 'Reference Duitku tidak cocok dengan tagihan aktif.']);

            return $log;
        }

        $status = $this->resolveDuitkuStatus($payload, fromStatusApi: $verified);

        if ($status === null) {
            $log->update(['applied' => true, 'note' => 'Status Duitku belum final (pending).']);

            return $log;
        }

        if ($status === VipTransaction::PAY_PAID) {
            if ((int) data_get($payload, 'amount') !== (int) $transaction->payment_amount) {
                $log->update([
                    'note' => 'Nominal Duitku (' . data_get($payload, 'amount') . ') tidak sama dengan tagihan (' . $transaction->payment_amount . ').',
                ]);

                return $log;
            }

            if (!$verified) {
                try {
                    $detail = $this->duitku->transactionStatus($merchantOrderId);
                } catch (Throwable $e) {
                    report($e);
                    $log->update(['note' => 'Verifikasi ulang ke Duitku transactionStatus gagal.']);

                    throw new DuitkuCallbackRetryException('Verifikasi ulang ke Duitku gagal.', 0, $e);
                }

                if ($this->resolveDuitkuStatus($detail, fromStatusApi: true) !== VipTransaction::PAY_PAID) {
                    $log->update(['note' => 'Duitku transactionStatus tidak mengonfirmasi status lunas.']);

                    return $log;
                }

                $detailOrderId = trim((string) data_get($detail, 'merchantOrderId', ''));
                if ($detailOrderId !== '' && $detailOrderId !== (string) $transaction->payment_reference) {
                    $log->update(['note' => 'merchantOrderId pada transactionStatus tidak cocok dengan tagihan.']);

                    return $log;
                }

                $detailRef = trim((string) data_get($detail, 'reference', ''));
                if ($expectedRef !== '' && $detailRef !== '' && !hash_equals($expectedRef, $detailRef)) {
                    $log->update(['note' => 'Reference pada transactionStatus tidak cocok dengan tagihan.']);

                    return $log;
                }

                if ((int) data_get($detail, 'amount') !== (int) $transaction->payment_amount) {
                    $log->update([
                        'note' => 'Nominal transactionStatus Duitku (' . data_get($detail, 'amount') . ') tidak sama dengan tagihan (' . $transaction->payment_amount . ').',
                    ]);

                    return $log;
                }
            }
        }

        $normalized = [
            'payment_method_code' => data_get($payload, 'paymentCode') ?: $transaction->payment_method,
            'paid_at'             => Carbon::now()->timestamp,
        ];

        $this->apply($transaction, $status, $normalized, $deferFulfill);

        $log->update(['applied' => true, 'note' => 'Diterapkan sebagai ' . $status . '.']);

        return $log;
    }

    /**
     * Petakan kode status Duitku ke status pembayaran lokal.
     * - Callback (`resultCode`): '00' => PAID, '01' => FAILED
     * - Status API (`statusCode`): '00' => PAID, '02' => EXPIRED, '01' => null (pending)
     *
     * @param array<string, mixed> $payload
     */
    private function resolveDuitkuStatus(array $payload, bool $fromStatusApi): ?string
    {
        if ($fromStatusApi) {
            return match ((string) data_get($payload, 'statusCode', '')) {
                '00'    => VipTransaction::PAY_PAID,
                '02'    => VipTransaction::PAY_EXPIRED,
                default => null,
            };
        }

        return match ((string) data_get($payload, 'resultCode', '')) {
            '00'    => VipTransaction::PAY_PAID,
            '01'    => VipTransaction::PAY_FAILED,
            default => null,
        };
    }
}
