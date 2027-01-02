<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\NewOrderAdminMail;
use App\Mail\OrderInvoiceMail;
use App\Models\Customer;
use App\Models\ManualTransferAccount;
use App\Models\ServiceCategory;
use App\Models\ServiceCountryMapping;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Fulfillment\OrderAccess;
use App\Services\Payment\CheckoutUniqueCodeReservation;
use App\Services\Payment\PaymentPendingVerificationException;
use App\Services\Payment\PaymentService;
use App\Services\Vipayment\OrderService;
use App\Support\DataTujuanField;
use App\Support\PaymentChannelCatalog;
use App\Support\SafeMailLog;
use App\Support\SafeMessage;
use App\Support\TransactionalMailIdempotency;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;
use App\Support\CustomerValidation;

use function Illuminate\Support\defer;

class CheckoutController extends Controller
{
    /**
     * TTL kunci klik-ganda. Harus LEBIH BESAR dari timeout Tripay
     * (config tripay.timeout, default 30 dtk) plus waktu DB: kunci yang habis
     * di tengah createTransaction() membuka jalan untuk tagihan kembar.
     */
    private const DUPLICATE_LOCK_SECONDS = 45;

    /**
     * Berapa lama sebuah kunci idempotency masih dianggap "permintaan yang sama"
     * (ulang/retry/refresh). Lewat dari ini, kunci yang sama dilepas dan
     * pelanggan bebas memesan lagi — tidak ada yang terkunci lama.
     */
    private const IDEMPOTENCY_WINDOW_MINUTES = 15;

    private const KEY_MISMATCH = 'Data pesanan tidak cocok. Muat ulang halaman lalu coba lagi.';
    private const IN_PROGRESS = 'Pesanan yang sama sedang diproses. Tunggu sebentar.';

    public function __construct(
        private readonly OrderService $orders,
        private readonly PaymentService $payments,
        private readonly CheckoutUniqueCodeReservation $uniqueCodes,
    ) {}

    /**
     * Hitung rincian pembayaran resmi di server (harga produk, biaya admin,
     * kode unik yang direservasi server, dan total pembayaran akhir) SEBELUM
     * pelanggan menekan tombol konfirmasi checkout.
     */
    public function quote(Request $request): JsonResponse
    {
        $maintenance = \App\Models\SiteMaintenanceSetting::current();
        if (! $maintenance->isCheckoutEnabled()) {
            return response()->json([
                'message' => $maintenance->checkoutMessage(),
                'checkout_disabled' => true,
            ], 503);
        }

        /** @var Customer|null $customer */
        $customer = auth('customer')->user() ?? $this->bearerCustomer($request);

        // Jalur Bearer melewati middleware EnsureCustomerEmailVerified: terapkan gerbang OTP yang sama.
        if ($customer !== null && config('registration.otp_enabled') && ! $customer->hasVerifiedEmail()) {
            return response()->json(['message' => 'Verifikasi email Anda terlebih dahulu.'], 403);
        }

        $data = $request->validate([
            'service_id'                 => ['required', Rule::exists('vip_services', 'id')],
            'quantity'                   => 'nullable|integer|min:1|max:1000000',
            'payment_group'              => ['required', Rule::in(array_keys(config('payment_channels.groups')))],
            'payment_channel'            => 'nullable|string|max:20',
            'manual_transfer_account_id' => [
                'nullable',
                Rule::requiredIf(fn() => $request->input('payment_group') === VipTransaction::GROUP_MANUAL_TRANSFER),
                Rule::exists('manual_transfer_accounts', 'id')->where('is_active', true),
            ],
            'voucher_code'               => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_\-\s]+$/'],
        ]);

        /** @var VipService $service */
        $service = VipService::with('serviceCategory')->findOrFail($data['service_id']);
        $quantity = max(1, (int) ($data['quantity'] ?? 1));
        $productPrice = $service->sellPriceFor($quantity);

        $voucherDiscount = 0;
        if (filled($data['voucher_code'] ?? null)) {
            try {
                $unitCost = (int) $service->price_basic;
                $v = app(\App\Services\Voucher\VoucherService::class)->preview(
                    (string) $data['voucher_code'],
                    $productPrice,
                    $unitCost * $quantity,
                    $customer?->email,
                    $request->ip()
                );
                $voucherDiscount = (int) ($v['discount'] ?? 0);
            } catch (Throwable) {
                $voucherDiscount = 0;
            }
        }

        $subtotal = max(0, $productPrice - $voucherDiscount);
        $quote = $this->payments->quote(
            $data['payment_group'],
            $subtotal,
            $data['payment_channel'] ?? null
        );

        $uniqueCode = 0;
        $expiresAt = null;
        $scope = CheckoutUniqueCodeReservation::scopeFor(
            $data['payment_group'],
            isset($data['manual_transfer_account_id']) ? (int) $data['manual_transfer_account_id'] : null
        );

        if ($scope !== null) {
            // Batas reservasi kode unik per IP: sesi baru berulang tidak boleh
            // menghabiskan kolam 1..999 untuk pelanggan lain.
            $uniqueKey = 'unique-code-quote:' . \App\Support\Registration\ClientKey::ip($request);
            if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($uniqueKey, 30)) {
                return response()->json(['message' => 'Terlalu banyak permintaan. Coba lagi beberapa menit lagi.'], 429);
            }
            \Illuminate\Support\Facades\RateLimiter::hit($uniqueKey, 1800);

