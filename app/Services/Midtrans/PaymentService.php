<?php

namespace App\Services\Midtrans;

use App\Mail\ManualTransferProofReceivedMail;
use App\Mail\ManualTransferProofSubmittedMail;
use App\Mail\ManualTransferRejectedMail;
use App\Models\ManualTransferAccount;
use App\Models\MidtransNotification;
use App\Models\PaymentSetting;
use App\Models\User;
use App\Models\VipTransaction;
use App\Services\Vipayment\OrderService;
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

/**
 * Pembayaran multi-kanal lewat Core API Midtrans (VA, cstore, QRIS,
 * e-wallet) + transfer manual (tanpa gateway sama sekali).
 *
 * BUKAN Snap. Snap membiarkan pelanggan memilih kanal DI DALAM popup
 * Midtrans setelah tagihan terbit dengan satu gross_amount tetap — itu
 * tidak cocok lagi begitu setiap grup kanal punya aturan minimal transaksi
 * dan biaya layanan sendiri-sendiri (lihat PaymentSetting): kanalnya harus
 * sudah dipilih SEBELUM gross_amount dihitung. Karena itu pelanggan
 * memilih kanal di halaman produk (lihat purchase-panel.js), lalu
 * CheckoutController memanggil charge() di sini dengan kanal yang sudah
 * pasti, dan hasilnya (nomor VA / kode toko / qr_string / actions)
 * dirender di halaman /pembayaran/{reference} milik kita sendiri —
 * bukan di halaman yang di-hosting Midtrans.
 */
class PaymentService
{
    public function __construct(
        private readonly MidtransClient $midtrans,
        private readonly OrderService $orders,
    ) {}

    /**
     * Hitung biaya layanan & kelayakan minimal transaksi untuk satu grup
     * kanal, TANPA menyentuh database. Dipanggil dua kali dengan input yang
     * sama: sekali oleh storefront untuk menampilkan biaya sebelum checkout,
     * sekali lagi oleh charge() sesaat sebelum charge sungguhan — supaya
     * pelanggan tidak bisa mengubah fee dari sisi klien.
     *
     * @return array{eligible: bool, fee: int, total: int, min_amount: int, message: ?string}
     */
    public function quote(string $group, int $baseAmount): array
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
        $fee         = $settings->feeFor($settingsKey, $baseAmount);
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
     * pelanggan. Untuk transfer manual: tidak ada panggilan gateway sama
     * sekali, hanya menyimpan rekening tujuan yang dipilih. Untuk kanal
     * lain: memanggil Core API charge dan menyimpan detail pembayaran
     * (VA/kode toko/QR/actions) ke kolom `meta`.
     *
     * $cardToken WAJIB diisi untuk group=credit_card — token_id hasil
     * tokenisasi kartu di BROWSER pelanggan (lihat purchase-panel.js
     * getCreditCardToken()), bukan nomor kartu mentah. Nomor kartu asli
     * tidak pernah menyentuh server ALIGO sama sekali.
     *
     * @return array{va_number?: string, bank?: string, payment_code?: string, store?: string, qr_string?: string, actions?: array, bill_key?: string, biller_code?: string, redirect_url?: string}
     */
    public function charge(VipTransaction $transaction, string $group, string $methodCode, ?ManualTransferAccount $manualAccount = null, ?string $cardToken = null): array
    {
        if ($transaction->is_settled) {
            throw new RuntimeException("Transaksi {$transaction->reference} sudah lunas.");
        }

        $quote = $this->quote($group, (int) $transaction->sell_price);

        if (!$quote['eligible']) {
            throw new RuntimeException($quote['message']);
        }

        if ($group === VipTransaction::GROUP_MANUAL_TRANSFER) {
            return $this->beginManualTransfer($transaction, $manualAccount);
        }

        if ($group === VipTransaction::GROUP_QRIS_MANUAL) {
            return $this->beginQrisManual($transaction, $quote);
        }

        if ($group === VipTransaction::GROUP_CREDIT_CARD && !$cardToken) {
            throw new RuntimeException('Token kartu tidak ditemukan. Coba masukkan ulang data kartu.');
        }

        $methodConfig = config("payment_channels.groups.{$group}.methods.{$methodCode}");

        if ($methodConfig === null) {
            throw new InvalidArgumentException("Metode pembayaran tidak dikenal: {$group}.{$methodCode}");
        }

        $attempt = (int) $transaction->payment_attempt + 1;
        $orderId = $transaction->reference . '-' . $attempt;
        $minutes = max(5, (int) config('midtrans.expiry_minutes', 60));

        $response = $this->midtrans->charge($this->buildChargePayload(
            $transaction,
            $orderId,
            $quote['total'],
            $methodConfig['midtrans'],
            $minutes,
            $cardToken
        ));

        $meta = $this->extractChannelMeta($response);

        $transaction->update([
            'payment_status'        => VipTransaction::PAY_UNPAID,
            'payment_gateway'       => 'midtrans',
            'payment_group'         => $group,
            'payment_channel_code'  => $methodCode,
            'payment_reference'     => $orderId,
            'payment_attempt'       => $attempt,
            'payment_fee'           => $quote['fee'],
            'payment_amount'        => $quote['total'],
            'payment_expired_at'    => Carbon::now()->addMinutes($minutes),
            'status'                => VipTransaction::STATUS_UNPAID,
            'meta'                  => array_merge($transaction->meta ?? [], $meta),
        ]);

        return $meta;
    }

