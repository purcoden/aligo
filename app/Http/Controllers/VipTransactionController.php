<?php

namespace App\Http\Controllers;

use App\Helpers\LogHelper;
use App\Models\Customer;
use App\Models\VipService;
use App\Models\VipTransaction;
use App\Services\Payment\PaymentService;
use App\Services\Digiflazz\DigiflazzFulfillmentService;
use App\Services\ProviderUnavailableException;
use App\Services\Vipayment\OrderService;
use App\Services\Vipayment\Reconciler;
use App\Services\Vipayment\VipaymentClient;
use App\Services\Vipayment\VipaymentDispatchBlockedException;
use App\Services\Vipayment\VipaymentRejectedException;
use App\Support\DataTujuanField;
use App\Support\SafeMessage;
use App\Support\ServiceLabel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Throwable;

class VipTransactionController extends Controller
{
    private const SORT_MAP = [
        1 => 'created_at',
        2 => 'reference',
        4 => 'service_name',
        5 => 'target',
        6 => 'sell_price',
        7 => 'status',
    ];

    public function index(Request $request)
    {
        if ($request->wantsJson()) {
            return $this->datatable($request);
        }

        return view('transactions.index', [
            'kinds'    => VipService::kinds(),
            'payments' => [
                VipTransaction::PAY_UNPAID  => 'Belum Dibayar',
                VipTransaction::PAY_AWAITING_VERIFICATION => 'Menunggu Verifikasi',
                VipTransaction::PAY_PAID    => 'Lunas',
                VipTransaction::PAY_FAILED  => 'Gagal',
                VipTransaction::PAY_EXPIRED => 'Kedaluwarsa',
                VipTransaction::PAY_REFUND  => 'Refund',
                VipTransaction::PAY_MANUAL  => 'Manual (Admin)',
            ],
            'statuses' => VipTransaction::DISPLAY_STATUSES,
            'paymentGroups' => collect(config('payment_channels.groups', []))
                ->mapWithKeys(fn (array $cfg, string $key) => [$key => (string) ($cfg['label'] ?? $key)])
                ->all(),
            'accountTypes' => [
                'registered' => 'Terdaftar',
                'guest'      => 'Tamu',
            ],
            'transactionIssues' => $this->buildTransactionIssues(),
        ]);
    }

    /**
     * Kumpulkan tepat 3 kategori kendala operasional untuk halaman Transaksi:
     *  1. Margin di bawah Rp50 (`price_hold`) — butuh keputusan admin.
     *  2. Saldo Digiflazz tidak mencukupi (`waiting_balance`) — antrean otomatis tanpa retry manual.
     *  3. Kegagalan dari seller/provider (`provider_failure`) — tampilkan alasan sebenarnya & aksi aman.
     *
     * @return array{
     *   total: int,
     *   auto_recovery_enabled: bool,
     *   interval_minutes: int,
     *   max_attempts: int,
     *   price_hold: array<int, array<string, mixed>>,
     *   waiting_balance: array<int, array<string, mixed>>,
     *   provider_failure: array<int, array<string, mixed>>
     * }
     */
    private function buildTransactionIssues(): array
    {
        $tz = config('app.timezone', 'Asia/Jakarta');
        $hasRecoveryCols = VipTransaction::hasRecoveryColumns();
        $maxAttempts = max(1, (int) config('digiflazz.recovery_max_attempts', 5));
        $fulfillment = app(DigiflazzFulfillmentService::class);

        $priceHoldItems = [];
        $priceHoldIds = [];
        foreach (VipTransaction::awaitingPriceDecision()->orderBy('created_at')->limit(50)->get() as $tx) {
            $priceHoldIds[] = $tx->id;
            $pd = $tx->priceDecisionSummary() ?? [];
            $np = (int) ($pd['net_profit'] ?? 0);
            $npText = $np < 0
                ? '-Rp' . number_format(abs($np), 0, ',', '.')
                : 'Rp' . number_format($np, 0, ',', '.');
            $origCost = (int) ($pd['original_cost_price'] ?? $tx->cost_price);
            $actCost = (int) ($pd['actual_cost_price'] ?? $tx->cost_price);
            $detectedAt = !empty($pd['detected_at'])
                ? \Illuminate\Support\Carbon::parse($pd['detected_at'])->timezone($tz)->format('d/m/Y H:i') . ' WIB'
                : $tx->updated_at->timezone($tz)->format('d/m/Y H:i') . ' WIB';

            $priceHoldItems[] = [
                'id'              => $tx->id,
                'reference'       => $tx->reference,
                'service_name'    => ServiceLabel::clean($tx->service_name ?: $tx->service_code),
                'sell_price'      => (int) $tx->sell_price,
                'issue_at'        => $detectedAt,
                'reason'          => 'Modal naik Rp' . number_format($origCost, 0, ',', '.') . ' → Rp' . number_format($actCost, 0, ',', '.') . " (profit bersih {$npText} < Rp50)",
                'handling_status' => 'Menunggu Keputusan Admin',
                'action_type'     => 'price_decision',
                'action_label'    => 'Putuskan Harga',
                'is_loss'         => $np < 0,
            ];
        }

        $waitingBalanceItems = [];
        $waitingBalanceIds = [];
        $balanceQuery = VipTransaction::query()
            ->where('provider', VipService::PROVIDER_DIGIFLAZZ)
            ->whereIn('payment_status', [VipTransaction::PAY_PAID, VipTransaction::PAY_MANUAL])
            ->whereNotIn('status', [VipTransaction::STATUS_SUCCESS, VipTransaction::STATUS_CANCELED])
            ->when($priceHoldIds !== [], fn ($q) => $q->whereNotIn('id', $priceHoldIds))
            ->where(function ($q) use ($hasRecoveryCols) {
                if ($hasRecoveryCols) {
                    $q->where('recovery_status', VipTransaction::RECOVERY_WAITING_BALANCE)
                        ->orWhere('meta->provider_dispatch->state', VipTransaction::DISPATCH_BALANCE);
                } else {
                    $q->where('meta->provider_dispatch->state', VipTransaction::DISPATCH_BALANCE);
                }
            })
            ->orderBy('created_at')
            ->limit(50)
            ->get();

        foreach ($balanceQuery as $tx) {
            if ($tx->isRefunded() || $tx->isAwaitingPriceDecision() || $tx->hasCompletedReplacement()) {
                continue;
            }
            $waitingBalanceIds[] = $tx->id;
            $failedAt = $hasRecoveryCols && $tx->recovery_failed_at
                ? $tx->recovery_failed_at->timezone($tz)->format('d/m/Y H:i') . ' WIB'
                : (data_get($tx->meta, 'provider_dispatch.at')
                    ? \Illuminate\Support\Carbon::parse((string) data_get($tx->meta, 'provider_dispatch.at'))->timezone($tz)->format('d/m/Y H:i') . ' WIB'
                    : $tx->updated_at->timezone($tz)->format('d/m/Y H:i') . ' WIB');

            $reason = ($hasRecoveryCols ? $tx->recovery_last_error : null)
                ?: data_get($tx->meta, 'provider_dispatch.detail')
                ?: 'Saldo Digiflazz belum mencukupi (antrean otomatis).';

            $waitingBalanceItems[] = [
                'id'              => $tx->id,
                'reference'       => $tx->reference,
                'service_name'    => ServiceLabel::clean($tx->service_name ?: $tx->service_code),
                'sell_price'      => (int) $tx->sell_price,
                'issue_at'        => $failedAt,
                'reason'          => (string) $reason,
                'handling_status' => 'Antrean Otomatis (Menunggu Deposit)',
                'action_type'     => 'auto_queue',
                'action_label'    => 'Detail',
                'attempts'        => $hasRecoveryCols ? (int) $tx->recovery_attempts : 0,
                'max_attempts'    => $maxAttempts,
            ];
        }

        $excludeIds = array_merge($priceHoldIds, $waitingBalanceIds);
        $providerFailureItems = [];

        $providerQuery = VipTransaction::query()
            ->where('provider', VipService::PROVIDER_DIGIFLAZZ)
            ->whereIn('payment_status', [VipTransaction::PAY_PAID, VipTransaction::PAY_MANUAL])
            ->when($excludeIds !== [], fn ($q) => $q->whereNotIn('id', $excludeIds))
            ->where(function ($q) use ($hasRecoveryCols) {
                $q->where('status', VipTransaction::STATUS_ERROR)
                    ->orWhere('meta->provider_dispatch->state', VipTransaction::DISPATCH_AMBIGUOUS);
                if ($hasRecoveryCols) {
                    $q->orWhere('recovery_status', VipTransaction::RECOVERY_NEEDS_REVIEW);
                }
            })
            ->orderByDesc('updated_at')
            ->limit(50)
            ->get();

        foreach ($providerQuery as $tx) {
            if ($tx->isRefunded() || $tx->hasCompletedReplacement() || $tx->isAwaitingPriceDecision() || $tx->isEffectivelySuccess()) {
                continue;
            }

            $isAmbiguous = $tx->dispatch_state === VipTransaction::DISPATCH_AMBIGUOUS;
            $canRetry = !$isAmbiguous && $fulfillment->canRetryFailed($tx);

            $rcPrefix = filled($tx->provider_rc) ? "RC {$tx->provider_rc}" : null;
            $rawMsg = ($hasRecoveryCols ? $tx->recovery_last_error : null)
                ?: $tx->provider_message
                ?: data_get($tx->meta, 'provider_dispatch.reason')
                ?: $tx->note
                ?: 'Kegagalan dari seller/provider.';
            $reason = ($rcPrefix && !str_contains((string) $rawMsg, $rcPrefix))
                ? "{$rcPrefix} · {$rawMsg}"
                : (string) $rawMsg;

            $issueAt = ($tx->last_status_at ?: $tx->updated_at)->timezone($tz)->format('d/m/Y H:i') . ' WIB';

            if ($isAmbiguous) {
                $handlingStatus = 'Status Ambigu (Cek Ref Sama)';
                $actionType = 'check_status';
                $actionLabel = 'Cek Status';
            } elseif ($canRetry) {
                $handlingStatus = 'Gagal Provider (Siap Kirim Ulang)';
                $actionType = 'retry_failed';
                $actionLabel = 'Kirim Ulang';
            } else {
                $handlingStatus = 'Gagal Provider (Perlu Pemeriksaan)';
                $actionType = 'review';
                $actionLabel = 'Tinjau';
            }

            $providerFailureItems[] = [
                'id'              => $tx->id,
                'reference'       => $tx->reference,
                'service_name'    => ServiceLabel::clean($tx->service_name ?: $tx->service_code),
                'sell_price'      => (int) $tx->sell_price,
                'issue_at'        => $issueAt,
                'reason'          => $reason,
                'handling_status' => $handlingStatus,
                'action_type'     => $actionType,
                'action_label'    => $actionLabel,
                'provider_rc'     => $tx->provider_rc,
            ];
        }

        return [
            'total'                 => count($priceHoldItems) + count($waitingBalanceItems) + count($providerFailureItems),
            'auto_recovery_enabled' => (bool) config('digiflazz.fulfillment_enabled', false)
                && (bool) config('digiflazz.auto_recovery_enabled', true),
            'interval_minutes'      => max(1, (int) config('digiflazz.balance_check_interval_minutes', 2)),
            'max_attempts'          => $maxAttempts,
            'price_hold'            => $priceHoldItems,
            'waiting_balance'       => $waitingBalanceItems,
            'provider_failure'      => $providerFailureItems,
        ];
    }