            $ownerId = CheckoutUniqueCodeReservation::ownerIdFromRequest($request, $customer);
            $reserved = $this->uniqueCodes->reserve($ownerId, $data['payment_group'], $scope);
            $uniqueCode = (int) ($reserved['code'] ?? 0);
            $expiresAt = $reserved['expires_at'];
        }

        return response()->json([
            'product_price'    => $productPrice,
            'voucher_discount' => $voucherDiscount,
            'subtotal'         => $subtotal,
            'admin_fee'        => (int) $quote['fee'],
            'unique_code'      => $uniqueCode,
            'total_amount'     => (int) $quote['total'] + $uniqueCode,
            'eligible'         => (bool) $quote['eligible'],
            'message'          => $quote['message'],
            'expires_at'       => $expiresAt,
        ])->header('Cache-Control', 'no-store, max-age=0');
    }

    /**
     * Buat pesanan lalu terbitkan pembayaran pada kanal yang sudah dipilih
     * pelanggan (lihat App\Services\Payment\PaymentService — kanal dipilih
     * SEBELUM tagihan terbit).
     *
     * Pesanan TIDAK diteruskan ke VIP Reseller di sini. Saldo baru dipotong
     * setelah pembayaran dikonfirmasi (callback Tripay, atau admin approve
     * untuk transfer manual) — lihat PaymentService.
     */
    public function store(Request $request): JsonResponse
    {
        $maintenance = \App\Models\SiteMaintenanceSetting::current();
        if (! $maintenance->isCheckoutEnabled()) {
            return response()->json([
                'message' => $maintenance->checkoutMessage(),
                'checkout_disabled' => true,
            ], 503);
        }

        // Rute ini tanpa middleware auth supaya tamu bisa checkout. Dua jalur
        // yang sah memakainya: API (Bearer token, guard sanctum) dan storefront
        // Blade (session, guard customer). Tanpa cabang kedua, pesanan dari
        // pelanggan yang sudah login di web tetap tercatat sebagai pesanan tamu
        // dan tidak pernah muncul di riwayat akunnya.
        /** @var Customer|null $customer */
        $customer = auth('customer')->user() ?? $this->bearerCustomer($request);

        // Jalur Bearer melewati middleware EnsureCustomerEmailVerified: terapkan gerbang OTP yang sama.
        if ($customer !== null && config('registration.otp_enabled') && ! $customer->hasVerifiedEmail()) {
            return response()->json(['message' => 'Verifikasi email Anda terlebih dahulu.'], 403);
        }

        // Akun yang dinonaktifkan admin tidak boleh memesan atas namanya (sesi lama masih hidup).
        if ($customer !== null && !$customer->is_active) {
            return response()->json(['message' => 'Akunmu sedang dinonaktifkan. Hubungi admin untuk bantuan.'], 403);
        }

        // Aturan validasi "target"/"zone" mengikuti input_type layanan — satu
        // sumber dengan UI storefront (App\Support\DataTujuanField + ProductInputResolver).
        // Bila category_slug dikirim (halaman produk Indonesia/Internasional), kategori
        // tersebut ikut menjadi acuan input_type untuk SKU Global lintas negara.
        $preService = VipService::with('serviceCategory')->find($request->input('service_id'));
        $requestedSlug = trim((string) $request->input('category_slug', ''));
        $preCategory = $requestedSlug !== ''
            ? ServiceCategory::where('slug', $requestedSlug)->first()
            : null;
        $effectiveCategory = $preCategory ?? $preService?->serviceCategory;
        $inputType = $preService?->input_type ?: ($effectiveCategory?->input_type ?: null);
        if ($inputType === null && $preService !== null && $effectiveCategory !== null) {
            $inputType = \App\Support\ProductInputResolver::presetKey(
                $effectiveCategory,
                collect([$preService]),
                $preService->nicknameLookup()
            );
        }

        $targetZone = DataTujuanField::rules($inputType);
        if ($operatorRule = DataTujuanField::operatorPhoneRule($preService)) {
            $targetZone['target'][] = $operatorRule;
        }
        $noTarget   = DataTujuanField::spec($inputType)['noTarget'];

        $data = $request->validate([
            'service_id'      => ['required', Rule::exists('vip_services', 'id')],
            'category_slug'   => ['nullable', 'string', 'max:120'],
            'country_code'    => ['nullable', 'string', 'max:8'],
            'target'          => $targetZone['target'],
            'zone'            => $targetZone['zone'],
            'additional_data' => 'nullable|string|max:500',
            'quantity'        => 'nullable|integer|min:1|max:1000000',

            // Harga yang DILIHAT pembeli (opsional). Bukan sumber harga:
            // server tetap menghitung sendiri, dan bila hasilnya beda pesanan ditolak
            // (OrderService::draft()).
            'expected_price'  => 'nullable|integer|min:0|max:2000000000',
            'voucher_code'    => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_\-\s]+$/'],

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

            // Kunci acak per aksi "Bayar" dari browser. Opsional: klien lama
            // tanpa kunci tetap dilindungi kunci klik-ganda di bawah.
            'idempotency_key' => ['nullable', 'string', 'regex:/^[A-Za-z0-9_-]{16,64}$/'],
            // Kode unik pratinjau dari ringkasan checkout agar total transfer yang
            // dilihat pelanggan konsisten dengan tagihan di database/invoice/pembayaran.
            // Server tetap memvalidasi rentang dan menolak duplikat slot aktif.
            'preferred_unique_code' => [
                'nullable',
                'integer',
                'min:1',
                'max:' . max(1, (int) config('payment.manual_unique_code_max', 999)),
            ],
            'manual_transfer_account_id' => [
                'nullable',
                Rule::requiredIf(fn() => $request->input('payment_group') === VipTransaction::GROUP_MANUAL_TRANSFER),
                Rule::exists('manual_transfer_accounts', 'id')->where('is_active', true),
            ],
            'terms_accepted' => ['sometimes', 'accepted'],
        ], CustomerValidation::messages([
            'name.required'  => 'Nama wajib diisi.',
            'email.required' => 'Email wajib diisi untuk pengiriman bukti pembayaran.',
            'phone.required' => 'Nomor WhatsApp wajib diisi.',
            'target.required' => 'Data tujuan wajib diisi.',
            'target.regex' => $inputType === 'telegram_username'
                ? 'Username Telegram wajib diawali @ dan terdiri dari 5–32 karakter huruf, angka, atau underscore (contoh: @namakamu).'
                : 'Format data tujuan tidak valid.',
            'zone.required'   => 'Server wajib diisi.',
            'payment_group.required'   => 'Pilih metode pembayaran terlebih dahulu.',
            'payment_channel.required' => 'Pilih metode pembayaran terlebih dahulu.',
            'manual_transfer_account_id.required' => 'Pilih rekening tujuan transfer.',
            'quantity.min'   => 'Jumlah pesanan tidak valid.',
            'quantity.max'   => 'Jumlah pesanan terlalu banyak.',
            'idempotency_key.regex' => self::KEY_MISMATCH,
            'terms_accepted.accepted' => 'Kamu harus menyetujui Syarat & Ketentuan terlebih dahulu.',
        ]), CustomerValidation::attributes());

        $groupConfig = config("payment_channels.groups.{$data['payment_group']}");

        if ($data['payment_group'] !== VipTransaction::GROUP_MANUAL_TRANSFER
            && !isset($groupConfig['methods'][$data['payment_channel']])) {
            throw ValidationException::withMessages(['payment_channel' => 'Metode pembayaran tidak dikenal.']);
        }

        if (!PaymentChannelCatalog::isMethodAvailable($data['payment_group'], $data['payment_channel'])) {
            throw ValidationException::withMessages(['payment_channel' => 'Metode pembayaran ini sedang tidak tersedia.']);
        }

        $contact = [
            'customer_id'    => $customer?->id,
            'customer_name'  => $customer?->name ?? $data['name'],
            'customer_email' => Customer::normalizeEmail($customer?->email ?? $data['email']),
            'customer_phone' => Customer::normalizePhone($customer?->phone ?? $data['phone']),
        ];

        // Produk kode/voucher: provider tetap butuh data_no non-kosong, jadi
        // dipakai nomor HP pelanggan. OrderService::draft() punya penjaga yang
        // sama untuk jalur non-web.
        if ($noTarget && trim((string) ($data['target'] ?? '')) === '') {
            $data['target'] = $contact['customer_phone'];
        }

        // Permintaan yang SAMA (retry, refresh, klik kedua sesudah yang pertama
        // selesai) mengembalikan pesanan pertama, bukan membuat yang baru. Diperiksa
        // sebelum aturan "boleh dijual" dan batas kontak: mengulang tidak boleh
        // gagal karena stok/produk berubah, dan tidak memakai jatah percobaan.
        $keyHash     = filled($data['idempotency_key'] ?? null) ? hash('sha256', 'checkout|' . $data['idempotency_key']) : null;
        $fingerprint = $this->fingerprint($data, $contact);

        if ($keyHash !== null && ($replay = $this->replayFor($request, $keyHash, $fingerprint, false)) !== null) {
            if ($replay->getStatusCode() === 200) {
                app(\App\Support\Checkout\CheckoutGuardEventRecorder::class)->recordDeferred(
                    $request,
                    \App\Models\CheckoutGuardEvent::TYPE_IDEMPOTENT_REPLAY,
                    null,
                    trim((string) ($data['target'] ?? '')),
                    0,
                    200,
                    $customer !== null,
                    $preService?->code
                );
            }

            return $replay;
        }

        /** @var VipService $service */
        $service = VipService::with('serviceCategory')->findOrFail($data['service_id']);

        // Aturan "boleh dijual" harus ditegakkan DI SERVER, bukan cuma lewat
        // apa yang ditampilkan storefront: service_id berurutan dan bisa
        // ditebak, jadi layanan yang disembunyikan (joki, kategori nonaktif,
        // kategori terblokir seperti Vilog) tidak boleh bisa dipesan lewat
        // POST langsung. Untuk katalog internasional multi-negara, konteks
        // category_slug / country_code divalidasi langsung terhadap
        // service_country_mappings agar SKU Global lintas negara tetap konsisten
        // di secondary country dan tidak bisa dimanipulasi lintas negara.
        $requestedSlug = trim((string) ($data['category_slug'] ?? ''));
        $requestedCountry = strtoupper(trim((string) ($data['country_code'] ?? '')));
        $checkoutCountryCode = null;
        $checkoutCategory = null;

        if ($requestedSlug !== '') {
            $checkoutCategory = ServiceCategory::where('slug', $requestedSlug)->first();
            if ($checkoutCategory === null) {
                throw ValidationException::withMessages(['category_slug' => 'Kategori produk tidak ditemukan.']);
            }

            $catCountry = strtoupper(trim((string) ($checkoutCategory->country_code ?? '')));
            if ($catCountry === VipService::SCOPE_GLOBAL) {
                if ($requestedCountry !== '' && $requestedCountry !== VipService::SCOPE_GLOBAL) {
                    throw ValidationException::withMessages(['country_code' => 'Kode negara tidak cocok dengan kategori produk.']);
                }

                if ((int) $service->service_category_id !== (int) $checkoutCategory->id
                    || $service->country_scope !== VipService::SCOPE_GLOBAL) {
                    throw ValidationException::withMessages(['service_id' => 'Layanan ini tidak tersedia pada kategori Global yang dipilih.']);
                }

                $checkoutCountryCode = VipService::SCOPE_GLOBAL;
            } elseif ($catCountry !== '' && $catCountry !== VipService::SCOPE_ID) {
                if ($requestedCountry !== '' && $requestedCountry !== $catCountry) {
                    throw ValidationException::withMessages(['country_code' => 'Kode negara tidak cocok dengan kategori produk.']);
                }

                $hasMapping = $service->country_scope === VipService::SCOPE_INTL
                    && ServiceCountryMapping::tableExists()
                    && ServiceCountryMapping::query()
                        ->where('service_category_id', $checkoutCategory->id)
                        ->where('vip_service_id', $service->id)
                        ->where('country_code', $catCountry)
                        ->where('is_active', true)
                        ->exists();

                if (! $hasMapping) {
                    throw ValidationException::withMessages(['service_id' => 'Layanan ini tidak tersedia untuk negara yang dipilih.']);
                }

                $checkoutCountryCode = $catCountry;
            } else {
                if ($requestedCountry !== '' && $requestedCountry !== VipService::SCOPE_ID) {
                    throw ValidationException::withMessages(['country_code' => 'Kode negara tidak cocok dengan kategori produk.']);
                }

                if ((int) $service->service_category_id !== (int) $checkoutCategory->id
                    || in_array($service->country_scope, [VipService::SCOPE_INTL, VipService::SCOPE_GLOBAL], true)) {
                    throw ValidationException::withMessages(['service_id' => 'Layanan ini tidak tersedia pada kategori yang dipilih.']);
                }
            }

            $category = $checkoutCategory;
        } else {
            $category = $service->serviceCategory;
            $catCountry = strtoupper(trim((string) ($category?->country_code ?? '')));
            $isGlobalContext = $service->country_scope === VipService::SCOPE_GLOBAL
                && $catCountry === VipService::SCOPE_GLOBAL;

            if ($isGlobalContext) {
                if ($requestedCountry !== '' && $requestedCountry !== VipService::SCOPE_GLOBAL) {
                    throw ValidationException::withMessages([
                        'country_code' => 'Kode negara tidak cocok dengan kategori produk.',
                    ]);
                }
                $checkoutCountryCode = VipService::SCOPE_GLOBAL;
            } else {
                $isIntlContext = $service->country_scope === VipService::SCOPE_INTL
                    || ($catCountry !== '' && $catCountry !== VipService::SCOPE_ID);

                if ($isIntlContext) {
                    throw ValidationException::withMessages([
                        'category_slug' => 'Kategori dan negara tujuan wajib dipilih untuk produk internasional.',
                    ]);
                }

                if ($requestedCountry !== '' && $requestedCountry !== VipService::SCOPE_ID) {
                    throw ValidationException::withMessages([
                        'country_code' => 'Kode negara tidak cocok dengan kategori produk.',
                    ]);
                }
            }
        }

        if ($category !== null && $category->is_active && $service->is_active) {
            if ($service->is_out_of_stock) {
                throw ValidationException::withMessages(['service_id' => 'Produk sedang habis.']);
            }

            if ($service->is_order_locked) {
                throw ValidationException::withMessages(['service_id' => 'Pemesanan produk ini belum dibuka. Silakan coba lagi nanti.']);
            }
        }

        if ($category === null
            || !$category->is_active
            || $category->is_blocked_from_sale
            || !VipService::sellable()->whereKey($service->id)->exists()) {
            throw ValidationException::withMessages(['service_id' => 'Layanan ini tidak tersedia untuk dipesan.']);
        }

        // Validasi pelanggan PLN (Token PLN vs PLN Pascabayar) server-side, maks. 30 menit.
        $plnInquiry = null;
        $plnPostpaidInquiry = null;
        $isPlnPostpaid = in_array($category->slug, ['pln', 'pln-pascabayar'], true)
            && (data_get($service->meta, 'billing_type') === 'postpaid'
                || $service->code === (string) config('digiflazz.pln_postpaid_sku', 'post816850'));

        if ($isPlnPostpaid) {
            $plnPostpaidInquiry = \App\Support\PlnPostpaidInquiryCache::get((string) ($data['target'] ?? ''));
            if ($plnPostpaidInquiry === null || (int) ($plnPostpaidInquiry['sell_price'] ?? 0) <= 0) {
                throw ValidationException::withMessages([
                    'target' => 'Tagihan PLN belum dicek atau sudah kedaluwarsa. Silakan periksa tagihan terlebih dahulu.',
                ]);
            }

            // Override harga & modal secara otoritatif dari hasil inquiry server-side (bukan dari frontend).
            $service->price_basic = (int) $plnPostpaidInquiry['cost_price'];
            $service->sell_price = (int) $plnPostpaidInquiry['sell_price'];
        } elseif ($category->slug === 'pln') {
            $plnInquiry = \App\Support\PlnInquiryCache::get((string) ($data['target'] ?? ''));
            if ($plnInquiry === null) {
                throw ValidationException::withMessages([
                    'target' => 'Silakan tunggu pengecekan Nomor Meter / ID Pelanggan PLN selesai terlebih dahulu.',
                ]);
            }
        }

        // Validasi nickname VIP Reseller (maks. 5 menit, server-side) khusus game Indonesia aktif.
        // Produk internasional (country_scope = INTL) tidak menggunakan resolver nickname Indonesia
        // agar akun sah luar negeri (MY/SG/TH/JP) tidak ditolak keliru.
        if ($service->kind === VipService::KIND_GAME && $checkoutCountryCode === null && $service->country_scope !== VipService::SCOPE_INTL) {
            $nickLookup = $service->nicknameLookup();
            if ($nickLookup !== null && \App\Services\VipReseller\VipResellerNicknameService::isGameActive($nickLookup['code'])) {
                $ownerKey = \App\Services\VipReseller\VipResellerNicknameService::ownerKeyFromRequest($request);
                $targetVal = trim((string) $data['target']);
                $zoneVal = isset($data['zone']) && trim((string) $data['zone']) !== '' ? trim((string) $data['zone']) : null;
                $verified = app(\App\Services\VipReseller\VipResellerNicknameService::class)
                    ->hasValidVerification($ownerKey, $nickLookup['code'], $targetVal, $zoneVal);

                if (! $verified) {
                    throw ValidationException::withMessages([
                        'target' => 'Silakan cek dan konfirmasi username game terlebih dahulu (berlaku 5 menit).',
                    ]);
                }
            }
        }

        // Batas per kontak (email & nomor WA), di luar throttle per IP: mencegah
        // endpoint ini dipakai membanjiri satu alamat/nomor dengan email tagihan
        // dan menumpuk tagihan tak berbayar di Tripay.
        //
        // Dua lapis, supaya orang lain tidak bisa MENGUNCI pelanggan tertentu
        // hanya dengan mengetik email/nomornya berulang kali:
        //  - ketat (6 / 10 menit) per kombinasi kontak + IP: satu sumber tidak
        //    bisa menghujani satu kontak, tapi pemilik kontak dari IP lain
        //    tidak ikut terblokir;
        //  - longgar (30 / 10 menit) per kontak dari semua IP: batas atas
        //    pembanjiran terdistribusi, terlalu tinggi untuk dipakai menguncinya.
        // Hanya kontak yang benar-benar terisi: kunci untuk nilai kosong akan
        // dipakai bersama semua orang dan memblokir checkout yang sah.
        $contactKeys = array_values(array_filter([
            filled($contact['customer_email']) ? 'email:' . sha1(\App\Services\Voucher\VoucherService::canonicalEmail((string) $contact['customer_email'])) : null,
            filled($contact['customer_phone']) ? 'phone:' . sha1((string) $contact['customer_phone']) : null,
        ]));

        $limits = [];

        foreach ($contactKeys as $contactKey) {
            $limits[] = ["checkout-{$contactKey}|ip:" . sha1((string) $request->ip()), 6];
            $limits[] = ["checkout-any-{$contactKey}", 30];
        }

        foreach ($limits as [$limitKey, $max]) {
            if (RateLimiter::tooManyAttempts($limitKey, $max)) {
                return response()->json([
                    'message' => 'Terlalu banyak pesanan dalam waktu singkat. Coba lagi dalam beberapa menit.',
                ], 429);
            }
        }

        foreach ($limits as [$limitKey]) {
            RateLimiter::hit($limitKey, 600);
        }

        // Anti-fraud velocity guard (IP, perangkat, dan target+IP) untuk mencegah
        // banjir invoice unpaid/pending dengan rotasi email/HP.
        $velocityGuard = app(\App\Support\Checkout\CheckoutVelocityGuard::class);
        $guardRecorder = app(\App\Support\Checkout\CheckoutGuardEventRecorder::class);
        $velocityTarget = trim((string) ($data['target'] ?? ''));
        $velocityStatus = $velocityGuard->check($request, $velocityTarget);
        if ($velocityStatus['blocked']) {
            $guardRecorder->recordDeferred(
                $request,
                \App\Models\CheckoutGuardEvent::TYPE_BLOCKED,
                $velocityStatus['limiter'],
                $velocityTarget,
                (int) $velocityStatus['retry_after'],
                429,
                $customer !== null,
                $service->code
            );

            return response()->json([
                'message' => 'Terlalu banyak transaksi belum dibayar dalam waktu singkat. Silakan selesaikan pembayaran sebelumnya atau coba lagi dalam beberapa menit.',
            ], 429)->header('Retry-After', (string) $velocityStatus['retry_after']);
        }
        $velocityGuard->hit($request, $velocityTarget);

        // Klik ganda pada tombol bayar adalah cara termudah membuat tagihan kembar.
        $lock = Cache::lock(
            'checkout:' . sha1(($contact['customer_phone'] ?? $request->ip()) . '|' . $service->id . '|' . ($data['target'] ?? '')),
            self::DUPLICATE_LOCK_SECONDS
        );

        if (!$lock->get()) {
            return response()->json(['message' => self::IN_PROGRESS], 429);
        }

        // Satu kunci idempotency = satu pembuat pada satu waktu. Di bawah kunci ini
        // dicek ulang: permintaan yang menang lomba sudah selesai membuat pesanan.
        $keyLock = null;

        if ($keyHash !== null) {
            $keyLock = Cache::lock('checkout-key:' . $keyHash, self::DUPLICATE_LOCK_SECONDS);

            if (!$keyLock->get()) {
                $lock->release();

                return response()->json(['message' => self::IN_PROGRESS], 429);
            }

            try {
                $replay = $this->replayFor($request, $keyHash, $fingerprint, true);
            } catch (Throwable $e) {
                $keyLock->release();
                $lock->release();

                throw $e;
            }

            if ($replay !== null) {
                $keyLock->release();
                $lock->release();

                return $replay;
            }
        }

        try {
            $match = $customer === null
                ? app(\App\Services\Customers\CheckoutIdentityResolver::class)->resolve($contact['customer_email'], $contact['customer_phone'])
                : [];

            $transactionMeta = ['checkout_fp' => $fingerprint];
            if ($checkoutCountryCode !== null) {
                $transactionMeta['catalog_country_code'] = $checkoutCountryCode;
                $transactionMeta['catalog_category_id'] = $category->id;
                $transactionMeta['catalog_category_slug'] = $category->slug;
            }
            if ($plnPostpaidInquiry !== null) {
                $transactionMeta['pln_customer_name'] = $plnPostpaidInquiry['customer_name'] ?? null;
                $transactionMeta['pln_segment_power'] = $plnPostpaidInquiry['segment_power'] ?? null;
                $transactionMeta['pln_postpaid'] = [
                    'ref_id' => $plnPostpaidInquiry['ref_id'],
                    'buyer_sku_code' => $plnPostpaidInquiry['buyer_sku_code'],
                    'customer_name' => $plnPostpaidInquiry['customer_name'],
                    'customer_no' => $plnPostpaidInquiry['customer_no'],
                    'period' => $plnPostpaidInquiry['period'],
                    'segment_power' => $plnPostpaidInquiry['segment_power'],
                    'bill_amount' => (int) $plnPostpaidInquiry['bill_amount'],
                    'admin_fee' => (int) $plnPostpaidInquiry['admin_fee'],
                    'customer_admin' => (int) $plnPostpaidInquiry['customer_admin'],
                    'cost_price' => (int) $plnPostpaidInquiry['cost_price'],
                    'margin' => (int) $plnPostpaidInquiry['margin'],
                    'sell_price' => (int) $plnPostpaidInquiry['sell_price'],
                    'inquired_at' => $plnPostpaidInquiry['inquired_at'],
                ];
            } elseif ($plnInquiry !== null) {
                $transactionMeta['pln_customer_name'] = $plnInquiry['name'] ?? null;
                $transactionMeta['pln_meter_no'] = $plnInquiry['meter_no'] ?? null;
                $transactionMeta['pln_subscriber_id'] = $plnInquiry['subscriber_id'] ?? null;
                $transactionMeta['pln_segment_power'] = $plnInquiry['segment_power'] ?? null;
                $transactionMeta['pln_verified_at'] = $plnInquiry['verified_at'] ?? now()->toIso8601String();
            }

            $transaction = $this->orders->draft($service, $data, $contact + $match + [
                'channel'        => VipTransaction::CHANNEL_WEB,
                'status'         => VipTransaction::STATUS_UNPAID,
                'payment_status' => VipTransaction::PAY_UNPAID,
                'checkout_key'   => $keyHash,
                'meta'           => $transactionMeta,
            ], guardPrice: true, voucher: filled($data['voucher_code'] ?? null) ? [
                'code' => (string) $data['voucher_code'],
                'email' => $contact['customer_email'],
                'ip' => $request->ip(),
                'customer_id' => $customer?->id,
            ] : null);

            $manualAccount = $data['payment_group'] === VipTransaction::GROUP_MANUAL_TRANSFER
                ? ManualTransferAccount::find($data['manual_transfer_account_id'])
                : null;

            $ownerId = CheckoutUniqueCodeReservation::ownerIdFromRequest($request, $customer);
            $scope = CheckoutUniqueCodeReservation::scopeFor($data['payment_group'], $manualAccount?->id);
            $serverReservedCode = $scope !== null
                ? $this->uniqueCodes->reservedCode($ownerId, $data['payment_group'], $scope)
                : null;
            $preferredCode = $serverReservedCode
                ?? (isset($data['preferred_unique_code']) ? (int) $data['preferred_unique_code'] : null);

            $this->payments->charge(
                $transaction,
                $data['payment_group'],
                $data['payment_channel'],
                $manualAccount,
                $preferredCode,
                $ownerId
            );

            // Khusus produk internasional, kunci estimasi kurs informasional berdasarkan negara produk
            // (hanya bila kurs segar & valid). Tagihan resmi & pembayaran Duitku SELALU dalam IDR.
            if ($checkoutCountryCode !== null) {
                $transaction->refresh();
                $currencySnapshot = \App\Support\InternationalCurrency::buildOrderSnapshot(
                    $checkoutCountryCode,
                    (int) $transaction->sell_price,
                    (int) $transaction->payment_fee,
                    (int) $transaction->payment_amount
                );
                if ($currencySnapshot !== null) {
                    $metaLocked = (array) ($transaction->meta ?? []);
                    $metaLocked['currency_snapshot'] = $currencySnapshot;
                    $transaction->update(['meta' => $metaLocked]);
                }
            }

            if ($scope !== null && $serverReservedCode !== null) {
                $this->uniqueCodes->release($ownerId, $data['payment_group'], $scope);
            }

            // Email adalah efek samping, bukan bagian dari keberhasilan checkout:
            // pesanan dan tagihannya sudah sah terbit di titik ini. Kegagalan
            // kirim email dicatat ke log tapi tidak membatalkan response sukses,
            // karena pelanggan tetap bisa membuka halaman pembayaran langsung
            // dari respons API meski emailnya tidak terkirim.
            //
            // Dikirim SESUDAH respons: dua kali SMTP sinkron tidak boleh
            // memperlambat halaman bayar (dan menahan worker FPM) — jumlah
            // worker terbatas. `always` supaya tetap terkirim apa pun kode respons.
            $transactionId = $transaction->getKey();
            defer(function () use ($transactionId) {
                $fresh = VipTransaction::find($transactionId);

                if ($fresh !== null) {
                    $this->notify($fresh);
                }
            }, always: true);
        } catch (\App\Services\Voucher\VoucherException $e) {
            // Kesalahan pemakai, bukan gangguan: tidak menghabiskan jatah percobaan, dan pesanan
            // tidak terbentuk (voucher diterapkan dalam transaksi pembuatan pesanan).
            foreach ($limits as [$limitKey]) {
                RateLimiter::decrement($limitKey, 600);
            }

            $guardRecorder->recordDeferred(
                $request,
                \App\Models\CheckoutGuardEvent::TYPE_CHECKOUT_FAILED,
                null,
                $velocityTarget,
                0,
                422,
                $customer !== null,
                $service->code
            );

            throw ValidationException::withMessages(['voucher_code' => $e->getMessage()]);
        } catch (UniqueConstraintViolationException $e) {
            // Dua permintaan dengan kunci yang sama lolos bersamaan: pemenangnya
            // sudah menyimpan pesanan. Yang kalah tidak membuat apa pun.
            report($e);

            $guardRecorder->recordDeferred(
                $request,
                \App\Models\CheckoutGuardEvent::TYPE_CHECKOUT_FAILED,
                null,
                $velocityTarget,
                0,
                422,
                $customer !== null,
                $service->code
            );

            return response()->json(['message' => self::IN_PROGRESS], 429);
        } catch (Throwable $e) {
            // Kegagalan di sisi kami / provider (Tripay down, stok habis, harga berubah)
            // tidak boleh menghabiskan jatah percobaan pelanggan. Pengecualian: tagihan
            // yang belum bisa dipastikan tetap dihitung (mungkin sudah terbentuk).
            if (!($e instanceof PaymentPendingVerificationException)) {
                foreach ($limits as [$limitKey]) {
                    RateLimiter::decrement($limitKey, 600);
                }
            }

            // Draft yang gagal diterbitkan tagihannya tidak boleh menggantung
            // sebagai pesanan tak berbayar di riwayat pelanggan. PENGECUALIAN:
            // tagihan Tripay yang belum bisa dipastikan (mungkin sudah terbentuk)
            // ditahan supaya callback/tripay:reconcile bisa menemukannya.
            if (isset($transaction) && $transaction->trx_id === null
                && !($e instanceof PaymentPendingVerificationException)) {
                $transaction->delete();
            }

            report($e);

            $guardRecorder->recordDeferred(
                $request,
                \App\Models\CheckoutGuardEvent::TYPE_CHECKOUT_FAILED,
                null,
                $velocityTarget,
                0,
                422,
                $customer !== null,
                $service->code
            );

            return response()->json([
                'message' => SafeMessage::forCustomer(
                    $e,
                    'Pesanan belum dapat diproses. Silakan coba lagi beberapa saat lagi.'
                ),
            ], 422);
        } finally {
            $keyLock?->release();
            $lock->release();
        }

        // Browser yang membuat pesanan otomatis boleh melihat hasilnya kelak
        // (token/kode/akun) tanpa verifikasi ulang; lihat OrderAccess.
        // Pesanan sudah sah terbit: kegagalan mencatat kepemilikan (sesi) tidak boleh
        // mengubah respons sukses; pelanggan tetap bisa verifikasi lewat kontak/email.
        try {
            app(OrderAccess::class)->grant($request, $transaction);
        } catch (Throwable $e) {
            report($e);
        }

        $guardRecorder->recordDeferred(
            $request,
            \App\Models\CheckoutGuardEvent::TYPE_ALLOWED,
            null,
            $velocityTarget,
            0,
            201,
            $customer !== null,
            $service->code
        );

        return $this->created($transaction, 201);
    }

    private function created(VipTransaction $transaction, int $status): JsonResponse
    {
        return response()->json([
            'message' => 'Pesanan dibuat. Selesaikan pembayaran untuk memproses pesanan.',
            'data'    => [
                'reference'    => $transaction->reference,
                'amount'       => $transaction->sell_price,
                'fee'          => $transaction->payment_fee,
                'total'        => $transaction->payment_amount,
                'redirect_url' => route('storefront.payment.show', $transaction->reference),
            ],
        ], $status);
    }

    /**
     * Sidik jari isi pesanan: kunci yang sama dengan isi berbeda BUKAN permintaan
     * yang sama (mencegah kunci lama dipakai untuk membaca/menimpa pesanan lain).
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $contact
     */
    private function fingerprint(array $data, array $contact): string
    {
        return hash('sha256', json_encode([
            (int) $data['service_id'],
            strtolower(trim((string) ($data['category_slug'] ?? ''))),
            strtoupper(trim((string) ($data['country_code'] ?? ''))),
            trim((string) ($data['target'] ?? '')),
            trim((string) ($data['zone'] ?? '')),
            trim((string) ($data['additional_data'] ?? '')),
            (int) ($data['quantity'] ?? 1),
            $contact['customer_id'],
            mb_strtolower((string) $contact['customer_email']),
            (string) $contact['customer_phone'],
            (string) $data['payment_group'],
            (string) $data['payment_channel'],
            (int) ($data['manual_transfer_account_id'] ?? 0),
            \App\Services\Voucher\VoucherService::normalizeCode((string) ($data['voucher_code'] ?? '')),
        ], JSON_UNESCAPED_UNICODE));
    }

    /**
     * Pesanan yang sudah dibuat untuk kunci ini, atau null bila boleh membuat baru.
     *
     * Null (kunci dilepas) bila pesanannya sudah mati (kedaluwarsa/gagal/refund/
     * batal) atau kuncinya sudah lewat jendela — pelanggan yang memang ingin
     * memesan lagi tidak pernah tertahan.
     */
    private function replayFor(Request $request, string $keyHash, string $fingerprint, bool $underLock): ?JsonResponse
    {
        $existing = VipTransaction::where('checkout_key', $keyHash)->first();

        if ($existing === null) {
            return null;
        }

        $dead = $existing->status === VipTransaction::STATUS_CANCELED
            || in_array($existing->payment_status, [VipTransaction::PAY_EXPIRED, VipTransaction::PAY_FAILED, VipTransaction::PAY_REFUND], true);
        $stale = $existing->created_at === null
            || $existing->created_at->lt(now()->subMinutes(self::IDEMPOTENCY_WINDOW_MINUTES));

        if ($dead || $stale) {
            $existing->update(['checkout_key' => null]);

            return null;
        }

        if (!hash_equals((string) data_get($existing->meta, 'checkout_fp'), $fingerprint)) {
            return response()->json(['message' => self::KEY_MISMATCH], 422);
        }

        if (data_get($existing->meta, PaymentService::CREATE_PENDING_KEY)) {
            $outcome = $this->payments->recoverPendingCreate($existing);

            if ($outcome === 'absent') {
                return null; // pesanan ditutup dan kunci dilepas oleh recoverPendingCreate()
            }

            if ($outcome === 'unknown') {
                return response()->json(['message' => PaymentPendingVerificationException::CUSTOMER_MESSAGE], 422);
            }

            $existing->refresh();
        } elseif (blank($existing->payment_group)) {
            // Belum ada tagihan: masih dibuat permintaan lain. Di bawah kunci
            // berarti prosesnya mati di tengah jalan; sisa draft itu dibuang.
            if ($underLock && $existing->trx_id === null) {
                $existing->delete();

                return null;
            }

            return response()->json(['message' => self::IN_PROGRESS], 429);
        }

        try {
            app(OrderAccess::class)->grant($request, $existing);
        } catch (Throwable $e) {
            report($e);
        }

        return $this->created($existing, 200);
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
        if (blank($transaction->customer_email)) {
            return;
        }

        try {
            \App\Jobs\SendTransactionalOrderMailJob::dispatch(
                $transaction->id,
                TransactionalMailIdempotency::EVENT_ORDER_CREATED,
            );
        } catch (Throwable $e) {
            SafeMailLog::error('mail.checkout.invoice_failed', $e, ['reference' => $transaction->reference]);
        }
    }
}