    /** @param array<string, mixed> $midtransConfig */
    private function buildChargePayload(VipTransaction $transaction, string $orderId, int $grossAmount, array $midtransConfig, int $expiryMinutes, ?string $cardToken = null): array
    {
        $paymentType = $midtransConfig['payment_type'];

        $payload = [
            'payment_type'        => $paymentType,
            'transaction_details' => [
                'order_id'     => $orderId,
                'gross_amount' => $grossAmount,
            ],
            'item_details' => $this->itemDetails($transaction, $grossAmount),
            'customer_details' => array_filter([
                'first_name' => $transaction->customer_name,
                'email'      => $transaction->customer_email,
                'phone'      => $transaction->customer_phone,
            ]),
        ];

        // custom_expiry TIDAK dipakai untuk kartu kredit: masa berlaku
        // token_id (3 menit) dan redirect_url 3DS (10 menit) sudah ditetapkan
        // Midtrans sendiri dan tidak bisa dikustomisasi lewat parameter ini.
        if ($paymentType !== 'credit_card') {
            $payload['custom_expiry'] = [
                'order_time'      => Carbon::now()->format('Y-m-d H:i:s O'),
                'expiry_duration' => $expiryMinutes,
                'unit'            => 'minute',
            ];
        }

        $paymentPageUrl = route('storefront.payment.show', $transaction->reference);

        $payload += match ($paymentType) {
            'bank_transfer' => ['bank_transfer' => ['bank' => $midtransConfig['bank']]],
            'echannel'      => ['echannel' => ['bill_info1' => 'Pembayaran ALIGO', 'bill_info2' => $transaction->reference]],
            'cstore'        => ['cstore' => ['store' => $midtransConfig['store'], 'message' => 'Pembayaran ALIGO ' . $transaction->reference]],
            'qris'          => ['qris' => array_filter(['acquirer' => $midtransConfig['acquirer'] ?? null])],
            'gopay'         => ['gopay' => ['enable_callback' => true, 'callback_url' => $paymentPageUrl]],
            'shopeepay'     => ['shopeepay' => ['callback_url' => $paymentPageUrl]],
            'credit_card'   => ['credit_card' => ['token_id' => $cardToken, 'authentication' => true]],
            default         => [],
        };

        return $payload;
    }

    /** @return array<int, array<string, mixed>> */
    private function itemDetails(VipTransaction $transaction, int $grossAmount): array
    {
        $items = [[
            'id'       => $transaction->service_code,
            'name'     => mb_substr(\App\Support\ServiceLabel::clean($transaction->service_name), 0, 50),
            'price'    => (int) $transaction->sell_price,
            'quantity' => 1,
        ]];

        $fee = $grossAmount - (int) $transaction->sell_price;

        if ($fee > 0) {
            $items[] = [
                'id'       => 'BIAYA-LAYANAN',
                'name'     => 'Biaya Layanan',
                'price'    => $fee,
                'quantity' => 1,
            ];
        }

        return $items;
    }

