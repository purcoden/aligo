<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\NewOrderAdminMail;
use App\Mail\OrderInvoiceMail;
use App\Models\Customer;
use App\Models\ManualTransferAccount;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Midtrans\PaymentService;
use App\Services\Vipayment\OrderService;
use App\Support\DataTujuanField;
use App\Support\SafeMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly OrderService $orders,
        private readonly PaymentService $payments,
    ) {}

    /**
     * Buat pesanan lalu terbitkan pembayaran pada kanal yang sudah dipilih
     * pelanggan (lihat App\Services\Midtrans\PaymentService — bukan Snap:
     * kanal dipilih SEBELUM tagihan terbit, bukan di dalam popup).
     *
     * Pesanan TIDAK diteruskan ke VIP Reseller di sini. Saldo baru dipotong
     * setelah pembayaran dikonfirmasi (webhook Midtrans, atau admin approve
     * untuk transfer manual) — lihat PaymentService.
     */
    public function store(Request $request): JsonResponse
    {
        // Rute ini tanpa middleware auth supaya tamu bisa checkout. Dua jalur
        // yang sah memakainya: API (Bearer token, guard sanctum) dan storefront
        // Blade (session, guard customer). Tanpa cabang kedua, pesanan dari
        // pelanggan yang sudah login di web tetap tercatat sebagai pesanan tamu
        // dan tidak pernah muncul di riwayat akunnya.
        /** @var Customer|null $customer */
        $customer = auth('customer')->user() ?? $this->bearerCustomer($request);

        // Aturan validasi "target"/"zone" mengikuti input_type layanan — satu
        // sumber dengan UI storefront (App\Support\DataTujuanField). Layanan
        // diambil lebih dulu; Rule::exists tetap menjaga id valid.
        $inputType = VipService::with('serviceCategory')
            ->find($request->input('service_id'))?->effectiveInputType();

        $targetZone = DataTujuanField::rules($inputType);
        $noTarget   = DataTujuanField::spec($inputType)['noTarget'];

        $data = $request->validate([
            'service_id'      => ['required', Rule::exists('vip_services', 'id')],
            'target'          => $targetZone['target'],
            'zone'            => $targetZone['zone'],
            'additional_data' => 'nullable|string|max:500',
            'quantity'        => 'nullable|integer|min:1|max:1000000',

            // Guest checkout: kontak wajib bila belum login.
            'name'  => [$customer ? 'nullable' : 'required', 'string', 'max:120'],
            'email' => [$customer ? 'nullable' : 'required', 'email', 'max:190'],
            'phone' => [$customer ? 'nullable' : 'required', 'string', 'max:24'],

            'payment_group'   => [
                'required',
                Rule::in(array_keys(config('payment_channels.groups'))),
                function (string $attribute, mixed $value, \Closure $fail) {
                    $settingsKey = config("payment_channels.groups.{$value}.settings_key");
                    if ($settingsKey && !\App\Models\PaymentSetting::current()->isActive($settingsKey)) {
                        $fail('Metode pembayaran ini sedang tidak tersedia.');
                    }
                },
            ],
            'payment_channel' => 'required|string|max:20',
            'manual_transfer_account_id' => [
                'nullable',
                Rule::requiredIf(fn() => $request->input('payment_group') === VipTransaction::GROUP_MANUAL_TRANSFER),
                Rule::exists('manual_transfer_accounts', 'id')->where('is_active', true),
            ],
            'card_token' => [
                'nullable',
                Rule::requiredIf(fn() => $request->input('payment_group') === VipTransaction::GROUP_CREDIT_CARD),
                'string', 'max:100',
            ],
        ], [
            'name.required'  => 'Nama wajib diisi.',
            'email.required' => 'Email wajib diisi untuk pengiriman bukti pembayaran.',
            'phone.required' => 'Nomor WhatsApp wajib diisi.',
            'target.required' => 'Data tujuan wajib diisi.',
            'zone.required'   => 'Server / Zone wajib diisi.',
            'payment_group.required'   => 'Pilih metode pembayaran terlebih dahulu.',
            'payment_channel.required' => 'Pilih metode pembayaran terlebih dahulu.',
            'manual_transfer_account_id.required' => 'Pilih rekening tujuan transfer.',
            'card_token.required' => 'Data kartu belum diverifikasi. Coba masukkan ulang.',
        ]);

        $groupConfig = config("payment_channels.groups.{$data['payment_group']}");

        if ($data['payment_group'] !== VipTransaction::GROUP_MANUAL_TRANSFER
            && !isset($groupConfig['methods'][$data['payment_channel']])) {
            throw ValidationException::withMessages(['payment_channel' => 'Metode pembayaran tidak dikenal.']);
        }

        $contact = [
            'customer_id'    => $customer?->id,
            'customer_name'  => $customer?->name ?? $data['name'],
            'customer_email' => $customer?->email ?? $data['email'],
            'customer_phone' => Customer::normalizePhone($customer?->phone ?? $data['phone']),
        ];

        // Produk kode/voucher: provider tetap butuh data_no non-kosong, jadi
        // dipakai nomor HP pelanggan. OrderService::draft() punya penjaga yang
        // sama untuk jalur non-web.
        if ($noTarget && trim((string) ($data['target'] ?? '')) === '') {
            $data['target'] = $contact['customer_phone'];
        }

        /** @var VipService $service */
        $service = VipService::with('serviceCategory')->findOrFail($data['service_id']);

        // Aturan "boleh dijual" harus ditegakkan DI SERVER, bukan cuma lewat
        // apa yang ditampilkan storefront: service_id berurutan dan bisa
        // ditebak, jadi layanan yang disembunyikan (joki, kategori nonaktif,
        // kategori terblokir seperti Vilog) tidak boleh bisa dipesan lewat
        // POST langsung. Sama persis dengan StorefrontController::product().
        $category = $service->serviceCategory;

        if ($category === null
            || !$category->is_active
            || $category->is_blocked_from_sale
            || !VipService::sellable()->whereKey($service->id)->exists()) {
            throw ValidationException::withMessages(['service_id' => 'Layanan ini tidak tersedia untuk dipesan.']);
        }

        // Batas per kontak (email & nomor WA), di luar throttle per IP: mencegah
        // endpoint ini dipakai membanjiri satu alamat/nomor dengan email tagihan
        // dari banyak IP, dan menumpuk tagihan tak berbayar di Midtrans.
        // Hanya kontak yang benar-benar terisi: kunci untuk nilai kosong akan
        // dipakai bersama semua orang dan memblokir checkout yang sah.
        $limitKeys = array_values(array_filter([
            filled($contact['customer_email']) ? 'checkout-email:' . sha1(mb_strtolower((string) $contact['customer_email'])) : null,
            filled($contact['customer_phone']) ? 'checkout-phone:' . sha1((string) $contact['customer_phone']) : null,
        ]));

        foreach ($limitKeys as $limitKey) {
            if (RateLimiter::tooManyAttempts($limitKey, 6)) {
                return response()->json([
                    'message' => 'Terlalu banyak pesanan dalam waktu singkat. Coba lagi dalam beberapa menit.',
                ], 429);
            }
        }

        foreach ($limitKeys as $limitKey) {
            RateLimiter::hit($limitKey, 600);
        }

        // Klik ganda pada tombol bayar adalah cara termudah membuat tagihan kembar.
        $lock = Cache::lock(
            'checkout:' . sha1(($contact['customer_phone'] ?? $request->ip()) . '|' . $service->id . '|' . ($data['target'] ?? '')),
            15
        );

        if (!$lock->get()) {
            return response()->json(['message' => 'Pesanan yang sama sedang diproses. Tunggu sebentar.'], 429);
        }

        try {
            $transaction = $this->orders->draft($service, $data, $contact + [
                'channel'        => VipTransaction::CHANNEL_WEB,
                'status'         => VipTransaction::STATUS_UNPAID,
                'payment_status' => VipTransaction::PAY_UNPAID,
            ]);

            $manualAccount = $data['payment_group'] === VipTransaction::GROUP_MANUAL_TRANSFER
                ? ManualTransferAccount::find($data['manual_transfer_account_id'])
                : null;

            $paymentMeta = $this->payments->charge(
                $transaction,
                $data['payment_group'],
                $data['payment_channel'],
                $manualAccount,
                $data['card_token'] ?? null
            );

            // Email adalah efek samping, bukan bagian dari keberhasilan checkout:
            // pesanan dan tagihannya sudah sah terbit di titik ini. Kegagalan
            // kirim email dicatat ke log tapi tidak membatalkan response sukses,
            // karena pelanggan tetap bisa membuka halaman pembayaran langsung
            // dari respons API meski emailnya tidak terkirim.
            $this->notify($transaction->fresh());
        } catch (Throwable $e) {
            // Draft yang gagal diterbitkan tagihannya tidak boleh menggantung
            // sebagai pesanan tak berbayar di riwayat pelanggan.
            if (isset($transaction) && $transaction->trx_id === null) {
                $transaction->delete();
            }

            report($e);

            return response()->json([
                'message' => SafeMessage::forUser(
                    $e,
                    'Pesanan gagal dibuat. Silakan coba lagi beberapa saat lagi.'
                ),
            ], 422);
        } finally {
            $lock->release();
        }

        return response()->json([
            'message' => 'Pesanan dibuat. Selesaikan pembayaran untuk memproses pesanan.',
            'data'    => [
                'reference'    => $transaction->reference,
                'amount'       => $transaction->sell_price,
                'fee'          => $transaction->payment_fee,
                'total'        => $transaction->payment_amount,
                'redirect_url' => route('storefront.payment.show', $transaction->reference),
                // Hanya terisi untuk kartu kredit yang butuh verifikasi 3DS —
                // lihat getCreditCardToken()/openPayment() di purchase-panel.js.
                // Browser harus membuka ini via MidtransNew3ds.redirect() dulu
                // SEBELUM pindah ke redirect_url di atas.
                'three_ds_redirect_url' => $paymentMeta['redirect_url'] ?? null,
            ],
        ], 201);
    }

    /**
     * Pelanggan dari Bearer token Sanctum (jalur API). Aman terhadap deployment
     * yang belum memasang tabel personal_access_tokens: token yang tidak bisa
     * diperiksa diperlakukan sebagai tamu, bukan 500.
     */
    private function bearerCustomer(Request $request): ?Customer
    {
        if ($request->bearerToken() === null) {
            return null;
        }

        try {
            return auth('sanctum')->user();
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Kirim tagihan ke pelanggan dan notifikasi ke admin. Dipanggil sesaat
     * setelah checkout dibuat — sebelum pembayaran dikonfirmasi — sehingga
     * isi email adalah tagihan/instruksi bayar, bukan bukti lunas.
     */
    private function notify(VipTransaction $transaction): void
    {
        try {
            if ($transaction->customer_email) {
                Mail::to($transaction->customer_email)
                    ->send(new OrderInvoiceMail($transaction));
            }
        } catch (Throwable $e) {
            Log::error("Gagal mengirim invoice ke pelanggan untuk {$transaction->reference}: {$e->getMessage()}");
        }

        try {
            Mail::to(config('mail-notifications.admin_email'), config('mail-notifications.admin_name'))
                ->send(new NewOrderAdminMail($transaction));
        } catch (Throwable $e) {
            Log::error("Gagal mengirim notifikasi admin untuk {$transaction->reference}: {$e->getMessage()}");
        }
    }
}
