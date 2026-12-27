<?php

namespace App\Services\CsGateway;

use App\Enums\FulfillmentResultType;
use App\Models\Customer;
use App\Models\ServiceCategory;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Fulfillment\CustomerFulfillmentPresenter;
use App\Services\Fulfillment\FulfillmentMapping;
use App\Services\Fulfillment\OrderAccess;
use App\Support\CustomerOrderStatus;
use App\Support\DataTujuanField;
use App\Support\PaymentChannelCatalog;
use App\Support\ProductInputResolver;
use App\Support\ServiceLabel;
use Illuminate\Support\Collection;

/**
 * Service read-only CS Gateway ALIGO.
 *
 * Satu-satunya lapisan pengambil data untuk AI Customer Service (Local LLM / Hermes).
 * Memastikan:
 * - Hanya query read-only terparameterisasi dengan kolom aman.
 * - Tidak pernah mengekspos harga modal, margin, seller, saldo provider, kredensial,
 *   raw provider note, PII pelanggan lain, atau secret fulfillment (token/kode/akun/link).
 * - Verifikasi kepemilikan pesanan ditegakkan di backend sebelum data status dikembalikan.
 */
class CsGatewayService
{
    public function __construct(
        private readonly FulfillmentMapping $fulfillmentMapping,
        private readonly CustomerFulfillmentPresenter $fulfillmentPresenter,
        private readonly OrderAccess $orderAccess,
    ) {}

    /**
     * Daftar kategori katalog yang aktif di storefront (read-only).
     *
     * @return array<string, mixed>
     */
    public function listCatalog(?string $query = null, ?string $kind = null, int $limit = 15): array
    {
        $maxCategories = max(1, (int) config('cs_gateway.catalog.max_categories', 25));
        $limit = max(1, min($limit, $maxCategories));
        $term = trim((string) $query);

        $categoriesQuery = ServiceCategory::query()
            ->storefront()
            ->ordered()
            ->select([
                'id',
                'kind',
                'name',
                'label',
                'publisher',
                'slug',
                'input_type',
                'sort_order',
                'is_active',
            ])
            ->with([
                'services' => fn ($q) => $q
                    ->listable()
                    ->select([
                        'id',
                        'service_category_id',
                        'provider',
                        'kind',
                        'code',
                        'name',
                        'sell_price',
                        'status',
                        'stock',
                        'stock_supported',
                        'unlimited_stock',
                        'is_active',
                        'meta',
                    ]),
            ]);

        if ($kind !== null && $kind !== '' && VipService::isValidKind($kind)) {
            $categoriesQuery->where('kind', $kind);
        }

        if ($term !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term);
            $like = '%' . $escaped . '%';
            $categoriesQuery->where(function ($sub) use ($like) {
                $sub->where('name', 'LIKE', $like)
                    ->orWhere('label', 'LIKE', $like)
                    ->orWhere('slug', 'LIKE', $like)
                    ->orWhere('publisher', 'LIKE', $like)
                    ->orWhereHas('services', fn ($s) => $s->listable()->where('name', 'LIKE', $like));
            });
        }

        $categories = $categoriesQuery->limit($limit)->get();

        $items = $categories->map(function (ServiceCategory $category): array {
            /** @var Collection<int, VipService> $services */
            $services = $category->services;
            $availableServices = $services->filter(fn (VipService $s) => ! $s->is_out_of_stock);
            $orderableServices = $services->filter(fn (VipService $s) => $s->is_orderable);
            $prices = $availableServices->pluck('sell_price')->filter(fn ($p) => (int) $p > 0);

            return [
                'slug' => $category->slug,
                'name' => $category->label ?: $category->name,
                'kind' => $category->kind,
                'publisher' => $category->publisher,
                'total_skus' => $services->count(),
                'available_skus' => $availableServices->count(),
                'orderable_skus' => $orderableServices->count(),
                'min_sell_price' => $prices->isNotEmpty() ? (int) $prices->min() : null,
                'max_sell_price' => $prices->isNotEmpty() ? (int) $prices->max() : null,
                'currency' => 'IDR',
                'product_url' => url('/produk/' . $category->slug),
            ];
        })->values()->all();