    private function datatable(Request $request): JsonResponse
    {
        $params = $request->validate([
            'draw'   => 'nullable|integer',
            'start'  => 'nullable|integer|min:0',
            'length' => 'nullable|integer|min:1|max:500',
            'q'      => 'nullable|string|max:100',
            'kind'   => 'nullable|string|max:16',
            // 32, sama dengan lebar kolomnya. max:16 yang lama menolak
            // 'awaiting_verification' (21 karakter), sehingga filter
            // "Menunggu Verifikasi" di panel selalu balik 422 — persis
            // filter yang paling dibutuhkan admin untuk transfer manual.
            'status' => 'nullable|string|max:32',
            'from'           => 'nullable|date',
            'to'             => 'nullable|date',
            'payment_status' => 'nullable|string|max:32',
            'payment_group'  => ['nullable', 'string', Rule::in(array_keys(config('payment_channels.groups', [])))],
            'account_type'   => 'nullable|in:registered,guest',
            'channel'        => 'nullable|string|max:16',
            'customer_id'    => 'nullable|integer',
        ]);

        $total    = VipTransaction::count();
        $query    = VipTransaction::query()->filter($params);
        $filtered = (clone $query)->count();
        $filteredTotal = (int) (clone $query)->sum('sell_price');

        $index  = (int) $request->input('order.0.column', -1);
        $dir    = $request->input('order.0.dir') === 'asc' ? 'asc' : 'desc';
        $column = self::SORT_MAP[$index] ?? 'created_at';

        $rows = $query->with('customer:id,name,username')->orderBy($column, $dir)->orderBy('id', 'desc')
            ->skip((int) ($params['start'] ?? 0))
            ->take((int) ($params['length'] ?? 25))
            ->get()
            ->map(fn(VipTransaction $t) => [
                'id'           => $t->id,
                'reference'    => $t->reference,
                'trx_id'       => $t->trx_id,
                'provider'     => $t->provider,
                'kind'         => $t->kind,
                'service_name' => ServiceLabel::clean($t->service_name),
                'service_code' => $t->service_code,
                'target'       => $t->target,
                'quantity'     => $t->quantity,
                'sell_price'   => $t->sell_price,
                'cost_price'   => $t->cost_price,
                'profit'       => $t->profit,
                'status'         => $t->display_status,
                'fulfillment_status' => $t->status,
                'is_final'       => $t->is_final,
                'has_completed_replacement' => $t->hasCompletedReplacement(),
                'is_owner_replacement'      => $t->isOwnerReplacement(),
                'replacement_order'         => data_get($t->meta, 'replacement_order'),
                'owner_replacement'         => data_get($t->meta, 'owner_replacement'),
                'can_retry_failed' => app(DigiflazzFulfillmentService::class)->canRetryFailed($t),
                'awaiting_price_decision' => $t->isAwaitingPriceDecision(),
                'awaiting_balance' => $t->isWaitingSupplierBalance(),
                'dispatch_state' => $t->dispatch_state,
                'recovery_status' => VipTransaction::hasRecoveryColumns() ? $t->recovery_status : null,
                'price_decision' => $t->priceDecisionSummary(),
                'needs_attention' => $t->needs_attention,
                'attention_reason' => $t->attention_reason,
                'payment_status' => $t->payment_status,
                'refund_status'  => $t->isRefunded() ? VipTransaction::REFUND_REFUNDED : VipTransaction::REFUND_NONE,
                'payment_group'  => $t->payment_group,
                'payment_method' => $t->payment_method,
                'account_type'   => ($t->customer_id !== null && $t->customer !== null) ? 'registered' : 'guest',
                'channel'        => $t->channel,
                'buyer'          => $t->buyer_name,
                'created_at'   => $t->created_at->format('d/m/Y H:i'),
            ]);

        return response()->json([
            'draw'            => (int) ($params['draw'] ?? 0),
            'recordsTotal'    => $total,
            'recordsFiltered' => $filtered,
            'filteredTotal'   => $filteredTotal,
            'data'            => $rows,
        ]);
    }