    /**
     * Ambil detail pembayaran channel-spesifik dari respons charge, untuk
     * dirender di halaman /pembayaran/{reference} dan disimpan ke `meta`.
     *
     * @param array<string, mixed> $response
     * @return array<string, mixed>
     */
    private function extractChannelMeta(array $response): array
    {
        return array_filter([
            'va_number'      => data_get($response, 'va_numbers.0.va_number') ?? data_get($response, 'permata_va_number'),
            'va_bank'        => data_get($response, 'va_numbers.0.bank') ?? (data_get($response, 'permata_va_number') ? 'permata' : null),
            'bill_key'       => data_get($response, 'bill_key'),
            'biller_code'    => data_get($response, 'biller_code'),
            'payment_code'   => data_get($response, 'payment_code'),
            'store'          => data_get($response, 'store'),
            'qr_string'      => data_get($response, 'qr_string'),
            'qr_code_url'    => collect(data_get($response, 'actions', []))->firstWhere('name', 'generate-qr-code')['url'] ?? null,
            'deeplink_url'   => collect(data_get($response, 'actions', []))->firstWhere('name', 'deeplink-redirect')['url'] ?? null,
            'redirect_url'   => data_get($response, 'redirect_url'),
            'midtrans_transaction_id' => data_get($response, 'transaction_id'),
        ], fn($v) => $v !== null);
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
    private function beginQrisManual(VipTransaction $transaction, array $quote): array
    {
        $settings = PaymentSetting::current();

        if (!$settings->isActive('qris_manual')) {
            throw new RuntimeException('Pembayaran QRIS manual sedang tidak tersedia. Pilih metode lain.');
        }

        $minutes = max(15, (int) config('midtrans.qris_manual_expiry_minutes', 180));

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
            [
                'payment_status'            => VipTransaction::PAY_UNPAID,
                'payment_gateway'           => 'qris_manual',
                'payment_group'             => VipTransaction::GROUP_QRIS_MANUAL,
                'payment_channel_code'      => 'qris_manual',
                'payment_reference'         => $transaction->reference,
                'payment_fee'               => $quote['fee'],
                'payment_expired_at'        => Carbon::now()->addMinutes($minutes),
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
                'status'                    => VipTransaction::STATUS_UNPAID,
                'meta'                      => array_merge($transaction->meta ?? [], $meta),
            ]
        );

        return $meta;
    }