        return [
            'query' => $term !== '' ? $term : null,
            'kind' => $kind ?: null,
            'count' => count($items),
            'categories' => $items,
            'catalog_note' => 'Harga yang ditampilkan adalah harga jual publik dalam Rupiah (IDR) dan dapat berubah sewaktu-waktu. Jika produk tidak ditemukan pada daftar ini, produk belum tersedia di katalog ALIGO.',
        ];
    }

    /**
     * Detail satu kategori produk beserta SKU publik yang aman untuk AI CS.
     *
     * @return array<string, mixed>|null
     */
    public function getCategoryDetail(string $slug, ?string $itemQuery = null): ?array
    {
        $category = ServiceCategory::query()
            ->storefront()
            ->where('slug', $slug)
            ->select([
                'id',
                'kind',
                'name',
                'label',
                'publisher',
                'server_options',
                'input_type',
                'slug',
                'is_active',
            ])
            ->with([
                'services' => fn ($q) => $q
                    ->listable()
                    ->orderBy('sell_price', 'asc')
                    ->orderBy('name', 'asc')
                    ->select([
                        'id',
                        'service_category_id',
                        'provider',
                        'kind',
                        'code',
                        'category',
                        'provider_category',
                        'name',
                        'note',
                        'server',
                        'input_type',
                        'sell_price',
                        'status',
                        'stock',
                        'stock_supported',
                        'unlimited_stock',
                        'is_active',
                        'meta',
                    ]),
            ])
            ->first();

        if ($category === null) {
            return null;
        }

        /** @var Collection<int, VipService> $allServices */
        $allServices = $category->services;
        $maxItems = max(1, (int) config('cs_gateway.catalog.max_items_per_category', 50));
        $term = mb_strtolower(trim((string) $itemQuery));

        $filteredServices = $allServices;
        if ($term !== '') {
            $filteredServices = $allServices->filter(function (VipService $service) use ($term): bool {
                $name = mb_strtolower($service->display_name);
                $code = mb_strtolower((string) $service->code);

                return str_contains($name, $term) || str_contains($code, $term);
            });
        }

        $lookup = $allServices->first()?->nicknameLookup();
        $presetKey = ProductInputResolver::presetKey($category, $allServices, $lookup);
        $inputSpec = DataTujuanField::spec($presetKey);
        $serverChoices = $category->server_choices !== []
            ? $category->server_choices
            : ProductInputResolver::configuredServers($lookup);

        $skus = $filteredServices->take($maxItems)->map(function (VipService $service): array {
            $decision = $this->fulfillmentMapping->resolve($service);
            $sellPrice = (int) $service->sell_price;
            $hasValidPrice = $sellPrice > 0;

            $availability = match (true) {
                $service->is_out_of_stock => 'out_of_stock',
                $service->is_order_locked || ! $hasValidPrice => 'temporarily_unavailable',
                default => 'available',
            };
            $availabilityLabel = match ($availability) {
                'out_of_stock' => 'Stok Habis',
                'temporarily_unavailable' => 'Sedang Tidak Dapat Dipesan Sementara',
                default => 'Tersedia',
            };

            return [
                'code' => $service->code,
                'name' => $this->cleanOutputText($service->display_name),
                'sell_price' => $hasValidPrice ? $sellPrice : null,
                'currency' => 'IDR',
                'availability' => $availability,
                'availability_label' => $availabilityLabel,
                'fulfillment_type' => $decision->type->value,
                'fulfillment_label' => $this->fulfillmentLabel($decision->type),
                'customer_notice' => $service->accountNotice() !== null
                    ? $this->cleanOutputText($service->accountNotice())
                    : null,
            ];
        })->values()->all();

        return [
            'category' => [
                'slug' => $category->slug,
                'name' => $category->label ?: $category->name,
                'kind' => $category->kind,
                'publisher' => $category->publisher,
                'product_url' => url('/produk/' . $category->slug),
            ],
            'required_inputs' => [
                'preset' => $inputSpec['key'],
                'target_required' => ! $inputSpec['noTarget'],
                'target_label' => $inputSpec['noTarget'] ? null : $inputSpec['label'],
                'zone_required' => $inputSpec['zoneRequired'],
                'zone_label' => $inputSpec['zoneLabel'],
                'server_choices' => array_map(
                    static fn (array $choice): string => $choice['label'],
                    array_slice($serverChoices, 0, 20)
                ),
                'steps' => DataTujuanField::steps($inputSpec),
            ],
            'total_matched_skus' => $filteredServices->count(),
            'returned_skus' => count($skus),
            'skus' => $skus,
        ];
    }

    /**
     * Metode pembayaran aktif langsung dari PaymentChannelCatalog (tanpa data internal).
     *
     * @return array<string, mixed>
     */
    public function getActivePaymentMethods(): array
    {
        $catalog = PaymentChannelCatalog::forStorefront();
        $groups = [];

        foreach ($catalog as $groupKey => $group) {
            if ($groupKey === 'manual_transfer') {
                // Hanya kembalikan nama bank aktif — JANGAN kirim nomor rekening mentah lewat AI CS
                // agar pelanggan tetap checkout melalui aligo.id untuk mendapatkan kode unik & invoice resmi.
                $banks = array_values(array_filter(array_map(
                    static fn (array $acc): ?string => isset($acc['bank_name']) ? (string) $acc['bank_name'] : null,
                    (array) ($group['accounts'] ?? [])
                )));

                $groups[] = [
                    'group' => 'manual_transfer',
                    'label' => (string) ($group['label'] ?? 'Transfer Manual'),
                    'verification' => 'manual_admin_verification',
                    'min_amount' => (int) ($group['min_amount'] ?? 0),
                    'fee_note' => 'Tanpa biaya gateway; terdapat kode unik nominal yang tampil pada halaman pembayaran setelah checkout.',
                    'methods' => array_map(static fn (string $bank): array => [
                        'code' => 'manual_' . strtolower(preg_replace('/[^a-z0-9]+/i', '_', $bank) ?: 'bank'),
                        'label' => $bank,
                    ], $banks),
                    'checkout_note' => 'Nomor rekening tujuan dan kode unik hanya ditampilkan di halaman pembayaran resmi setelah membuat pesanan di aligo.id.',
                ];

                continue;
            }

            $groupFee = (array) ($group['fee'] ?? ['flat' => 0, 'percent' => 0.0]);
            $groupLabel = (string) ($group['label'] ?? $groupKey);
            $methods = array_map(static function (array $method) use ($groupFee, $groupLabel): array {
                $fee = (array) ($method['fee'] ?? $groupFee);
                $label = trim((string) ($method['label'] ?? ''));

                return [
                    'code' => (string) ($method['code'] ?? ''),
                    'label' => $label !== '' ? $label : $groupLabel,
                    'fee_flat_idr' => (int) ($fee['flat'] ?? 0),
                    'fee_percent' => (float) ($fee['percent'] ?? 0.0),
                ];
            }, (array) ($group['methods'] ?? []));

            $groups[] = [
                'group' => (string) $groupKey,
                'label' => (string) ($group['label'] ?? $groupKey),
                'verification' => $groupKey === 'qris_manual' ? 'manual_admin_verification' : 'automatic',
                'min_amount' => (int) ($group['min_amount'] ?? 0),
                'methods' => $methods,
            ];
        }

        return [
            'active_group_count' => count($groups),
            'groups' => $groups,
            'credit_card_supported' => false,
            'note' => 'Ketersediaan metode pembayaran mengikuti nominal transaksi (min_amount) dan status aktif kanal saat checkout di aligo.id. Biaya layanan final dihitung otomatis sebelum pembayaran.',
        ];
    }

    /**
     * Daftar FAQ resmi ALIGO.
     *
     * @return array<string, mixed>
     */
    public function getFaqs(?string $query = null, ?string $topic = null): array
    {
        $faqs = collect((array) config('cs_gateway.faqs', []));
        $topicNorm = mb_strtolower(trim((string) $topic));
        $queryNorm = mb_strtolower(trim((string) $query));

        if ($topicNorm !== '') {
            $faqs = $faqs->filter(fn (array $item): bool => mb_strtolower((string) ($item['topic'] ?? '')) === $topicNorm);
        }

        if ($queryNorm !== '') {
            $keywords = array_values(array_filter(preg_split('/\s+/u', $queryNorm) ?: []));
            $faqs = $faqs->filter(function (array $item) use ($keywords): bool {
                $haystack = mb_strtolower(($item['question'] ?? '') . ' ' . ($item['answer'] ?? '') . ' ' . ($item['topic'] ?? ''));

                foreach ($keywords as $kw) {
                    if (str_contains($haystack, $kw)) {
                        return true;
                    }
                }

                return false;
            });
        }

        $items = $faqs->values()->all();

        return [
            'count' => count($items),
            'faqs' => $items,
            'source_url' => url((string) config('cs_gateway.support.faq_path', '/faq')),
        ];
    }

    /**
     * Kebijakan resmi ALIGO (refund, pembatalan, kontak, jam operasional).
     *
     * @return array<string, mixed>
     */
    public function getPolicies(?string $section = null): array
    {
        $policies = (array) config('cs_gateway.policies', []);
        $support = $this->officialSupportChannels();

        $all = [
            'last_updated' => $policies['last_updated'] ?? null,
            'automated_refund_allowed' => false,
            'automated_financial_action_allowed' => false,
            'refund' => $policies['refund'] ?? [],
            'cancellation' => $policies['cancellation'] ?? [],
            'order_verification_policy' => $policies['order_verification_policy'] ?? [],
            'support' => $support,
        ];

        $sectionNorm = mb_strtolower(trim((string) $section));
        if ($sectionNorm !== '' && in_array($sectionNorm, ['refund', 'cancellation', 'order_verification_policy', 'support'], true)) {
            return [
                'section' => $sectionNorm,
                'last_updated' => $all['last_updated'],
                'automated_refund_allowed' => false,
                'automated_financial_action_allowed' => false,
                $sectionNorm => $all[$sectionNorm],
            ];
        }

        return $all;
    }

    /**
     * Cek status pesanan & pembayaran dengan verifikasi kepemilikan wajib di backend.
     *
     * Anti-enumerasi: baik transaksi tidak ditemukan maupun kontak tidak cocok
     * menghasilkan payload penolakan yang identik.
     *
     * @return array{verified: bool, order: ?array<string, mixed>, message: string}
     */
    public function lookupOrderStatus(string $reference, string $contact): array
    {
        $reference = trim($reference);
        $contact = trim($contact);

        $denied = [
            'verified' => false,
            'order' => null,
            'message' => 'Pesanan tidak ditemukan atau kontak pemesan (email / nomor WhatsApp) tidak cocok. Mohon periksa kembali nomor invoice dan kontak yang digunakan saat checkout.',
        ];

        if ($reference === '' || $contact === '') {
            return $denied;
        }

        // Least-privilege & minimalkan timing/resource side-channel:
        // Muat hanya kolom inti transaksi + kontak customer untuk verifikasi kepemilikan.
        // Relasi service, fulfillmentResult (terenkripsi), dan manualTransferAccount
        // BARU dimuat setelah verifyOwnership() benar-benar lolos.
        /** @var VipTransaction|null $transaction */
        $transaction = VipTransaction::query()
            ->with(['customer:id,email,phone'])
            ->where('reference', $reference)
            ->first();

        if ($transaction === null) {
            return $denied;
        }

        if (! $this->verifyOwnership($transaction, $contact)) {
            return $denied;
        }

        $transaction->load(['service', 'fulfillmentResult', 'manualTransferAccount']);

        return [
            'verified' => true,
            'order' => $this->buildRedactedOrderPayload($transaction),
            'message' => 'Kepemilikan terverifikasi. Data status pesanan berhasil dimuat (mode read-only, tanpa data rahasia).',
        ];
    }

    /**
     * Panduan penanganan komplain (read-only) + konteks status pesanan jika
     * reference & contact diberikan dan lolos verifikasi kepemilikan.
     *
     * @return array<string, mixed>
     */
    public function getComplaintGuidance(string $complaintType, ?string $reference = null, ?string $contact = null): array
    {
        $playbooks = (array) config('cs_gateway.complaint_playbooks', []);
        $playbook = $playbooks[$complaintType] ?? $playbooks['general'] ?? [];

        $orderContext = null;
        $verificationStatus = 'not_requested';

        if ($reference !== null && trim($reference) !== '') {
            if ($contact === null || trim($contact) === '') {
                $verificationStatus = 'verification_required';
            } else {
                $lookup = $this->lookupOrderStatus($reference, $contact);
                if ($lookup['verified']) {
                    $verificationStatus = 'verified';
                    $orderContext = $lookup['order'];
                } else {
                    $verificationStatus = 'verification_failed';
                }
            }
        }

        return [
            'complaint_type' => $complaintType,
            'title' => (string) ($playbook['title'] ?? 'Bantuan Pelanggan'),
            'automated_refund_allowed' => false,
            'automated_financial_action_allowed' => false,
            'escalation_required' => (bool) ($playbook['escalation_required'] ?? true),
            'customer_steps' => (array) ($playbook['customer_steps'] ?? []),
            'required_escalation_data' => (array) ($playbook['required_escalation_data'] ?? ['nomor_invoice']),
            'order_verification_status' => $verificationStatus,
            'order_context' => $orderContext,
            'support_channels' => $this->officialSupportChannels(),
        ];
    }

    /**
     * Verifikasi kepemilikan ketat: mencocokkan email pemesan atau nomor WhatsApp
     * pada transaksi (atau akun customer pemilik transaksi) secara timing-safe.
     */
    private function verifyOwnership(VipTransaction $transaction, string $contact): bool
    {
        if ($this->orderAccess->verifyContact($transaction, $contact)) {
            return true;
        }

        // Fallback ke kontak pada akun Customer yang tertaut langsung ke transaksi ini.
        $customer = $transaction->customer;
        if ($customer === null) {
            return false;
        }

        if (str_contains($contact, '@')) {
            return filled($customer->email)
                && hash_equals(mb_strtolower((string) $customer->email), mb_strtolower($contact));
        }

        $normalizedInput = Customer::normalizePhone($contact);
        $normalizedCustomerPhone = Customer::normalizePhone($customer->phone);

        return filled($normalizedInput)
            && filled($normalizedCustomerPhone)
            && hash_equals((string) $normalizedCustomerPhone, (string) $normalizedInput);
    }

    /**
     * Bangun payload pesanan ter-redaksi (data minimum untuk CS).
     *
     * WAJIB TIDAK PERNAH memuat:
     * - cost_price, margin_snapshot, profit, buyer_last_saldo, provider, trx_id,
     *   provider_ref_id, provider_rc, provider_sn, provider_message, note, meta.
     * - Email/nomor HP pelanggan mentah, zone pada joki (password).
     * - Token PLN, kode voucher, akun/password/PIN, atau link aktivasi mentah.
     *
     * @return array<string, mixed>
     */
    private function buildRedactedOrderPayload(VipTransaction $transaction): array
    {
        $orderStatus = CustomerOrderStatus::resolve($transaction);
        $isExpired = $transaction->payment_status === VipTransaction::PAY_UNPAID
            && $transaction->payment_expired_at !== null
            && $transaction->payment_expired_at->isPast();

        $paymentStatusTranslated = $isExpired
            ? CustomerOrderStatus::translate('expired')
            : CustomerOrderStatus::translate($transaction->payment_status);

        // Ambil presentasi terkurasi; paksa authorized=false pada pengambilan secret
        // agar rahasia fulfillment TIDAK PERNAH melintasi prompt/log LLM.
        $fulfillmentView = $this->fulfillmentPresenter->present($transaction, false);

        $hasDeliveryResult = in_array($fulfillmentView['type'], ['TOKEN', 'CODE', 'ACCESS', 'LINK'], true)
            && $fulfillmentView['status'] === CustomerFulfillmentPresenter::STATUS_SUCCESS
            && ($fulfillmentView['locked'] || $fulfillmentView['available']);

        $decision = $this->fulfillmentMapping->resolve($transaction->service);
        $guideSteps = $fulfillmentView['status'] === CustomerFulfillmentPresenter::STATUS_SUCCESS
            ? $decision->steps()
            : [];

        $paymentAmount = (int) ($transaction->payment_amount ?: $transaction->sell_price);

        return [
            'reference' => $transaction->reference,
            'product_name' => ServiceLabel::clean((string) $transaction->service_name),
            'quantity' => (int) $transaction->quantity,
            'sell_price_idr' => (int) $transaction->sell_price,
            'payment_amount_idr' => $paymentAmount,
            'payment_fee_idr' => (int) $transaction->payment_fee,
            'payment_method_label' => $this->resolvePaymentMethodLabel($transaction),
            'order_status' => $orderStatus['label'],
            'order_status_tone' => $orderStatus['tone'],
            'payment_status' => $paymentStatusTranslated['label'],
            'is_settled' => $transaction->is_settled,
            'is_expired' => $isExpired,
            'needs_payment' => CustomerOrderStatus::needsPayment($transaction),
            'is_manual_payment' => in_array($transaction->payment_group, VipTransaction::MANUAL_GROUPS, true),
            'is_late_proof_window_open' => $transaction->is_late_proof_window_open,
            'target_masked' => $this->fulfillmentPresenter->maskTarget($transaction->target),
            'created_at' => $transaction->created_at?->toIso8601String(),
            'paid_at' => $transaction->paid_at?->toIso8601String(),
            'expired_at' => $transaction->payment_expired_at?->toIso8601String(),
            'fulfillment_summary' => [
                'status' => $fulfillmentView['status'],
                'type' => $fulfillmentView['type'],
                'title' => $fulfillmentView['title'],
                'message' => $fulfillmentView['message'],
                'escalated' => (bool) $fulfillmentView['escalated'],
                'has_delivery_result' => $hasDeliveryResult,
                'secret_values_withheld' => true,
                'guide_steps' => $guideSteps,
                'access_instruction' => $hasDeliveryResult
                    ? 'Demi keamanan, kode/token/akun tidak dikirim melalui Asisten Virtual ALIGO. Silakan buka email konfirmasi ALIGO atau halaman pesanan resmi untuk melihat hasilnya.'
                    : null,
            ],
            'invoice_page_url' => url('/pembayaran/' . $transaction->reference),
            'recommended_next_action' => $this->recommendedNextAction($transaction, $isExpired, $hasDeliveryResult),
        ];
    }

    private function recommendedNextAction(VipTransaction $transaction, bool $isExpired, bool $hasDeliveryResult): string
    {
        if ($transaction->payment_status === VipTransaction::PAY_AWAITING_VERIFICATION) {
            return 'Bukti pembayaran sedang menunggu verifikasi manual oleh admin ALIGO. Mohon tunggu atau hubungi admin via WhatsApp pada jam operasional 08:00–23:00 WIB dengan menyertakan nomor invoice.';
        }

        if ($isExpired || $transaction->payment_status === VipTransaction::PAY_EXPIRED) {
            if ($transaction->is_late_proof_window_open) {
                return 'Tagihan sudah melewati batas waktu, namun masa tenggang unggah bukti transfer manual masih terbuka. Unggah bukti transfer di halaman Konfirmasi Pembayaran atau hubungi admin.';
            }

            return 'Tagihan sudah kedaluwarsa dan otomatis dibatalkan tanpa biaya. Silakan buat pesanan baru di aligo.id.';
        }

        if (CustomerOrderStatus::needsPayment($transaction)) {
            return 'Silakan selesaikan pembayaran sesuai nominal pada halaman pembayaran sebelum batas waktu berakhir.';
        }

        if ($transaction->status === VipTransaction::STATUS_SUCCESS) {
            return $hasDeliveryResult
                ? 'Pesanan sudah berhasil. Lihat token/kode/akun melalui email konfirmasi atau halaman detail pesanan terverifikasi.'
                : 'Pesanan sudah berhasil diproses. Bila produk belum terlihat, lakukan re-login aplikasi/game lalu hubungi admin via WhatsApp dengan nomor invoice jika masih terkendala.';
        }

        if (in_array($transaction->status, [VipTransaction::STATUS_ERROR, VipTransaction::STATUS_CANCELED], true)) {
            return 'Pesanan tidak berhasil diproses. Jika pembayaran sudah terkonfirmasi lunas, hubungi admin resmi ALIGO via WhatsApp dengan nomor invoice dan bukti pembayaran untuk verifikasi manual.';
        }

        return 'Pembayaran sudah diterima dan pesanan sedang diproses. Pantau status secara berkala di halaman Cek Transaksi (/invoices); bila belum selesai, hubungi admin via WhatsApp dengan nomor invoice.';
    }

    private function resolvePaymentMethodLabel(VipTransaction $transaction): string
    {
        if ($transaction->payment_group === VipTransaction::GROUP_MANUAL_TRANSFER) {
            $bank = $transaction->manualTransferAccount?->bank_name;

            return $bank ? "Transfer Manual ({$bank})" : 'Transfer Manual';
        }

        if ($transaction->payment_group === VipTransaction::GROUP_QRIS_MANUAL) {
            return 'QRIS Manual';
        }

        $groupLabel = config("payment_channels.groups.{$transaction->payment_group}.label");
        $channel = trim((string) ($transaction->payment_channel_code ?: $transaction->payment_method ?: ''));

        if (is_string($groupLabel) && $groupLabel !== '' && $channel !== '') {
            return "{$groupLabel} ({$channel})";
        }

        if ($channel !== '') {
            return $channel;
        }

        return is_string($groupLabel) && $groupLabel !== '' ? $groupLabel : '-';
    }

    private function fulfillmentLabel(FulfillmentResultType $type): string
    {
        return match ($type) {
            FulfillmentResultType::TOKEN => 'Token Prabayar (20 Digit)',
            FulfillmentResultType::CODE => 'Kode Voucher / Redeem',
            FulfillmentResultType::ACCESS => 'Akun / Akses Digital',
            FulfillmentResultType::LINK => 'Link Aktivasi',
            FulfillmentResultType::ASSISTED => 'Aktivasi dengan Langkah Lanjutan',
            FulfillmentResultType::STATUS_ONLY => 'Aktivasi / Top-Up Langsung',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function officialSupportChannels(): array
    {
        $support = (array) config('cs_gateway.support', []);

        return [
            'brand' => (string) config('storefront.brand', 'ALIGO'),
            'assistant_name' => (string) ($support['assistant_name'] ?? 'Asisten Virtual ALIGO'),
            'website' => 'https://aligo.id',
            'whatsapp_display' => config('storefront.whatsapp.display'),
            'whatsapp_link' => config('storefront.whatsapp.link'),
            'email' => config('storefront.email'),
            'automated_order_hours' => $support['automated_order_hours'] ?? '24 jam setiap hari',
            'ai_service_hours' => $support['ai_service_hours'] ?? '24 jam setiap hari (untuk pertanyaan informatif)',
            'admin_operational_hours' => $support['admin_operational_hours'] ?? '08:00–23:00 WIB setiap hari',
            'admin_response_estimate' => $support['admin_response_estimate'] ?? '±5–15 menit pada jam operasional Tim ALIGO',
            'after_hours_policy' => $support['after_hours_policy'] ?? 'Di luar jam operasional Tim ALIGO (23:00–08:00 WIB), Asisten Virtual ALIGO tetap melayani pertanyaan informatif 24 jam. Permintaan yang memerlukan penanganan langsung akan dicatat untuk ditindaklanjuti oleh Tim ALIGO pada jam operasional (08:00–23:00 WIB).',
            'contact_url' => url((string) ($support['contact_page_path'] ?? '/kontak')),
            'invoice_check_url' => url((string) ($support['invoice_check_path'] ?? '/invoices')),
            'payment_confirm_url' => url((string) ($support['payment_confirm_path'] ?? '/konfirmasi-pembayaran')),
            'refund_policy_url' => url((string) ($support['refund_policy_path'] ?? '/refund-policy')),
        ];
    }

    private function cleanOutputText(string $text): string
    {
        $clean = preg_replace('/[\x{00AD}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2060}-\x{206F}\x{FEFF}]/u', '', $text) ?? $text;
        $clean = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $clean) ?? $clean;

        return trim(preg_replace('/\s+/u', ' ', $clean) ?? $clean);
    }
}