    public function store(Request $request, OrderService $orders): JsonResponse
    {
        // Aturan target/zone ikut input_type layanan — satu sumber dengan
        // checkout storefront (App\Support\DataTujuanField).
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

            // Pesanan manual boleh atas nama pelanggan terdaftar, boleh juga
            // hanya kontak lepas — keduanya disimpan pada baris transaksi.
            'customer_id'     => ['nullable', Rule::exists('customers', 'id')],
            'customer_name'   => 'nullable|string|max:120',
            'customer_phone'  => 'nullable|string|max:24',

            // Order manual admin tidak punya bukti bayar pelanggan: alasan wajib sebagai jejak audit.
            'reason'          => 'required|string|min:10|max:500',
        ], [
            'reason.required' => 'Alasan order manual wajib diisi (minimal 10 karakter).',
            'reason.min'      => 'Alasan order manual terlalu singkat (minimal 10 karakter).',
            'target.required' => 'Data tujuan wajib diisi.',
            'zone.required'   => 'Server wajib diisi.',
        ]);

        $customer = !empty($data['customer_id']) ? Customer::find($data['customer_id']) : null;

        $buyer = array_filter([
            'customer_id'    => $customer?->id,
            'customer_name'  => $customer?->name ?? ($data['customer_name'] ?? null),
            'customer_email' => $customer?->email,
            'customer_phone' => Customer::normalizePhone($customer?->phone ?? ($data['customer_phone'] ?? null)),
        ], fn($v) => $v !== null);

        // Produk kode/voucher: data_no diisi nomor HP pembeli (lihat
        // OrderService::resolveTarget).
        if ($noTarget && trim((string) ($data['target'] ?? '')) === '') {
            $data['target'] = $buyer['customer_phone'] ?? null;
        }

        /** @var VipService $service */
        $service = VipService::findOrFail($data['service_id']);

        // Klik ganda pada tombol pesan adalah cara termudah kehilangan uang.
        $lock = Cache::lock('vip-order:' . auth()->id() . ':' . $service->id . ':' . md5((string) ($data['target'] ?? '')), 15);

        if (!$lock->get()) {
            return response()->json(['message' => 'Pesanan yang sama sedang diproses. Tunggu sebentar.'], 429);
        }

        try {
            $admin  = auth()->user();
            $reason = trim((string) $data['reason']);

            $transaction = $orders->place($service, $data, auth()->id(), $buyer + [
                'note' => 'Order manual admin: ' . $reason,
                'meta' => ['admin_manual' => ['reason' => $reason, 'by' => $admin->id, 'by_name' => $admin->name, 'at' => now()->toIso8601String()]],
            ]);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => SafeMessage::forUser(
                    $e,
                    'Pesanan gagal dibuat. Coba lagi beberapa saat lagi.'
                ),
            ], 422);
        } finally {
            $lock->release();
        }

        LogHelper::storeLog(
            'Order Layanan',
            "Order MANUAL ADMIN {$transaction->reference} — {$transaction->service_name} ke {$transaction->target}"
            . " oleh {$admin->name} (#{$admin->id}). Alasan: {$reason}"
        );

        return response()->json([
            'message' => "Pesanan {$transaction->reference} terkirim.",
            'data'    => ['id' => $transaction->id, 'status' => $transaction->status],
        ]);
    }

    /**
     * Bukti transfer untuk admin. Disk bukti bersifat privat (tanpa URL publik),
     * jadi berkas dialirkan lewat endpoint ini — di belakang login admin +
     * checkAccess:transactions,view. Hanya gambar JPG/PNG/WebP yang dilayani
     * (dicek dari isi berkas), selalu dengan nosniff dan tanpa cache.
     */
    public function paymentProof(VipTransaction $vipTransaction): \Symfony\Component\HttpFoundation\Response
    {
        $path = (string) $vipTransaction->payment_proof_path;
        $disk = \Illuminate\Support\Facades\Storage::disk(PaymentService::proofDisk());

        abort_if($path === '' || !$disk->exists($path), 404);

        $mime = (string) $disk->mimeType($path);
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true), 415);

        return response($disk->get($path), 200, [
            'Content-Type'            => $mime,
            'Content-Disposition'     => 'inline; filename="bukti-' . preg_replace('/[^A-Za-z0-9_-]/', '', (string) $vipTransaction->reference) . '"',
            'X-Content-Type-Options'  => 'nosniff',
            'Cache-Control'           => 'private, no-store, max-age=0',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self' data:; sandbox",
        ]);
    }

    public function show(VipTransaction $vipTransaction): JsonResponse
    {
        return response()->json([
            'data' => [
                'id'              => $vipTransaction->id,
                'reference'       => $vipTransaction->reference,
                'trx_id'          => $vipTransaction->trx_id,
                'provider'        => $vipTransaction->provider,
                'provider_ref_id' => $vipTransaction->provider_ref_id,
                'provider_rc'     => $vipTransaction->provider_rc,
                'provider_message' => $vipTransaction->provider_message,
                'provider_sn'     => $vipTransaction->provider_sn,
                'effective_provider_sn' => $vipTransaction->effectiveProviderSn(),
                'has_completed_replacement' => $vipTransaction->hasCompletedReplacement(),
                'is_owner_replacement'      => $vipTransaction->isOwnerReplacement(),
                'replacement_order'         => data_get($vipTransaction->meta, 'replacement_order'),
                'owner_replacement'         => data_get($vipTransaction->meta, 'owner_replacement'),
                'retry'           => app(DigiflazzFulfillmentService::class)->retryEligibility($vipTransaction),
                'awaiting_price_decision' => $vipTransaction->isAwaitingPriceDecision(),
                'awaiting_balance'        => $vipTransaction->isWaitingSupplierBalance(),
                'dispatch_detail'         => data_get($vipTransaction->meta, 'provider_dispatch.detail'),
                'recovery'                => [
                    'status'                => VipTransaction::hasRecoveryColumns() ? $vipTransaction->recovery_status : null,
                    'status_label'          => VipTransaction::hasRecoveryColumns() && $vipTransaction->recovery_status
                        ? (VipTransaction::RECOVERY_STATUSES[$vipTransaction->recovery_status] ?? $vipTransaction->recovery_status)
                        : null,
                    'attempts'              => VipTransaction::hasRecoveryColumns() ? (int) $vipTransaction->recovery_attempts : 0,
                    'max_attempts'          => max(1, (int) config('digiflazz.recovery_max_attempts', 5)),
                    'failed_at'             => VipTransaction::hasRecoveryColumns() && $vipTransaction->recovery_failed_at
                        ? $vipTransaction->recovery_failed_at->timezone(config('app.timezone'))->format('d/m/Y H:i:s') . ' WIB'
                        : null,
                    'last_error'            => VipTransaction::hasRecoveryColumns() ? $vipTransaction->recovery_last_error : null,
                    'recovered_at'          => VipTransaction::hasRecoveryColumns() && $vipTransaction->recovered_at
                        ? $vipTransaction->recovered_at->timezone(config('app.timezone'))->format('d/m/Y H:i:s') . ' WIB'
                        : null,
                    'auto_recovery_enabled' => (bool) config('digiflazz.fulfillment_enabled', false)
                        && (bool) config('digiflazz.auto_recovery_enabled', true),
                    'interval_minutes'      => max(1, (int) config('digiflazz.balance_check_interval_minutes', 2)),
                ],
                'price_decision'          => $vipTransaction->priceDecisionSummary(),
                'price_decision_history'  => (array) data_get($vipTransaction->meta, 'price_decision_history', []),
                'kind'            => $vipTransaction->kind,
                'service_code'    => $vipTransaction->service_code,
                'service_name'    => ServiceLabel::clean($vipTransaction->service_name),
                'target'          => $vipTransaction->target,
                // Joki: `zone` berisi password akun - tidak pernah dikirim ke browser.
                'zone'            => $vipTransaction->display_zone,
                'is_joki'         => $vipTransaction->is_joki,
                'dispatch_state'  => $vipTransaction->dispatch_state,
                'dispatch_note'   => data_get($vipTransaction->meta, 'provider_dispatch.reason'),
                'attention'       => data_get($vipTransaction->meta, 'attention'),
                'additional_data' => $vipTransaction->additional_data,
                'quantity'        => $vipTransaction->quantity,
                'cost_price'      => $vipTransaction->cost_price,
                'sell_price'      => $vipTransaction->sell_price,
                'profit'          => $vipTransaction->profit,
                'status'             => $vipTransaction->display_status,
                'fulfillment_status' => $vipTransaction->status,
                'note'            => $vipTransaction->note,
                // Kredensial joki (zone/password) tidak boleh ikut ke respons JSON admin.
                'meta'            => \Illuminate\Support\Arr::except((array) $vipTransaction->meta, ['zone', 'password', 'passwd', 'pin', 'secret', 'token']),
                'created_at'      => $vipTransaction->created_at->format('d/m/Y H:i:s'),
                'last_status_at'  => optional($vipTransaction->last_status_at)->format('d/m/Y H:i:s'),
                'creator'         => optional($vipTransaction->creator)->name,
                'channel'         => $vipTransaction->channel,
                'buyer'           => $vipTransaction->buyer_name,
                // Kontak di transaksi diutamakan (itu yang diisi saat checkout);
                // akun pelanggan hanya jadi cadangan bila kolomnya kosong.
                'customer_email'  => $vipTransaction->customer_email ?: $vipTransaction->customer?->email,
                'customer_phone'  => $vipTransaction->customer_phone ?: $vipTransaction->customer?->phone,
                'customer_account' => $vipTransaction->customer
                    ? ['id' => $vipTransaction->customer->id, 'username' => $vipTransaction->customer->username]
                    : null,
                'payment_status'  => $vipTransaction->payment_status,
                'refund_status'   => $vipTransaction->isRefunded() ? VipTransaction::REFUND_REFUNDED : VipTransaction::REFUND_NONE,
                'refund'          => $vipTransaction->refundAuditSummary(),
                'payment_method'  => $vipTransaction->payment_method,
                'payment_amount'  => $vipTransaction->payment_amount,
                'payment_unique_code' => $vipTransaction->payment_unique_code,
                'late_payment'    => $vipTransaction->is_late_payment,
                'payment_group'   => $vipTransaction->payment_group,
                'payment_fee'     => $vipTransaction->payment_fee,
                'payment_gateway' => $vipTransaction->payment_gateway,
                'payment_channel_code' => $vipTransaction->payment_channel_code,
                'payment_reference'    => $vipTransaction->payment_reference,
                'payment_expired_at'   => optional($vipTransaction->payment_expired_at)->format('d/m/Y H:i'),
                'paid_at'              => optional($vipTransaction->paid_at)->format('d/m/Y H:i:s'),
                'tripay' => in_array($vipTransaction->payment_gateway, [VipTransaction::GATEWAY_TRIPAY, VipTransaction::GATEWAY_DUITKU], true) ? [
                    'gateway'      => $vipTransaction->payment_gateway,
                    'reference'    => data_get($vipTransaction->meta, 'duitku_reference') ?? data_get($vipTransaction->meta, 'tripay_reference'),
                    'pay_code'     => data_get($vipTransaction->meta, 'va_number') ?? data_get($vipTransaction->meta, 'payment_code'),
                    'checkout_url' => data_get($vipTransaction->meta, 'checkout_url'),
                    'can_sync'     => $vipTransaction->payment_status === VipTransaction::PAY_UNPAID,
                ] : null,
                'payment_proof_url' => $vipTransaction->payment_proof_url,
                'payment_proof_uploaded_at' => optional($vipTransaction->payment_proof_uploaded_at)->format('d/m/Y H:i'),

                // Data konfirmasi dari pelanggan. transfer_difference adalah
                // selisih klaim pelanggan terhadap tagihan resmi — nilai
                // bukan-nol adalah hal pertama yang harus dilihat admin
                // sebelum menekan Setujui.
                'transfer_sender_name' => $vipTransaction->transfer_sender_name,
                'transfer_sender_bank' => $vipTransaction->transfer_sender_bank,
                'transfer_amount'      => $vipTransaction->transfer_amount,
                'transferred_at'       => optional($vipTransaction->transferred_at)->format('d/m/Y'),
                'transfer_note'        => $vipTransaction->transfer_note,
                'transfer_difference'  => $vipTransaction->transfer_difference,
                'manual_transfer_account' => $vipTransaction->manualTransferAccount ? [
                    'bank_name'      => $vipTransaction->manualTransferAccount->bank_name,
                    'account_number' => $vipTransaction->manualTransferAccount->account_number,
                    'account_holder' => $vipTransaction->manualTransferAccount->account_holder,
                ] : null,
                'payment_verifier'      => optional($vipTransaction->paymentVerifier)->name,
                'payment_reject_reason' => $vipTransaction->payment_reject_reason,
                'paid_at'         => optional($vipTransaction->paid_at)->format('d/m/Y H:i'),
            ],
        ]);
    }

    /**
     * Setujui bukti transfer manual — pesanan lunas lalu diteruskan ke
     * provider persis seperti pembayaran gateway yang baru lunas (lihat
     * PaymentService::approveManualTransfer()).
     */
    public function verifyPayment(VipTransaction $vipTransaction, PaymentService $payments): JsonResponse
    {
        if (!$vipTransaction->is_awaiting_verification) {
            return response()->json([
                'message' => 'Transaksi ini tidak sedang menunggu verifikasi bukti transfer.',
            ], 422);
        }

        try {
            $payments->approveManualTransfer($vipTransaction, auth()->user());
        } catch (\RuntimeException $e) {
            // Sudah ditolak/ditutup oleh keputusan lain yang mendahului klik ini.
            return response()->json(['message' => $e->getMessage()], 422);
        }

        LogHelper::storeLog(
            'Verifikasi Pembayaran',
            "Menyetujui bukti transfer {$vipTransaction->reference}."
        );

        return response()->json([
            'message' => 'Bukti transfer disetujui. Pesanan diteruskan ke provider.',
            'payment_status' => $vipTransaction->fresh()->payment_status,
        ]);
    }

    /**
     * Tarik status pembayaran langsung dari Duitku (transactionStatus) —
     * untuk kasus callback tidak sampai. Aman diklik berulang.
     */
    public function syncPayment(VipTransaction $vipTransaction, PaymentService $payments): JsonResponse
    {
        if ($vipTransaction->payment_gateway !== VipTransaction::GATEWAY_DUITKU) {
            return response()->json(['message' => 'Transaksi ini tidak dibayar lewat gateway otomatis (Duitku).'], 422);
        }

        if ($vipTransaction->payment_status !== VipTransaction::PAY_UNPAID) {
            return response()->json(['message' => 'Status pembayaran sudah final.'], 422);
        }

        try {
            $log = $payments->syncFromGateway($vipTransaction);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => SafeMessage::forUser($e, 'Gagal menghubungi Duitku. Coba lagi beberapa saat lagi.'),
            ], 502);
        }

        if ($log === null) {
            if ((string) $vipTransaction->payment_reference === '') {
                return response()->json(['message' => 'Transaksi ini belum punya merchantOrderId Duitku.'], 422);
            }

            return response()->json([
                'message'        => 'Status Duitku: belum ada perubahan, pembayaran masih menunggu.',
                'payment_status' => $vipTransaction->fresh()->payment_status,
            ]);
        }

        LogHelper::storeLog('Sinkron Pembayaran Duitku', "Cek status {$vipTransaction->reference}: " . ($log->status ?? '-'));

        return response()->json([
            'message'        => 'Status Duitku: ' . ($log->status ?? '-') . '. ' . ($log->note ?? ''),
            'payment_status' => $vipTransaction->fresh()->payment_status,
        ]);
    }

    /** Tolak bukti transfer manual — pesanan dibatalkan, pelanggan diberi
     *  tahu lewat email berikut alasannya (lihat ManualTransferRejectedMail). */
    public function rejectPayment(Request $request, VipTransaction $vipTransaction, PaymentService $payments): JsonResponse
    {
        if (!$vipTransaction->is_awaiting_verification) {
            return response()->json([
                'message' => 'Transaksi ini tidak sedang menunggu verifikasi bukti transfer.',
            ], 422);
        }

        $data = $request->validate([
            'reason' => 'required|string|max:255',
        ], [
            'reason.required' => 'Alasan penolakan wajib diisi — pelanggan akan melihat pesan ini.',
        ]);

        try {
            $payments->rejectManualTransfer($vipTransaction, auth()->user(), $data['reason']);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        LogHelper::storeLog(
            'Verifikasi Pembayaran',
            "Menolak bukti transfer {$vipTransaction->reference}: {$data['reason']}"
        );

        return response()->json(['message' => 'Bukti transfer ditolak. Pelanggan sudah diberi tahu.']);
    }

    /**
     * Kirim ulang ke provider transaksi yang gagal terkirim (status error,
     * trx_id kosong) — kasus paling umum: saldo VIP Reseller habis saat
     * fulfill() pertama kali dipanggil, padahal pelanggan sudah bayar lunas
     * lewat Tripay. Setelah saldo diisi ulang, admin memakai tombol ini
     * alih-alih membuatkan pesanan manual baru untuk pelanggan yang sama.
     *
     * fulfill() sendiri sudah aman dipanggil berulang: baris pertamanya
     * mengembalikan transaksi apa adanya bila trx_id sudah terisi, sehingga
     * transaksi yang SUDAH berhasil tidak mungkin terkirim dobel meski
     * tombol ini tertekan lebih dari sekali.
     */
    public function retry(VipTransaction $vipTransaction, OrderService $orders): JsonResponse
    {
        if ($vipTransaction->provider === VipService::PROVIDER_DIGIFLAZZ) {
            return $this->retryDigiflazz($vipTransaction);
        }

        if ($vipTransaction->trx_id !== null) {
            return response()->json([
                'message' => 'Transaksi ini sudah pernah berhasil diteruskan ke provider.',
            ], 422);
        }

        if (!in_array($vipTransaction->payment_status, [VipTransaction::PAY_PAID, VipTransaction::PAY_MANUAL], true)) {
            return response()->json([
                'message' => 'Hanya transaksi yang sudah lunas atau input manual yang bisa dikirim ulang.',
            ], 422);
        }

        // Pengiriman yang hasilnya BELUM PASTI (timeout, koneksi putus, proses
        // mati, atau diterima tanpa trxid) tidak boleh dikirim ulang: order-nya
        // mungkin sudah ada di provider dan mengirim lagi berarti order ganda.
        // Diputuskan operator lewat resolveDispatch() setelah cek dashboard provider.
        if ($vipTransaction->dispatch_state !== null
            && !in_array($vipTransaction->dispatch_state, VipTransaction::DISPATCH_ALLOWED_TO_SEND, true)) {
            return response()->json([
                'message' => 'Pesanan ini pernah dikirim ke provider dan hasilnya belum pasti, jadi tidak dikirim ulang demi mencegah order ganda. '
                    . 'Cek riwayat di dashboard VIP Reseller lalu tandai hasilnya: "Sudah diterima" (isi ID transaksi provider) atau "Belum diterima".',
                'needs_resolution' => true,
                'dispatch_state'   => $vipTransaction->dispatch_state,
            ], 409);
        }

        // Klik ganda pada tombol retry adalah cara termudah mengirim order
        // dobel ke provider bila keduanya lolos sebelum yang pertama sempat
        // menyimpan trx_id. (Penjaga utamanya ada di OrderService::claimDispatch.)
        $lock = Cache::lock('vip-retry:' . $vipTransaction->id, 15);

        if (!$lock->get()) {
            return response()->json(['message' => 'Pengiriman ulang sedang diproses. Tunggu sebentar.'], 429);
        }

        try {
            $orders->fulfill($vipTransaction);
        } catch (VipaymentDispatchBlockedException $e) {
            report($e);

            return response()->json([
                'message'          => $e->getMessage(),
                'needs_resolution' => $e->needsResolution,
            ], 409);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => SafeMessage::forUser(
                    $e,
                    'Pengiriman ulang gagal. Coba lagi beberapa saat lagi.'
                ),
            ], 422);
        } finally {
            $lock->release();
        }

        $vipTransaction->refresh();

        LogHelper::storeLog(
            'Kirim Ulang Transaksi',
            "Transaksi {$vipTransaction->reference} dikirim ulang ke provider — status: {$vipTransaction->status}."
        );

        // trx_id masih kosong berarti order TIDAK diterima provider. Alasannya
        // ada di kolom note — untuk pesanan storefront, fulfill() sengaja tidak
        // melempar exception saat saldo provider habis (uang pelanggan sudah
        // masuk, dan mereka tidak bisa berbuat apa-apa soal saldo kami), jadi
        // tanpa note di sini operator cuma dapat pesan samar dan mengira
        // sistemnya akan menyelesaikan sendiri.
        if ($vipTransaction->trx_id === null) {
            return response()->json([
                'message' => $vipTransaction->note
                    ? "Belum terkirim ke provider: {$vipTransaction->note}"
                    : 'Pengiriman ulang belum mendapat balasan dari provider. Periksa log sistem untuk detailnya.',
                'status'  => $vipTransaction->status,
                'trx_id'  => null,
            ], 422);
        }

        return response()->json([
            'message' => "Berhasil dikirim ulang. Status: {$vipTransaction->status}.",
            'status'  => $vipTransaction->status,
            'trx_id'  => $vipTransaction->trx_id,
        ]);
    }

    /**
     * Keputusan operator atas pengiriman yang hasilnya ambigu, setelah memeriksa
     * dashboard VIP Reseller: order DITERIMA (wajib isi ID transaksi provider)
     * atau BELUM DITERIMA (pengiriman boleh dicoba lagi). Lihat
     * OrderService::resolveDispatch().
     */
    public function resolveDispatch(Request $request, VipTransaction $vipTransaction, OrderService $orders): JsonResponse
    {
        // Digiflazz mengidempotenkan ref_id: keputusan operator tidak diperlukan, cukup cek status
        // dengan ref_id yang sama (tidak pernah membuat transaksi baru).
        if ($vipTransaction->provider === VipService::PROVIDER_DIGIFLAZZ) {
            return $this->refreshDigiflazz($vipTransaction);
        }

        $data = $request->validate([
            'outcome' => ['required', Rule::in(['received', 'not_received'])],
            'trx_id'  => ['nullable', 'string', 'max:64', 'regex:/^[\w\-.:]+$/'],
        ], [
            'outcome.required' => 'Pilih hasil pengiriman.',
            'trx_id.regex'     => 'Format ID transaksi provider tidak valid.',
        ]);

        if ($data['outcome'] === 'received' && blank($data['trx_id'] ?? null)) {
            return response()->json(['message' => 'ID transaksi provider wajib diisi bila pesanan sudah diterima provider.'], 422);
        }

        try {
            $orders->resolveDispatch($vipTransaction, $data['outcome'], $data['trx_id'] ?? null, auth()->id());
        } catch (VipaymentDispatchBlockedException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        LogHelper::storeLog(
            'Putuskan Pengiriman Provider',
            "Transaksi {$vipTransaction->reference}: {$data['outcome']}" . (($data['trx_id'] ?? null) ? " (trx {$data['trx_id']})" : '') . '.'
        );

        return response()->json([
            'message' => $data['outcome'] === 'received'
                ? 'Dicatat: pesanan diterima provider. Statusnya akan ditarik otomatis.'
                : 'Dicatat: pesanan belum diterima provider. Sekarang boleh dikirim ulang.',
            'status'  => $vipTransaction->fresh()->status,
        ]);
    }

    /** Tarik status terbaru untuk satu transaksi, atas permintaan pengguna. */
    public function refresh(VipTransaction $vipTransaction, VipaymentClient $client, Reconciler $reconciler): JsonResponse
    {
        if ($vipTransaction->provider === VipService::PROVIDER_DIGIFLAZZ) {
            return $this->refreshDigiflazz($vipTransaction);
        }

        if (!VipaymentClient::isEnabled()) {
            return response()->json(['message' => 'Provider VIP Reseller sudah tidak digunakan; status transaksi lama tidak diperbarui lagi.'], 422);
        }

        if ($vipTransaction->trx_id === null) {
            return response()->json(['message' => 'Transaksi belum punya ID dari provider.'], 422);
        }

        try {
            $row = $client->status($vipTransaction->kind, $vipTransaction->trx_id);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => SafeMessage::forUser(
                    $e,
                    'Status transaksi tidak dapat diperbarui saat ini. Coba lagi beberapa saat lagi.'
                ),
            ], 422);
        }

        if ($row === null) {
            return response()->json(['message' => 'Provider tidak mengembalikan data transaksi.'], 422);
        }

        app(\App\Services\Vipayment\TransactionUpdater::class)->apply($vipTransaction, $row);

        return response()->json([
            'message' => 'Status diperbarui: ' . $vipTransaction->status,
            'status'  => $vipTransaction->status,
        ]);
    }

    /**
     * Cek stok layanan game sebelum order.
     *
     * Endpoint service-stock hanya bermakna untuk produk berstok (akun
     * premium, voucher). Untuk layanan yang tidak menyimpan stok, provider
     * membalas result:false — itu jawaban yang sah, bukan kegagalan sistem,
     * jadi diteruskan sebagai informasi dan bukan error.
     */
    public function stock(VipService $vipService, VipaymentClient $client): JsonResponse
    {
        if ($vipService->provider !== VipService::PROVIDER_VIPAYMENT || !VipaymentClient::isEnabled()) {
            return response()->json(['message' => 'Cek stok per layanan tidak tersedia untuk provider ini. Stok Digiflazz mengikuti sinkronisasi katalog.'], 422);
        }

        if ($vipService->kind !== VipService::KIND_GAME) {
            return response()->json(['message' => 'Cek stok hanya tersedia untuk katalog game.'], 422);
        }

        try {
            $stock = $client->gameStock($vipService->code);
        } catch (VipaymentRejectedException $e) {
            return response()->json([
                'message'   => $e->getMessage(),
                'available' => false,
            ]);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => SafeMessage::forUser(
                    $e,
                    'Cek stok sedang tidak dapat dilakukan. Coba lagi beberapa saat lagi.'
                ),
            ], 422);
        }

        $value = data_get($stock, 'stock');

        return response()->json([
            'message'   => $value === null
                ? 'Provider tidak mengembalikan angka stok untuk layanan ini.'
                : 'Sisa stok: ' . number_format((int) $value, 0, ',', '.') . ' unit.',
            'available' => true,
            'stock'     => $value,
            'status'    => data_get($stock, 'status'),
        ]);
    }

    /**
     * Validasi ID akun game sebelum order.
     *
     * Parameter `code` pada endpoint get-nickname adalah kode GAME milik
     * provider (mobile-legends, free-fire, ...), bukan kode layanan seperti
     * ML14-S14. Pemetaannya ada di config/vipayment.php.
     */
    public function nickname(Request $request, VipService $vipService, VipaymentClient $client): JsonResponse
    {
        if (!VipaymentClient::isEnabled()) {
            return response()->json(['message' => 'Cek ID belum tersedia (provider VIP Reseller sudah tidak digunakan).'], 422);
        }

        $lookup = $vipService->nicknameLookup();

        if ($lookup === null) {
            return response()->json([
                'message' => "Provider belum menyediakan pencarian nickname untuk {$vipService->category}.",
            ], 422);
        }

        $data = $request->validate([
            'target' => 'required|string|max:64',
            'zone'   => [$lookup['zone'] ? 'required' : 'nullable', 'string', 'max:64'],
        ], [
            'zone.required' => "Server wajib diisi untuk {$vipService->category}.",
        ]);

        try {
            $result = $client->gameNickname($lookup['code'], $data['target'], $data['zone'] ?? null);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => SafeMessage::forUser(
                    $e,
                    'Cek ID sedang tidak dapat dilakukan. Coba lagi beberapa saat lagi.'
                ),
            ], 422);
        }

        $label = $result['country'] ? "{$result['nickname']} ({$result['country']})" : $result['nickname'];

        return response()->json(['message' => $label, 'nickname' => $result['nickname']]);
    }

    /**
     * Kirim/cek ulang pesanan Digiflazz.
     * - Untuk transaksi berstatus `error` (gagal final) yang sudah `paid`: delegasikan ke
     *   `DigiflazzFulfillmentService::retryFailed()` yang memverifikasi status live ref lama,
     *   mengarsipkan attempt sebelumnya, membuat ref_id unik baru (-R1, -R2, ...), lalu memanggil `fulfill()`.
     * - Untuk transaksi non-final yang belum diterima provider: panggil `fulfill()` dengan ref_id yang sama.
     */
    private function retryDigiflazz(VipTransaction $vipTransaction): JsonResponse
    {
        if ($vipTransaction->isRefunded()) {
            return response()->json(['message' => 'Transaksi yang sudah di-refund tidak boleh dikirim ulang ke provider.'], 422);
        }

        if ($vipTransaction->payment_status !== VipTransaction::PAY_PAID) {
            return response()->json(['message' => 'Tombol Kirim Ulang hanya aktif jika pembayaran sudah lunas (paid).'], 422);
        }

        $service = app(DigiflazzFulfillmentService::class);
        $eligibility = $service->retryEligibility($vipTransaction);

        // Blokir keras transaksi berhasil, menunggu keputusan harga, tertahan saldo,
        // sedang diproses, ambigu, atau penyebab kegagalan non-retryable.
        if (!$eligibility['eligible']) {
            return response()->json([
                'message'          => (string) ($eligibility['reason'] ?? 'Transaksi ini tidak memenuhi syarat untuk dikirim ulang.'),
                'needs_resolution' => false,
                'retry'            => $eligibility,
            ], 409);
        }

        $lock = Cache::lock('vip-retry:' . $vipTransaction->id, 30);

        if (!$lock->get()) {
            return response()->json(['message' => 'Pengiriman ulang sedang diproses. Tunggu sebentar.'], 429);
        }

        try {
            $result = $service->retryFailed($vipTransaction, auth()->user());
        } catch (VipaymentDispatchBlockedException $e) {
            return response()->json(['message' => $e->getMessage(), 'needs_resolution' => false], 409);
        } catch (ProviderUnavailableException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Pengiriman ke Digiflazz gagal. Coba lagi beberapa saat lagi.'], 422);
        } finally {
            $lock->release();
        }

        $result->refresh();

        if ($result->isAwaitingPriceDecision()) {
            $actorName = auth()->user()?->name ?: 'Admin';
            LogHelper::storeLog(
                'Kirim Ulang Ditahan Proteksi Harga',
                "Kirim ulang {$result->reference} oleh {$actorName} ditahan masuk Antrean Keputusan Harga (< Rp50)."
            );

            return response()->json([
                'message'                 => "Kirim ulang ditahan oleh proteksi harga: harga modal seller naik sehingga profit bersih < Rp50. Putuskan melalui panel Keputusan Harga Seller.",
                'status'                  => $result->status,
                'display_status'          => $result->display_status,
                'trx_id'                  => $result->trx_id,
                'provider_ref_id'         => $result->provider_ref_id,
                'awaiting_price_decision' => true,
                'price_decision'          => $result->priceDecisionSummary(),
                'retry'                   => $service->retryEligibility($result),
            ]);
        }

        $statusLabel = match ($result->status) {
            VipTransaction::STATUS_SUCCESS    => 'Berhasil (Success)',
            VipTransaction::STATUS_PROCESSING => 'Sedang Diproses (Processing)',
            VipTransaction::STATUS_ERROR      => 'Gagal (Failed)',
            default                           => ucfirst((string) $result->status),
        };

        $actorName = auth()->user()?->name ?: 'Admin';
        LogHelper::storeLog(
            'Kirim Ulang Transaksi',
            "Transaksi {$result->reference} dikirim ulang ke Digiflazz oleh {$actorName} (ref: {$result->provider_ref_id}) — status: {$result->status}"
            . ($result->provider_rc ? " (RC {$result->provider_rc})" : '') . '.'
        );

        $detailNote = $result->provider_message ?: $result->note;
        $message = "Kirim ulang selesai ({$result->provider_ref_id}). Status: {$statusLabel}."
            . ($detailNote ? " Respons: {$detailNote}" : '');

        return response()->json([
            'message'          => $message,
            'status'           => $result->status,
            'display_status'   => $result->display_status,
            'trx_id'           => $result->trx_id,
            'provider_ref_id'  => $result->provider_ref_id,
            'provider_rc'      => $result->provider_rc,
            'provider_message' => $result->provider_message,
            'provider_sn'      => $result->provider_sn,
            'retry'            => $service->retryEligibility($result),
        ]);
    }

    private function refreshDigiflazz(VipTransaction $vipTransaction): JsonResponse
    {
        try {
            $result = app(DigiflazzFulfillmentService::class)->checkStatus($vipTransaction);
        } catch (VipaymentDispatchBlockedException | ProviderUnavailableException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => 'Status transaksi tidak dapat diperbarui saat ini. Coba lagi beberapa saat lagi.'], 422);
        }

        return response()->json(['message' => 'Status diperbarui: ' . $result->status, 'status' => $result->status]);
    }

    /**
     * Perbarui status refund manual via WhatsApp dari Dashboard Admin
     * (Belum Diproses / Sedang Diproses / Berhasil / Gagal — tanpa transfer atau WA otomatis).
     */
    public function recordManualRefund(
        Request $request,
        VipTransaction $vipTransaction,
        \App\Services\Payment\TransactionRefundService $refundService
    ): JsonResponse {
        $data = $request->validate([
            'status'      => ['nullable', Rule::in(\App\Services\Payment\TransactionRefundService::ALLOWED_MANUAL_STATUSES)],
            'amount'      => 'nullable|integer|min:1',
            'method'      => 'nullable|string|max:64',
            'reference'   => 'nullable|string|max:120',
            'reason'      => 'required|string|max:500',
            'refunded_at' => 'nullable|date',
        ]);

        $status = (string) ($data['status'] ?? VipTransaction::REFUND_REFUNDED);
        $actor = $request->user();

        try {
            $res = $refundService->updateManualStatus($vipTransaction, [
                'status'      => $status,
                'amount'      => isset($data['amount']) ? (int) $data['amount'] : max((int) $vipTransaction->payment_amount, (int) $vipTransaction->sell_price),
                'method'      => $data['method'] ?? null,
                'reference'   => $data['reference'] ?? null,
                'reason'      => (string) $data['reason'],
                'actor_user'  => $actor,
                'actor_name'  => $actor?->name ?: 'Admin ALIGO',
                'refunded_at' => $data['refunded_at'] ?? null,
            ]);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 409);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $statusLabel = match ($res['transaction']->refund_status) {
            VipTransaction::REFUND_PENDING    => 'Belum Diproses',
            VipTransaction::REFUND_PROCESSING => 'Sedang Diproses',
            VipTransaction::REFUND_REFUNDED   => 'Berhasil',
            VipTransaction::REFUND_FAILED     => 'Gagal',
            default                           => (string) $res['transaction']->refund_status,
        };

        LogHelper::storeLog(
            'Update Status Refund Manual',
            "Status refund {$vipTransaction->reference} -> {$statusLabel} (Rp" . number_format((int) $res['transaction']->refund_amount, 0, ',', '.') . ').'
        );

        return response()->json([
            'message'       => "Status refund {$vipTransaction->reference} diperbarui menjadi {$statusLabel}.",
            'refund_status' => $res['transaction']->refund_status,
            'refund'        => $res['transaction']->refundAuditSummary(),
        ]);
    }

    /**
     * Keputusan admin atas transaksi yang ditahan oleh Dynamic Seller Price Protection
     * (keuntungan bersih < Rp50): LANJUTKAN (`continue`) atau JANGAN LANJUTKAN (`cancel`).
     */
    public function decidePrice(
        Request $request,
        VipTransaction $vipTransaction,
        DigiflazzFulfillmentService $fulfillment
    ): JsonResponse {
        $data = $request->validate([
            'action'            => ['required', Rule::in(['continue', 'cancel'])],
            'confirm_loss'      => 'nullable|boolean',
            'reason'            => 'nullable|string|max:500',
            'note'              => 'nullable|string|max:500',
            'actual_cost_price' => 'nullable|integer|min:1',
        ], [
            'action.required' => 'Pilih keputusan (LANJUTKAN atau JANGAN LANJUTKAN).',
        ]);

        if (!$vipTransaction->isAwaitingPriceDecision()) {
            return response()->json([
                'message' => 'Transaksi ini tidak sedang menunggu keputusan harga seller atau sudah diproses.',
            ], 409);
        }

        $action = (string) $data['action'];

        // JANGAN LANJUTKAN adalah pure no-op tanpa efek sistem apa pun:
        // tidak kirim ke Digiflazz, tidak batalkan order, tidak refund/ubah saldo,
        // tidak ubah status/antrean/data transaksi, tidak kirim email, tidak picu cron/retry.
        if ($action === 'cancel') {
            $fulfillment->rejectPriceDecision($vipTransaction, $request->user());

            return response()->json([
                'message'                 => "Tidak ada tindakan dijalankan. Transaksi {$vipTransaction->reference} tetap menunggu keputusan admin dan dapat diputuskan kemudian.",
                'no_op'                   => true,
                'status'                  => $vipTransaction->status,
                'display_status'          => $vipTransaction->display_status,
                'trx_id'                  => $vipTransaction->trx_id,
                'provider_ref_id'         => $vipTransaction->provider_ref_id,
                'refund_status'           => $vipTransaction->refund_status,
                'awaiting_price_decision' => $vipTransaction->isAwaitingPriceDecision(),
                'price_decision'          => $vipTransaction->priceDecisionSummary(),
            ]);
        }

        $lock = Cache::lock('admin-price-decision:' . $vipTransaction->id, 30);
        if (!$lock->get()) {
            return response()->json([
                'message' => 'Keputusan harga untuk transaksi ini sedang diproses. Tunggu sebentar.',
            ], 429);
        }

        $admin = $request->user();

        try {
            $result = $fulfillment->approvePriceDecision(
                $vipTransaction,
                $admin,
                confirmLoss: (bool) ($data['confirm_loss'] ?? false),
                note: isset($data['note']) ? (string) $data['note'] : null,
                verifiedActualCostOverride: isset($data['actual_cost_price']) ? (int) $data['actual_cost_price'] : null,
            );
        } catch (VipaymentDispatchBlockedException $e) {
            return response()->json([
                'message' => $e->getMessage(),
                'price_decision' => $vipTransaction->fresh()?->priceDecisionSummary(),
            ], 409);
        } catch (ProviderUnavailableException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'message' => 'Gagal memproses keputusan harga. Coba lagi beberapa saat lagi.',
            ], 422);
        } finally {
            $lock->release();
        }

        $result->refresh();
        $pd = $result->priceDecisionSummary();

        $netProfit = (int) ($pd['estimated_net_profit'] ?? $pd['net_profit'] ?? 0);
        $profitLabel = $netProfit < 0
            ? '-Rp' . number_format(abs($netProfit), 0, ',', '.')
            : 'Rp' . number_format($netProfit, 0, ',', '.');
        LogHelper::storeLog(
            'Keputusan Harga Seller (LANJUTKAN)',
            "Admin {$admin->name} memilih LANJUTKAN untuk {$result->reference} ({$result->service_code}), modal aktual Rp"
            . number_format((int) ($pd['approved_actual_cost'] ?? $result->cost_price), 0, ',', '.')
            . ", estimasi profit bersih {$profitLabel}, status: {$result->status}."
        );

        $stillHeld = $result->isAwaitingPriceDecision();
        $message = $stillHeld
            ? "Harga seller kembali naik saat pengiriman (RC 69). Transaksi {$result->reference} dikembalikan ke antrean keputusan admin."
            : "Keputusan LANJUTKAN diproses untuk {$result->reference}. Status provider: {$result->status}"
                . ($result->provider_message ? " ({$result->provider_message})" : '') . '.';

        return response()->json([
            'message'                 => $message,
            'no_op'                   => false,
            'status'                  => $result->status,
            'display_status'          => $result->display_status,
            'trx_id'                  => $result->trx_id,
            'provider_ref_id'         => $result->provider_ref_id,
            'provider_rc'             => $result->provider_rc,
            'provider_message'        => $result->provider_message,
            'provider_sn'             => $result->provider_sn,
            'refund_status'           => $result->refund_status,
            'awaiting_price_decision' => $result->isAwaitingPriceDecision(),
            'price_decision'          => $pd,
        ]);
    }
}