    /** @return array{} */
    private function beginManualTransfer(VipTransaction $transaction, ?ManualTransferAccount $account): array
    {
        if ($account === null || !$account->is_active) {
            throw new RuntimeException('Rekening transfer manual tidak tersedia. Pilih metode lain.');
        }

        $minutes = max(60, (int) config('midtrans.manual_transfer_expiry_minutes', 1440));

        $this->chargeManualWithUniqueCode(
            $transaction,
            VipTransaction::GROUP_MANUAL_TRANSFER,
            $account->id,
            (int) $transaction->sell_price,
            [
                'payment_status'             => VipTransaction::PAY_UNPAID,
                'payment_gateway'            => 'manual_transfer',
                'payment_group'              => VipTransaction::GROUP_MANUAL_TRANSFER,
                'payment_channel_code'       => 'manual',
                'payment_reference'          => $transaction->reference,
                'payment_fee'                => 0,
                'manual_transfer_account_id' => $account->id,
                'payment_expired_at'         => Carbon::now()->addMinutes($minutes),
                'payment_proof_path'         => null,
                'payment_proof_uploaded_at'  => null,
                'transfer_sender_name'       => null,
                'transfer_sender_bank'       => null,
                'transfer_amount'            => null,
                'transferred_at'             => null,
                'transfer_note'              => null,
                'payment_verified_by'        => null,
                'payment_verified_at'        => null,
                'payment_reject_reason'      => null,
                'status'                     => VipTransaction::STATUS_UNPAID,
            ]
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
        array $fields
    ): void {
        $scope   = $group === VipTransaction::GROUP_QRIS_MANUAL ? 0 : $manualAccountId;
        $maxCode = max(1, (int) config('midtrans.manual_unique_code_max', 999));

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $code = $scope !== null
                ? $this->pickAvailableUniqueCode($group, $scope, $maxCode, $transaction->id)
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
    private function pickAvailableUniqueCode(string $group, int $scope, int $maxCode, int $excludeTransactionId): ?int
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
            ->all();

        $available = array_values(array_diff(range(1, $maxCode), $used));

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

        // Bucket PRIVATE (aligo-private) — bukti transfer TIDAK PERNAH ditulis
        // ke disk publik. Lihat VipTransaction::getPaymentProofUrlAttribute()
        // untuk cara menampilkannya (presigned temporaryUrl, bukan URL statis).
        $path     = $file->store('payment-proofs', 'r2_private');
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
                if ($fresh->payment_expired_at !== null && $fresh->payment_expired_at->isPast()) {
                    $payload['status'] = VipTransaction::STATUS_UNPAID;
                    $payload['note']   = 'Pembayaran terlambat: bukti diterima setelah batas waktu, menunggu pengecekan manual oleh admin.';
                    $payload['meta']   = array_merge($fresh->meta ?? [], [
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
            throw new RuntimeException('Batas waktu pengiriman bukti pembayaran untuk pesanan ini sudah berakhir. Jika kamu sudah terlanjur membayar, hubungi kami lewat WhatsApp dengan menyebutkan nomor referensi pesanan.');
        }
    }

    /**
     * Bukti lama bisa ada di 'r2_private' (sudah dimigrasikan/diunggah
     * setelah cutover R2) ATAU masih di disk 'public' VPS (transaksi lama
     * yang belum tersentuh storage:migrate-r2) — dicek dua-duanya supaya
     * tidak meninggalkan berkas yatim di salah satu tempat selama masa
     * transisi.
     */
    private function deletePreviousProof(string $path): void
    {
        if (Storage::disk('r2_private')->exists($path)) {
            Storage::disk('r2_private')->delete($path);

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
            Log::error("Gagal mengirim tanda terima konfirmasi {$transaction->reference}: {$e->getMessage()}");
        }

        try {
            Mail::to(config('mail-notifications.admin_email'), config('mail-notifications.admin_name'))
                ->send(new ManualTransferProofSubmittedMail($transaction));
        } catch (Throwable $e) {
            Log::error("Gagal mengirim notifikasi bukti transfer untuk {$transaction->reference}: {$e->getMessage()}");
        }
    }

    /** Admin menyetujui bukti bayar (transfer manual maupun QRIS manual) —
     *  lunas, lalu diteruskan ke provider persis seperti transaksi Midtrans
     *  yang baru lunas (lihat apply()). */
    public function approveManualTransfer(VipTransaction $transaction, User $admin): void
    {
        $shouldFulfill = false;

        DB::transaction(function () use ($transaction, $admin, &$shouldFulfill) {
            /** @var VipTransaction $fresh */
            $fresh = VipTransaction::whereKey($transaction->getKey())->lockForUpdate()->first();

            if ($fresh === null || $fresh->is_settled) {
                return;
            }

            // Sama seperti rejectManualTransfer(): keputusan admin lain (tolak)
            // atau penutupan otomatis bisa mendahului klik ini. Tanpa cek ulang,
            // transaksi yang sudah dibatalkan dan diberitahukan ke pelanggan
            // malah dilunasi dan diteruskan ke provider.
            if (in_array($fresh->payment_status, [VipTransaction::PAY_FAILED, VipTransaction::PAY_EXPIRED], true)) {
                throw new RuntimeException('Transaksi ini sudah ditolak atau ditutup, tidak bisa disetujui.');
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
            $fresh->save();

            $transaction->setRawAttributes($fresh->getAttributes(), true);
        });

        if (!$shouldFulfill) {
            return;
        }

        try {
            $this->orders->fulfill($transaction->refresh());
        } catch (Throwable $e) {
            report($e);
        }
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
                || in_array($fresh->payment_status, [VipTransaction::PAY_FAILED, VipTransaction::PAY_EXPIRED], true)) {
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
            Log::error("Gagal mengirim notifikasi penolakan bukti transfer untuk {$transaction->reference}: {$e->getMessage()}");
        }
    }

    // ------------------------------------------------------------------
    // Notifikasi Midtrans (VA/cstore/QRIS/e-wallet) — tidak berubah dari
    // versi Snap sebelumnya: transaction_status sudah generik lintas
    // payment_type, jadi resolve()/apply() tetap sama persis.
    // ------------------------------------------------------------------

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

        // Payload yang kita tarik sendiri dari API /status Midtrans tidak
        // memuat signature_key — memang tidak ada yang perlu diverifikasi di
        // sana, sumbernya sudah Midtrans langsung lewat koneksi kita sendiri.
        // Hanya midtrans:reconcile yang boleh menyetel penanda ini; payload
        // webhook datang dari luar dan selalu melewati pemeriksaan signature.
        $trusted = (bool) data_get($payload, 'trusted_source', false);
        unset($payload['trusted_source']);

        $log = MidtransNotification::create([
            'order_id'           => $orderId,
            'transaction_status' => data_get($payload, 'transaction_status'),
            'fraud_status'       => data_get($payload, 'fraud_status'),
            'payment_type'       => data_get($payload, 'payment_type'),
            'gross_amount'       => data_get($payload, 'gross_amount'),
            'payload'            => $payload,
            'ip'                 => $ip,
            'signature_valid'    => $trusted || $this->midtrans->signatureValid($payload),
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
